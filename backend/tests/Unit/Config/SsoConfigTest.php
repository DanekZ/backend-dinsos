<?php

use Illuminate\Support\Facades\File;

it('exposes every required sso config key', function () {
    $cfg = config('sso');

    expect($cfg)->toHaveKeys([
        'issuer',
        'client_id',
        'client_secret',
        'redirect_uri',
        'post_logout_redirect_uri',
        'default_new_user_role',
        'endpoints',
    ]);

    expect($cfg['endpoints'])->toHaveKeys([
        'authorize',
        'token',
        'userinfo',
        'jwks',
        'logout',
    ]);
});

it('defaults new sso users to the penerima role', function () {
    expect(config('sso.default_new_user_role'))->toBe('penerima');
});

it('derives the issuer from the deployed sso contract', function () {
    expect(config('sso.issuer'))->toBe('https://api-sso.timeh.my.id');
    expect(config('sso.endpoints.jwks'))
        ->toBe('https://api-sso.timeh.my.id/.well-known/jwks.json');
    expect(config('sso.endpoints.logout'))
        ->toBe('https://api-sso.timeh.my.id/connect/logout');
});

it('lists all SSO_* keys in .env.example', function () {
    $example = File::get(base_path('.env.example'));

    foreach ([
        'SSO_ISSUER',
        'SSO_CLIENT_ID',
        'SSO_CLIENT_SECRET',
        'SSO_REDIRECT_URI',
        'SSO_POST_LOGOUT_REDIRECT_URI',
    ] as $key) {
        expect($example)->toContain($key);
    }
});
