<?php

use App\Services\Privacy\ProductionConfigCheck;
use Illuminate\Support\Facades\Artisan;

function setProdConfig(array $overrides = []): void
{
    config()->set(array_merge(prodConfigForCheck(), $overrides));
}

function prodConfigForCheck(): array
{
    return array_merge(
        coreProdConfigForCheck(),
        hardeningProdConfigForCheck(),
        capacityProdConfigForCheck(),
        ssoProdConfigForProdCheck(),
    );
}

function coreProdConfigForCheck(): array
{
    return [
        'app.env' => 'production',
        'app.debug' => false,
        'app.key' => 'base64:abcdefghijklmnopqrstuvwxyz1234567890ABCDE=',
        'database.connections.pgsql.password' => 'prod-db-password',
        'dinsos.pii_pepper' => str_repeat('p', 32),
        'dinsos.import_disk' => 'local',
        'dinsos.pdp' => readyPdpConfigForProdCheck(),
        'dinsos.privacy_notice' => finalPrivacyNoticeConfig(),
    ];
}

function hardeningProdConfigForCheck(): array
{
    return [
        'dinsos.backup' => readyBackupConfigForProdCheck(),
        'dinsos.monitoring' => readyMonitoringConfigForProdCheck(),
        'dinsos.captcha' => readyCaptchaConfigForProdCheck(),
        'dinsos.waf' => readyWafConfigForProdCheck(),
        'dinsos.security_review' => readySecurityReviewConfigForProdCheck(),
    ];
}

function ssoProdConfigForProdCheck(): array
{
    return [
        'sso.client_id' => 'dinsos-prod',
        'sso.client_secret' => 'prod-sso-secret',
        'sso.redirect_uri' => 'https://api.dinsos.example.test/api/auth/sso/callback',
        'sso.post_logout_redirect_uri' => 'https://dinsos.example.test/',
        'sso.spa_callback_url' => 'https://dinsos.example.test/auth/sso/callback',
        'sso.backchannel_logout_uri' => 'https://api.dinsos.example.test/api/auth/sso/backchannel',
        'sso.production' => readySsoProductionConfigForProdCheck(),
    ];
}

function capacityProdConfigForCheck(): array
{
    return [
        'octane.server' => 'frankenphp',
        'cache.default' => 'redis',
        'queue.default' => 'redis',
        'session.driver' => 'redis',
        'dinsos.capacity' => readyCapacityConfigForProdCheck(),
        'dinsos.redis_runtime' => ['evidence' => 'redis-evidence-2026-06-30'],
        'dinsos.db_pooler' => readyDbPoolerConfigForProdCheck(),
    ];
}

function readyCapacityConfigForProdCheck(): array
{
    return [
        'target_profile' => 'public_cached_10k_rps',
        'target_rps' => 10000,
        'cached_p95_ms' => 300,
        'origin_p95_ms' => 1000,
        'error_rate_max' => 0.001,
        'public_cache_rule' => 'cache-rule-evidence-2026-06-30',
        'load_test_evidence' => 'load-test-evidence-2026-06-30',
        'origin_smoke_evidence' => 'origin-smoke-evidence-2026-06-30',
        'db_explain_evidence' => 'db-explain-evidence-2026-06-30',
        'no_pii_evidence' => 'no-pii-evidence-2026-06-30',
        'no_cookie_evidence' => 'no-cookie-evidence-2026-06-30',
        'runbook' => base_path('../docs/runbooks/performance-capacity.md'),
    ];
}

function readyDbPoolerConfigForProdCheck(): array
{
    return ['provider' => 'pgbouncer-managed', 'mode' => 'transaction', 'evidence' => 'pooler-evidence-2026-06-30'];
}

function readyBackupConfigForProdCheck(): array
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

function readyMonitoringConfigForProdCheck(): array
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

function readyCaptchaConfigForProdCheck(): array
{
    return [
        'enabled' => true,
        'provider' => 'turnstile',
        'site_key' => 'prod-turnstile-site',
        'secret' => 'prod-turnstile-secret',
        'test_bypass_token' => '',
    ];
}

function readySecurityReviewConfigForProdCheck(): array
{
    return [
        'completed_at' => '2026-06-29',
        'critical_findings' => 0,
        'high_findings' => 0,
        'composer_audit_completed_at' => '2026-06-29',
        'npm_audit_completed_at' => '2026-06-29',
        'evidence' => 'security-review-evidence-2026-06-29',
        'runbook' => base_path('../docs/runbooks/security-review.md'),
    ];
}

function readyWafConfigForProdCheck(): array
{
    return [
        'enabled' => true,
        'provider' => 'cloudflare',
        'public_api_rule' => 'cf-public-api-rate-limit',
        'check_status_rule' => 'cf-check-status-rate-limit',
        'tested_at' => '2026-06-29',
        'evidence' => 'waf-evidence-2026-06-29',
        'runbook' => base_path('../docs/runbooks/cloudflare-waf.md'),
    ];
}

