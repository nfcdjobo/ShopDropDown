<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentPlan;
use App\Enums\PaymentStatus;
use App\Enums\ShippingZone;
use App\Enums\UserRole;
use App\Models\Banniere;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Notifications\PaymentReceivedNotification;
use App\Notifications\PaymentReviewNeededNotification;
use App\Services\Payment\CheckoutPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/*
| Faux serveur CinetPay : statut renvoyé par GET /v1/payment/{id} piloté par $this->cp->status.
*/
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

    $this->cp = (object) ['status' => 'PENDING', 'inits' => 0, 'initFails' => null, 'amount' => null];
    $cp = $this->cp;

    Http::fake(function (HttpRequest $request) use ($cp) {
        $url = $request->url();

        if (str_ends_with($url, '/v1/oauth/login')) {
            if ($cp->initFails === 'auth') {
                return Http::response('Forbidden', 403);
            }

            return Http::response(['code' => 200, 'status' => 'OK', 'access_token' => 'jwt-token']);
        }

        if ($request->method() === 'POST' && str_ends_with($url, '/v1/payment')) {
            $cp->inits++;
            if ($cp->initFails === 'timeout') {
                throw new ConnectionException('timeout');
            }
            if ($cp->initFails === 'refused') {
                return Http::response(['code' => 1004, 'status' => 'INVALID_PARAMS', 'description' => 'bad'], 400);
            }
            $data = $request->data();

            return Http::response([
                'code'                    => 200,
                'status'                  => 'OK',
                'payment_token'           => 'ptok-' . $cp->inits,
                'notify_token'            => 'ntok-' . $data['merchant_transaction_id'],
                'transaction_id'          => 'cp-' . $cp->inits,
                'merchant_transaction_id' => $data['merchant_transaction_id'],
                'payment_url'             => 'https://checkout.cinetpay.test/pay/' . $cp->inits,
                'details'                 => ['code' => 2001, 'status' => 'INITIATED', 'must_be_redirected' => true],
            ]);
        }

        if ($request->method() === 'GET' && str_contains($url, '/v1/payment/')) {
            if ($cp->status === 'NOT_FOUND') {
                return Http::response(['code' => 404, 'status' => 'NOT_FOUND'], 404);
            }

            return Http::response(array_filter([
                'code'                    => match ($cp->status) { 'SUCCESS' => 100, 'FAILED' => 2010, 'EXPIRED' => 2003, default => 2002 },
                'status'                  => $cp->status,
                'merchant_transaction_id' => basename($url),
                'transaction_id'          => 'cp-x',
                'amount'                  => $cp->amount,
            ], fn ($v) => $v !== null));
        }

        return Http::response([], 404);
    });
});

function payCustomer(array $attrs = []): User
{
    return User::query()->forceCreate(array_merge([
        'first_name' => 'Awa',
        'last_name'  => 'Koné',
        'phone'      => '0707070707',
        'email'      => 'client' . uniqid() . '@example.com',
        'password'   => 'secret-123',
        'role'       => UserRole::Customer,
        'is_active'  => true,
    ], $attrs));
}

function payProduct(array $attrs = []): Product
{
    return Product::query()->forceCreate(array_merge([
        'name'        => 'Produit ' . uniqid(),
        'type'        => 'simple',
        'price'       => 10000,
        'stock'       => 10,
        'track_stock' => true,
        'is_active'   => true,
    ], $attrs));
}

function payCart(User $user, array $lines): Cart
{
    $cart = Cart::firstOrCreate(['user_id' => $user->id], ['expires_at' => now()->addDays(30)]);
    foreach ($lines as [$product, $qty]) {
        $cart->addProduct($product, $qty);
    }

    return $cart->fresh();
}

function checkoutForm(array $extra = []): array
{
    return array_merge([
        'full_name'     => 'Awa Koné',
        'phone'         => '0707070707',
        'email'         => 'awa@example.com',
        'city'          => 'Abidjan',
        'address'       => 'Cocody',
        'shipping_zone' => 'abidjan',
        'payment_plan'  => 'full',
    ], $extra);
}

