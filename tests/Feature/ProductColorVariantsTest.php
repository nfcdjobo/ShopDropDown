<?php

use App\Enums\UserRole;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();
    config(['payment.accept_pay' => false]);

    $this->admin = User::query()->forceCreate([
        'first_name' => 'Admin', 'last_name' => 'Test', 'phone' => '0101010101',
        'email' => 'admin-colors@example.com', 'password' => 'secret-123',
        'role' => UserRole::Admin, 'is_active' => true,
    ]);
});

function colorProduct(array $attrs = []): Product
{
    return Product::query()->forceCreate(array_merge([
        'name' => 'Baskets ' . uniqid(), 'type' => 'simple', 'price' => 15000,
        'stock' => 0, 'track_stock' => true, 'is_active' => true,
        'variant_type' => 'pointure', 'has_colors' => true,
    ], $attrs));
}

it('crée toutes les combinaisons pointure × couleur en un envoi, sans doublon', function () {
    $product = colorProduct();

    $this->actingAs($this->admin)
        ->postJson(route('admin.products.variants.store', $product), [
            'values' => '40, 41', 'colors' => 'noir, Bleu marine', 'stock' => 3,
        ])
        ->assertOk()
        ->assertJson(['ok' => true, 'stock' => 12, 'count' => 4])
        ->assertJsonPath('message', '4 variantes ajoutées.');

    $variants = $product->variants()->get();
    expect($variants->map->shortLabel()->all())->toBe(['40 · Noir', '40 · Bleu marine', '41 · Noir', '41 · Bleu marine'])
        ->and($variants->firstWhere('color', 'Noir')->color_hex)->toBe('#111827')       // pastille déduite du nom
        ->and($variants->firstWhere('color', 'Bleu marine')->color_hex)->toBe('#1E3A8A')
        ->and($product->fresh()->stock)->toBe(12);

    // Même saisie (casse différente) : rien n'est recréé
    $this->postJson(route('admin.products.variants.store', $product), ['values' => '40', 'colors' => 'NOIR'])
        ->assertOk()->assertJson(['ok' => false, 'count' => 4]);
});

it('exige une couleur quand le produit en demande une', function () {
    $product = colorProduct();

    $this->actingAs($this->admin)
        ->postJson(route('admin.products.variants.store', $product), ['values' => '40'])
        ->assertStatus(422)->assertJsonValidationErrors('colors');
});

it('refuse de renommer une ligne en une combinaison qui existe déjà', function () {
    $product = colorProduct();
    $a = $product->variants()->create(['value' => '40', 'color' => 'Noir', 'stock' => 1]);
    $b = $product->variants()->create(['value' => '40', 'color' => 'Blanc', 'stock' => 1]);

    $this->actingAs($this->admin)
        ->putJson(route('admin.products.variants.update', [$product, $b]), ['value' => '40', 'color' => 'noir', 'stock' => 1])
        ->assertStatus(422)->assertJsonValidationErrors('value');

    // Renommer la couleur recalcule la pastille si l'admin ne l'a pas changée
    $this->putJson(route('admin.products.variants.update', [$product, $b]), [
        'value' => '40', 'color' => 'Rouge', 'color_hex' => $b->color_hex, 'stock' => 1, 'is_active' => 1,
    ])->assertOk();
    expect($b->fresh()->color_hex)->toBe('#DC2626');
});

it('gère un produit à couleur seule (sans taille)', function () {
    $product = colorProduct(['variant_type' => null, 'name' => 'Sac']);

    $this->actingAs($this->admin)
        ->postJson(route('admin.products.variants.store', $product), ['colors' => 'Rouge; Beige', 'stock' => 2])
        ->assertOk()->assertJson(['count' => 2, 'stock' => 4]);

    $rouge = $product->variants()->where('color', 'Rouge')->firstOrFail();
    expect($rouge->value)->toBeNull()
        ->and($rouge->label($product))->toBe('couleur Rouge')
        ->and($product->fresh()->choiceLabel())->toBe('une couleur');
});

