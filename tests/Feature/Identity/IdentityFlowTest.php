<?php

use App\Models\IdentityClient;
use App\Models\IdentityFlow;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;

const ISSUER = 'https://identity.test';

function signingKey(): array
{
    static $key;

    if ($key === null) {
        $resource = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($resource, $private);
        $details = openssl_pkey_get_details($resource);
        $key = [
            'private' => $private,
            'jwk'     => [
                'kty' => 'RSA',
                'alg' => 'RS256',
                'use' => 'sig',
                'kid' => 'key-1',
                'n'   => JWT::urlsafeB64Encode($details['rsa']['n']),
                'e'   => JWT::urlsafeB64Encode($details['rsa']['e']),
            ],
        ];
    }

    return $key;
}

function idToken(array $claims, ?string $privateKey = null): string
{
    return JWT::encode($claims, $privateKey ?? signingKey()['private'], 'RS256', 'key-1');
}

function atHash(string $accessToken): string
{
    return JWT::urlsafeB64Encode(substr(hash('sha256', $accessToken, true), 0, 16));
}

function discovery(array $overrides = []): array
{
    return [
        'issuer'                                => ISSUER,
        'authorization_endpoint'                => ISSUER.'/oauth2/authorize',
        'token_endpoint'                        => ISSUER.'/oauth2/token',
        'jwks_uri'                              => ISSUER.'/.well-known/jwks.json',
        'userinfo_endpoint'                     => ISSUER.'/oauth2/userinfo',
        'code_challenge_methods_supported'      => ['S256'],
        'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post'],
        ...$overrides,
    ];
}

function startSignIn(IdentityClient $client): array
{
    test()->post(route('identity.start', $client))->assertRedirect(route('identity.index'));
    $flow = IdentityFlow::findOrFail(session('identity.flow'));
    parse_str(parse_url($flow->next_url, PHP_URL_QUERY), $query);

    return $query;
}

function fakeIdentity(Closure $claims, array $token = [], array $userinfo = [], array $discovery = []): void
{
    Http::fake(function ($request) use ($claims, $token, $userinfo, $discovery) {
        return match ($request->url()) {
            ISSUER.'/.well-known/openid-configuration' => Http::response(discovery($discovery)),
            ISSUER.'/oauth2/token'                     => Http::response([
                'token_type'   => 'Bearer',
                'expires_in'   => 3600,
                'scope'        => 'openid',
                'access_token' => 'access-123',
                'id_token'     => idToken($claims()),
                ...$token,
            ]),
            ISSUER.'/.well-known/jwks.json' => Http::response(['keys' => [signingKey()['jwk']]]),
            ISSUER.'/oauth2/userinfo'       => Http::response(['sub' => 'A451830908', ...$userinfo]),
        };
    });
}

function goodClaims(IdentityClient $client, string $nonce, array $overrides = []): array
{
    return [
        'iss'     => ISSUER,
        'sub'     => 'A451830908',
        'aud'     => $client->client_id,
        'iat'     => now()->getTimestamp(),
        'exp'     => now()->addMinutes(5)->getTimestamp(),
        'nonce'   => $nonce,
        'at_hash' => atHash('access-123'),
        'name'    => 'Ada Lovelace',
        ...$overrides,
    ];
}

beforeEach(fn () => Http::preventStrayRequests());

it('builds a PKCE sign-in request from the discovery document and waits on the page', function () {
    $client = IdentityClient::factory()->create(['slug' => 'uk', 'scopes' => 'openid profile']);
    fakeIdentity(fn () => []);

    $query = startSignIn($client);

    $flow = IdentityFlow::sole();
    expect($flow->status)->toBe(IdentityFlow::WAITING)
        ->and($flow->next_url)->toStartWith(ISSUER.'/oauth2/authorize?')
        ->and($query)->toMatchArray([
            'response_type'         => 'code',
            'client_id'             => $client->client_id,
            'redirect_uri'          => 'https://mylogin-demo-app.test/identity/uk/callback',
            'scope'                 => 'openid profile',
            'code_challenge_method' => 'S256',
        ])
        ->and($query['code_challenge'])->toBe(JWT::urlsafeB64Encode(hash('sha256', session('identity.pending.verifier'), true)))
        ->and($query)->not->toHaveKey('code_verifier');

    $this->get(route('identity.index'))
        ->assertOk()
        ->assertSee('Read identity&#039;s discovery document', false)
        ->assertSee('Build the sign-in request')
        ->assertSee('Continue to identity');
});