function placeOnlineOrder($test, User $user, array $extra = []): Order
{
    $test->actingAs($user)->post(route('checkout.store'), checkoutForm($extra));

    return Order::query()->where('user_id', $user->id)->latest()->firstOrFail();
}

function notify($test, Payment $payment, ?string $token = null)
{
    return $test->postJson(route('payments.notify'), [
        'notify_token'            => $token ?? 'ntok-' . $payment->reference,
        'merchant_transaction_id' => $payment->reference,
        'transaction_id'          => $payment->provider_transaction_id,
    ]);
}

/* ------------------------------------------------------------------ */
/* Frais de livraison et acompte                                       */
/* ------------------------------------------------------------------ */

it('calcule les frais par zone : bannière, propres au produit, aucun ; et l\'acompte', function () {
    $user    = payCustomer();
    $default = payProduct(['price' => 10000, 'allow_partial_payment' => true, 'partial_payment_percent' => 30]);
    $custom  = payProduct(['price' => 5000, 'shipping_mode' => 'custom', 'shipping_fee_abidjan' => 1500, 'shipping_fee_outside_abidjan' => 3000]);
    $free    = payProduct(['price' => 2000, 'shipping_mode' => 'free']);
    $pricing = app(CheckoutPricing::class);

    $onlyDefault = $pricing->quote(payCart($user, [[$default, 1]]), ShippingZone::Abidjan);
    expect($onlyDefault['shipping_fee'])->toBe(1000)
        ->and($onlyDefault['full_amount'])->toBe(11000)
        ->and($onlyDefault['deposit_available'])->toBeTrue()
        ->and($onlyDefault['deposit_amount'])->toBe(4000) // 30 % de 10 000 + 1 000 de livraison
        ->and(array_map(fn ($p) => $p->value, $onlyDefault['plans']))->toBe(['full', 'deposit', 'on_delivery']);

    expect($pricing->quote(payCart($user, []), ShippingZone::Outside)['shipping_fee'])->toBe(2000);

    $cart = payCart($user, [[$custom, 1], [$free, 1]]);
    expect($pricing->quote($cart, ShippingZone::Abidjan)['shipping_fee'])->toBe(1500)   // max(1000, 1500, 0)
        ->and($pricing->quote($cart, ShippingZone::Outside)['shipping_fee'])->toBe(3000);

    config(['payment.shipping_combine' => 'sum']);
    expect($pricing->quote($cart, ShippingZone::Abidjan)['shipping_fee'])->toBe(2500);    // 1000 + 1500 + 0

    $freeOnly = payCustomer();
    expect($pricing->quote(payCart($freeOnly, [[$free, 2]]), ShippingZone::Outside)['shipping_fee'])->toBe(0);

    Banniere::instance()->update(['appliquer_frais_livraison_defaut' => false]);
    $off = payCustomer();
    expect((new CheckoutPricing(app(\App\Services\Payment\CinetPayClient::class)))->quote(payCart($off, [[$default, 1]]), ShippingZone::Abidjan)['shipping_fee'])->toBe(0);
});

it('ACCEPT_PAY=false : commande payable à la livraison, sans appel à CinetPay, frais inclus', function () {
    payCustomer(['role' => UserRole::Admin]);
    $user = payCustomer();
    payCart($user, [[payProduct(), 2]]);

    $order = placeOnlineOrder($this, $user, ['payment_plan' => 'on_delivery', 'shipping_zone' => 'outside']);

    expect($order->payment_plan)->toBe(PaymentPlan::OnDelivery)
        ->and((float) $order->total)->toBe(22000.0)
        ->and((float) $order->shipping_fee)->toBe(2000.0)
        ->and((float) $order->amount_due_online)->toBe(0.0)
        ->and($order->payment_status)->toBe(PaymentStatus::Unpaid);
    expect($this->cp->inits)->toBe(0);
    Notification::assertSentTo(User::admins()->get(), NewOrderNotification::class);
});

