<?php

use Illuminate\Support\Facades\Artisan;

function setSecurityReviewConfig(array $overrides = []): void
{
    config()->set('dinsos.security_review', array_merge([
        'completed_at' => null,
        'critical_findings' => null,
        'high_findings' => null,
        'composer_audit_completed_at' => null,
        'npm_audit_completed_at' => null,
        'evidence' => 'TBD_SECURITY_REVIEW_EVIDENCE',
        'runbook' => base_path('../docs/runbooks/security-review.md'),
    ], $overrides));
}

function setReadySecurityReviewConfig(array $overrides = []): void
{
    setSecurityReviewConfig(array_merge([
        'completed_at' => '2026-06-29',
        'critical_findings' => 0,
        'high_findings' => 0,
        'composer_audit_completed_at' => '2026-06-29',
        'npm_audit_completed_at' => '2026-06-29',
        'evidence' => 'security-review-evidence-2026-06-29',
    ], $overrides));
}

function setProdConfigForSecurityReviewCheck(): void
{
    config()->set([
        'app.env' => 'production',
        'app.debug' => false,
        'app.key' => 'base64:abcdefghijklmnopqrstuvwxyz1234567890ABCDE=',
        'database.connections.pgsql.password' => 'prod-db-password',
        'dinsos.pii_pepper' => str_repeat('p', 32),
        'dinsos.import_disk' => 'local',
        'dinsos.backup' => readyBackupConfigForSecurityReviewCheck(),
        'dinsos.monitoring' => readyMonitoringConfigForSecurityReviewCheck(),
        'dinsos.captcha' => readyCaptchaConfigForSecurityReviewCheck(),
        'dinsos.privacy_notice' => finalPrivacyNoticeForSecurityReviewCheck(),
        'sso.client_id' => 'dinsos-prod',
        'sso.client_secret' => 'prod-sso-secret',
    ]);
}

function readyBackupConfigForSecurityReviewCheck(): array
{
    return [
        'provider' => 'managed-postgres-snapshot',
        'encrypted' => true,
        'schedule' => 'daily 02:00 WITA',
        'retention_days' => 14,
        'restore_tested_at' => '2026-06-29',
        'restore_evidence' => 'restore-evidence-2026-06-29',
        'runbook' => base_path('../docs/runbooks/backup-restore.md'),
    ];
}

function readyMonitoringConfigForSecurityReviewCheck(): array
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

function readyCaptchaConfigForSecurityReviewCheck(): array
{
    return [
        'enabled' => true,
        'provider' => 'turnstile',
        'site_key' => 'prod-turnstile-site',
        'secret' => 'prod-turnstile-secret',
        'test_bypass_token' => '',
    ];
}

function finalPrivacyNoticeForSecurityReviewCheck(): array
{
    return [
        'version' => 'pdp-2026-06-28',
        'portal' => ['Pemberitahuan privasi final sudah disetujui DinSos.'],
        'binding' => ['Saya memahami pemberitahuan privasi final DinSos.'],
    ];
}

it('fails security review check when evidence is incomplete', function () {
    setSecurityReviewConfig();

    $exitCode = Artisan::call('dinsos:security-review:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_SECURITY_REVIEW_COMPLETED_AT')
        ->toContain('DINSOS_SECURITY_REVIEW_CRITICAL_FINDINGS')
        ->toContain('DINSOS_SECURITY_REVIEW_HIGH_FINDINGS')
        ->toContain('DINSOS_COMPOSER_AUDIT_COMPLETED_AT')
        ->toContain('DINSOS_NPM_AUDIT_COMPLETED_AT')
        ->toContain('DINSOS_SECURITY_REVIEW_EVIDENCE');
});

it('rejects findings and invalid evidence without leaking values', function () {
    setReadySecurityReviewConfig([
        'completed_at' => '29-06-2026',
        'critical_findings' => 1,
        'high_findings' => 2,
        'evidence' => 'placeholder-security-evidence',
        'runbook' => base_path('../docs/secret-security-review.md'),
    ]);

    $exitCode = Artisan::call('dinsos:security-review:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_SECURITY_REVIEW_COMPLETED_AT')
        ->toContain('DINSOS_SECURITY_REVIEW_CRITICAL_FINDINGS')
        ->toContain('DINSOS_SECURITY_REVIEW_HIGH_FINDINGS')
        ->toContain('DINSOS_SECURITY_REVIEW_EVIDENCE')
        ->toContain('DINSOS_SECURITY_REVIEW_RUNBOOK')
        ->not->toContain('placeholder-security-evidence')
        ->not->toContain('secret-security-review');
});

it('passes security review check when evidence exists and blockers are zero', function () {
    setReadySecurityReviewConfig();

    $exitCode = Artisan::call('dinsos:security-review:check');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('"ready": true')
        ->toContain('"critical_findings": 0')
        ->toContain('"evidence_configured": true')
        ->toContain('"npm_audit_completed_at": "2026-06-29"');
});

it('blocks production config when security review is missing', function () {
    setProdConfigForSecurityReviewCheck();
    setSecurityReviewConfig();

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_SECURITY_REVIEW_COMPLETED_AT')
        ->toContain('DINSOS_COMPOSER_AUDIT_COMPLETED_AT');
});
