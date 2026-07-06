<?php

use Illuminate\Support\Facades\Artisan;

function setGoLiveConfig(array $overrides = []): void
{
    config()->set('dinsos.go_live', array_merge([
        'cutover_evidence' => 'TBD_CUTOVER_EVIDENCE',
        'rollback_evidence' => 'TBD_ROLLBACK_EVIDENCE',
        'prod_smoke_evidence' => 'TBD_PROD_SMOKE_EVIDENCE',
        'data_onboarding_evidence' => 'TBD_DATA_ONBOARDING_EVIDENCE',
        'evidence_template' => base_path('../docs/evidence-templates/phase07-go-live.md'),
    ], $overrides));
}

function setReadyGoLiveConfig(array $overrides = []): void
{
    setGoLiveConfig(array_merge([
        'cutover_evidence' => 'golive-cutover-2026-06-29',
        'rollback_evidence' => 'golive-rollback-2026-06-29',
        'prod_smoke_evidence' => 'golive-smoke-2026-06-29',
        'data_onboarding_evidence' => 'golive-onboarding-2026-06-29',
    ], $overrides));
}

it('fails go-live check when evidence is incomplete', function () {
    setGoLiveConfig();

    $exitCode = Artisan::call('dinsos:go-live:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_CUTOVER_EVIDENCE')
        ->toContain('DINSOS_ROLLBACK_EVIDENCE')
        ->toContain('DINSOS_PROD_SMOKE_EVIDENCE')
        ->toContain('DINSOS_DATA_ONBOARDING_EVIDENCE');
});

it('rejects invalid go-live evidence without leaking values', function () {
    setReadyGoLiveConfig([
        'cutover_evidence' => 'placeholder-cutover-secret',
        'evidence_template' => base_path('../docs/missing-secret-golive.md'),
    ]);

    $exitCode = Artisan::call('dinsos:go-live:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_CUTOVER_EVIDENCE')
        ->toContain('DINSOS_GOLIVE_EVIDENCE_TEMPLATE')
        ->not->toContain('placeholder-cutover-secret')
        ->not->toContain('missing-secret-golive');
});

it('rejects go-live evidence containing token or PII', function () {
    setReadyGoLiveConfig([
        'prod_smoke_evidence' => 'https://evidence.example.test/smoke?token=secret-token',
        'data_onboarding_evidence' => 'onboarding-nik-6472010101010001',
    ]);

    $exitCode = Artisan::call('dinsos:go-live:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_PROD_SMOKE_EVIDENCE')
        ->toContain('DINSOS_DATA_ONBOARDING_EVIDENCE')
        ->not->toContain('secret-token')
        ->not->toContain('6472010101010001');
});

it('passes go-live check when final evidence refs exist', function () {
    setReadyGoLiveConfig();

    $exitCode = Artisan::call('dinsos:go-live:check');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('"ready": true')
        ->toContain('"cutover_evidence_configured": true')
        ->toContain('"data_onboarding_evidence_configured": true');
});