it('ACCEPT_PAY=true : le paiement à la livraison est refusé, aucune commande créée', function () {
    config(['payment.accept_pay' => true]);
    $user = payCustomer();
    payCart($user, [[payProduct(), 1]]);

    $this->actingAs($user)->post(route('checkout.store'), checkoutForm(['payment_plan' => 'on_delivery']))
        ->assertSessionHas('error');

    expect(Order::count())->toBe(0);
});

it('ACCEPT_PAY=true sans identifiants CinetPay : commande impossible, message clair', function () {
    config(['payment.accept_pay' => true, 'payment.cinetpay.api_key' => null]);
    $user = payCustomer();
    payCart($user, [[payProduct(), 1]]);

    $this->actingAs($user)->post(route('checkout.store'), checkoutForm())
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'indisponible'));
    expect(Order::count())->toBe(0);
});

/* ------------------------------------------------------------------ */
/* Paiement complet                                                    */
/* ------------------------------------------------------------------ */

it('paiement en ligne : redirection CinetPay, puis crédit uniquement après vérification API', function () {
    payCustomer(['role' => UserRole::Admin]);
    $user = payCustomer();
    $product = payProduct();
    payCart($user, [[$product, 1]]);

    $response = $this->actingAs($user)->post(route('checkout.store'), checkoutForm());
    $response->assertRedirect('https://checkout.cinetpay.test/pay/1');

    $order   = Order::firstOrFail();
    $payment = $order->payments()->firstOrFail();

    expect((float) $order->amount_due_online)->toBe(11000.0)
        ->and($order->payment_status)->toBe(PaymentStatus::Pending)
        ->and($payment->status)->toBe(PaymentAttemptStatus::Pending)
        ->and($payment->amount)->toBe(11000)
        ->and($payment->notify_token_hash)->toBe(hash('sha256', 'ntok-' . $payment->reference))
        ->and($product->fresh()->stock)->toBe(9);

    // Montant envoyé = montant calculé par le serveur, URL de retour < 120 caractères
    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v1/payment')
        && $r['amount'] === 11000 && $r['currency'] === 'XOF' && strlen($r['notify_url']) <= 120
        && $r['client_phone_number'] === '+2250707070707');

    // Les admins ne sont pas prévenus d'une commande pas encore payée
    Notification::assertNotSentTo(User::admins()->get(), NewOrderNotification::class);

    // Notification avec un mauvais jeton : rejetée, rien n'est crédité
    $this->cp->status = 'SUCCESS';
    notify($this, $payment, 'faux-jeton')->assertStatus(401);
    expect($order->fresh()->payment_status)->toBe(PaymentStatus::Pending);

    // Bonne notification : statut redemandé à l'API → crédité
    notify($this, $payment)->assertOk();
    $order->refresh();
    expect($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and((float) $order->amount_paid)->toBe(11000.0)
        ->and($order->payment_reference)->toBe($payment->reference)
        ->and($payment->fresh()->status)->toBe(PaymentAttemptStatus::Success);
    Notification::assertSentTo($user, PaymentReceivedNotification::class);

    // Notification rejouée : aucun double crédit
    notify($this, $payment)->assertOk();
    notify($this, $payment)->assertOk();
    expect((float) $order->fresh()->amount_paid)->toBe(11000.0);

    // Retour navigateur
    $this->get(route('payments.return', $payment->reference))
        ->assertRedirect(route('customer.orders.show', $order->order_number))
        ->assertSessionHas('success');

    // Impossible de payer une seconde fois
    $this->post(route('customer.orders.pay', $order->order_number))
        ->assertSessionHas('error', 'Cette commande est déjà payée.');
    expect($this->cp->inits)->toBe(1)->and(Payment::count())->toBe(1);
});