it('ajoute au panier la combinaison choisie et la décompte du stock à la commande', function () {
    $product = colorProduct();
    $noir  = $product->variants()->create(['value' => '42', 'color' => 'Noir', 'stock' => 5]);
    $blanc = $product->variants()->create(['value' => '42', 'color' => 'Blanc', 'stock' => 5]);

    // Sans choix : refus avec le bon message
    $this->postJson(route('cart.store'), ['product_id' => $product->id, 'quantity' => 1])
        ->assertStatus(422)->assertJsonPath('message', "Choisissez une pointure et une couleur pour « {$product->name} ».");

    $this->postJson(route('cart.store'), ['product_id' => $product->id, 'quantity' => 2, 'variants' => [$product->id => $blanc->id]])
        ->assertOk();

    $item = Cart::firstOrFail()->items()->firstOrFail();
    expect($item->variant_labels)->toBe(["{$product->name} : pointure 42, couleur Blanc"]);

    $user = User::query()->forceCreate([
        'first_name' => 'Awa', 'last_name' => 'Koné', 'phone' => '0707070707',
        'email' => 'awa-colors@example.com', 'password' => 'secret-123',
        'role' => UserRole::Customer, 'is_active' => true,
    ]);
    $cart = Cart::firstOrCreate(['user_id' => $user->id], ['expires_at' => now()->addDays(30)]);
    $cart->addProduct($product, 2, [$product->id => $blanc->id]);

    // Page panier : le choix est lisible (et plus l'identifiant brut de la variante)
    $this->actingAs($user)->get(route('cart.index'))->assertOk()
        ->assertSee('Pointure 42, couleur Blanc')->assertDontSee($blanc->id);

    $this->actingAs($user)->post(route('checkout.store'), [
        'full_name' => 'Awa Koné', 'phone' => '0707070707', 'email' => $user->email, 'city' => 'Abidjan',
        'address' => 'Cocody', 'shipping_zone' => 'abidjan', 'payment_plan' => 'on_delivery', 'operator' => 'WAVE_CI',
    ])->assertRedirect();

    $order = Order::latest()->firstOrFail();
    expect($order->items->first()->option_labels)->toBe(["{$product->name} : pointure 42, couleur Blanc"])
        ->and($blanc->fresh()->stock)->toBe(3)
        ->and($noir->fresh()->stock)->toBe(5)
        ->and($product->fresh()->stock)->toBe(8);
});

it('masque aux clients les lignes sans couleur après activation de la couleur', function () {
    $product = colorProduct(['has_colors' => false]);
    $old = $product->variants()->create(['value' => '40', 'stock' => 4]);
    expect($product->fresh()->stock)->toBe(4);

    $product->update(['has_colors' => true]);
    $product->refresh()->load('variants');

    expect($product->stock)->toBe(0)                              // ligne incomplète : hors stock vendable
        ->and($product->selectableVariants())->toHaveCount(0)
        ->and(fn () => $product->resolveSelection([$product->id => $old->id]))->toThrow(\Illuminate\Validation\ValidationException::class);

    $old->update(['color' => 'Noir']);
    expect($product->fresh()->stock)->toBe(4);
});

it('affiche le choix des couleurs sur la fiche produit et dans la saisie de commande admin', function () {
    $product = colorProduct();
    $product->variants()->create(['value' => '42', 'color' => 'Noir', 'stock' => 5]);

    $this->get(route('products.show', $product->slug))
        ->assertOk()
        ->assertSee('variantChooser', false)
        ->assertSee('Choisissez votre couleur')
        ->assertSee('une pointure et une couleur');

    $this->actingAs($this->admin)->get(route('admin.orders.create'))->assertOk()->assertSee('42 · Noir');
});

