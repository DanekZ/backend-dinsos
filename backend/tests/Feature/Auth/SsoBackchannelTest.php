<?php

use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.endpoints.jwks', 'https://api-sso.timeh.my.id/.well-known/jwks.json');
    Cache::flush();

    $res = openssl_pkey_new([
        'private_key_type' => OPENSSL_KEYTYPE_EC,
        'curve_name' => 'prime256v1',
    ]);
    openssl_pkey_export($res, $privatePem);
    $details = openssl_pkey_get_details($res);

    $this->privatePem = $privatePem;

    // Left-pad x/y to 32 bytes: openssl may return fewer bytes when the
    // leading byte is 0x00, producing an invalid short JWK coordinate.
    $b64u  = fn (string $bin): string => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    $pad32 = fn (string $bin): string => str_pad($bin, 32, "\x0", STR_PAD_LEFT);

    $this->jwks = [
        'keys' => [[
            'kty' => 'EC',
            'crv' => 'P-256',
            'use' => 'sig',
            'alg' => 'ES256',
            'kid' => 'sso-main-key',
            'x'   => $b64u($pad32($details['ec']['x'])),
            'y'   => $b64u($pad32($details['ec']['y'])),
        ]],
    ];

    Http::fake([
        'https://api-sso.timeh.my.id/.well-known/jwks.json' => Http::response($this->jwks, 200),
    ]);

    $this->logoutToken = function (array $overrides = []) {
        $claims = array_merge([
            'iss'    => 'https://api-sso.timeh.my.id',
            'aud'    => 'dinsos-client',
            'iat'    => time(),
            'jti'    => 'jti-' . bin2hex(random_bytes(4)),
            'sub'    => 'sso-sub-abc',
            'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
        ], $overrides);

        return JWT::encode($claims, $this->privatePem, 'ES256', 'sso-main-key');
    };
});

it('revokes all DinSos tokens for the subject on a valid logout_token', function () {
    $user = User::factory()->create(['sso_sub' => 'sso-sub-abc', 'role' => 'penerima', 'aktif' => true]);
    $user->createToken('web', ['penerima']);
    $user->createToken('mobile', ['penerima']);
    expect($user->tokens()->count())->toBe(2);

    // An unrelated user must be untouched.
    $other = User::factory()->create(['sso_sub' => 'someone-else', 'role' => 'penerima', 'aktif' => true]);
    $other->createToken('web', ['penerima']);

    $resp = $this->postJson('/api/auth/sso/backchannel', [
        'logout_token' => ($this->logoutToken)(),
    ], ['Content-Type' => 'application/json']);

    $resp->assertOk();
    expect($user->fresh()->tokens()->count())->toBe(0);
    expect($other->fresh()->tokens()->count())->toBe(1);
});

it('is a no-op (still 200) when the subject is unknown', function () {
    $resp = $this->postJson('/api/auth/sso/backchannel', [
        'logout_token' => ($this->logoutToken)(['sub' => 'no-such-sub']),
    ]);

    $resp->assertOk();
});

it('rejects a missing logout_token with 400', function () {
    $this->postJson('/api/auth/sso/backchannel', [])
        ->assertStatus(400);
});

it('rejects an invalid logout_token (bad issuer) with 400', function () {
    $this->postJson('/api/auth/sso/backchannel', [
        'logout_token' => ($this->logoutToken)(['iss' => 'https://evil.example.com']),
    ])->assertStatus(400);
});

it('rejects a logout_token signed by an unknown key with 400', function () {
    $other = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    openssl_pkey_export($other, $otherPem);
    $token = JWT::encode([
        'iss'    => 'https://api-sso.timeh.my.id',
        'aud'    => 'dinsos-client',
        'iat'    => time(),
        'jti'    => 'x',
        'sub'    => 'sso-sub-abc',
        'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
    ], $otherPem, 'ES256', 'sso-main-key');

    $this->postJson('/api/auth/sso/backchannel', ['logout_token' => $token])
        ->assertStatus(400);
});

it('does not require authentication (public endpoint)', function () {
    // No Authorization header; a valid token is accepted.
    $this->postJson('/api/auth/sso/backchannel', [
        'logout_token' => ($this->logoutToken)(['sub' => 'no-such-sub']),
    ])->assertOk();
});

it('rejects a logout_token with a stale iat (replay-guard) with 400', function () {
    $staleToken = ($this->logoutToken)(['iat' => time() - 301]);

    $this->postJson('/api/auth/sso/backchannel', ['logout_token' => $staleToken])
        ->assertStatus(400);
});

it('rejects a logout_token with an expired exp claim with 400', function () {
    $expiredToken = ($this->logoutToken)(['exp' => time() - 1]);

    $this->postJson('/api/auth/sso/backchannel', ['logout_token' => $expiredToken])
        ->assertStatus(400);
});