it('un paiement en attente n\'est jamais doublé : le client retrouve le même lien', function () {
    $user = payCustomer();
    payCart($user, [[payProduct(), 1]]);
    $order = placeOnlineOrder($this, $user);

    $this->cp->status = 'PENDING';
    $this->post(route('customer.orders.pay', $order->order_number))->assertRedirect('https://checkout.cinetpay.test/pay/1');
    $this->post(route('customer.orders.pay', $order->order_number))->assertRedirect('https://checkout.cinetpay.test/pay/1');

    expect($this->cp->inits)->toBe(1)->and(Payment::count())->toBe(1);
});

it('échec : rien n\'est crédité et le client peut relancer avec une nouvelle transaction', function () {
    $user = payCustomer();
    payCart($user, [[payProduct(), 1]]);
    $order = placeOnlineOrder($this, $user);
    $first = $order->payments()->firstOrFail();

    $this->cp->status = 'FAILED';
    $this->get(route('payments.return', $first->reference))->assertSessionHas('error');

    expect($first->fresh()->status)->toBe(PaymentAttemptStatus::Failed)
        ->and($order->fresh()->payment_status)->toBe(PaymentStatus::Failed)
        ->and((float) $order->fresh()->amount_paid)->toBe(0.0);

    $this->get(route('customer.orders.show', $order->order_number))
        ->assertOk()->assertSee('Relancer le paiement');

    $this->post(route('customer.orders.pay', $order->order_number))->assertRedirect('https://checkout.cinetpay.test/pay/2');
    $second = $order->payments()->where('id', '!=', $first->id)->firstOrFail();
    expect($second->status)->toBe(PaymentAttemptStatus::Pending)->and($second->reference)->not->toBe($first->reference)->and(Payment::count())->toBe(2);

    $this->cp->status = 'SUCCESS';
    notify($this, $second)->assertOk();
    expect($order->fresh()->payment_status)->toBe(PaymentStatus::Paid);
});

it('CinetPay ne répond pas au lancement : la tentative reste ouverte, puis est close si inconnue de CinetPay', function () {
    $user = payCustomer();
    payCart($user, [[payProduct(), 1]]);

    $this->cp->initFails = 'timeout';
    $order = placeOnlineOrder($this, $user);
    $payment = $order->payments()->firstOrFail();
    expect($payment->status)->toBe(PaymentAttemptStatus::Initiated);

    // Relance immédiate : vérification → inconnue mais trop récente → on ne crée rien
    $this->cp->initFails = null;
    $this->cp->status = 'NOT_FOUND';
    $this->post(route('customer.orders.pay', $order->order_number))->assertSessionHas('error');
    expect(Payment::count())->toBe(1);

    // 3 minutes plus tard : toujours inconnue → close, nouvelle transaction
    $this->travel(3)->minutes();
    $this->post(route('customer.orders.pay', $order->order_number))->assertRedirect('https://checkout.cinetpay.test/pay/2');
    expect($payment->fresh()->status)->toBe(PaymentAttemptStatus::Failed)->and(Payment::count())->toBe(2);
});

it('CinetPay refuse la demande : tentative échouée, commande conservée, relance possible', function () {
    $user = payCustomer();
    payCart($user, [[payProduct(), 1]]);

    $this->cp->initFails = 'refused';
    $order = placeOnlineOrder($this, $user);
    expect($order->payments()->first()->status)->toBe(PaymentAttemptStatus::Failed)
        ->and($order->canBePaidOnline())->toBeTrue();
});

/* ------------------------------------------------------------------ */
/* Acompte                                                             */
/* ------------------------------------------------------------------ */

