<?php

namespace App\Identity;

use App\Enums\SSOProtocol;
use App\Models\IdentityClient;
use App\Models\User;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

final class OidcFlow
{
    private const string PENDING = 'identity.pending';

    private const array REQUIRED_ENDPOINTS = ['issuer', 'authorization_endpoint', 'token_endpoint', 'jwks_uri', 'userinfo_endpoint'];

    public function launch(Request $request, IdentityClient $client): FlowLog
    {
        $log = FlowLog::start($client, 'Launched from Identity');
        $iss = $request->query('iss');
        $loginHint = $request->query('login_hint');
        $checks = [
            $this->check('iss is identity', is_string($iss) && $iss === $client->issuer, 'Expected '.$client->issuer.', got '.$this->describe($iss)),
        ];

        if (! $checks[0]['passed']) {
            $log->failed('identity asked the demo app to start sign-in', 'The launch did not come from the issuer this client trusts, so the demo app stopped.', $request->query(), $checks);

            return $log;
        }

        $log->passed('identity asked the demo app to start sign-in', 'identity sent the person to the launch address. The demo app now starts a normal sign-in with identity.', $request->query(), $checks);

        $this->begin($client, $log, is_string($loginHint) ? $loginHint : null);

        return $log;
    }

    public function start(IdentityClient $client): FlowLog
    {
        $log = FlowLog::start($client, 'Started from the Demo App');

        $this->begin($client, $log, null);

        return $log;
    }

    private function begin(IdentityClient $client, FlowLog $log, ?string $loginHint): void
    {
        $title = "Read identity's discovery document";
        [$response, $exchange] = RecordedHttp::send(Http::acceptJson(), 'GET', rtrim($client->issuer, '/').'/.well-known/openid-configuration');
        $config = $response?->successful() ? $response->json() : null;

        if (! is_array($config)) {
            $log->failed($title, 'identity did not return a discovery document.', exchanges: [$exchange]);

            return;
        }

        $missing = array_values(array_filter(self::REQUIRED_ENDPOINTS, fn (string $key): bool => ! is_string($config[$key] ?? null) || $config[$key] === ''));
        $insecure = array_values(array_filter(self::REQUIRED_ENDPOINTS, fn (string $key): bool => is_string($config[$key] ?? null) && ! str_starts_with($config[$key], 'https://')));
        $checks = [
            $this->check('Has every endpoint the flow needs', $missing === [], $missing === [] ? 'All present' : 'Missing '.implode(', ', $missing)),
            $this->check('Every endpoint uses HTTPS', $insecure === [], $insecure === [] ? 'All HTTPS' : 'Not HTTPS: '.implode(', ', $insecure)),
            $this->check('issuer matches this client', ($config['issuer'] ?? null) === $client->issuer, 'Expected '.$client->issuer.', got '.$this->describe($config['issuer'] ?? null)),
            $this->check('Supports PKCE with S256', in_array('S256', (array) ($config['code_challenge_methods_supported'] ?? []), true), 'code_challenge_methods_supported: '.implode(', ', (array) ($config['code_challenge_methods_supported'] ?? []))),
        ];

        if (in_array(false, array_column($checks, 'passed'), true)) {
            $log->failed($title, 'The discovery document is not one this flow can use.', checks: $checks, exchanges: [$exchange]);

            return;
        }

        $authMethods = (array) ($config['token_endpoint_auth_methods_supported'] ?? ['client_secret_basic']);
        $authMethod = in_array('client_secret_basic', $authMethods, true) || ! in_array('client_secret_post', $authMethods, true) ? 'client_secret_basic' : 'client_secret_post';

        $log->passed($title, 'Found the addresses for each step, so nothing below is hard-coded.', [
            'Authorize endpoint'                    => $config['authorization_endpoint'],
            'Token endpoint'                        => $config['token_endpoint'],
            'JWKS'                                  => $config['jwks_uri'],
            'Userinfo endpoint'                     => $config['userinfo_endpoint'],
            'How the demo app will send its secret' => $authMethod,
        ], $checks, [$exchange]);

        $state = Str::random(40);
        $nonce = Str::random(40);
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $params = array_filter([
            'response_type'         => 'code',
            'client_id'             => $client->client_id,
            'redirect_uri'          => $client->redirectUri(),
            'scope'                 => $client->scopes,
            'state'                 => $state,
            'nonce'                 => $nonce,
            'code_challenge'        => $challenge,
            'code_challenge_method' => 'S256',
            'login_hint'            => $loginHint,
        ], fn (?string $value): bool => $value !== null);
        $separator = str_contains($config['authorization_endpoint'], '?') ? '&' : '?';
        $url = $config['authorization_endpoint'].$separator.http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        session()->put(self::PENDING, [
            'flow'        => $log->flow->id,
            'client'      => $client->id,
            'state'       => $state,
            'nonce'       => $nonce,
            'verifier'    => $verifier,
            'issuer'      => $config['issuer'],
            'token'       => $config['token_endpoint'],
            'jwks'        => $config['jwks_uri'],
            'userinfo'    => $config['userinfo_endpoint'],
            'auth_method' => $authMethod,
        ]);

        $log->passed('Build the sign-in request', 'The demo app keeps state, nonce and the code verifier in this browser session. Only the code challenge goes to identity.', [
            'state'          => $state,
            'nonce'          => $nonce,
            'code_verifier'  => $verifier,
            'code_challenge' => $challenge.' (base64url of the SHA-256 of the verifier)',
        ], blocks: ['Request parameters' => $params, 'Authorize URL' => $url]);

        $log->waitFor($url);
    }

