<?php

declare(strict_types=1);

use App\Services\Sso\SsoClient;

beforeEach(function () {
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.redirect_uri', 'https://dinsos.test/api/auth/sso/callback');
    config()->set('sso.endpoints.authorize', 'https://api-sso.timeh.my.id/authorize');
});

it('generates an RFC 7636 code verifier (base64url, 43-128 chars, no padding)', function () {
    $client = app(SsoClient::class);

    $verifier = $client->generateCodeVerifier();

    expect(strlen($verifier))->toBeGreaterThanOrEqual(43)
        ->and(strlen($verifier))->toBeLessThanOrEqual(128)
        ->and($verifier)->toMatch('/^[A-Za-z0-9\-_]+$/')
        ->and($verifier)->not->toContain('=');

    // High entropy: two consecutive verifiers must differ.
    expect($client->generateCodeVerifier())->not->toBe($verifier);
});

it('derives an S256 code challenge as base64url(sha256(verifier)) without padding', function () {
    $client = app(SsoClient::class);

    // Known RFC 7636 Appendix B test vector.
    $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
    $expected = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';

    expect($client->codeChallenge($verifier))->toBe($expected);
});

it('builds an authorize URL with all required OIDC + PKCE query params', function () {
    $client = app(SsoClient::class);

    $url = $client->authorizeUrl([
        'state' => 'state-abc',
        'nonce' => 'nonce-xyz',
        'code_challenge' => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
    ]);

    expect($url)->toStartWith('https://api-sso.timeh.my.id/authorize?');

    $query = [];
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    expect($query)->toMatchArray([
        'response_type' => 'code',
        'client_id' => 'dinsos-client',
        'redirect_uri' => 'https://dinsos.test/api/auth/sso/callback',
        'scope' => 'openid profile email',
        'state' => 'state-abc',
        'nonce' => 'nonce-xyz',
        'code_challenge' => 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
        'code_challenge_method' => 'S256',
    ]);
});

it('honours a custom scope when provided', function () {
    $client = app(SsoClient::class);

    $url = $client->authorizeUrl([
        'state' => 's',
        'nonce' => 'n',
        'code_challenge' => 'c',
        'scope' => 'openid',
    ]);

    $query = [];
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    expect($query['scope'])->toBe('openid');
});
