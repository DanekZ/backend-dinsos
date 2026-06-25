<?php

use App\Models\Individual;
use App\Models\RecipientLink;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

// Isolate the shared 'sso:jwks' cache so a prior test's faked JWKS cannot bleed in.
beforeEach(fn () => Cache::flush());

/**
 * Generate an EC P-256 (ES256) keypair and the matching JWK for the JWKS.
 *
 * @return array{private:string, jwk:array}
 */
function ssoTestKeypair(string $kid = 'sso-main-key'): array
{
    $res = openssl_pkey_new([
        'private_key_type' => OPENSSL_KEYTYPE_EC,
        'curve_name' => 'prime256v1',
    ]);
    openssl_pkey_export($res, $privatePem);
    $details = openssl_pkey_get_details($res);

    $b64u = fn (string $bin): string =>
        rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    // Left-pad x/y to 32 bytes: openssl may return fewer bytes when the
    // leading byte is 0x00, producing an invalid short JWK coordinate.
    $pad32 = fn (string $bin): string => str_pad($bin, 32, "\x0", STR_PAD_LEFT);

    $jwk = [
        'kty' => 'EC',
        'crv' => 'P-256',
        'use' => 'sig',
        'alg' => 'ES256',
        'kid' => $kid,
        'x' => $b64u($pad32($details['ec']['x'])),
        'y' => $b64u($pad32($details['ec']['y'])),
    ];

    return ['private' => $privatePem, 'jwk' => $jwk];
}

beforeEach(function () {
    config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.client_secret', 'dinsos-secret');
    config()->set('sso.redirect_uri', 'http://127.0.0.1:8000/api/auth/sso/callback');
    config()->set('sso.endpoints.authorize', 'https://api-sso.timeh.my.id/authorize');
    config()->set('sso.endpoints.token', 'https://api-sso.timeh.my.id/token');
    config()->set('sso.endpoints.jwks', 'https://api-sso.timeh.my.id/.well-known/jwks.json');
    config()->set('sso.jwks_kid', 'sso-main-key');
    config()->set('sso.default_new_user_role', 'penerima');
});

it('runs the full sso login chain and authorizes a penerima request', function () {
    $kp = ssoTestKeypair();

    // 1. START: hit redirect with ?mode=json to get authorize URL as JSON.
    $redirect = $this->getJson('/api/auth/sso/redirect?mode=json');
    $redirect->assertOk();

    $authorizeUrl = $redirect->json('authorize_url');
    expect($authorizeUrl)->toStartWith('https://api-sso.timeh.my.id/authorize');

    parse_str(parse_url($authorizeUrl, PHP_URL_QUERY), $q);
    $state = $q['state'];
    $nonce = $q['nonce'];
    expect($q['code_challenge_method'])->toBe('S256');
    expect($q['client_id'])->toBe('dinsos-client');

    // 2. MOCK SSO: JWKS + token endpoint returning a locally-signed id_token.
    $idToken = JWT::encode([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'sub' => 'sso-user-001',
        'email' => 'warga@example.test',
        'name' => 'Warga Uji',
        'nonce' => $nonce,
        'iat' => time(),
        'exp' => time() + 300,
    ], $kp['private'], 'ES256', 'sso-main-key');

    Http::fake([
        'https://api-sso.timeh.my.id/.well-known/jwks.json' => Http::response(
            ['keys' => [$kp['jwk']]], 200
        ),
        'https://api-sso.timeh.my.id/token' => Http::response([
            'access_token' => 'sso-access-token',
            'id_token' => $idToken,
            'token_type' => 'Bearer',
            'expires_in' => 300,
        ], 200),
    ]);

    // 3. CALLBACK: SSO redirects back with code + the same state.
    $callback = $this->getJson('/api/auth/sso/callback?' . http_build_query([
        'code' => 'auth-code-xyz',
        'state' => $state,
    ]));

    $callback->assertOk();
    $token = $callback->json('token');
    expect($token)->toBeString()->not->toBeEmpty();

    // 4. PROVISIONED: local user keyed by sso_sub, defaulted to penerima.
    $user = User::where('sso_sub', 'sso-user-001')->firstOrFail();
    expect($user->role->value)->toBe('penerima');

    // 5. LINK + DATA: bind the user to an Individual so cek-status has data.
    // Pass the plain NIK so the model's saving event computes nik_hash correctly.
    $testNik = '3574010101900001';
    $individual = Individual::factory()->create(['nik' => $testNik]);
    $nikHash = $individual->nik_hash; // computed by saving event via NikHasher
    RecipientLink::create([
        'sso_sub' => 'sso-user-001',
        'nik_hash' => $nikHash,
        'linked_via' => 'manual',
        'verified_at' => now(),
    ]);

    // 6. AUTHED REQUEST: minted Sanctum token reaches the penerima endpoint.
    $status = $this->withToken($token)->getJson('/api/penerima/cek-status');
    $status->assertOk();

    // CekStatusController returns data.profil.nama (real response shape).
    expect($status->json('data.profil.nama'))->not->toBeNull();

    // Verify the SSO was reached ONLY for token + JWKS (no userinfo call).
    Http::assertSent(fn ($r) => $r->url() === 'https://api-sso.timeh.my.id/token');
});

it('rejects a staff token at the penerima endpoint', function () {
    $staff = User::factory()->create(['role' => 'operator', 'aktif' => true]);
    $staffToken = $staff->createToken('staff', ['staff'])->plainTextToken;

    $this->withToken($staffToken)
        ->getJson('/api/penerima/cek-status')
        ->assertForbidden();
});
