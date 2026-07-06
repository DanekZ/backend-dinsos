<?php

use Illuminate\Support\Facades\Artisan;

function setMonitoringConfig(array $overrides = []): void
{
    config()->set('dinsos.monitoring', array_merge([
        'provider' => 'TBD_MONITORING_PROVIDER',
        'error_tracking_enabled' => false,
        'uptime_monitor_url' => '',
        'alert_channel' => '',
        'tested_at' => null,
        'evidence' => 'TBD_MONITORING_EVIDENCE',
        'runbook' => base_path('../docs/runbooks/monitoring.md'),
    ], $overrides));
}

function setReadyMonitoringConfig(array $overrides = []): void
{
    setMonitoringConfig(array_merge([
        'provider' => 'managed-observability',
        'error_tracking_enabled' => true,
        'uptime_monitor_url' => 'https://monitoring.example.test/dinsos-api',
        'alert_channel' => 'ops-oncall',
        'tested_at' => '2026-06-29',
        'evidence' => 'monitoring-alert-evidence-2026-06-29',
    ], $overrides));
}

it('fails monitoring check when config is incomplete', function () {
    setMonitoringConfig();

    $exitCode = Artisan::call('dinsos:monitoring:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_MONITORING_PROVIDER')
        ->toContain('DINSOS_ERROR_TRACKING_ENABLED')
        ->toContain('DINSOS_UPTIME_MONITOR_URL')
        ->toContain('DINSOS_ALERT_CHANNEL')
        ->toContain('DINSOS_MONITORING_TESTED_AT')
        ->toContain('DINSOS_MONITORING_EVIDENCE');
});

it('rejects invalid monitoring evidence without leaking values', function () {
    setReadyMonitoringConfig([
        'provider' => 'secret-provider-value',
        'uptime_monitor_url' => 'https://placeholder.example.test',
        'alert_channel' => 'placeholder-alert',
        'tested_at' => '29-06-2026',
        'evidence' => 'placeholder-evidence',
        'runbook' => base_path('../docs/missing-secret-monitoring.md'),
    ]);

    $exitCode = Artisan::call('dinsos:monitoring:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_UPTIME_MONITOR_URL')->toContain('DINSOS_ALERT_CHANNEL')
        ->toContain('DINSOS_MONITORING_TESTED_AT')->toContain('DINSOS_MONITORING_EVIDENCE')
        ->toContain('DINSOS_MONITORING_RUNBOOK')->not->toContain('secret-provider-value')
        ->not->toContain('placeholder.example.test')->not->toContain('placeholder-evidence')
        ->not->toContain('missing-secret-monitoring');
});

it('passes monitoring check when operational evidence exists', function () {
    setReadyMonitoringConfig();

    $exitCode = Artisan::call('dinsos:monitoring:check');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('"ready": true')
        ->toContain('"error_tracking_enabled": true')
        ->toContain('"evidence_configured": true')
        ->toContain('"tested_at": "2026-06-29"');
});
