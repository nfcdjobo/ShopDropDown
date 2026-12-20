<?php

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->admin = User::query()->forceCreate([
        'first_name' => 'Admin', 'last_name' => 'Texte', 'phone' => '0101010102',
        'email' => 'admin-rich@example.com', 'password' => 'secret-123',
        'role' => UserRole::Admin, 'is_active' => true,
    ]);
});

it('garde la mise en forme et retire tout ce qui est dangereux', function () {
    $dirty = '<h2 onclick="x()">Points forts</h2><p><strong>Daim</strong> <em>doux</em><script>alert(1)</script></p>'
        . '<ul><li>Semelle</li></ul><p><a href="javascript:alert(1)">piège</a> <a href="https://adidas.com">site</a></p>'
        . '<img src=x onerror=alert(1)><iframe src="https://evil.test"></iframe><p style="color:red">rouge</p>';

    $clean = RichText::clean($dirty);

    expect($clean)->toContain('<h2>Points forts</h2>')
        ->toContain('<strong>Daim</strong>')
        ->toContain('<ul><li>Semelle</li></ul>')
        ->toContain('href="https://adidas.com"')
        ->toContain('rel="noopener noreferrer nofollow"')
        ->not->toContain('script')->not->toContain('onclick')->not->toContain('onerror')
        ->not->toContain('javascript:')->not->toContain('<img')->not->toContain('iframe')->not->toContain('style=');
});

it('enregistre la description riche nettoyée et la met en forme sur la boutique', function () {
    $product = Product::query()->forceCreate([
        'name' => 'Campus', 'type' => 'simple', 'price' => 15000, 'stock' => 3, 'track_stock' => true, 'is_active' => true,
    ]);

    $this->actingAs($this->admin)->put(route('admin.products.update', $product), [
        'name' => 'Campus', 'type' => 'simple', 'price' => 15000, 'stock' => 3, 'track_stock' => 1, 'is_active' => 1,
        'description' => '<h3>Confort</h3><p>Très <b>léger</b><script>bad()</script></p><ol><li>Un</li><li>Deux</li></ol>',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($product->fresh()->description)->toBe('<h3>Confort</h3><p>Très <b>léger</b></p><ol><li>Un</li><li>Deux</li></ol>');

    $this->get(route('products.show', $product->slug))->assertOk()
        ->assertSee('<h3>Confort</h3>', false)
        ->assertSee('<ol><li>Un</li><li>Deux</li></ol>', false)
        ->assertDontSee('bad()', false);
});

it('ne garde pas un éditeur vide et affiche les anciennes descriptions en paragraphes', function () {
    expect(RichText::clean('<p><br></p>'))->toBeNull()
        ->and(RichText::clean('   '))->toBeNull();

    $product = Product::query()->forceCreate([
        'name' => 'Ancien', 'type' => 'simple', 'price' => 1000, 'stock' => 3, 'track_stock' => true, 'is_active' => true,
        'description' => "Première ligne\nsuite : 2 < 3 & co\n\nDeuxième paragraphe",
    ]);

    // Texte brut : échappé, retours à la ligne conservés
    expect((string) $product->description_html)
        ->toBe('<p>Première ligne<br>' . "\n" . 'suite : 2 &lt; 3 &amp; co</p><p>Deuxième paragraphe</p>');
});

it('affiche l\'éditeur sur les formulaires produit', function () {
    $this->actingAs($this->admin)->get(route('admin.products.create'))->assertOk()->assertSee('data-rich-text', false);
});
