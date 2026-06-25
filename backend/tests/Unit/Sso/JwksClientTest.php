<?php

use App\Services\Sso\JwksClient;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\SsoTestKeys;

beforeEach(function () {
    config()->set('sso.client_id', 'dinsos-client');
    Cache::flush();
});

it('fetches the JWKS and resolves the signing key by kid', function () {
    $keys = new SsoTestKeys();

    Http::fake([
        config('sso.endpoints.jwks') => Http::response($keys->jwks(), 200),
    ]);

    $client = new JwksClient();
    $key = $client->getSigningKey('sso-main-key');

    expect($key)->toBeInstanceOf(Key::class);
    expect($key->getAlgorithm())->toBe('ES256');
});

it('caches the JWKS so the endpoint is only hit once', function () {
    $keys = new SsoTestKeys();

    Http::fake([
        config('sso.endpoints.jwks') => Http::response($keys->jwks(), 200),
    ]);

    $client = new JwksClient();
    $client->getSigningKey('sso-main-key');
    $client->getSigningKey('sso-main-key');

    Http::assertSentCount(1);
});

it('throws when the requested kid is not present in the JWKS', function () {
    $keys = new SsoTestKeys();

    Http::fake([
        config('sso.endpoints.jwks') => Http::response($keys->jwks(), 200),
    ]);

    $client = new JwksClient();

    $client->getSigningKey('unknown-kid');
})->throws(RuntimeException::class, 'Signing key not found');

it('throws when the JWKS endpoint returns an error', function () {
    Http::fake([
        config('sso.endpoints.jwks') => Http::response('', 500),
    ]);

    $client = new JwksClient();

    $client->getSigningKey('sso-main-key');
})->throws(RuntimeException::class);
