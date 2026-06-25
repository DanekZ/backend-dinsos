<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\SsoTestKeys;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.client_secret', 'super-secret');
    config()->set('sso.redirect_uri', 'https://dinsos.test/api/auth/sso/callback');
    config()->set('sso.endpoints.token', 'https://api-sso.timeh.my.id/token');
    config()->set('sso.endpoints.jwks', 'https://api-sso.timeh.my.id/.well-known/jwks.json');
    config()->set('sso.endpoints.authorize', 'https://api-sso.timeh.my.id/authorize');
    config()->set('sso.default_new_user_role', 'penerima');

    // Local EC P-256 keypair + matching JWKS — no real SSO touched.
    $this->keys = new SsoTestKeys();

    Cache::flush();
});

/**
 * Fake the SSO token + JWKS endpoints.
 * $idToken is the signed JWT returned by the token endpoint;
 * JWKS exposes the matching public key.
 */
function fakeSsoEndpoints(string $idToken, SsoTestKeys $keys): void
{
    Http::fake([
        'https://api-sso.timeh.my.id/token' => Http::response([
            'access_token' => 'at-opaque',
            'id_token' => $idToken,
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ], 200),
        'https://api-sso.timeh.my.id/.well-known/jwks.json' => Http::response($keys->jwks(), 200),
    ]);
}

/**
 * Hit the redirect endpoint in json mode, extract the state from authorize_url,
 * and return [state, stored_flow] for use in callback tests.
 */
function startSsoFlow($test): array
{
    $redirect = $test->getJson('/api/auth/sso/redirect?mode=json');
    $redirect->assertOk();

    $authorizeUrl = $redirect->json('authorize_url');
    expect($authorizeUrl)->toBeString()->not->toBeEmpty();

    $query = [];
    parse_str(parse_url($authorizeUrl, PHP_URL_QUERY), $query);
    $state = $query['state'];

    $stored = Cache::get("sso:flow:{$state}");
    expect($stored)->toBeArray()
        ->and($stored)->toHaveKeys(['verifier', 'nonce']);

    return [$state, $stored];
}

it('completes the full SSO login: redirect stores state, callback provisions a penerima and returns a token', function () {
    // 1. Start the flow to obtain a real server-stored state.
    [$state, $stored] = startSsoFlow($this);

    // 2. Sign an id_token that matches iss/aud/nonce/exp.
    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-user-001',
        'email' => 'warga@example.test',
        'name' => 'Budi Warga',
        'nonce' => $stored['nonce'],
        'iat' => time(),
        'exp' => time() + 300,
    ]);

    fakeSsoEndpoints($idToken, $this->keys);

    // 3. Hit the callback with the stored state + an authorization code.
    $response = $this->getJson('/api/auth/sso/callback?state='.$state.'&code=auth-code-xyz');

    $response->assertOk()
        ->assertJsonStructure([
            'token',
            'user' => ['id', 'sso_sub', 'name', 'email', 'role'],
        ])
        ->assertJsonPath('user.sso_sub', 'sso-user-001')
        ->assertJsonPath('user.role', 'penerima')
        ->assertJsonPath('user.email', 'warga@example.test');

    // User persisted with default role.
    $user = User::where('sso_sub', 'sso-user-001')->first();
    expect($user)->not->toBeNull()
        ->and($user->role->value)->toBe('penerima');

    // 4. The minted token authenticates a follow-up /api/auth/me request.
    $token = $response->json('token');
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('user.email', 'warga@example.test');

    // 5. State is single-use: it was consumed by Cache::pull.
    expect(Cache::get("sso:flow:{$state}"))->toBeNull();
});

it('mints a token with the penerima ability for a new SSO user', function () {
    [$state, $stored] = startSsoFlow($this);

    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-user-002',
        'email' => 'ability@example.test',
        'name' => 'Ability Test',
        'nonce' => $stored['nonce'],
        'iat' => time(),
        'exp' => time() + 300,
    ]);
    fakeSsoEndpoints($idToken, $this->keys);

    $this->getJson('/api/auth/sso/callback?state='.$state.'&code=code-2')->assertOk();

    $user = User::where('sso_sub', 'sso-user-002')->first();
    $dbToken = $user->tokens()->latest('id')->first();
    expect($dbToken->abilities)->toContain('penerima')
        ->and($dbToken->abilities)->not->toContain('staff');
});