it('signs the person in after checking every step, and shows the whole flow', function () {
    $client = IdentityClient::factory()->create(['client_secret' => 'the-secret']);
    $nonce = null;
    fakeIdentity(function () use (&$nonce, $client) {
        return goodClaims($client, $nonce);
    });
    $query = startSignIn($client);
    $nonce = $query['nonce'];

    $this->get(route('identity.callback', [$client, 'code' => 'the-code', 'state' => $query['state']]))
        ->assertRedirect(route('dashboard'));

    $user = User::where('identity_sub', 'A451830908')->sole();
    $this->assertAuthenticatedAs($user);
    expect($user->identity_client_id)->toBe($client->id)
        ->and($user->name)->toBe('Ada Lovelace')
        ->and(IdentityFlow::sole()->status)->toBe(IdentityFlow::SIGNED_IN);
    Http::assertSent(fn ($request) => $request->url() === ISSUER.'/oauth2/token'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode($client->client_id.':the-secret'))
        && $request['code'] === 'the-code'
        && $request['code_verifier'] !== $query['code_challenge']
        && hash_equals($query['code_challenge'], JWT::urlsafeB64Encode(hash('sha256', $request['code_verifier'], true))));
    Http::assertSent(fn ($request) => $request->url() === ISSUER.'/oauth2/userinfo' && $request->hasHeader('Authorization', 'Bearer access-123'));

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Ada Lovelace')
        ->assertSee('Check the ID token')
        ->assertSee('Sign the person in to the demo app')
        ->assertDontSee('the-secret');
});

it('sends the secret in the form when identity only accepts that', function () {
    $client = IdentityClient::factory()->create(['client_secret' => 'the-secret']);
    $nonce = null;
    fakeIdentity(function () use (&$nonce, $client) {
        return goodClaims($client, $nonce);
    }, discovery: ['token_endpoint_auth_methods_supported' => ['client_secret_post']]);
    $query = startSignIn($client);
    $nonce = $query['nonce'];

    $this->get(route('identity.callback', [$client, 'code' => 'the-code', 'state' => $query['state']]))->assertRedirect(route('dashboard'));

    Http::assertSent(fn ($request) => $request->url() === ISSUER.'/oauth2/token'
        && ! $request->hasHeader('Authorization')
        && $request['client_id'] === $client->client_id
        && $request['client_secret'] === 'the-secret');
    $this->get(route('identity.index'))->assertDontSee('the-secret');
});

it('refuses an ID token that fails a check', function (Closure $tamper, string $failure) {
    $client = IdentityClient::factory()->create();
    $nonce = null;
    $token = [];
    fakeIdentity(function () use (&$nonce, $client, $tamper) {
        return $tamper(goodClaims($client, $nonce));
    });
    $query = startSignIn($client);
    $nonce = $query['nonce'];

    $this->get(route('identity.callback', [$client, 'code' => 'the-code', 'state' => $query['state']]))
        ->assertRedirect(route('identity.index'));

    $this->assertGuest();
    expect(User::count())->toBe(0)->and(IdentityFlow::sole()->status)->toBe(IdentityFlow::FAILED);
    Http::assertNotSent(fn ($request) => $request->url() === ISSUER.'/oauth2/userinfo');
    $this->get(route('identity.index'))->assertSee($failure);
})->with([
    'wrong issuer'   => [fn (array $claims) => [...$claims, 'iss' => 'https://evil.test'], 'Fail'],
    'wrong audience' => [fn (array $claims) => [...$claims, 'aud' => 'someone-else'], 'Fail'],
    'wrong nonce'    => [fn (array $claims) => [...$claims, 'nonce' => 'replayed'], 'Fail'],
    'no nonce'       => [fn (array $claims) => array_diff_key($claims, ['nonce' => true]), 'Fail'],
    'wrong at_hash'  => [fn (array $claims) => [...$claims, 'at_hash' => atHash('another-token')], 'Fail'],
    'wrong azp'      => [fn (array $claims) => [...$claims, 'azp' => 'someone-else'], 'Fail'],
    'expired'        => [fn (array $claims) => [...$claims, 'exp' => now()->subMinute()->getTimestamp()], 'Fail'],
]);

it('refuses an ID token signed by a key identity does not publish', function () {
    $client = IdentityClient::factory()->create();
    $nonce = null;
    $otherKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($otherKey, $otherPrivate);
    Http::fake([
        ISSUER.'/.well-known/openid-configuration' => Http::response(discovery()),
        ISSUER.'/oauth2/token'                     => function () use (&$nonce, $client, $otherPrivate) {
            return Http::response(['access_token' => 'access-123', 'id_token' => idToken(goodClaims($client, $nonce), $otherPrivate)]);
        },
        ISSUER.'/.well-known/jwks.json' => Http::response(['keys' => [signingKey()['jwk']]]),
    ]);
    $query = startSignIn($client);
    $nonce = $query['nonce'];

    $this->get(route('identity.callback', [$client, 'code' => 'the-code', 'state' => $query['state']]))
        ->assertRedirect(route('identity.index'));

    $this->assertGuest();
    expect(IdentityFlow::sole()->status)->toBe(IdentityFlow::FAILED);
});

