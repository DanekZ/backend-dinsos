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
        'spa_callback_url',
        'backchannel_logout_uri',
        'default_new_user_role',
        'endpoints',
        'production',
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
        'SSO_SPA_CALLBACK_URL',
        'SSO_BACKCHANNEL_LOGOUT_URI',
        'SSO_PROD_STAFF_CLIENT_REGISTERED',
        'SSO_PROD_WARGA_CLIENT_REGISTERED',
        'SSO_API_AUDIENCE',
        'SSO_CORS_ALLOWED_ORIGINS',
        'SSO_FLUTTER_APP_LINK_VERIFIED',
        'SSO_CITIZEN_IDENTITY_DECISION',
        'SSO_OTP_GATEWAY_DECISION',
        'SSO_STAFF_LOGIN_TESTED_AT',
        'SSO_WARGA_LOGIN_TESTED_AT',
        'SSO_PROD_RUNBOOK',
    ] as $key) {
        expect($example)->toContain($key);
    }
});
