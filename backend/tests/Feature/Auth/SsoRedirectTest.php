<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.redirect_uri', 'https://dinsos.test/api/auth/sso/callback');
    config()->set('sso.endpoints.authorize', 'https://api-sso.timeh.my.id/authorize');
});

it('returns an authorize_url with correct params in JSON mode', function () {
    $response = $this->getJson('/api/auth/sso/redirect?mode=json');

    $response->assertOk()
        ->assertJsonStructure(['authorize_url']);

    $url = $response->json('authorize_url');
    expect($url)->toStartWith('https://api-sso.timeh.my.id/authorize?');

    $query = [];
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    expect($query)->toMatchArray([
        'response_type' => 'code',
        'client_id' => 'dinsos-client',
        'redirect_uri' => 'https://dinsos.test/api/auth/sso/callback',
        'scope' => 'openid profile email',
        'code_challenge_method' => 'S256',
    ]);

    expect($query['state'])->not->toBeEmpty();
    expect($query['nonce'])->not->toBeEmpty();
    expect($query['code_challenge'])->not->toBeEmpty();
});

it('persists verifier + nonce in cache keyed by state with a TTL', function () {
    $response = $this->getJson('/api/auth/sso/redirect?mode=json');

    $query = [];
    parse_str(parse_url($response->json('authorize_url'), PHP_URL_QUERY), $query);

    $flow = Cache::get('sso:flow:'.$query['state']);

    expect($flow)->toBeArray()
        ->and($flow)->toHaveKeys(['verifier', 'nonce'])
        ->and($flow['nonce'])->toBe($query['nonce'])
        ->and($flow['verifier'])->not->toBeEmpty();

    // The stored verifier must hash to the advertised challenge (S256).
    $expectedChallenge = rtrim(strtr(base64_encode(hash('sha256', $flow['verifier'], true)), '+/', '-_'), '=');
    expect($query['code_challenge'])->toBe($expectedChallenge);
});

it('issues a 302 redirect to the authorize endpoint by default (no mode=json)', function () {
    $response = $this->get('/api/auth/sso/redirect');

    $response->assertStatus(302);

    $location = $response->headers->get('Location');
    expect($location)->toStartWith('https://api-sso.timeh.my.id/authorize?');

    $query = [];
    parse_str(parse_url($location, PHP_URL_QUERY), $query);
    expect($query['code_challenge_method'])->toBe('S256');

    // Flow state persisted for the redirect path too.
    expect(Cache::get('sso:flow:'.$query['state']))->toBeArray();
});

it('does not leak the code verifier in the authorize URL', function () {
    $response = $this->getJson('/api/auth/sso/redirect?mode=json');

    $query = [];
    parse_str(parse_url($response->json('authorize_url'), PHP_URL_QUERY), $query);

    $flow = Cache::get('sso:flow:'.$query['state']);

    // Verifier must never appear in the outbound URL (only its challenge).
    expect($response->json('authorize_url'))->not->toContain($flow['verifier']);
});