it('refuses a callback whose state does not match', function (array $params) {
    $client = IdentityClient::factory()->create();
    fakeIdentity(fn () => []);
    startSignIn($client);

    $this->get(route('identity.callback', [$client, ...$params]))->assertRedirect(route('identity.index'));

    $this->assertGuest();
    expect(IdentityFlow::where('kind', 'Unexpected Callback')->sole()->status)->toBe(IdentityFlow::FAILED)
        ->and(IdentityFlow::where('kind', '!=', 'Unexpected Callback')->sole()->status)->toBe(IdentityFlow::WAITING);
    Http::assertNotSent(fn ($request) => $request->url() === ISSUER.'/oauth2/token');
})->with([
    'forged state' => [['code' => 'the-code', 'state' => 'forged']],
    'no state'     => [['code' => 'the-code']],
    'array state'  => [['code' => 'the-code', 'state' => ['x']]],
]);

it('refuses a callback this browser did not start', function () {
    $client = IdentityClient::factory()->create();
    Http::fake();

    $this->get(route('identity.callback', [$client, 'code' => 'the-code', 'state' => 'anything']))->assertRedirect(route('identity.index'));

    $this->assertGuest();
    Http::assertNothingSent();
    $this->get(route('identity.index'))->assertSee('does not match a sign-in this browser has in progress');
});

it('uses each sign-in request only once', function () {
    $client = IdentityClient::factory()->create();
    $nonce = null;
    fakeIdentity(function () use (&$nonce, $client) {
        return goodClaims($client, $nonce);
    });
    $query = startSignIn($client);
    $nonce = $query['nonce'];
    $callback = route('identity.callback', [$client, 'code' => 'the-code', 'state' => $query['state']]);
    $this->get($callback)->assertRedirect(route('dashboard'));

    $this->get($callback)->assertRedirect(route('identity.index'));

    Http::assertSentCount(4);
    $this->get(route('identity.index'))->assertSee('does not match a sign-in this browser has in progress');
});

it('refuses a callback to another client', function () {
    $client = IdentityClient::factory()->create();
    $other = IdentityClient::factory()->create();
    fakeIdentity(fn () => []);
    $query = startSignIn($client);

    $this->get(route('identity.callback', [$other, 'code' => 'the-code', 'state' => $query['state']]))
        ->assertRedirect(route('identity.index'));

    $this->assertGuest();
    Http::assertNotSent(fn ($request) => $request->url() === ISSUER.'/oauth2/token');
});

it('shows the error identity sent back instead of a code', function () {
    $client = IdentityClient::factory()->create();
    fakeIdentity(fn () => []);
    $query = startSignIn($client);

    $this->get(route('identity.callback', [$client, 'error' => 'access_denied', 'error_description' => 'No school lets this app sign you in.', 'state' => $query['state']]))
        ->assertRedirect(route('identity.index'));

    $this->get(route('identity.index'))->assertSee('access_denied')->assertSee('No school lets this app sign you in.');
    Http::assertNotSent(fn ($request) => $request->url() === ISSUER.'/oauth2/token');
});

it('stops when the discovery document names another issuer', function () {
    $client = IdentityClient::factory()->create();
    fakeIdentity(fn () => [], discovery: ['issuer' => 'https://evil.test']);

    $this->post(route('identity.start', $client));

    expect(IdentityFlow::sole())->status->toBe(IdentityFlow::FAILED)->next_url->toBeNull();
    $this->get(route('identity.index'))->assertDontSee('Continue to identity');
});

it('keeps tokens encrypted at rest', function () {
    $client = IdentityClient::factory()->create();
    $nonce = null;
    fakeIdentity(function () use (&$nonce, $client) {
        return goodClaims($client, $nonce);
    });
    $query = startSignIn($client);
    $nonce = $query['nonce'];
    $this->get(route('identity.callback', [$client, 'code' => 'the-code', 'state' => $query['state']]));

    expect(DB::table('identity_flows')->value('steps'))->not->toContain('access-123')->not->toContain($query['state']);
});