    public function finish(Request $request, IdentityClient $client): FlowLog
    {
        $pending = session()->get(self::PENDING);
        $query = $request->query();
        $state = $request->query('state');
        $title = 'identity sent the person back';
        $inProgress = is_array($pending) && ($pending['client'] ?? null) === $client->id;
        $correlation = [
            $this->check('This browser has a sign-in in progress with this client', $inProgress, $inProgress ? 'Yes' : 'No'),
            $this->check('state matches the one this browser sent', $inProgress && is_string($state) && hash_equals($pending['state'], $state), 'Sent '.($inProgress ? $pending['state'] : 'nothing').', got '.$this->describe($state)),
        ];

        if (in_array(false, array_column($correlation, 'passed'), true)) {
            $log = FlowLog::start($client, 'Unexpected Callback');
            $log->failed($title, 'This response does not match a sign-in this browser has in progress, so the demo app ignored it. A sign-in in progress can still finish.', $query, $correlation);

            return $log;
        }

        session()->forget(self::PENDING);
        $log = new FlowLog($client->flows()->findOrFail($pending['flow']));
        session()->put('identity.flow', $log->flow->id);
        $log->resume();

        if (array_key_exists('error', $query)) {
            $log->failed($title, 'identity returned an error instead of a code.', $query, $correlation);

            return $log;
        }

        $code = $request->query('code');
        $iss = $request->query('iss');
        $checks = [
            ...$correlation,
            $this->check('A code came back', is_string($code) && $code !== '', is_string($code) ? Str::length($code).' characters' : 'No code'),
            $this->check('iss is identity (RFC 9207)', $iss === null || $iss === $pending['issuer'], $iss === null ? 'Not sent' : 'Got '.$this->describe($iss)),
        ];

        if (in_array(false, array_column($checks, 'passed'), true)) {
            $log->failed($title, 'The response failed a check, so the demo app did not use the code.', $query, $checks);

            return $log;
        }

        $log->passed($title, 'identity sent back a one-time code. It expires 60 seconds after it was issued.', $query, $checks);

        $tokens = $this->exchangeCode($client, $log, $pending, $code);

        if ($tokens === null) {
            return $log;
        }

        $claims = $this->verifyIdToken($client, $log, $pending, $tokens);

        if ($claims === null) {
            return $log;
        }

        $userinfo = $this->fetchUserinfo($log, $pending, $tokens['access_token'], $claims['sub']);

        if ($userinfo === null) {
            return $log;
        }

        $this->signIn($client, $log, $claims, $userinfo);

        return $log;
    }