it('keeps an existing staff role on login and mints a staff-ability token', function () {
    $staff = User::factory()->create([
        'sso_sub' => 'sso-staff-001',
        'email' => 'admin@dinsos.test',
        'nama' => 'Admin Dinsos',
        'role' => \App\Enums\UserRole::admin,
        'aktif' => true,
    ]);

    [$state, $stored] = startSsoFlow($this);

    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-staff-001',
        'email' => 'admin@dinsos.test',
        'name' => 'Admin Dinsos',
        'nonce' => $stored['nonce'],
        'iat' => time(),
        'exp' => time() + 300,
    ]);
    fakeSsoEndpoints($idToken, $this->keys);

    $this->getJson('/api/auth/sso/callback?state='.$state.'&code=code-3')
        ->assertOk()
        ->assertJsonPath('user.role', 'admin');

    $user = $staff->fresh();
    expect($user->role)->toBe(\App\Enums\UserRole::admin); // SSO never downgraded the role.

    $dbToken = $user->tokens()->latest('id')->first();
    expect($dbToken->abilities)->toContain('staff')
        ->and($dbToken->abilities)->not->toContain('penerima');
});

it('rejects a callback with an unknown/missing state (400, Bahasa)', function () {
    Http::fake(); // ensure nothing is sent to SSO.

    $response = $this->getJson('/api/auth/sso/callback?state=does-not-exist&code=whatever');

    $response->assertStatus(400)
        ->assertJsonPath('message', 'Sesi login SSO tidak valid atau telah kedaluwarsa. Silakan ulangi login.');

    Http::assertNothingSent(); // never touched the SSO with a bad state.
});

it('rejects a callback missing the code parameter (400)', function () {
    [$state] = startSsoFlow($this);

    $this->getJson('/api/auth/sso/callback?state='.$state)
        ->assertStatus(400)
        ->assertJsonPath('message', 'Parameter callback SSO tidak lengkap.');
});

it('rejects an id_token with a wrong nonce as unauthorized (401)', function () {
    [$state] = startSsoFlow($this);

    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-user-003',
        'email' => 'badnonce@example.test',
        'name' => 'Bad Nonce',
        'nonce' => 'TOTALLY-WRONG-NONCE',
        'iat' => time(),
        'exp' => time() + 300,
    ]);
    fakeSsoEndpoints($idToken, $this->keys);

    $this->getJson('/api/auth/sso/callback?state='.$state.'&code=code-4')
        ->assertStatus(401)
        ->assertJsonPath('message', 'Validasi identitas SSO gagal.');

    expect(User::where('sso_sub', 'sso-user-003')->exists())->toBeFalse();
});

it('rejects an expired id_token as unauthorized (401)', function () {
    [$state, $stored] = startSsoFlow($this);

    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-user-004',
        'email' => 'expired@example.test',
        'name' => 'Expired',
        'nonce' => $stored['nonce'],
        'iat' => time() - 1000,
        'exp' => time() - 500,
    ]);
    fakeSsoEndpoints($idToken, $this->keys);

    $this->getJson('/api/auth/sso/callback?state='.$state.'&code=code-5')
        ->assertStatus(401)
        ->assertJsonPath('message', 'Validasi identitas SSO gagal.');

    expect(User::where('sso_sub', 'sso-user-004')->exists())->toBeFalse();
});

it('the same state cannot be used twice (replay protection)', function () {
    [$state, $stored] = startSsoFlow($this);

    $idToken = $this->keys->signIdToken([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-user-005',
        'email' => 'replay@example.test',
        'name' => 'Replay Test',
        'nonce' => $stored['nonce'],
        'iat' => time(),
        'exp' => time() + 300,
    ]);
    fakeSsoEndpoints($idToken, $this->keys);

    // First callback: succeeds.
    $this->getJson('/api/auth/sso/callback?state='.$state.'&code=code-6')->assertOk();

    // Second callback with same state: 400 (cache entry was consumed).
    Http::fake(); // don't allow SSO calls for the second attempt.
    $this->getJson('/api/auth/sso/callback?state='.$state.'&code=code-6-replay')
        ->assertStatus(400)
        ->assertJsonPath('message', 'Sesi login SSO tidak valid atau telah kedaluwarsa. Silakan ulangi login.');

    Http::assertNothingSent();
});
