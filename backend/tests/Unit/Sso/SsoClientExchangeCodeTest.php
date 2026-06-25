<?php

use App\Services\Sso\SsoClient;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('sso.issuer', 'https://api-sso.timeh.my.id');
    config()->set('sso.client_id', 'dinsos-client');
    config()->set('sso.client_secret', 'super-secret');
    config()->set('sso.redirect_uri', 'https://dinsos.test/api/auth/sso/callback');
    config()->set('sso.endpoints.token', 'https://api-sso.timeh.my.id/token');
});

it('posts authorization_code grant to the token endpoint and returns decoded tokens', function () {
    Http::fake([
        'https://api-sso.timeh.my.id/token' => Http::response([
            'access_token' => 'at-123',
            'id_token' => 'header.payload.sig',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ], 200),
    ]);

    $tokens = app(SsoClient::class)->exchangeCode('the-code', 'the-verifier');

    expect($tokens)->toBeArray()
        ->and($tokens['id_token'])->toBe('header.payload.sig')
        ->and($tokens['access_token'])->toBe('at-123');

    Http::assertSent(function ($request) {
        return $request->url() === 'https://api-sso.timeh.my.id/token'
            && $request['grant_type'] === 'authorization_code'
            && $request['code'] === 'the-code'
            && $request['code_verifier'] === 'the-verifier'
            && $request['redirect_uri'] === 'https://dinsos.test/api/auth/sso/callback'
            && $request['client_id'] === 'dinsos-client'
            && $request['client_secret'] === 'super-secret'
            && str_contains($request->header('Content-Type')[0], 'application/x-www-form-urlencoded');
    });
});

it('throws a runtime exception on a non-2xx token response', function () {
    Http::fake([
        'https://api-sso.timeh.my.id/token' => Http::response(['error' => 'invalid_grant'], 400),
    ]);

    app(SsoClient::class)->exchangeCode('bad-code', 'verifier');
})->throws(RuntimeException::class);
