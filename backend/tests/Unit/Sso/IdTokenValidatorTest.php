<?php

use App\Exceptions\Sso\InvalidIdTokenException;
use App\Services\Sso\IdTokenValidator;
use App\Services\Sso\JwksClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\SsoTestKeys;

beforeEach(function () {
    config()->set('sso.client_id', 'dinsos-client');
    Cache::flush();
});

function fakeJwks(SsoTestKeys $keys): void
{
    Http::fake([
        config('sso.endpoints.jwks') => Http::response($keys->jwks(), 200),
    ]);
}

function makeIdTokenValidator(): IdTokenValidator
{
    return new IdTokenValidator(new JwksClient());
}

it('returns the claims for a valid id_token', function () {
    $keys = new SsoTestKeys();
    fakeJwks($keys);

    $token = $keys->signIdToken($keys->defaultClaims());

    $claims = makeIdTokenValidator()->validate($token, 'nonce-abc');

    expect($claims['sub'])->toBe('sso-user-123');
    expect($claims['email'])->toBe('warga@example.test');
    expect($claims['name'])->toBe('Warga Uji');
    expect($claims['iss'])->toBe(config('sso.issuer'));
});

it('rejects a token with the wrong issuer', function () {
    $keys = new SsoTestKeys();
    fakeJwks($keys);

    $token = $keys->signIdToken($keys->defaultClaims([
        'iss' => 'https://evil.example.test',
    ]));

    makeIdTokenValidator()->validate($token, 'nonce-abc');
})->throws(InvalidIdTokenException::class, 'issuer');

it('rejects a token with the wrong audience', function () {
    $keys = new SsoTestKeys();
    fakeJwks($keys);

    $token = $keys->signIdToken($keys->defaultClaims([
        'aud' => 'someone-else',
    ]));

    makeIdTokenValidator()->validate($token, 'nonce-abc');
})->throws(InvalidIdTokenException::class, 'audience');

it('rejects an expired token', function () {
    $keys = new SsoTestKeys();
    fakeJwks($keys);

    $now = time();
    $token = $keys->signIdToken($keys->defaultClaims([
        'iat' => $now - 1000,
        'exp' => $now - 500,
    ]));

    makeIdTokenValidator()->validate($token, 'nonce-abc');
})->throws(InvalidIdTokenException::class);

it('rejects a token with a mismatched nonce', function () {
    $keys = new SsoTestKeys();
    fakeJwks($keys);

    $token = $keys->signIdToken($keys->defaultClaims([
        'nonce' => 'attacker-nonce',
    ]));

    makeIdTokenValidator()->validate($token, 'nonce-abc');
})->throws(InvalidIdTokenException::class, 'nonce');

it('rejects a token signed by a different key (bad signature)', function () {
    $keys = new SsoTestKeys();
    $attacker = new SsoTestKeys(); // different keypair, same kid

    // The published JWKS belongs to $keys, but the token is signed by $attacker.
    fakeJwks($keys);

    $token = $attacker->signIdToken($attacker->defaultClaims());

    makeIdTokenValidator()->validate($token, 'nonce-abc');
})->throws(InvalidIdTokenException::class);