it('only shows a flow to the browser that ran it', function () {
    $client = IdentityClient::factory()->create();
    fakeIdentity(fn () => []);
    startSignIn($client);
    $state = session('identity.pending.state');

    $this->flushSession();

    $this->get(route('identity.index'))->assertOk()->assertDontSee($state)->assertDontSee('Continue to identity');
});

it('still finishes a sign-in after an unrelated callback', function (Closure $stray) {
    $client = IdentityClient::factory()->create();
    $nonce = null;
    fakeIdentity(function () use (&$nonce, $client) {
        return goodClaims($client, $nonce);
    });
    $query = startSignIn($client);
    $nonce = $query['nonce'];

    $this->get($stray($client, $query))->assertRedirect(route('identity.index'));

    $this->get(route('identity.callback', [$client, 'code' => 'the-code', 'state' => $query['state']]))
        ->assertRedirect(route('dashboard'));
    $this->assertAuthenticated();
})->with([
    'another client'  => [fn ($client, $query) => route('identity.callback', [IdentityClient::factory()->create(), 'code' => 'x', 'state' => $query['state']])],
    'forged state'    => [fn ($client, $query) => route('identity.callback', [$client, 'code' => 'x', 'state' => 'forged'])],
    'error, no state' => [fn ($client, $query) => route('identity.callback', [$client, 'error' => 'access_denied'])],
]);

it('accepts an ID token without at_hash', function () {
    $client = IdentityClient::factory()->create();
    $nonce = null;
    fakeIdentity(function () use (&$nonce, $client) {
        return array_diff_key(goodClaims($client, $nonce), ['at_hash' => true]);
    });
    $query = startSignIn($client);
    $nonce = $query['nonce'];

    $this->get(route('identity.callback', [$client, 'code' => 'the-code', 'state' => $query['state']]))
        ->assertRedirect(route('dashboard'));
});

it('stops when identity names an endpoint that is not HTTPS', function (string $endpoint) {
    $client = IdentityClient::factory()->create();
    fakeIdentity(fn () => [], discovery: [$endpoint => 'http://identity.test/plain']);

    $this->post(route('identity.start', $client));

    expect(IdentityFlow::sole())->status->toBe(IdentityFlow::FAILED)->next_url->toBeNull();
})->with(['authorization_endpoint', 'token_endpoint', 'jwks_uri', 'userinfo_endpoint']);

it('reads discovery from an issuer that ends with a slash, and keeps the issuer exact', function () {
    $client = IdentityClient::factory()->create(['issuer' => ISSUER.'/']);
    fakeIdentity(fn () => [], discovery: ['issuer' => ISSUER.'/']);

    $this->post(route('identity.start', $client));

    expect(IdentityFlow::sole()->status)->toBe(IdentityFlow::WAITING);
    Http::assertSent(fn ($request) => $request->url() === ISSUER.'/.well-known/openid-configuration');
});

it('does not follow a redirect from any of identity\'s endpoints', function (string $endpoint) {
    $client = IdentityClient::factory()->create(['client_secret' => 'the-secret']);
    $nonce = null;
    Http::fake(function ($request) use (&$nonce, $client, $endpoint) {
        if ($request->url() === $endpoint) {
            return Http::response('', 307, ['Location' => 'http://plain.test/elsewhere']);
        }

        return match ($request->url()) {
            'http://plain.test/elsewhere'              => Http::response(['access_token' => 'leaked']),
            ISSUER.'/.well-known/openid-configuration' => Http::response(discovery()),
            ISSUER.'/oauth2/token'                     => Http::response(['access_token' => 'access-123', 'id_token' => idToken(goodClaims($client, $nonce))]),
            ISSUER.'/.well-known/jwks.json'            => Http::response(['keys' => [signingKey()['jwk']]]),
            ISSUER.'/oauth2/userinfo'                  => Http::response(['sub' => 'A451830908']),
        };
    });
    $this->post(route('identity.start', $client));
    $pending = session('identity.pending');
    $nonce = $pending['nonce'] ?? null;

    if ($pending !== null) {
        $this->get(route('identity.callback', [$client, 'code' => 'the-code', 'state' => $pending['state']]));
    }

    $this->assertGuest();
    expect(IdentityFlow::sole()->status)->toBe(IdentityFlow::FAILED);
    Http::assertNotSent(fn ($request) => str_starts_with($request->url(), 'http://plain.test'));
})->with([
    'discovery' => ISSUER.'/.well-known/openid-configuration',
    'token'     => ISSUER.'/oauth2/token',
    'jwks'      => ISSUER.'/.well-known/jwks.json',
    'userinfo'  => ISSUER.'/oauth2/userinfo',
]);
