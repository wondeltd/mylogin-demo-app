<?php

use App\Models\Admin;
use App\Models\IdentityClient;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->actingAs(Admin::factory()->create(), 'admin'));

function clientForm(array $overrides = []): array
{
    return [
        'name'          => 'identity UK',
        'slug'          => 'uk',
        'issuer'        => 'https://uk.edu.wonde.com/',
        'client_id'     => 'client-1',
        'client_secret' => 'the-secret',
        'scopes'        => 'openid profile email',
        ...$overrides,
    ];
}

it('adds a client and keeps its secret encrypted', function () {
    $this->post(route('admin.clients.store'), clientForm())->assertRedirect(route('admin.clients.index'));

    $client = IdentityClient::sole();
    expect($client->issuer)->toBe('https://uk.edu.wonde.com/')
        ->and($client->client_secret)->toBe('the-secret')
        ->and(DB::table('identity_clients')->value('client_secret'))->not->toContain('the-secret');
});

it('lists clients with the addresses to register but never the secret', function () {
    $client = IdentityClient::factory()->create(['slug' => 'uk', 'client_secret' => 'never-show-me']);

    $this->get(route('admin.clients.index'))
        ->assertOk()
        ->assertSee('https://mylogin-demo-app.test/identity/uk/callback')
        ->assertSee('https://mylogin-demo-app.test/identity/uk/launch')
        ->assertDontSee('never-show-me');
    $this->get(route('admin.clients.edit', $client))->assertOk()->assertDontSee('never-show-me');
});

it('keeps the secret when the edit leaves it blank', function () {
    $client = IdentityClient::factory()->create(['client_secret' => 'keep-me']);

    $this->put(route('admin.clients.update', $client), clientForm(['client_secret' => '', 'name' => 'Renamed']))
        ->assertRedirect(route('admin.clients.index'));

    expect($client->refresh()->client_secret)->toBe('keep-me')->and($client->name)->toBe('Renamed');
});

it('replaces the secret when the edit gives a new one', function () {
    $client = IdentityClient::factory()->create(['client_secret' => 'old']);

    $this->put(route('admin.clients.update', $client), clientForm(['client_secret' => 'new']));

    expect($client->refresh()->client_secret)->toBe('new');
});

it('deletes a client', function () {
    $client = IdentityClient::factory()->create();

    $this->delete(route('admin.clients.destroy', $client))->assertRedirect(route('admin.clients.index'));

    expect(IdentityClient::count())->toBe(0);
});

it('rejects a client it could not use', function (array $overrides, string $field) {
    IdentityClient::factory()->create(['slug' => 'taken']);

    $this->post(route('admin.clients.store'), clientForm($overrides))->assertSessionHasErrors($field);

    expect(IdentityClient::count())->toBe(1);
})->with([
    'plain http issuer'          => [['issuer' => 'http://uk.edu.wonde.com'], 'issuer'],
    'no openid scope'            => [['scopes' => 'profile email'], 'scopes'],
    'openid inside another word' => [['scopes' => 'notopenid'], 'scopes'],
    'slug taken'                 => [['slug' => 'taken'], 'slug'],
    'slug with a slash'          => [['slug' => 'a/b'], 'slug'],
    'no secret'                  => [['client_secret' => ''], 'client_secret'],
]);

it('does not keep the secret in the session when the form has an error', function (Closure $send) {
    $client = IdentityClient::factory()->create(['slug' => 'taken']);

    $send($this, $client)->assertSessionHasErrors('slug');

    expect(session('_old_input'))->toHaveKey('name')->not->toHaveKey('client_secret');
})->with([
    'adding'  => [fn ($test, $client) => $test->post(route('admin.clients.store'), clientForm(['slug' => 'taken', 'client_secret' => 'leak-me']))],
    'editing' => [fn ($test, $client) => $test->put(route('admin.clients.update', IdentityClient::factory()->create()), clientForm(['slug' => 'taken', 'client_secret' => 'leak-me']))],
]);

it('will not change the issuer once people have signed in through the client', function () {
    $client = IdentityClient::factory()->create(['issuer' => 'https://uk.edu.wonde.com']);
    User::factory()->create(['identity_client_id' => $client->id, 'identity_sub' => 'A1']);

    $this->put(route('admin.clients.update', $client), clientForm(['issuer' => 'https://other.example', 'client_secret' => '']))
        ->assertSessionHasErrors('issuer');

    expect($client->refresh()->issuer)->toBe('https://uk.edu.wonde.com');
});

it('changes the issuer while nobody has signed in through the client', function () {
    $client = IdentityClient::factory()->create(['issuer' => 'https://uk.edu.wonde.com']);

    $this->put(route('admin.clients.update', $client), clientForm(['issuer' => 'https://other.example', 'client_secret' => '']))
        ->assertSessionHasNoErrors();

    expect($client->refresh()->issuer)->toBe('https://other.example');
});