it('paiement en deux fois : acompte en ligne, reste encaissé à la livraison', function () {
    $admin = payCustomer(['role' => UserRole::Admin]);
    $user  = payCustomer();
    payCart($user, [[payProduct(['price' => 20000, 'allow_partial_payment' => true, 'partial_payment_percent' => 25]), 1]]);

    $order = placeOnlineOrder($this, $user, ['payment_plan' => 'deposit']);
    expect((float) $order->total)->toBe(21000.0)
        ->and((float) $order->amount_due_online)->toBe(6000.0)          // 25 % de 20 000 + 1 000
        ->and($order->items->first()->deposit_percent)->toBe(25);

    // Pas de confirmation possible avant l'acompte
    $this->actingAs($admin)->patch(route('admin.orders.update', $order), ['action' => 'confirm'])->assertSessionHas('error');
    expect($order->fresh()->status)->toBe(OrderStatus::Pending);

    $this->cp->status = 'SUCCESS';
    notify($this, $order->payments()->first())->assertOk();
    $order->refresh();
    expect($order->payment_status)->toBe(PaymentStatus::PartiallyPaid)
        ->and((float) $order->amount_paid)->toBe(6000.0)
        ->and($order->amount_due_on_delivery)->toBe(15000.0)
        ->and($order->canBePaidOnline())->toBeFalse();
    Notification::assertSentTo($admin, NewOrderNotification::class);

    foreach (['confirm', 'process', 'ship', 'deliver'] as $action) {
        $this->actingAs($admin)->patch(route('admin.orders.update', $order), ['action' => $action])->assertSessionHas('success');
    }
    $order->refresh();
    expect($order->payment_status)->toBe(PaymentStatus::Paid)->and((float) $order->amount_paid)->toBe(21000.0);
});

it('un produit sans paiement en deux fois ne propose pas d\'acompte', function () {
    $user = payCustomer();
    payCart($user, [[payProduct(), 1]]);

    $this->actingAs($user)->post(route('checkout.store'), checkoutForm(['payment_plan' => 'deposit']))
        ->assertSessionHas('error');
    expect(Order::count())->toBe(0);
});

/* ------------------------------------------------------------------ */
/* Anomalies et filet de sécurité                                      */
/* ------------------------------------------------------------------ */

it('un second paiement réussi sur la même commande n\'est pas crédité et alerte les admins', function () {
    $admin = payCustomer(['role' => UserRole::Admin]);
    $user  = payCustomer();
    payCart($user, [[payProduct(), 1]]);
    $order = placeOnlineOrder($this, $user);
    $first = $order->payments()->firstOrFail();

    // Cas extrême : une 2e transaction existe déjà (créée hors parcours normal)
    $first->update(['status' => PaymentAttemptStatus::Failed]);
    $second = $order->payments()->create([
        'reference' => Payment::newReference(), 'purpose' => 'full', 'amount' => 11000,
        'status' => 'pending', 'notify_token_hash' => hash('sha256', 'tok2'), 'payment_url' => 'https://x',
    ]);

    $this->cp->status = 'SUCCESS';
    notify($this, $second, 'tok2')->assertOk();
    $this->actingAs($admin)->post(route('admin.orders.payments.sync', $order))->assertSessionHas('success');

    $order->refresh();
    expect((float) $order->amount_paid)->toBe(11000.0)
        ->and($first->fresh()->is_duplicate)->toBeTrue()
        ->and($first->fresh()->needs_review)->toBeTrue();
    Notification::assertSentTo($admin, PaymentReviewNeededNotification::class);

    $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('à rembourser');
});

it('montant payé différent : non crédité, à vérifier', function () {
    $user = payCustomer();
    payCart($user, [[payProduct(), 1]]);
    $order = placeOnlineOrder($this, $user);

    $this->cp->status = 'SUCCESS';
    $this->cp->amount = 100;
    notify($this, $order->payments()->first())->assertOk();

    expect((float) $order->fresh()->amount_paid)->toBe(0.0)
        ->and($order->payments()->first()->needs_review)->toBeTrue()
        ->and($order->fresh()->canBePaidOnline())->toBeTrue();
});

it('tâche planifiée : crédite un paiement dont la notification s\'est perdue', function () {
    $user = payCustomer();
    payCart($user, [[payProduct(), 1]]);
    $order = placeOnlineOrder($this, $user);

    $this->travel(5)->minutes();
    $this->cp->status = 'SUCCESS';
    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($order->fresh()->payment_status)->toBe(PaymentStatus::Paid);
});