function readySsoProductionConfigForProdCheck(): array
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
        'runbook' => base_path('../docs/runbooks/sso-production.md'),
    ];
}

function readyPdpConfigForProdCheck(): array
{
    return [
        'dpo_contact' => 'dpo@dinsos.example.test',
        'legal_basis' => 'SK pemrosesan data bansos final',
        'retention' => readyPdpRetentionConfigForProdCheck(),
        'audit_access' => ['interval' => 'bulanan', 'owner' => 'sekretariat'],
        'secret_store' => ['provider' => 'managed-secret-store', 'rotation_owner' => 'ops-dinsos'],
        'residency' => [
            'compute_region' => 'Indonesia',
            'database_region' => 'Indonesia',
            'object_storage_region' => 'Indonesia',
            'evidence' => 'PDN-evidence-2026-06-29',
        ],
        'data_right' => ['sla_days' => 14, 'owner' => 'layanan-dinsos'],
    ];
}

function readyPdpRetentionConfigForProdCheck(): array
{
    return [
        'master_penerima' => 'sesuai keputusan retensi DinSos',
        'penyaluran' => 'sesuai keputusan retensi DinSos',
        'import' => 'sesuai keputusan retensi DinSos',
        'audit' => 'sesuai keputusan retensi DinSos',
        'backup' => 'sesuai keputusan retensi DinSos',
    ];
}

function badPdpOperationalConfigForProdCheck(): array
{
    return [
        'dpo_contact' => 'TBD_DINSOS_DPO_CONTACT',
        'retention' => ['master_penerima' => 'TBD_RETENSI_MASTER_PENERIMA'],
        'audit_access' => ['interval' => 'TBD_AUDIT_ACCESS_INTERVAL'],
        'secret_store' => ['provider' => 'TBD_SECRET_STORE_PROVIDER'],
        'residency' => ['evidence' => 'TBD_PDN_EVIDENCE'],
        'data_right' => ['sla_days' => '', 'owner' => 'TBD_DATA_RIGHT_OWNER'],
    ];
}

function finalPrivacyNoticeConfig(): array
{
    return [
        'version' => 'pdp-2026-06-28',
        'portal' => ['Pemberitahuan privasi final sudah disetujui DinSos.'],
        'binding' => ['Saya memahami pemberitahuan privasi final DinSos.'],
    ];
}

function forcedLocalReadinessOverrides(): array
{
    return [
        'app.env' => 'local',
        'sso.client_id' => '',
        'sso.client_secret' => '',
        'dinsos.monitoring' => [
            'provider' => 'TBD_MONITORING_PROVIDER',
            'error_tracking_enabled' => false,
            'uptime_monitor_url' => '',
            'alert_channel' => '',
            'tested_at' => null,
            'evidence' => 'TBD_MONITORING_EVIDENCE',
            'runbook' => base_path('../docs/runbooks/monitoring.md'),
        ],
    ];
}

it('fails production config check when required secrets are empty', function () {
    setProdConfig([
        'app.key' => '',
        'database.connections.pgsql.password' => '',
        'dinsos.pii_pepper' => '',
        'sso.client_secret' => '',
    ]);

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('APP_KEY')
        ->toContain('DB_PASSWORD')
        ->toContain('DINSOS_PII_PEPPER')
        ->toContain('SSO_CLIENT_SECRET')
        ->not->toContain('prod-sso-secret');
});

it('fails production config check when placeholders are used', function () {
    setProdConfig(['sso.client_secret' => 'change_me']);

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('SSO_CLIENT_SECRET');
});

it('fails production config check when s3 import storage config is incomplete', function () {
    setProdConfig([
        'dinsos.import_disk' => 's3',
        'filesystems.disks.s3.key' => 'prod-object-key',
        'filesystems.disks.s3.secret' => 'prod-object-secret',
        'filesystems.disks.s3.region' => '',
        'filesystems.disks.s3.bucket' => 'prod-object-bucket',
        'filesystems.disks.s3.endpoint' => '',
    ]);

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('AWS_DEFAULT_REGION')
        ->toContain('AWS_ENDPOINT')
        ->not->toContain('prod-object-secret');
});

it('fails production config check when s3 import storage uses placeholders', function () {
    setProdConfig([
        'dinsos.import_disk' => 's3',
        'filesystems.disks.s3.key' => 'prod-object-key',
        'filesystems.disks.s3.secret' => 'prod-object-secret',
        'filesystems.disks.s3.region' => 'ap-southeast-3',
        'filesystems.disks.s3.bucket' => 'change_me',
        'filesystems.disks.s3.endpoint' => 'https://placeholder.example.test',
    ]);

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('AWS_BUCKET')
        ->toContain('AWS_ENDPOINT')
        ->not->toContain('placeholder.example.test');
});

it('fails production config check when debug mode is enabled without leaking values', function () {
    setProdConfig([
        'app.debug' => true,
        'app.key' => 'base64:secret-app-key-value',
        'database.connections.pgsql.password' => 'secret-db-password',
        'sso.client_secret' => 'secret-sso-client',
    ]);

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('APP_DEBUG')
        ->not->toContain('secret-app-key-value')
        ->not->toContain('secret-db-password')
        ->not->toContain('secret-sso-client');
});

