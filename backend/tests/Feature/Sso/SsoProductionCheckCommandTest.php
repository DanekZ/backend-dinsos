<?php

use Illuminate\Support\Facades\Artisan;

function setSsoProdConfig(array $overrides = []): void
{
    config()->set('sso', array_replace_recursive(config('sso'), ssoProdBaseConfig(), $overrides));
}

function ssoProdBaseConfig(): array
{
    return [
        'client_id' => '',
        'client_secret' => '',
        'redirect_uri' => 'http://127.0.0.1:8000/api/auth/sso/callback',
        'post_logout_redirect_uri' => 'http://localhost:5173/',
        'spa_callback_url' => 'http://localhost:5173/auth/sso/callback',
        'backchannel_logout_uri' => 'http://127.0.0.1:8000/api/auth/sso/backchannel',
        'production' => ssoProdBaseEvidence(),
    ];
}

function ssoProdBaseEvidence(): array
{
    return [
        'staff_client_registered' => false,
        'warga_client_registered' => false,
        'api_audience' => 'TBD_SSO_API_AUDIENCE',
        'web_origin' => 'http://localhost:5173',
        'cors_allowed_origins' => '',
        'flutter_app_link_verified' => false,
        'citizen_identity_decision' => 'TBD_CITIZEN_IDENTITY_DECISION',
        'otp_gateway_decision' => 'TBD_OTP_GATEWAY_DECISION',
        'staff_login_tested_at' => null,
        'warga_login_tested_at' => null,
        'runbook' => base_path('../docs/runbooks/sso-production.md'),
    ];
}

function setReadySsoProdConfig(array $overrides = []): void
{
    setSsoProdConfig(array_replace_recursive(ssoProdReadyConfig(), $overrides));
}

function ssoProdReadyConfig(): array
{
    return [
        'client_id' => 'dinsos-prod',
        'client_secret' => 'prod-sso-secret',
        'redirect_uri' => 'https://api.dinsos.example.test/api/auth/sso/callback',
        'post_logout_redirect_uri' => 'https://dinsos.example.test/',
        'spa_callback_url' => 'https://dinsos.example.test/auth/sso/callback',
        'backchannel_logout_uri' => 'https://api.dinsos.example.test/api/auth/sso/backchannel',
        'production' => ssoProdReadyEvidence(),
    ];
}

function ssoProdReadyEvidence(): array
{
    return [
        'staff_client_registered' => true,
        'warga_client_registered' => true,
        'api_audience' => 'dinsos-bansos-api',
        'web_origin' => 'https://dinsos.example.test',
        'cors_allowed_origins' => 'https://dinsos.example.test',
        'flutter_app_link_verified' => true,
        'citizen_identity_decision' => 'manual-binding-until-scope-ready',
        'otp_gateway_decision' => 'whatsapp-business-cloud-api',
        'staff_login_tested_at' => '2026-06-29',
        'warga_login_tested_at' => '2026-06-29',
    ];
}

function invalidSsoEvidenceOverrides(): array
{
    return [
        'client_secret' => 'secret-sso-client',
        'redirect_uri' => 'https://placeholder.example.test/callback',
        'production' => [
            'api_audience' => 'placeholder-audience',
            'cors_allowed_origins' => 'https://placeholder.example.test',
            'staff_login_tested_at' => '29-06-2026',
            'runbook' => base_path('../docs/missing-secret-sso.md'),
        ],
    ];
}

function assertSsoCheckRejectsSecretOutput(string $output): void
{
    expect($output)->toContain('SSO_REDIRECT_URI')
        ->toContain('SSO_API_AUDIENCE')
        ->toContain('SSO_CORS_ALLOWED_ORIGINS')
        ->toContain('SSO_STAFF_LOGIN_TESTED_AT')
        ->toContain('SSO_PROD_RUNBOOK')
        ->not->toContain('secret-sso-client')
        ->not->toContain('placeholder.example.test')
        ->not->toContain('missing-secret-sso');
}

it('fails sso production check when coordination evidence is incomplete', function () {
    setSsoProdConfig();

    $exitCode = Artisan::call('dinsos:sso:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('SSO_CLIENT_ID')
        ->toContain('SSO_CLIENT_SECRET')
        ->toContain('SSO_REDIRECT_URI')
        ->toContain('SSO_PROD_STAFF_CLIENT_REGISTERED')
        ->toContain('SSO_API_AUDIENCE')
        ->toContain('SSO_CORS_ALLOWED_ORIGINS');
});

it('rejects invalid sso evidence without leaking values', function () {
    setReadySsoProdConfig(invalidSsoEvidenceOverrides());

    $exitCode = Artisan::call('dinsos:sso:check');

    expect($exitCode)->toBe(1);
    assertSsoCheckRejectsSecretOutput(Artisan::output());
});

it('passes sso production check when coordination evidence exists', function () {
    setReadySsoProdConfig();

    $exitCode = Artisan::call('dinsos:sso:check');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('"ready": true')
        ->toContain('"redirects_https": true')
        ->toContain('"staff_client_registered": true')
        ->toContain('"tested": true');
});