it('tâche planifiée : annule une commande impayée expirée et remet le stock, jamais avec un paiement ouvert', function () {
    $user = payCustomer();
    $product = payProduct(['stock' => 5]);
    payCart($user, [[$product, 2]]);
    $order = placeOnlineOrder($this, $user);
    expect($product->fresh()->stock)->toBe(3);

    // Délai dépassé mais paiement encore en attente chez CinetPay → on n'annule pas
    $this->travel(25)->hours();
    $this->cp->status = 'PENDING';
    $this->artisan('payments:reconcile')->assertSuccessful();
    expect($order->fresh()->status)->toBe(OrderStatus::Pending);

    // CinetPay déclare la transaction expirée → annulation + remise en stock
    $this->travel(5)->minutes();
    $this->cp->status = 'EXPIRED';
    $this->artisan('payments:reconcile')->assertSuccessful();

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Cancelled)
        ->and($product->fresh()->stock)->toBe(5)
        ->and($order->canBePaidOnline())->toBeFalse();
    $this->actingAs($user)->post(route('customer.orders.pay', $order->order_number))->assertSessionHas('error');
});

it('la page commande et la page checkout s\'affichent', function () {
    $user = payCustomer();
    payCart($user, [[payProduct(['allow_partial_payment' => true, 'partial_payment_percent' => 50]), 1]]);

    $this->actingAs($user)->get(route('checkout.index'))
        ->assertOk()->assertSee('Zone de livraison')->assertSee('Payer en deux fois');

    $order = placeOnlineOrder($this, $user);
    $this->get(route('customer.orders.show', $order->order_number))
        ->assertOk()->assertSee('Reprendre le paiement');
});

it('admin : enregistre l\'acompte et les frais d\'un produit, et les frais d\'expédition de la bannière', function () {
    $admin   = payCustomer(['role' => UserRole::Admin]);
    $product = payProduct();

    $this->actingAs($admin)->get(route('admin.products.edit', $product))->assertOk()->assertSee('Paiement &amp; livraison', false);

    $this->put(route('admin.products.update', $product), [
        'type' => 'simple', 'name' => $product->name, 'price' => 10000, 'stock' => 10,
        'allow_partial_payment' => '1', 'partial_payment_percent' => 40,
        'shipping_mode' => 'custom', 'shipping_fee_abidjan' => 500, 'shipping_fee_outside_abidjan' => 2500,
    ])->assertSessionHasNoErrors();

    $product->refresh();
    expect($product->depositPercent())->toBe(40)
        ->and($product->shipping_fee_outside_abidjan)->toBe(2500);

    $this->put(route('admin.products.update', $product), [
        'type' => 'simple', 'name' => $product->name, 'price' => 10000, 'stock' => 10,
        'allow_partial_payment' => '0', 'partial_payment_percent' => 40, 'shipping_mode' => 'free',
    ])->assertSessionHasNoErrors();
    $product->refresh();
    expect($product->depositPercent())->toBeNull()->and($product->shipping_fee_abidjan)->toBeNull();

    $this->put(route('admin.products.update', $product), [
        'type' => 'simple', 'name' => $product->name, 'price' => 10000, 'stock' => 10,
        'allow_partial_payment' => '1', 'partial_payment_percent' => 120, 'shipping_mode' => 'custom',
    ])->assertSessionHasErrors(['partial_payment_percent', 'shipping_fee_abidjan', 'shipping_fee_outside_abidjan']);

    $this->get(route('admin.banniere.edit'))->assertOk()->assertSee("Expédition hors d'Abidjan", false);
});

it('identifiants CinetPay refusés : aucune transaction envoyée, tentative échouée, relance possible', function () {
    $user = payCustomer();
    payCart($user, [[payProduct(), 1]]);

    $this->cp->initFails = 'auth';
    $order = placeOnlineOrder($this, $user);

    expect($order->payments()->first()->status)->toBe(PaymentAttemptStatus::Failed)
        ->and($order->canBePaidOnline())->toBeTrue()
        ->and((float) $order->amount_paid)->toBe(0.0);
});
