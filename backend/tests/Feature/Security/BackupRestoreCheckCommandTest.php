<?php

use Illuminate\Support\Facades\Artisan;

function setBackupConfig(array $overrides = []): void
{
    config()->set('dinsos.backup', array_merge([
        'provider' => 'TBD_BACKUP_PROVIDER',
        'encrypted' => false,
        'schedule' => '',
        'retention_days' => null,
        'restore_tested_at' => null,
        'restore_evidence' => 'TBD_BACKUP_RESTORE_EVIDENCE',
        'runbook' => base_path('../docs/runbooks/backup-restore.md'),
    ], $overrides));
}

function setReadyBackupConfig(array $overrides = []): void
{
    setBackupConfig(array_merge([
        'provider' => 'managed-postgres-snapshot',
        'encrypted' => true,
        'schedule' => 'daily 02:00 WITA',
        'retention_days' => 14,
        'restore_tested_at' => '2026-06-29',
        'restore_evidence' => 'restore-evidence-2026-06-29',
    ], $overrides));
}

function setProdConfigForBackupCheck(): void
{
    config()->set([
        'app.env' => 'production',
        'app.debug' => false,
        'app.key' => 'base64:abcdefghijklmnopqrstuvwxyz1234567890ABCDE=',
        'database.connections.pgsql.password' => 'prod-db-password',
        'dinsos.pii_pepper' => str_repeat('p', 32),
        'dinsos.import_disk' => 'local',
        'dinsos.monitoring' => readyMonitoringConfigForBackupCheck(),
        'dinsos.captcha' => readyCaptchaConfigForBackupCheck(),
        'dinsos.privacy_notice' => finalPrivacyNoticeConfigForBackupCheck(),
        'sso.client_id' => 'dinsos-prod',
        'sso.client_secret' => 'prod-sso-secret',
    ]);
}

function finalPrivacyNoticeConfigForBackupCheck(): array
{
    return [
        'version' => 'pdp-2026-06-28',
        'portal' => ['Pemberitahuan privasi final sudah disetujui DinSos.'],
        'binding' => ['Saya memahami pemberitahuan privasi final DinSos.'],
    ];
}

function readyMonitoringConfigForBackupCheck(): array
{
    return [
        'provider' => 'managed-observability',
        'error_tracking_enabled' => true,
        'uptime_monitor_url' => 'https://monitoring.example.test/dinsos-api',
        'alert_channel' => 'ops-oncall',
        'tested_at' => '2026-06-29',
        'evidence' => 'monitoring-alert-evidence-2026-06-29',
        'runbook' => base_path('../docs/runbooks/monitoring.md'),
    ];
}

function readyCaptchaConfigForBackupCheck(): array
{
    return [
        'enabled' => true,
        'provider' => 'turnstile',
        'site_key' => 'prod-turnstile-site',
        'secret' => 'prod-turnstile-secret',
        'test_bypass_token' => '',
    ];
}

it('fails backup restore check when config is incomplete', function () {
    setBackupConfig();

    $exitCode = Artisan::call('dinsos:backup:restore-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_BACKUP_PROVIDER')
        ->toContain('DINSOS_BACKUP_ENCRYPTED')
        ->toContain('DINSOS_BACKUP_SCHEDULE')
        ->toContain('DINSOS_BACKUP_RETENTION_DAYS')
        ->toContain('DINSOS_BACKUP_RESTORE_TESTED_AT')
        ->toContain('DINSOS_BACKUP_RESTORE_EVIDENCE');
});

it('rejects invalid backup restore evidence without leaking values', function () {
    setReadyBackupConfig([
        'provider' => 'secret-provider-value',
        'retention_days' => 0,
        'restore_tested_at' => '29-06-2026',
        'restore_evidence' => 'placeholder-restore-evidence',
        'runbook' => base_path('../docs/missing-secret-runbook.md'),
    ]);

    $exitCode = Artisan::call('dinsos:backup:restore-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_BACKUP_RETENTION_DAYS')
        ->toContain('DINSOS_BACKUP_RESTORE_TESTED_AT')
        ->toContain('DINSOS_BACKUP_RESTORE_EVIDENCE')
        ->toContain('DINSOS_BACKUP_RUNBOOK')
        ->not->toContain('secret-provider-value')
        ->not->toContain('placeholder-restore-evidence')
        ->not->toContain('missing-secret-runbook');
});

it('passes backup restore check when operational evidence exists', function () {
    setReadyBackupConfig();

    $exitCode = Artisan::call('dinsos:backup:restore-check');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('"ready": true')
        ->toContain('"encrypted": true')
        ->toContain('"restore_evidence_configured": true')
        ->toContain('"restore_tested_at": "2026-06-29"');
});

it('blocks production config when backup restore controls are missing', function () {
    setProdConfigForBackupCheck();
    setBackupConfig();

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_BACKUP_PROVIDER')
        ->toContain('DINSOS_BACKUP_RESTORE_TESTED_AT');
});
