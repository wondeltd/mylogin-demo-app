<?php

use App\Models\Admin;
use App\Models\IdentityClient;
use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

function adminWithAuthenticator(): array
{
    $secret = app(Google2FA::class)->generateSecretKey();

    return [Admin::factory()->withTwoFactor($secret)->create(['email' => 'ada@example.com']), $secret];
}

function passPassword(): void
{
    test()->post(route('admin.login'), ['email' => 'ada@example.com', 'password' => 'correct horse battery'])
        ->assertRedirect(route('admin.two-factor'));
}

it('sends guests to the admin sign-in page', function () {
    $this->get(route('admin.clients.index'))->assertRedirect(route('admin.login'));
});

it('signs an admin in with their password and a fresh code', function () {
    [$admin, $secret] = adminWithAuthenticator();

    passPassword();
    $this->assertGuest('admin');
    $this->get(route('admin.two-factor'))->assertOk()->assertSee('Enter Your Authenticator Code')->assertDontSee($secret);

    $this->post(route('admin.two-factor'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
        ->assertRedirect(route('admin.clients.index'));

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->get(route('admin.clients.index'))->assertOk();
});

it('does not let an admin who signs in on the site use the demo app as them', function () {
    [, $secret] = adminWithAuthenticator();
    passPassword();
    $this->post(route('admin.two-factor'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)]);

    $this->assertGuest('web');
});

it('refuses a wrong password', function () {
    adminWithAuthenticator();

    $this->post(route('admin.login'), ['email' => 'ada@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');

    $this->get(route('admin.two-factor'))->assertRedirect(route('admin.login'));
});

it('refuses a wrong code', function () {
    adminWithAuthenticator();
    passPassword();

    $this->post(route('admin.two-factor'), ['code' => '000000'])->assertSessionHasErrors('code');

    $this->assertGuest('admin');
});

it('refuses a code that has already been used', function () {
    [$admin, $secret] = adminWithAuthenticator();
    $code = app(Google2FA::class)->getCurrentOtp($secret);
    passPassword();
    $this->post(route('admin.two-factor'), ['code' => $code]);
    $this->post(route('admin.logout'));

    passPassword();
    $this->post(route('admin.two-factor'), ['code' => $code])->assertSessionHasErrors('code');

    $this->assertGuest('admin');
});

it('locks out after five wrong codes', function () {
    $this->freezeTime();
    [, $secret] = adminWithAuthenticator();
    passPassword();

    foreach (range(1, 5) as $attempt) {
        $this->post(route('admin.two-factor'), ['code' => '000000']);
    }

    $this->post(route('admin.two-factor'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
        ->assertSessionHasErrors(['code' => 'Too many attempts. Try again in 60 seconds.']);
    $this->assertGuest('admin');
});

it('locks out after five wrong passwords', function () {
    $this->freezeTime();
    adminWithAuthenticator();

    foreach (range(1, 5) as $attempt) {
        $this->post(route('admin.login'), ['email' => 'ada@example.com', 'password' => 'wrong']);
    }

    $this->post(route('admin.login'), ['email' => 'ada@example.com', 'password' => 'correct horse battery'])
        ->assertSessionHasErrors(['email' => 'Too many attempts. Try again in 60 seconds.']);
});

it('forgets a password check after ten minutes', function () {
    [, $secret] = adminWithAuthenticator();
    passPassword();

    $this->travel(11)->minutes();

    $this->post(route('admin.two-factor'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
        ->assertRedirect(route('admin.login'));
    $this->assertGuest('admin');
});

it('keeps the admin area from signed-in demo app users', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.clients.index'))->assertRedirect(route('admin.login'));
    $this->post(route('admin.clients.store'), [])->assertRedirect(route('admin.login'));
    expect(IdentityClient::count())->toBe(0);
});

it('links back to the MyLogin and identity sign-in pages', function () {
    $this->get(route('admin.login'))
        ->assertOk()
        ->assertSee('href="'.route('login').'"', false)
        ->assertSee('href="'.route('identity.index').'"', false);
});

it('forgets a password check when the admin signs out', function () {
    [, $secret] = adminWithAuthenticator();
    passPassword();

    $this->post(route('admin.logout'));

    $this->post(route('admin.two-factor'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
        ->assertRedirect(route('admin.login'));
    $this->assertGuest('admin');
});

it('does not keep the authenticator code in the session when it is wrong', function () {
    adminWithAuthenticator();
    passPassword();

    $this->post(route('admin.two-factor'), ['code' => '000000']);

    expect(session('_old_input', []))->not->toHaveKey('code');
});
