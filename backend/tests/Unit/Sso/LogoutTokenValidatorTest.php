<?php

use App\Exceptions\Sso\InvalidLogoutTokenException;
use App\Services\Sso\JwksClient;
use App\Services\Sso\LogoutTokenValidator;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.endpoints.jwks', 'https://api-sso.timeh.my.id/.well-known/jwks.json');
    Cache::flush();

    // Generate an EC P-256 (ES256) keypair locally for signing test JWTs.
    $res = openssl_pkey_new([
        'private_key_type' => OPENSSL_KEYTYPE_EC,
        'curve_name' => 'prime256v1',
    ]);
    openssl_pkey_export($res, $privatePem);
    $details = openssl_pkey_get_details($res);

    $this->privatePem = $privatePem;
    $this->kid = 'sso-main-key';

    // Left-pad x/y to 32 bytes before base64url-encoding: openssl may return
    // fewer than 32 bytes when the leading byte(s) are 0x00, producing a short
    // coordinate that decodes to a wrong EC point → intermittent verify failure.
    $b64u = fn (string $bin): string =>
        rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    $pad32 = fn (string $bin): string => str_pad($bin, 32, "\x0", STR_PAD_LEFT);

    // Build a JWKS (EC, P-256) from the public key components.
    $this->jwks = [
        'keys' => [[
            'kty' => 'EC',
            'crv' => 'P-256',
            'use' => 'sig',
            'alg' => 'ES256',
            'kid' => $this->kid,
            'x'   => $b64u($pad32($details['ec']['x'])),
            'y'   => $b64u($pad32($details['ec']['y'])),
        ]],
    ];

    Http::fake([
        'https://api-sso.timeh.my.id/.well-known/jwks.json' => Http::response($this->jwks, 200),
    ]);

    $this->sign = function (array $claims, ?string $kid = 'sso-main-key') {
        return JWT::encode($claims, $this->privatePem, 'ES256', $kid);
    };

    $this->validator = new LogoutTokenValidator(app(JwksClient::class));
});

it('validates a well-formed logout_token and returns claims', function () {
    $token = ($this->sign)([
        'iss'    => 'https://api-sso.timeh.my.id',
        'aud'    => 'dinsos-client',
        'iat'    => time(),
        'jti'    => 'jti-123',
        'sub'    => 'sso-sub-abc',
        'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
    ]);

    $claims = $this->validator->validate($token);

    expect($claims['sub'])->toBe('sso-sub-abc');
});

it('rejects a logout_token signed by an unknown key', function () {
    $other = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    openssl_pkey_export($other, $otherPem);
    $token = JWT::encode([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'iat' => time(),
        'jti' => 'x',
        'sub' => 's',
        'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
    ], $otherPem, 'ES256', 'sso-main-key');

    $this->validator->validate($token);
})->throws(InvalidLogoutTokenException::class);

it('rejects a logout_token with a wrong issuer', function () {
    $token = ($this->sign)([
        'iss' => 'https://evil.example.com',
        'aud' => 'dinsos-client',
        'iat' => time(),
        'jti' => 'x',
        'sub' => 's',
        'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
    ]);

    $this->validator->validate($token);
})->throws(InvalidLogoutTokenException::class);

it('rejects a logout_token with a wrong audience', function () {
    $token = ($this->sign)([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'someone-else',
        'iat' => time(),
        'jti' => 'x',
        'sub' => 's',
        'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
    ]);

    $this->validator->validate($token);
})->throws(InvalidLogoutTokenException::class);

it('rejects a logout_token missing the backchannel-logout event', function () {
    $token = ($this->sign)([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'iat' => time(),
        'jti' => 'x',
        'sub' => 's',
        'events' => ['http://schemas.openid.net/event/other' => (object) []],
    ]);

    $this->validator->validate($token);
})->throws(InvalidLogoutTokenException::class);

it('rejects a logout_token that contains a nonce (forbidden by spec)', function () {
    $token = ($this->sign)([
        'iss' => 'https://api-sso.timeh.my.id',
        'aud' => 'dinsos-client',
        'iat' => time(),
        'jti' => 'x',
        'sub' => 's',
        'nonce' => 'must-not-be-here',
        'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
    ]);

    $this->validator->validate($token);
})->throws(InvalidLogoutTokenException::class);

// --- Replay-guard: exp / iat age checks ---

it('rejects a logout_token whose exp is in the past', function () {
    $token = ($this->sign)([
        'iss'    => 'https://api-sso.timeh.my.id',
        'aud'    => 'dinsos-client',
        'iat'    => time(),
        'exp'    => time() - 1,   // already expired
        'jti'    => 'x',
        'sub'    => 's',
        'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
    ]);

    $this->validator->validate($token);
})->throws(InvalidLogoutTokenException::class);

it('rejects a logout_token whose iat is older than the 300-second replay window', function () {
    $token = ($this->sign)([
        'iss'    => 'https://api-sso.timeh.my.id',
        'aud'    => 'dinsos-client',
        'iat'    => time() - 301,  // just outside the window
        'jti'    => 'x',
        'sub'    => 's',
        'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
    ]);

    $this->validator->validate($token);
})->throws(InvalidLogoutTokenException::class);

it('accepts a fresh logout_token (iat within window, no exp) and returns claims', function () {
    $token = ($this->sign)([
        'iss'    => 'https://api-sso.timeh.my.id',
        'aud'    => 'dinsos-client',
        'iat'    => time() - 60,   // 60 s ago — still within 300 s window
        'jti'    => 'fresh-jti',
        'sub'    => 'sso-sub-fresh',
        'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
    ]);

    $claims = $this->validator->validate($token);

    expect($claims['sub'])->toBe('sso-sub-fresh');
});
