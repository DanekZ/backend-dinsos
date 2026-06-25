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

// ---------------------------------------------------------------------------
// Alg-confusion / none / missing exp regression tests (Fix 1 & Fix 2)
// ---------------------------------------------------------------------------

/**
 * Build a JWT string manually (no signature library needed) so we can craft
 * tokens with arbitrary algorithm headers without access to the correct key.
 *
 * @param array<string,mixed> $header
 * @param array<string,mixed> $claims
 * @param string $signature raw signature bytes (empty string for "none")
 */
function makeRawJwt(array $header, array $claims, string $signature = ''): string
{
    $b64 = fn (array $data): string => rtrim(
        strtr(base64_encode(json_encode($data)), '+/', '-_'),
        '='
    );

    $headerB64 = $b64($header);
    $payloadB64 = $b64($claims);
    $sigB64 = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

    return "{$headerB64}.{$payloadB64}.{$sigB64}";
}

it('rejects an alg:none token (unsigned) with otherwise-valid claims', function () {
    $keys = new SsoTestKeys();
    fakeJwks($keys);

    $claims = $keys->defaultClaims();

    // Craft a token with alg=none and no signature. The kid must match so that
    // the key-resolution step is reached (the alg pin check catches it there),
    // or the header parsing step rejects it before that.
    $token = makeRawJwt(
        ['typ' => 'JWT', 'alg' => 'none', 'kid' => $keys->kid],
        $claims,
        ''
    );

    makeIdTokenValidator()->validate($token, 'nonce-abc');
})->throws(InvalidIdTokenException::class);

it('rejects an HS256 token forged using the SSO public key PEM as HMAC secret (alg-confusion)', function () {
    $keys = new SsoTestKeys();
    fakeJwks($keys);

    $claims = $keys->defaultClaims();

    // Build header + payload manually, then "sign" with HMAC-SHA256 using the
    // public key PEM as the secret — this is the classic alg-confusion attack.
    $b64 = fn (array $data): string => rtrim(
        strtr(base64_encode(json_encode($data)), '+/', '-_'),
        '='
    );

    $header = ['typ' => 'JWT', 'alg' => 'HS256', 'kid' => $keys->kid];
    $headerB64 = $b64($header);
    $payloadB64 = $b64($claims);
    $signingInput = "{$headerB64}.{$payloadB64}";

    // Use the public PEM as the HMAC secret — this is what an attacker would do.
    $rawSig = hash_hmac('sha256', $signingInput, $keys->publicPem, true);
    $sigB64 = rtrim(strtr(base64_encode($rawSig), '+/', '-_'), '=');

    $token = "{$signingInput}.{$sigB64}";

    makeIdTokenValidator()->validate($token, 'nonce-abc');
})->throws(InvalidIdTokenException::class);

it('rejects a validly-signed token that has no exp claim', function () {
    $keys = new SsoTestKeys();
    fakeJwks($keys);

    // defaultClaims() always includes `exp`; strip it explicitly.
    $claims = $keys->defaultClaims();
    unset($claims['exp']);

    $token = $keys->signIdToken($claims);

    makeIdTokenValidator()->validate($token, 'nonce-abc');
})->throws(InvalidIdTokenException::class, 'exp');

// ---------------------------------------------------------------------------
// Key-rotation tests (Fix B)
// ---------------------------------------------------------------------------

it('re-fetches JWKS and succeeds after an SSO key rotation (same kid, new key material)', function () {
    $keyA = new SsoTestKeys(); // keypair currently in cache (stale)
    $keyB = new SsoTestKeys(); // keypair that the SSO rotated to

    // Seed the cache with keypair A's JWKS so the first decode attempt uses it.
    Cache::put('sso:jwks', $keyA->jwks(), 600);

    // The Http::fake must return keypair B so the refetch (after signature failure) gets the right key.
    Http::fake([
        config('sso.endpoints.jwks') => Http::response($keyB->jwks(), 200),
    ]);

    // Token is signed by keypair B (post-rotation).
    $token = $keyB->signIdToken($keyB->defaultClaims());

    $claims = makeIdTokenValidator()->validate($token, 'nonce-abc');

    expect($claims['sub'])->toBe('sso-user-123');
});

it('rejects a forged token even after the JWKS cache is busted and refetched', function () {
    $legitimateKeys = new SsoTestKeys(); // real SSO keypair
    $attacker       = new SsoTestKeys(); // attacker keypair — never published

    // Seed cache with legitimate JWKS (first attempt uses this).
    Cache::put('sso:jwks', $legitimateKeys->jwks(), 600);

    // Refetch also returns the legitimate JWKS (not the attacker's).
    Http::fake([
        config('sso.endpoints.jwks') => Http::response($legitimateKeys->jwks(), 200),
    ]);

    // Token signed with attacker's private key — invalid against both cached and fresh JWKS.
    $token = $attacker->signIdToken($attacker->defaultClaims());

    makeIdTokenValidator()->validate($token, 'nonce-abc');
})->throws(InvalidIdTokenException::class);