    /**
     * @param  array<string, mixed>  $pending
     * @return array{access_token: string, id_token: string}|null
     */
    private function exchangeCode(IdentityClient $client, FlowLog $log, array $pending, string $code): ?array
    {
        $form = [
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'redirect_uri'  => $client->redirectUri(),
            'code_verifier' => $pending['verifier'],
        ];
        $request = Http::acceptJson();
        $shownHeaders = [];
        $shownForm = $form;

        if ($pending['auth_method'] === 'client_secret_basic') {
            $request = $request->withBasicAuth($client->client_id, $client->client_secret);
            $shownHeaders['Authorization'] = 'Basic base64(client_id:client_secret) - hidden';
        } else {
            $form += ['client_id' => $client->client_id, 'client_secret' => $client->client_secret];
            $shownForm += ['client_id' => $client->client_id, 'client_secret' => 'hidden'];
        }

        [$response, $exchange] = RecordedHttp::send($request, 'POST', $pending['token'], $form, $shownHeaders, $shownForm);
        $body = $response?->json();
        $checks = [
            $this->check('identity accepted the code', $response?->successful() === true, $response === null ? 'No response' : 'HTTP '.$response->status()),
            $this->check('Got an access token', is_string($body['access_token'] ?? null), is_string($body['access_token'] ?? null) ? 'Yes' : 'No'),
            $this->check('Got an ID token', is_string($body['id_token'] ?? null), is_string($body['id_token'] ?? null) ? 'Yes' : 'No'),
        ];
        $title = 'Swap the code for tokens';

        if (in_array(false, array_column($checks, 'passed'), true)) {
            $log->failed($title, 'The token endpoint did not return the tokens.', checks: $checks, exchanges: [$exchange]);

            return null;
        }

        $log->passed($title, 'The demo app sent the code, its secret and the code verifier from its server, not the browser. identity checked the verifier against the challenge it was sent earlier.', [
            'Scopes granted' => $body['scope'] ?? 'not stated',
            'Expires in'     => ($body['expires_in'] ?? '?').' seconds',
        ], $checks, [$exchange]);

        return ['access_token' => $body['access_token'], 'id_token' => $body['id_token']];
    }

    /**
     * @param  array<string, mixed>  $pending
     * @param  array{access_token: string, id_token: string}  $tokens
     * @return array<string, mixed>|null
     */
    private function verifyIdToken(IdentityClient $client, FlowLog $log, array $pending, array $tokens): ?array
    {
        [$response, $exchange] = RecordedHttp::send(Http::acceptJson(), 'GET', $pending['jwks']);
        $jwks = $response?->successful() ? $response->json() : null;
        $title = 'Check the ID token';

        if (! is_array($jwks) || ! is_array($jwks['keys'] ?? null) || $jwks['keys'] === []) {
            $log->failed($title, 'identity did not publish any signing keys.', exchanges: [$exchange]);

            return null;
        }

        $parts = explode('.', $tokens['id_token']);
        $header = json_decode(JWT::urlsafeB64Decode($parts[0] ?? ''), true);
        $claims = json_decode(JWT::urlsafeB64Decode($parts[1] ?? ''), true);

        try {
            JWT::decode($tokens['id_token'], JWK::parseKeySet($jwks, 'RS256'));
            $signature = $this->check('Signed by a key in identity\'s JWKS', true, 'kid '.($header['kid'] ?? '?'));
        } catch (Throwable $exception) {
            $signature = $this->check('Signed by a key in identity\'s JWKS', false, $exception->getMessage());
        }

        $claims = is_array($claims) ? $claims : [];
        $aud = (array) ($claims['aud'] ?? []);
        $atHash = rtrim(strtr(base64_encode(substr(hash('sha256', $tokens['access_token'], true), 0, 16)), '+/', '-_'), '=');
        $checks = [
            $signature,
            $this->check('alg is RS256', ($header['alg'] ?? null) === 'RS256', 'Got '.$this->describe($header['alg'] ?? null)),
            $this->check('iss is identity', ($claims['iss'] ?? null) === $pending['issuer'], 'Got '.$this->describe($claims['iss'] ?? null)),
            $this->check('aud includes this client', in_array($client->client_id, $aud, true), 'Got '.implode(', ', $aud)),
            $this->check('azp is this client, if sent', ! isset($claims['azp']) || $claims['azp'] === $client->client_id, isset($claims['azp']) ? 'Got '.$this->describe($claims['azp']) : 'Not sent'),
            $this->check('Not expired', is_int($claims['exp'] ?? null) && $claims['exp'] > now()->getTimestamp(), is_int($claims['exp'] ?? null) ? 'Expires '.date('H:i:s', $claims['exp']) : 'No exp'),
            $this->check('nonce matches the one this browser sent', is_string($claims['nonce'] ?? null) && hash_equals($pending['nonce'], $claims['nonce']), 'Sent '.$pending['nonce'].', got '.$this->describe($claims['nonce'] ?? null)),
            $this->check('at_hash matches the access token, if sent', ! array_key_exists('at_hash', $claims) || (is_string($claims['at_hash']) && hash_equals($atHash, $claims['at_hash'])), array_key_exists('at_hash', $claims) ? 'Worked out '.$atHash.', got '.$this->describe($claims['at_hash']) : 'Not sent'),
            $this->check('Has a subject', is_string($claims['sub'] ?? null) && $claims['sub'] !== '', 'sub '.$this->describe($claims['sub'] ?? null)),
        ];
        $blocks = ['Header' => $header, 'Claims' => $this->withDates($claims), 'Raw ID token' => $tokens['id_token']];

        if (in_array(false, array_column($checks, 'passed'), true)) {
            $log->failed($title, 'The ID token failed a check, so the demo app will not trust it.', checks: $checks, exchanges: [$exchange], blocks: $blocks);

            return null;
        }

        $log->passed($title, 'The ID token is genuine, meant for this app, and answers this sign-in.', checks: $checks, exchanges: [$exchange], blocks: $blocks);

        return $claims;
    }

