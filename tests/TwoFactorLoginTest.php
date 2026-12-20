<?php

use App\Enums\UserRole;
use App\Models\LoginOtp;
use App\Models\User;
use App\Notifications\LoginOtpNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();
});

function makeUser(UserRole $role, array $attrs = []): User
{
    return User::query()->forceCreate(array_merge([
        'first_name' => 'Awa',
        'last_name'  => 'Koné',
        'email'      => 'awa' . uniqid() . '@example.com',
        'password'   => 'secret-123',
        'role'       => $role,
        'is_active'  => true,
    ], $attrs));
}

function sentCode(User $user): string
{
    $code = null;
    Notification::assertSentTo($user, LoginOtpNotification::class, function ($n) use (&$code) {
        $code = $n->code;
        return true;
    });
    return $code;
}

it('admin : mot de passe correct → pas connecté, code envoyé, puis connexion avec le bon code', function () {
    $admin = makeUser(UserRole::Admin);

    $this->post(route('admin.login.post'), ['email' => $admin->email, 'password' => 'secret-123'])
        ->assertRedirect(route('admin.two-factor.show'));

    $this->assertGuest();
    $code = sentCode($admin);
    expect($code)->toMatch('/^\d{6}$/');
    expect(LoginOtp::query()->first()->code_hash)->not->toBe($code);

    $this->get(route('admin.two-factor.show'))->assertOk()->assertSee('Vérification en deux étapes');

    $this->post(route('admin.two-factor.verify'), ['code' => $code])
        ->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($admin);
    expect(LoginOtp::query()->first()->consumed_at)->not->toBeNull();
});

it('admin : mauvais mot de passe → aucun code envoyé', function () {
    $admin = makeUser(UserRole::Admin);

    $this->post(route('admin.login.post'), ['email' => $admin->email, 'password' => 'faux'])
        ->assertSessionHasErrors('email');

    Notification::assertNothingSent();
    $this->assertGuest();
});

it('admin : un client ne reçoit pas de code sur la connexion back-office', function () {
    $client = makeUser(UserRole::Customer);

    $this->post(route('admin.login.post'), ['email' => $client->email, 'password' => 'secret-123'])
        ->assertSessionHasErrors('email');

    Notification::assertNothingSent();
});

it('code faux : décompte des essais puis blocage au 5e', function () {
    $admin = makeUser(UserRole::Admin);
    $this->post(route('admin.login.post'), ['email' => $admin->email, 'password' => 'secret-123']);
    $code = sentCode($admin);
    $wrong = $code === '000000' ? '111111' : '000000';

    $this->from(route('admin.two-factor.show'))
        ->post(route('admin.two-factor.verify'), ['code' => $wrong])
        ->assertSessionHasErrors(['code' => 'Code incorrect. Il vous reste 4 essais.']);

    foreach (range(1, 3) as $i) {
        $this->from(route('admin.two-factor.show'))->post(route('admin.two-factor.verify'), ['code' => $wrong]);
    }

    $this->post(route('admin.two-factor.verify'), ['code' => $wrong])
        ->assertRedirect(route('admin.login'));

    // Le bon code ne marche plus : il faut se reconnecter
    $this->post(route('admin.two-factor.verify'), ['code' => $code])->assertRedirect(route('admin.login'));
    $this->assertGuest();
});

it('code expiré refusé', function () {
    $admin = makeUser(UserRole::Admin);
    $this->post(route('admin.login.post'), ['email' => $admin->email, 'password' => 'secret-123']);
    $code = sentCode($admin);

    $this->travel(11)->minutes();

    $this->from(route('admin.two-factor.show'))
        ->post(route('admin.two-factor.verify'), ['code' => $code])
        ->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('renvoi : attente de 60 s, puis nouveau code et l\'ancien ne marche plus', function () {
    $admin = makeUser(UserRole::Admin);
    $this->post(route('admin.login.post'), ['email' => $admin->email, 'password' => 'secret-123']);
    $first = sentCode($admin);

    $this->from(route('admin.two-factor.show'))
        ->post(route('admin.two-factor.resend'))
        ->assertSessionHasErrors('code');
    Notification::assertSentToTimes($admin, LoginOtpNotification::class, 1);

    $this->travel(61)->seconds();
    $this->from(route('admin.two-factor.show'))
        ->post(route('admin.two-factor.resend'))
        ->assertSessionHas('status');
    Notification::assertSentToTimes($admin, LoginOtpNotification::class, 2);

    if ($first !== '000000') {
        $this->from(route('admin.two-factor.show'))
            ->post(route('admin.two-factor.verify'), ['code' => $first])
            ->assertSessionHasErrors('code');
    }
    $this->assertGuest();
    expect(LoginOtp::query()->count())->toBe(1);
});

it('checkout : le client est connecté seulement après le code, et revient au checkout', function () {
    $client = makeUser(UserRole::Customer);

    $this->post(route('checkout.login'), ['email' => $client->email, 'password' => 'secret-123'])
        ->assertRedirect(route('checkout.two-factor.show'));
    $this->assertGuest();

    $this->get(route('checkout.two-factor.show'))->assertOk()->assertSee('Vérifiez votre');

    // Une étape checkout ne peut pas servir sur l'écran admin
    $this->get(route('admin.two-factor.show'))->assertRedirect(route('admin.login'));

    $this->post(route('checkout.two-factor.verify'), ['code' => ' ' . sentCode($client) . ' '])
        ->assertRedirect(route('checkout.index'));

    $this->assertAuthenticatedAs($client);
});

it('sans étape en attente, l\'écran du code renvoie à la connexion', function () {
    $this->get(route('admin.two-factor.show'))->assertRedirect(route('admin.login'));
    $this->get(route('checkout.two-factor.show'))->assertRedirect(route('checkout.index'));
});
