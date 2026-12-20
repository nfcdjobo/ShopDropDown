<?php

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Banniere;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Notifications\PaymentReceivedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();

    config([
        'payment.accept_pay'                => false,
        'payment.cinetpay.base_url'         => 'https://api.cinetpay.test',
        'payment.cinetpay.api_key'          => 'sk_test_key',
        'payment.cinetpay.api_password'     => 'secret',
        'payment.shipping_combine'          => 'max',
        'payment.deposit_includes_shipping' => true,
    ]);

    Banniere::instance()->update([
        'appliquer_frais_livraison_defaut' => true,
        'frais_livraison_defaut'           => 1000,
        'frais_expedition_defaut'          => 2000,
    ]);

    $this->cp = (object) ['status' => 'PENDING', 'n' => 0];
    $cp = $this->cp;

    Http::fake(function (HttpRequest $request) use ($cp) {
        $url = $request->url();
        if (str_ends_with($url, '/v1/oauth/login')) {
            return Http::response(['code' => 200, 'status' => 'OK', 'access_token' => 'jwt']);
        }
        if ($request->method() === 'POST' && str_ends_with($url, '/v1/payment')) {
            $cp->n++;
            $ref = $request->data()['merchant_transaction_id'];

            return Http::response(['code' => 200, 'status' => 'OK', 'payment_token' => 'p' . $cp->n, 'notify_token' => 'ntok-' . $ref,
                'transaction_id' => 'cp-' . $cp->n, 'payment_url' => 'https://checkout.cinetpay.test/' . $cp->n]);
        }
        if ($request->method() === 'GET' && str_contains($url, '/v1/payment/')) {
            return Http::response(['code' => $cp->status === 'SUCCESS' ? 100 : 2002, 'status' => $cp->status]);
        }

        return Http::response([], 404);
    });

    $this->admin = ledgerUser(['role' => UserRole::Admin, 'email' => 'admin@example.com']);
});

function ledgerUser(array $attrs = []): User
{
    return User::query()->forceCreate(array_merge([
        'first_name' => 'Awa', 'last_name' => 'Koné', 'phone' => '0707070707',
        'email' => 'c' . uniqid() . '@example.com', 'password' => 'secret-123',
        'role' => UserRole::Customer, 'is_active' => true,
    ], $attrs));
}

function ledgerProduct(array $attrs = []): Product
{
    return Product::query()->forceCreate(array_merge([
        'name' => 'Produit ' . uniqid(), 'type' => 'simple', 'price' => 10000,
        'stock' => 10, 'track_stock' => true, 'is_active' => true,
    ], $attrs));
}

/** Commande du site, payable à la livraison (total 21 000 = 2 × 10 000 + 1 000). */
function deliveryOrder($test, ?User $user = null, array $extra = []): Order
{
    $user ??= ledgerUser();
    $cart = Cart::firstOrCreate(['user_id' => $user->id], ['expires_at' => now()->addDays(30)]);
    $cart->addProduct($extra['product'] ?? ledgerProduct(), $extra['qty'] ?? 2);

    $test->actingAs($user)->post(route('checkout.store'), [
        'full_name' => 'Awa Koné', 'phone' => '0707070707', 'email' => $user->email, 'city' => 'Abidjan',
        'address' => 'Cocody', 'shipping_zone' => 'abidjan', 'payment_plan' => $extra['plan'] ?? 'on_delivery', 'operator' => 'WAVE_CI',
    ]);

    return Order::query()->where('user_id', $user->id)->latest()->firstOrFail();
}

function recordPayment($test, Order $order, array $data)
{
    return $test->actingAs($test->admin)->post(route('admin.orders.payments.store', $order), array_merge([
        'idempotency_key' => (string) Str::uuid(),
        'method'          => 'CASH',
    ], $data));
}

/* ------------------------------------------------------------------ */

