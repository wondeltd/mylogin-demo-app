<?php

use App\Models\Admin;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use PragmaRX\Google2FA\Google2FA;

function setupLink(Admin $admin): string
{
    return URL::temporarySignedRoute('admin.setup', now()->addDay(), ['admin' => $admin->id]);
}

function validSetup(array $overrides = []): array
{
    return [
        'email'                 => 'ada@example.com',
        'password'              => 'a long enough password',
        'password_confirmation' => 'a long enough password',
        ...$overrides,
    ];
}

it('prints a signed setup link for a new admin', function () {
    Artisan::call('admin:invite');

    $admin = Admin::sole();
    $link = trim(Artisan::output());
    expect($admin->hasFinishedSetup())->toBeFalse()
        ->and($link)->toStartWith(route('admin.setup', $admin).'?expires=')
        ->and($link)->toContain('&signature=');

    $this->get($link)->assertOk()->assertSee('Set Up Your Admin Account');
});

it('refuses a setup link that is unsigned, tampered with or expired', function (Closure $link) {
    $admin = Admin::factory()->invited()->create();

    $this->get($link($admin))->assertForbidden();
    $this->post($link($admin), validSetup())->assertForbidden();

    expect($admin->refresh()->hasFinishedSetup())->toBeFalse();
})->with([
    'unsigned'    => [fn (Admin $admin) => route('admin.setup', $admin)],
    'other admin' => [fn (Admin $admin) => str_replace('/setup/'.$admin->id, '/setup/'.Admin::factory()->invited()->create()->id, setupLink($admin))],
    'expired'     => [fn (Admin $admin) => URL::temporarySignedRoute('admin.setup', now()->subMinute(), ['admin' => $admin->id])],
]);

it('saves the email and password, then asks for the authenticator', function () {
    $admin = Admin::factory()->invited()->create();

    $this->post(setupLink($admin), validSetup())->assertRedirect(route('admin.two-factor'));

    $admin->refresh();
    expect($admin->email)->toBe('ada@example.com')
        ->and(Hash::check('a long enough password', $admin->password))->toBeTrue();
    $this->get(route('admin.two-factor'))->assertOk()->assertSee('Set Up Your Authenticator App')->assertSee('<svg', false);
    $this->assertGuest('admin');
});

it('signs the admin in once they enter a code from the new authenticator', function () {
    $admin = Admin::factory()->invited()->create();
    $this->post(setupLink($admin), validSetup());
    $this->get(route('admin.two-factor'));
    $secret = $admin->refresh()->two_factor_secret;

    $this->post(route('admin.two-factor'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
        ->assertRedirect(route('admin.clients.index'));

    $this->assertAuthenticatedAs($admin, 'admin');
    expect($admin->refresh()->hasTwoFactor())->toBeTrue();
});

it('stores the authenticator secret encrypted', function () {
    $admin = Admin::factory()->invited()->create();
    $this->post(setupLink($admin), validSetup());
    $this->get(route('admin.two-factor'));

    $stored = DB::table('admins')->where('id', $admin->id)->value('two_factor_secret');

    expect($stored)->not->toBe($admin->refresh()->two_factor_secret)
        ->and(decrypt($stored, false))->toBe($admin->two_factor_secret);
});

it('will not use a setup link twice', function () {
    $admin = Admin::factory()->invited()->create();
    $link = setupLink($admin);
    $this->post($link, validSetup());

    $this->get($link)->assertNotFound();
    $this->post($link, validSetup(['email' => 'mallory@example.com']))->assertNotFound();

    expect($admin->refresh()->email)->toBe('ada@example.com');
});

it('rejects a weak, mismatched or taken setup', function (array $overrides, string $field) {
    Admin::factory()->create(['email' => 'taken@example.com']);
    $admin = Admin::factory()->invited()->create();

    $this->post(setupLink($admin), validSetup($overrides))->assertSessionHasErrors($field);

    expect($admin->refresh()->hasFinishedSetup())->toBeFalse();
})->with([
    'short password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
    'mismatch'       => [['password_confirmation' => 'something else entirely'], 'password'],
    'email taken'    => [['email' => 'taken@example.com'], 'email'],
    'not an email'   => [['email' => 'nope'], 'email'],
]);

it('keeps an authenticator secret another request saved first', function () {
    $admin = Admin::factory()->invited()->create();
    $this->post(setupLink($admin), validSetup());
    Admin::retrieved(function (Admin $retrieved) {
        if ($retrieved->two_factor_secret === null) {
            DB::table('admins')->where('id', $retrieved->id)->update(['two_factor_secret' => Crypt::encryptString('AAAABBBBCCCCDDDD')]);
        }
    });

    $this->get(route('admin.two-factor'))->assertOk()->assertSee('AAAABBBBCCCCDDDD');

    expect($admin->refresh()->two_factor_secret)->toBe('AAAABBBBCCCCDDDD');
});
