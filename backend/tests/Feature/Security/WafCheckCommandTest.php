<?php

use Illuminate\Support\Facades\Artisan;

function setWafConfig(array $overrides = []): void
{
    config()->set('dinsos.waf', array_merge([
        'enabled' => false,
        'provider' => 'TBD_WAF_PROVIDER',
        'public_api_rule' => '',
        'check_status_rule' => '',
        'tested_at' => null,
        'evidence' => 'TBD_WAF_EVIDENCE',
        'runbook' => base_path('../docs/runbooks/cloudflare-waf.md'),
    ], $overrides));
}

function setReadyWafConfig(array $overrides = []): void
{
    setWafConfig(array_merge([
        'enabled' => true,
        'provider' => 'cloudflare',
        'public_api_rule' => 'cf-public-api-rate-limit',
        'check_status_rule' => 'cf-check-status-rate-limit',
        'tested_at' => '2026-06-29',
        'evidence' => 'waf-evidence-2026-06-29',
    ], $overrides));
}

it('fails waf check when edge controls are incomplete', function () {
    setWafConfig();

    $exitCode = Artisan::call('dinsos:waf:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_WAF_ENABLED')
        ->toContain('DINSOS_WAF_PROVIDER')
        ->toContain('DINSOS_WAF_PUBLIC_API_RULE')
        ->toContain('DINSOS_WAF_CHECK_STATUS_RULE')
        ->toContain('DINSOS_WAF_TESTED_AT')
        ->toContain('DINSOS_WAF_EVIDENCE');
});

it('rejects invalid waf evidence without leaking values', function () {
    setReadyWafConfig([
        'provider' => 'secret-edge-provider',
        'public_api_rule' => 'placeholder-public-rule',
        'tested_at' => '29-06-2026',
        'evidence' => 'placeholder-waf-evidence',
        'runbook' => base_path('../docs/missing-secret-waf.md'),
    ]);

    $exitCode = Artisan::call('dinsos:waf:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_WAF_PROVIDER')->toContain('DINSOS_WAF_PUBLIC_API_RULE')
        ->toContain('DINSOS_WAF_TESTED_AT')->toContain('DINSOS_WAF_EVIDENCE')
        ->toContain('DINSOS_WAF_RUNBOOK')->not->toContain('secret-edge-provider')
        ->not->toContain('placeholder-public-rule')->not->toContain('placeholder-waf-evidence')
        ->not->toContain('missing-secret-waf');
});

it('passes waf check when cloudflare evidence exists', function () {
    setReadyWafConfig();

    $exitCode = Artisan::call('dinsos:waf:check');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('"ready": true')
        ->toContain('"enabled": true')
        ->toContain('"evidence_configured": true')
        ->toContain('"tested_at": "2026-06-29"');
});
