<?php

use App\Models\IdentityClient;
use App\Models\IdentityFlow;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Http::preventStrayRequests());

it('starts a sign-in when identity launches the app', function () {
    $client = IdentityClient::factory()->create(['issuer' => 'https://identity.test']);
    Http::fake(['https://identity.test/.well-known/openid-configuration' => Http::response([
        'issuer'                           => 'https://identity.test',
        'authorization_endpoint'           => 'https://identity.test/oauth2/authorize',
        'token_endpoint'                   => 'https://identity.test/oauth2/token',
        'jwks_uri'                         => 'https://identity.test/.well-known/jwks.json',
        'userinfo_endpoint'                => 'https://identity.test/oauth2/userinfo',
        'code_challenge_methods_supported' => ['S256'],
    ])]);

    $this->get(route('identity.launch', [$client, 'iss' => 'https://identity.test', 'login_hint' => 'hint-1']))
        ->assertRedirect(route('identity.index'));

    $flow = IdentityFlow::sole();
    parse_str(parse_url($flow->next_url, PHP_URL_QUERY), $query);
    expect($flow->kind)->toBe('Launched from Identity')
        ->and($flow->status)->toBe(IdentityFlow::WAITING)
        ->and($query['login_hint'])->toBe('hint-1')
        ->and($query['client_id'])->toBe($client->client_id);
    $this->get(route('identity.index'))
        ->assertSee('identity asked the demo app to start sign-in')
        ->assertSee('Continue to identity');
});

it('ignores a launch from an issuer the client does not trust', function (array $params) {
    $client = IdentityClient::factory()->create(['issuer' => 'https://identity.test']);
    Http::fake();

    $this->get(route('identity.launch', [$client, ...$params]))->assertRedirect(route('identity.index'));

    expect(IdentityFlow::sole())->status->toBe(IdentityFlow::FAILED)->next_url->toBeNull();
    Http::assertNothingSent();
})->with([
    'another issuer'  => [['iss' => 'https://evil.test']],
    'no issuer'       => [[]],
    'issuer as array' => [['iss' => ['https://identity.test']]],
    'trailing slash'  => [['iss' => 'https://identity.test/']],
]);