    /**
     * @param  array<string, mixed>  $pending
     * @return array<string, mixed>|null
     */
    private function fetchUserinfo(FlowLog $log, array $pending, string $accessToken, string $sub): ?array
    {
        [$response, $exchange] = RecordedHttp::send(Http::acceptJson()->withToken($accessToken), 'GET', $pending['userinfo'], shownHeaders: ['Authorization' => 'Bearer (the access token)']);
        $body = $response?->successful() ? $response->json() : null;
        $checks = [
            $this->check('identity answered', is_array($body), $response === null ? 'No response' : 'HTTP '.$response->status()),
            $this->check('sub matches the ID token', is_array($body) && ($body['sub'] ?? null) === $sub, 'Got '.$this->describe(is_array($body) ? ($body['sub'] ?? null) : null)),
        ];
        $title = 'Ask identity who signed in (userinfo)';

        if (in_array(false, array_column($checks, 'passed'), true)) {
            $log->failed($title, 'Userinfo did not confirm the person.', checks: $checks, exchanges: [$exchange]);

            return null;
        }

        $log->passed($title, 'The access token works, and identity describes the same person.', checks: $checks, exchanges: [$exchange]);

        return $body;
    }

    /**
     * @param  array<string, mixed>  $claims
     * @param  array<string, mixed>  $userinfo
     */
    private function signIn(IdentityClient $client, FlowLog $log, array $claims, array $userinfo): void
    {
        $details = [...$claims, ...$userinfo];
        $fullName = trim(($details['given_name'] ?? '').' '.($details['family_name'] ?? ''));
        $name = is_string($details['name'] ?? null) && $details['name'] !== '' ? $details['name'] : ($fullName !== '' ? $fullName : 'identity user '.$claims['sub']);

        $user = User::firstOrNew(['identity_client_id' => $client->id, 'identity_sub' => $claims['sub']]);
        $returning = $user->exists;
        $user->fill([
            'name'  => $name,
            'email' => is_string($details['email'] ?? null) ? $details['email'] : null,
        ]);

        if (! $returning) {
            $user->password = Hash::make(Str::random(48));
        }

        $user->save();

        Auth::guard('web')->login($user);
        session()->regenerate();
        session()->put([
            'last_login_protocol' => SSOProtocol::Identity->value,
            'identity.flow'       => $log->flow->id,
        ]);

        $log->passed('Sign the person in to the demo app', 'The demo app trusts identity\'s answer and starts its own session.', [
            'Demo app user' => '#'.$user->id.($returning ? ' (returning)' : ' (new)'),
            'Name'          => $user->name,
            'Email'         => $user->email ?? 'not shared',
            'identity sub'  => $claims['sub'],
        ]);
        $log->signedIn();
    }

    /**
     * @return array{label: string, passed: bool, detail: string}
     */
    private function check(string $label, bool $passed, string $detail): array
    {
        return ['label' => $label, 'passed' => $passed, 'detail' => $detail];
    }

    private function describe(mixed $value): string
    {
        return match (true) {
            $value === null   => 'nothing',
            is_string($value) => $value,
            default           => json_encode($value),
        };
    }

    /**
     * @param  array<string, mixed>  $claims
     * @return array<string, mixed>
     */
    private function withDates(array $claims): array
    {
        foreach (['exp', 'iat', 'auth_time', 'nbf'] as $key) {
            if (is_int($claims[$key] ?? null)) {
                $claims[$key] = $claims[$key].' ('.gmdate('Y-m-d H:i:s', $claims[$key]).' UTC)';
            }
        }

        return $claims;
    }
}