it('fails production config check when privacy notice is draft or TBD', function () {
    setProdConfig(['dinsos.privacy_notice' => [
        'version' => 'draft-pdp-2026-06',
        'portal' => ['Kontak pelindungan data: TBD_DINSOS_DPO_CONTACT.'],
        'binding' => ['Draft binding notice.'],
    ]]);

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('PRIVACY_NOTICE')
        ->not->toContain('TBD_DINSOS_DPO_CONTACT');
});

it('fails production config check when privacy notice text is incomplete', function () {
    setProdConfig(['dinsos.privacy_notice' => [
        'version' => 'pdp-2026-06-28',
        'portal' => ['Pemberitahuan privasi final.'],
        'binding' => [],
    ]]);

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('PRIVACY_NOTICE');
});

it('fails production config check when monitoring controls are missing', function () {
    setProdConfig(['dinsos.monitoring' => [
        'provider' => 'TBD_MONITORING_PROVIDER',
        'error_tracking_enabled' => false,
        'uptime_monitor_url' => '',
        'alert_channel' => '',
        'tested_at' => null,
        'runbook' => base_path('../docs/runbooks/monitoring.md'),
    ]]);

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_MONITORING_PROVIDER')
        ->toContain('DINSOS_ERROR_TRACKING_ENABLED')
        ->toContain('DINSOS_UPTIME_MONITOR_URL');
});

it('fails production config check when captcha controls are missing', function () {
    setProdConfig(['dinsos.captcha' => [
        'enabled' => false,
        'provider' => 'TBD_CAPTCHA_PROVIDER',
        'site_key' => '',
        'secret' => '',
        'test_bypass_token' => '',
    ]]);

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_CAPTCHA_ENABLED')
        ->toContain('DINSOS_CAPTCHA_PROVIDER')
        ->toContain('DINSOS_CAPTCHA_SECRET');
});

it('fails production config check when waf controls are missing', function () {
    setProdConfig(['dinsos.waf' => [
        'enabled' => false,
        'provider' => 'TBD_WAF_PROVIDER',
        'public_api_rule' => '',
        'check_status_rule' => '',
        'tested_at' => null,
        'runbook' => base_path('../docs/runbooks/cloudflare-waf.md'),
    ]]);

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_WAF_ENABLED')
        ->toContain('DINSOS_WAF_PROVIDER')
        ->toContain('DINSOS_WAF_PUBLIC_API_RULE');
});

it('fails production config check when sso production evidence is missing', function () {
    setProdConfig([
        'sso.redirect_uri' => 'http://127.0.0.1:8000/api/auth/sso/callback',
        'sso.production' => [
            'staff_client_registered' => false,
            'api_audience' => 'TBD_SSO_API_AUDIENCE',
            'web_origin' => 'http://localhost:5173',
            'cors_allowed_origins' => '',
        ],
    ]);

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('SSO_REDIRECT_URI')
        ->toContain('SSO_PROD_STAFF_CLIENT_REGISTERED')
        ->toContain('SSO_API_AUDIENCE');
});

it('fails production config check when PDP operational controls are missing', function () {
    setProdConfig(['dinsos.pdp' => badPdpOperationalConfigForProdCheck()]);

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_PDP_DPO_CONTACT')
        ->toContain('DINSOS_RETENSI_MASTER_PENERIMA')
        ->toContain('DINSOS_AUDIT_ACCESS_INTERVAL')
        ->toContain('DINSOS_SECRET_STORE_PROVIDER')
        ->toContain('DINSOS_PDN_EVIDENCE')
        ->toContain('DINSOS_DATA_RIGHT_SLA_DAYS')
        ->not->toContain('TBD_DINSOS_DPO_CONTACT');
});

it('fails production config check when evidence refs contain token or PII', function () {
    setProdConfig([
        'dinsos.monitoring.evidence' => 'https://evidence.example.test/alert?token=secret-token',
        'dinsos.pdp.residency.evidence' => 'pdn-nik-6472010101010001',
    ]);

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_MONITORING_EVIDENCE')
        ->toContain('DINSOS_PDN_EVIDENCE')
        ->not->toContain('secret-token')
        ->not->toContain('6472010101010001');
});

it('passes production config check when required config is set', function () {
    setProdConfig();

    $exitCode = Artisan::call('dinsos:prod-config-check');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('Production config OK.');
});

it('can force production readiness checks from local env', function () {
    setProdConfig(forcedLocalReadinessOverrides());
    $exitCode = Artisan::call('dinsos:prod-config-check', ['--force' => true]);
    $failures = app(ProductionConfigCheck::class)->failures(true);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_MONITORING_PROVIDER')
        ->toContain('DINSOS_ERROR_TRACKING_ENABLED')
        ->and(array_count_values($failures)['SSO_CLIENT_ID'])->toBe(1);
});