it('saisit une commande admin avec la combinaison choisie', function () {
    $product = colorProduct();
    $rouge = $product->variants()->create(['value' => '41', 'color' => 'Rouge', 'stock' => 2]);

    $this->actingAs($this->admin)->post(route('admin.orders.store'), [
        'idempotency_key' => (string) Str::uuid(), 'source' => 'whatsapp',
        'full_name' => 'Moussa Traoré', 'phone' => '05 55 55 55 55', 'city' => 'Abidjan', 'shipping_zone' => 'abidjan',
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'variants' => [$product->id => $rouge->id]]],
        'shipping_fee_mode' => 'auto',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(Order::firstOrFail()->items->first()->option_labels)->toBe(["{$product->name} : pointure 41, couleur Rouge"])
        ->and($rouge->fresh()->stock)->toBe(1);
});

it('active la couleur depuis la fiche produit et la verrouille tant que des couleurs existent', function () {
    $product = colorProduct(['has_colors' => false]);

    $this->actingAs($this->admin)->get(route('admin.products.edit', $product))
        ->assertOk()->assertSee('Le client choisit aussi une couleur');

    // Avec des lignes en couleur : la gestion s'affiche, la case est verrouillée, une ligne sans couleur est signalée
    $product->update(['has_colors' => true]);
    $product->variants()->create(['value' => '43', 'color' => 'Vert kaki', 'stock' => 1]);
    $product->variants()->create(['value' => '44', 'stock' => 1]);
    $this->get(route('admin.products.edit', $product))->assertOk()
        ->assertSee('Vert kaki')->assertSee('Verrouillé tant que des variantes ont une couleur')
        ->assertSee('1 ligne à compléter');

    $this->put(route('admin.products.update', $product), [])->assertSessionHasErrors();

    expect(ProductVariant::guessHex('Gris foncé'))->toBe('#4B5563')
        ->and(ProductVariant::guessHex('Fuchsia néon'))->toBeNull();
});

it('complète les anciennes pointures sans couleur au lieu de les doubler', function () {
    $product = colorProduct(['has_colors' => false]);
    $old38 = $product->variants()->create(['value' => '38', 'stock' => 5]);
    $product->variants()->create(['value' => '39', 'stock' => 2]);
    $product->update(['has_colors' => true]);

    $this->actingAs($this->admin)
        ->postJson(route('admin.products.variants.store', $product), ['values' => '38, 39', 'colors' => 'Rose, Blanc', 'stock' => 1])
        ->assertOk()
        ->assertJsonPath('message', '2 variantes ajoutées, 2 lignes complétées (stock conservé).')
        ->assertJson(['count' => 4, 'stock' => 9]);   // 5 + 2 conservés, + 1 + 1 créés

    expect($old38->fresh()->color)->toBe('Rose')->and($old38->fresh()->stock)->toBe(5)
        ->and($product->variants()->get()->map->shortLabel()->sort()->values()->all())
        ->toBe(['38 · Blanc', '38 · Rose', '39 · Blanc', '39 · Rose']);
});

it('donne plusieurs couleurs à une pointure depuis sa ligne', function () {
    $product = colorProduct();
    $row = $product->variants()->create(['value' => '42', 'stock' => 4, 'sort_order' => 3]);
    $product->variants()->create(['value' => '42', 'color' => 'Noir', 'stock' => 1]);

    $this->actingAs($this->admin)
        ->putJson(route('admin.products.variants.update', [$product, $row]), [
            'value' => '42', 'color' => 'rose, Blanc, noir', 'stock' => 4, 'is_active' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('message', '« 42 · Rose » mise à jour. 1 couleur ajoutée en 42 : Blanc (stock à 0, à compléter).')
        ->assertJson(['count' => 3, 'stock' => 5]);

    expect($row->fresh()->color)->toBe('Rose')->and($row->fresh()->stock)->toBe(4)
        ->and($product->variants()->where('color', 'Blanc')->first()->sort_order)->toBe(3);
});