it('enregistre un acompte puis le solde en espèces, sans jamais dépasser le reste à payer', function () {
    $order = deliveryOrder($this);
    expect((float) $order->total)->toBe(21000.0);

    $key = (string) Str::uuid();
    recordPayment($this, $order, ['amount' => 5000, 'idempotency_key' => $key, 'notify_customer' => 1])->assertSessionHas('success');
    // Double clic : même clé, un seul enregistrement
    recordPayment($this, $order, ['amount' => 5000, 'idempotency_key' => $key])->assertSessionHas('success');

    $order->refresh();
    expect(Payment::where('provider', 'manual')->count())->toBe(1)
        ->and((float) $order->amount_paid)->toBe(5000.0)
        ->and($order->payment_status)->toBe(PaymentStatus::PartiallyPaid)
        ->and($order->balance_due)->toBe(16000.0);
    Notification::assertSentToTimes($order->user, PaymentReceivedNotification::class, 1);

    $p = Payment::where('provider', 'manual')->first();
    expect($p->recorded_by)->toBe($this->admin->id)->and($p->method)->toBe('CASH')->and($p->purpose->value)->toBe('partial');

    // Trop : refusé, rien n'est enregistré
    recordPayment($this, $order, ['amount' => 16001])->assertSessionHas('error');
    expect(Payment::where('provider', 'manual')->count())->toBe(1);

    recordPayment($this, $order, ['amount' => 16000])->assertSessionHas('success');
    $order->refresh();
    expect($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and((float) $order->amount_paid)->toBe(21000.0)
        ->and($order->paid_at)->not->toBeNull()
        ->and(Payment::where('provider', 'manual')->latest('id')->get()->pluck('purpose.value')->sort()->values()->all())->toBe(['balance', 'partial']);

    // Plus rien à payer
    recordPayment($this, $order, ['amount' => 1])->assertSessionHas('error', 'Cette commande est déjà entièrement payée.');
});

it('mobile money : référence obligatoire, la même transaction ne s\'enregistre qu\'une fois', function () {
    $a = deliveryOrder($this);
    $b = deliveryOrder($this);

    recordPayment($this, $a, ['amount' => 3000, 'method' => 'WAVE_CI'])->assertSessionHasErrors('reference');
    recordPayment($this, $a, ['amount' => 3000, 'method' => 'WAVE_CI', 'reference' => 'TX-ABC-1'])->assertSessionHas('success');

    // Même transaction (casse différente) sur une autre commande : refusée
    recordPayment($this, $b, ['amount' => 3000, 'method' => 'WAVE_CI', 'reference' => 'tx-abc-1'])
        ->assertSessionHas('error', fn ($m) => str_contains($m, $a->order_number));
    expect((float) $b->fresh()->amount_paid)->toBe(0.0);

    // La base refuse aussi en cas de course (index unique)
    expect(fn () => Payment::create([
        'order_id' => $b->id, 'provider' => 'manual', 'reference' => Payment::newReference(), 'purpose' => 'partial',
        'amount' => 3000, 'method' => 'WAVE_CI', 'status' => 'success', 'provider_transaction_id' => 'TX-abc-1', 'recorded_by' => $this->admin->id,
    ]))->toThrow(\Illuminate\Database\QueryException::class);
});

it('annuler un paiement saisi par erreur : trace conservée, montant recalculé, caché au client', function () {
    $order = deliveryOrder($this);
    recordPayment($this, $order, ['amount' => 21000]);
    $p = Payment::where('provider', 'manual')->firstOrFail();
    expect($order->fresh()->payment_status)->toBe(PaymentStatus::Paid);

    $this->post(route('admin.orders.payments.void', [$order, $p]), [])->assertSessionHasErrors('void_reason');
    $this->post(route('admin.orders.payments.void', [$order, $p]), ['void_reason' => 'Mauvaise commande'])->assertSessionHas('success');

    $p->refresh();
    $order->refresh();
    expect($p->status)->toBe(PaymentAttemptStatus::Voided)
        ->and($p->voided_by)->toBe($this->admin->id)
        ->and($p->void_reason)->toBe('Mauvaise commande')
        ->and((float) $order->amount_paid)->toBe(0.0)
        ->and($order->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($order->paid_at)->toBeNull();

    // Deuxième annulation : refusée
    $this->post(route('admin.orders.payments.void', [$order, $p]), ['void_reason' => 'x'])->assertSessionHas('error');

    $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Mauvaise commande');
    $this->actingAs($order->user)->get(route('customer.orders.show', $order->order_number))->assertOk()->assertDontSee('21 000 FCFA · Espèces');
});

it('acompte attendu en ligne payé en espèces : commande débloquée, un paiement en ligne tardif est signalé et non crédité', function () {
    $product = ledgerProduct(['price' => 20000, 'allow_partial_payment' => true, 'partial_payment_percent' => 25]);
    $order   = deliveryOrder($this, null, ['product' => $product, 'qty' => 1, 'plan' => 'deposit']);
    $attempt = $order->payments()->firstOrFail();
    expect($order->awaitsOnlinePayment())->toBeTrue()->and($attempt->isOpen())->toBeTrue();

    // Paiement en ligne en cours : la saisie demande une confirmation explicite
    recordPayment($this, $order, ['amount' => 6000])->assertSessionHas('error', fn ($m) => str_contains($m, 'paiement en ligne est en cours'));
    recordPayment($this, $order, ['amount' => 6000, 'ignore_open_online' => 1])->assertSessionHas('success');

    $order->refresh();
    expect($order->awaitsOnlinePayment())->toBeFalse()
        ->and($order->payment_expires_at)->toBeNull()
        ->and($order->payment_status)->toBe(PaymentStatus::PartiallyPaid);

    $this->actingAs($this->admin)->patch(route('admin.orders.update', $order), ['action' => 'confirm'])->assertSessionHas('success');

    // Le client valide finalement aussi le paiement en ligne : pas crédité, à rembourser
    $this->cp->status = 'SUCCESS';
    $this->postJson(route('payments.notify'), ['notify_token' => 'ntok-' . $attempt->reference, 'merchant_transaction_id' => $attempt->reference])->assertOk();
    $attempt->refresh();
    $order->refresh();
    expect($attempt->is_duplicate)->toBeTrue()->and($attempt->needs_review)->toBeTrue()
        ->and((float) $order->amount_paid)->toBe(6000.0);
});

it('livraison : le reste encaissé est inscrit au registre avec son moyen, ou laissé dû', function () {
    $order = deliveryOrder($this);
    foreach (['confirm', 'process', 'ship'] as $action) {
        $this->actingAs($this->admin)->patch(route('admin.orders.update', $order), ['action' => $action]);
    }

    $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Pas encore encaissé');

    // Mobile money sans référence : refusé, la commande n'est pas livrée
    $this->patch(route('admin.orders.update', $order), ['action' => 'deliver', 'balance_method' => 'OM_CI'])->assertSessionHasErrors('balance_reference');
    expect($order->fresh()->status)->toBe(OrderStatus::Shipped);

    $this->patch(route('admin.orders.update', $order), ['action' => 'deliver', 'balance_method' => 'OM_CI', 'balance_reference' => 'OM123'])->assertSessionHas('success');
    $order->refresh();
    $p = $order->payments()->firstOrFail();
    expect($order->status)->toBe(OrderStatus::Delivered)
        ->and($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and($p->method)->toBe('OM_CI')->and($p->amount)->toBe(21000)->and($p->note)->toBe('Encaissé à la livraison');

    // Autre commande livrée sans encaissement
    $other = deliveryOrder($this);
    foreach (['confirm', 'process', 'ship'] as $action) {
        $this->actingAs($this->admin)->patch(route('admin.orders.update', $other), ['action' => $action]);
    }
    $this->patch(route('admin.orders.update', $other), ['action' => 'deliver', 'balance_method' => 'NONE'])->assertSessionHas('success');
    $other->refresh();
    expect($other->status)->toBe(OrderStatus::Delivered)->and($other->balance_due)->toBe(21000.0)->and($other->payments()->count())->toBe(0);
});

it('saisie d\'une commande WhatsApp : sans compte, stock réservé, frais par zone, paiement reçu enregistré', function () {
    $product = ledgerProduct(['price' => 15000, 'stock' => 5]);
    $form = [
        'idempotency_key'   => (string) Str::uuid(),
        'source'            => 'whatsapp',
        'full_name'         => 'Moussa Traoré',
        'phone'             => '05 55 55 55 55',
        'city'              => 'Bouaké',
        'shipping_zone'     => 'outside',
        'items'             => [['product_id' => $product->id, 'quantity' => 2]],
        'shipping_fee_mode' => 'auto',
        'discount'          => 1000,
        'pay_amount'        => 10000,
        'pay_method'        => 'WAVE_CI',
        'pay_reference'     => 'WV-778899',
    ];

    $this->actingAs($this->admin)->get(route('admin.orders.create'))->assertOk()->assertSee($product->name);

    $this->post(route("admin.orders.store"), $form)->assertRedirect();
    // Renvoi du même formulaire : pas de seconde commande
    $this->post(route('admin.orders.store'), $form)->assertRedirect();

    expect(Order::count())->toBe(1);
    $order = Order::firstOrFail();
    expect($order->user_id)->toBeNull()
        ->and($order->source)->toBe(OrderSource::WhatsApp)
        ->and($order->created_by)->toBe($this->admin->id)
        ->and((float) $order->subtotal)->toBe(30000.0)
        ->and((float) $order->shipping_fee)->toBe(2000.0)      // expédition hors Abidjan (bannière)
        ->and((float) $order->total)->toBe(31000.0)            // 30 000 + 2 000 − 1 000
        ->and((float) $order->amount_paid)->toBe(10000.0)
        ->and($order->payment_status)->toBe(PaymentStatus::PartiallyPaid)
        ->and($order->items)->toHaveCount(1)
        ->and($product->fresh()->stock)->toBe(3);
    expect($order->payments()->first()->provider_transaction_id)->toBe('WV-778899');

    $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('WhatsApp')->assertSee('Aucun compte');
    $this->get(route('admin.orders.index'))->assertOk()->assertSee($order->order_number);
});

it('saisie d\'une commande : rattachée au compte existant, et tout est annulé si le paiement est invalide', function () {
    $client  = ledgerUser(['phone' => '+225 01 02 03 04 05']);
    $product = ledgerProduct(['price' => 5000, 'stock' => 4]);
    $base = [
        'source' => 'phone', 'full_name' => 'Awa Koné', 'phone' => '0102030405', 'shipping_zone' => 'abidjan',
        'items' => [['product_id' => $product->id, 'quantity' => 1]], 'shipping_fee_mode' => 'custom', 'shipping_fee' => 0,
    ];

    // Paiement supérieur au total : aucune commande, stock intact
    $this->actingAs($this->admin)->post(route('admin.orders.store'), $base + ['idempotency_key' => (string) Str::uuid(), 'pay_amount' => 9000, 'pay_method' => 'CASH'])
        ->assertSessionHas('error');
    expect(Order::count())->toBe(0)->and($product->fresh()->stock)->toBe(4)->and(Payment::count())->toBe(0);

    // Stock insuffisant
    $this->post(route('admin.orders.store'), array_merge($base, ['idempotency_key' => (string) Str::uuid(), 'items' => [['product_id' => $product->id, 'quantity' => 9]]]))
        ->assertSessionHas('error');
    expect(Order::count())->toBe(0);

    $this->post(route('admin.orders.store'), $base + ['idempotency_key' => (string) Str::uuid(), 'pay_amount' => 5000, 'pay_method' => 'CASH'])->assertRedirect();
    $order = Order::firstOrFail();
    expect($order->user_id)->toBe($client->id)
        ->and((float) $order->total)->toBe(5000.0)
        ->and($order->payment_status)->toBe(PaymentStatus::Paid);

    // Le client la voit dans son espace
    $this->actingAs($client)->get(route('customer.orders.show', $order->order_number))->assertOk();
});

it('page Paiements : totaux, filtres, export ; réservée aux administrateurs', function () {
    $a = deliveryOrder($this);
    recordPayment($this, $a, ['amount' => 4000, 'method' => 'MTN_CI', 'reference' => 'MTN-1']);
    recordPayment($this, $a, ['amount' => 2000]);
    $void = Payment::where('method', 'CASH')->firstOrFail();
    $this->post(route('admin.orders.payments.void', [$a, $void]), ['void_reason' => 'Doublon de saisie']);

    $this->actingAs($this->admin)->get(route('admin.payments.index'))->assertOk()
        ->assertSee('4 000 FCFA')->assertSee('MTN MoMo')->assertSee('Doublon de saisie');
    $this->get(route('admin.payments.index', ['status' => 'counted', 'method' => 'CASH']))->assertOk()->assertDontSee('Doublon de saisie');
    $this->get(route('admin.payments.index', ['q' => 'MTN-1']))->assertOk()->assertSee($a->order_number);

    $csv = $this->get(route('admin.payments.export'))->assertOk()->streamedContent();
    expect($csv)->toContain('MTN-1')->toContain('Doublon de saisie')->toContain($a->order_number);

    $this->actingAs($a->user)->get(route('admin.payments.index'))->assertStatus(403);
});

it('tâche planifiée : une commande à payer en ligne réglée autrement n\'est pas annulée', function () {
    $product = ledgerProduct(['price' => 20000]);
    $order   = deliveryOrder($this, null, ['product' => $product, 'qty' => 1, 'plan' => 'full']);
    $order->payments()->update(['status' => 'failed']);
    recordPayment($this, $order, ['amount' => 5000]);
    Order::whereKey($order->id)->update(['payment_expires_at' => now()->subHour()]);

    Artisan::call('payments:reconcile');
    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});
