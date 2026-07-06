<?php

use Illuminate\Support\Facades\Artisan;

function releaseGateOutputKeys(string $output): array
{
    preg_match_all('/\b[A-Z][A-Z0-9_]{2,}\b/', $output, $matches);

    return array_values(array_unique($matches[0]));
}

function releaseGateRun(string $command, array $params = []): array
{
    $exitCode = Artisan::call($command, $params);

    return [$exitCode, Artisan::output()];
}

it('keeps deployment gate blocker keys stable', function () {
    releaseGateSetBadDeploymentConfig();

    [$exitCode, $output] = releaseGateRun('dinsos:deployment:check');

    expect($exitCode)->toBe(1)
        ->and(releaseGateOutputKeys($output))->toBe(releaseGateDeploymentBlockers())
        ->and($output)->not->toContain('TBD_');
});

it('keeps capacity gate blocker keys stable', function () {
    config()->set(releaseGateBadCapacityConfig());

    [$exitCode, $output] = releaseGateRun('dinsos:capacity:check');

    expect($exitCode)->toBe(1)
        ->and(releaseGateOutputKeys($output))->toBe(releaseGateCapacityBlockers())
        ->and($output)->not->toContain('TBD_');
});

function releaseGateSetBadDeploymentConfig(): void
{
    config()->set('dinsos.import_disk', 'local');
    config()->set('dinsos.deployment', releaseGateBadDeploymentConfig());
    config()->set(releaseGateBadCapacityConfig());
}

function releaseGateBadDeploymentConfig(): array
{
    return [
        'container_provider' => 'TBD_CONTAINER_PROVIDER',
        'image_registry' => 'TBD_IMAGE_REGISTRY',
        'postgres_provider' => 'TBD_POSTGRES_PROVIDER',
        'staging_base_url' => 'TBD_STAGING_BASE_URL',
        'container_boot_evidence' => 'TBD_CONTAINER_BOOT_EVIDENCE',
        'runtime_smoke_evidence' => 'TBD_RUNTIME_SMOKE_EVIDENCE',
        'queue_worker_evidence' => 'TBD_QUEUE_WORKER_EVIDENCE',
        'scheduler_evidence' => 'TBD_SCHEDULER_EVIDENCE',
        'r2_storage_evidence' => 'TBD_R2_STORAGE_EVIDENCE',
        'runbook' => base_path('../docs/phases/03-deployment-infra.md'),
    ];
}

function releaseGateDeploymentBlockers(): array
{
    return array_merge([
        'DINSOS_CONTAINER_PROVIDER',
        'DINSOS_IMAGE_REGISTRY',
        'DINSOS_POSTGRES_PROVIDER',
        'DINSOS_STAGING_BASE_URL',
        'DINSOS_IMPORT_DISK',
        'DINSOS_CONTAINER_BOOT_EVIDENCE',
        'DINSOS_RUNTIME_SMOKE_EVIDENCE',
        'DINSOS_QUEUE_WORKER_EVIDENCE',
        'DINSOS_SCHEDULER_EVIDENCE',
        'DINSOS_R2_STORAGE_EVIDENCE',
    ], releaseGateCapacityBlockers());
}

it('keeps production config gate blocker keys stable', function () {
    config()->set(releaseGateBadProductionConfig());

    [$exitCode, $output] = releaseGateRun('dinsos:prod-config-check', ['--force' => true]);

    expect($exitCode)->toBe(1)
        ->and(releaseGateOutputKeys($output))->toBe(releaseGateProductionBlockers())
        ->and($output)->not->toContain('TBD_');
});

it('keeps go-live gate blocker keys stable', function () {
    config()->set('dinsos.go_live', [
        'cutover_evidence' => 'TBD_CUTOVER_EVIDENCE',
        'rollback_evidence' => 'TBD_ROLLBACK_EVIDENCE',
        'prod_smoke_evidence' => 'TBD_PROD_SMOKE_EVIDENCE',
        'data_onboarding_evidence' => 'TBD_DATA_ONBOARDING_EVIDENCE',
        'evidence_template' => base_path('../docs/evidence-templates/phase07-go-live.md'),
    ]);

    [$exitCode, $output] = releaseGateRun('dinsos:go-live:check');

    expect($exitCode)->toBe(1)
        ->and(releaseGateOutputKeys($output))->toBe([
            'DINSOS_CUTOVER_EVIDENCE',
            'DINSOS_ROLLBACK_EVIDENCE',
            'DINSOS_PROD_SMOKE_EVIDENCE',
            'DINSOS_DATA_ONBOARDING_EVIDENCE',
        ])
        ->and($output)->not->toContain('TBD_');
});

function releaseGateBadProductionConfig(): array
{
    return array_merge(
        releaseGateBadCoreConfig(),
        releaseGateBadHardeningConfig(),
        releaseGateBadCapacityConfig(),
        releaseGateBadSsoConfig(),
        releaseGateBadPdpConfig(),
    );
}

function releaseGateBadCoreConfig(): array
{
    return [
        'app.env' => 'local',
        'app.debug' => true,
        'app.key' => '',
        'database.connections.pgsql.password' => '',
        'dinsos.pii_pepper' => '',
        'dinsos.import_disk' => 'local',
        'dinsos.privacy_notice' => ['version' => 'draft', 'portal' => ['Draft'], 'binding' => ['Draft']],
    ];
}

function releaseGateBadHardeningConfig(): array
{
    return [
        'dinsos.backup' => releaseGateBadBackupConfig(),
        'dinsos.monitoring' => releaseGateBadMonitoringConfig(),
        'dinsos.captcha' => releaseGateBadCaptchaConfig(),
        'dinsos.waf' => releaseGateBadWafConfig(),
        'dinsos.security_review' => releaseGateBadSecurityReviewConfig(),
    ];
}

function releaseGateBadBackupConfig(): array
{
    return [
        'provider' => 'TBD_BACKUP_PROVIDER',
        'encrypted' => false,
        'schedule' => '',
        'retention_days' => null,
        'restore_tested_at' => null,
        'restore_evidence' => 'TBD_BACKUP_RESTORE_EVIDENCE',
        'runbook' => base_path('../docs/runbooks/backup-restore.md'),
    ];
}

function releaseGateBadMonitoringConfig(): array
{
    return [
        'provider' => 'TBD_MONITORING_PROVIDER',
        'error_tracking_enabled' => false,
        'uptime_monitor_url' => '',
        'alert_channel' => '',
        'tested_at' => null,
        'evidence' => 'TBD_MONITORING_EVIDENCE',
        'runbook' => base_path('../docs/runbooks/monitoring.md'),
    ];
}

function releaseGateBadCaptchaConfig(): array
{
    return [
        'enabled' => false,
        'provider' => 'TBD_CAPTCHA_PROVIDER',
        'site_key' => '',
        'secret' => '',
        'test_bypass_token' => '',
    ];
}

function releaseGateBadWafConfig(): array
{
    return [
        'enabled' => false,
        'provider' => 'TBD_WAF_PROVIDER',
        'public_api_rule' => '',
        'check_status_rule' => '',
        'tested_at' => null,
        'evidence' => 'TBD_WAF_EVIDENCE',
        'runbook' => base_path('../docs/runbooks/cloudflare-waf.md'),
    ];
}

function releaseGateBadSecurityReviewConfig(): array
{
    return [
        'completed_at' => null,
        'critical_findings' => null,
        'high_findings' => null,
        'composer_audit_completed_at' => null,
        'npm_audit_completed_at' => null,
        'evidence' => 'TBD_SECURITY_REVIEW_EVIDENCE',
        'runbook' => base_path('../docs/runbooks/security-review.md'),
    ];
}

function releaseGateBadCapacityConfig(): array
{
    return [
        'octane.server' => 'roadrunner',
        'cache.default' => 'database',
        'queue.default' => 'database',
        'session.driver' => 'database',
        'dinsos.public_cache' => ['ttl_seconds' => 0, 'edge_ttl_seconds' => -1, 'stale_ttl_seconds' => 0],
        'dinsos.capacity' => releaseGateBadCapacityEvidenceConfig(),
        'dinsos.redis_runtime' => ['evidence' => 'TBD_REDIS_EVIDENCE'],
        'dinsos.db_pooler' => releaseGateBadDbPoolerConfig(),
    ];
}

function releaseGateBadCapacityEvidenceConfig(): array
{
    return [
        'target_profile' => 'wrong',
        'target_rps' => 9999,
        'cached_p95_ms' => null,
        'origin_p95_ms' => null,
        'error_rate_max' => null,
        'public_cache_rule' => 'TBD_CAPACITY_PUBLIC_CACHE_RULE',
        'load_test_evidence' => 'TBD_CAPACITY_LOAD_TEST_EVIDENCE',
        'origin_smoke_evidence' => 'TBD_CAPACITY_ORIGIN_SMOKE_EVIDENCE',
        'db_explain_evidence' => 'TBD_CAPACITY_DB_EXPLAIN_EVIDENCE',
        'no_pii_evidence' => 'TBD_CAPACITY_NO_PII_EVIDENCE',
        'no_cookie_evidence' => 'TBD_CAPACITY_NO_COOKIE_EVIDENCE',
        'runbook' => base_path('../docs/runbooks/performance-capacity.md'),
    ];
}

function releaseGateBadDbPoolerConfig(): array
{
    return ['provider' => 'TBD_DB_POOLER_PROVIDER', 'mode' => 'TBD_DB_POOLER_MODE', 'evidence' => 'TBD_DB_POOLER_EVIDENCE'];
}

function releaseGateBadSsoConfig(): array
{
    return [
        'sso.client_id' => '',
        'sso.client_secret' => '',
        'sso.redirect_uri' => 'http://127.0.0.1:8000/api/auth/sso/callback',
        'sso.post_logout_redirect_uri' => 'http://localhost:5173/',
        'sso.spa_callback_url' => 'http://localhost:5173/auth/sso/callback',
        'sso.backchannel_logout_uri' => 'http://127.0.0.1:8000/api/auth/sso/backchannel',
        'sso.production' => releaseGateBadSsoEvidenceConfig(),
    ];
}

function releaseGateBadSsoEvidenceConfig(): array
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

function releaseGateBadPdpConfig(): array
{
    return [
        'dinsos.pdp' => [
            'dpo_contact' => 'TBD_DINSOS_DPO_CONTACT',
            'legal_basis' => 'TBD_PDP_LEGAL_BASIS',
            'retention' => releaseGateBadRetentionConfig(),
            'audit_access' => ['interval' => 'TBD_AUDIT_ACCESS_INTERVAL', 'owner' => 'TBD_AUDIT_ACCESS_OWNER'],
            'secret_store' => ['provider' => 'TBD_SECRET_STORE_PROVIDER', 'rotation_owner' => 'TBD_SECRET_ROTATION_OWNER'],
            'residency' => releaseGateBadResidencyConfig(),
            'data_right' => ['sla_days' => null, 'owner' => 'TBD_DATA_RIGHT_OWNER'],
        ],
    ];
}

function releaseGateBadRetentionConfig(): array
{
    return [
        'master_penerima' => 'TBD_RETENSI_MASTER_PENERIMA',
        'penyaluran' => 'TBD_RETENSI_PENYALURAN',
        'import' => 'TBD_RETENSI_IMPORT',
        'audit' => 'TBD_RETENSI_AUDIT',
        'backup' => 'TBD_RETENSI_BACKUP',
    ];
}

function releaseGateBadResidencyConfig(): array
{
    return [
        'compute_region' => 'TBD_PDN_COMPUTE_REGION',
        'database_region' => 'TBD_PDN_DATABASE_REGION',
        'object_storage_region' => 'TBD_PDN_OBJECT_STORAGE_REGION',
        'evidence' => 'TBD_PDN_EVIDENCE',
    ];
}

function releaseGateProductionBlockers(): array
{
    return array_merge(
        releaseGateCoreBlockers(),
        releaseGateHardeningBlockers(),
        releaseGateCapacityBlockers(),
        releaseGateSsoBlockers(),
        releaseGatePdpBlockers(),
        ['APP_DEBUG', 'PRIVACY_NOTICE'],
    );
}

function releaseGateCapacityBlockers(): array
{
    return array_merge(
        ['DINSOS_CAPACITY_TARGET_PROFILE', 'DINSOS_CAPACITY_TARGET_RPS', 'DINSOS_CAPACITY_CACHED_P95_MS', 'DINSOS_CAPACITY_ORIGIN_P95_MS', 'DINSOS_CAPACITY_ERROR_RATE_MAX', 'OCTANE_SERVER'],
        ['DINSOS_PUBLIC_CACHE_TTL_SECONDS', 'DINSOS_PUBLIC_CACHE_EDGE_TTL_SECONDS', 'DINSOS_PUBLIC_CACHE_STALE_TTL_SECONDS'],
        ['CACHE_STORE', 'QUEUE_CONNECTION', 'SESSION_DRIVER', 'DINSOS_REDIS_EVIDENCE'],
        ['DINSOS_DB_POOLER_PROVIDER', 'DINSOS_DB_POOLER_MODE', 'DINSOS_DB_POOLER_EVIDENCE'],
        ['DINSOS_CAPACITY_PUBLIC_CACHE_RULE', 'DINSOS_CAPACITY_LOAD_TEST_EVIDENCE', 'DINSOS_CAPACITY_ORIGIN_SMOKE_EVIDENCE', 'DINSOS_CAPACITY_DB_EXPLAIN_EVIDENCE', 'DINSOS_CAPACITY_NO_PII_EVIDENCE', 'DINSOS_CAPACITY_NO_COOKIE_EVIDENCE'],
    );
}

function releaseGateCoreBlockers(): array
{
    return [
        'APP_KEY',
        'DB_PASSWORD',
        'DINSOS_PII_PEPPER',
        'SSO_CLIENT_ID',
        'SSO_CLIENT_SECRET',
    ];
}

function releaseGateHardeningBlockers(): array
{
    return array_merge(
        releaseGateBackupBlockers(),
        releaseGateMonitoringBlockers(),
        releaseGateCaptchaBlockers(),
        releaseGateWafBlockers(),
        releaseGateSecurityReviewBlockers(),
    );
}

function releaseGateBackupBlockers(): array
{
    return [
        'DINSOS_BACKUP_PROVIDER',
        'DINSOS_BACKUP_ENCRYPTED',
        'DINSOS_BACKUP_SCHEDULE',
        'DINSOS_BACKUP_RETENTION_DAYS',
        'DINSOS_BACKUP_RESTORE_TESTED_AT',
        'DINSOS_BACKUP_RESTORE_EVIDENCE',
    ];
}

function releaseGateMonitoringBlockers(): array
{
    return [
        'DINSOS_MONITORING_PROVIDER',
        'DINSOS_ERROR_TRACKING_ENABLED',
        'DINSOS_UPTIME_MONITOR_URL',
        'DINSOS_ALERT_CHANNEL',
        'DINSOS_MONITORING_TESTED_AT',
        'DINSOS_MONITORING_EVIDENCE',
    ];
}

function releaseGateCaptchaBlockers(): array
{
    return [
        'DINSOS_CAPTCHA_ENABLED',
        'DINSOS_CAPTCHA_PROVIDER',
        'DINSOS_CAPTCHA_SECRET',
        'DINSOS_CAPTCHA_SITE_KEY',
    ];
}

function releaseGateWafBlockers(): array
{
    return [
        'DINSOS_WAF_ENABLED',
        'DINSOS_WAF_PROVIDER',
        'DINSOS_WAF_PUBLIC_API_RULE',
        'DINSOS_WAF_CHECK_STATUS_RULE',
        'DINSOS_WAF_TESTED_AT',
        'DINSOS_WAF_EVIDENCE',
    ];
}

function releaseGateSecurityReviewBlockers(): array
{
    return [
        'DINSOS_SECURITY_REVIEW_COMPLETED_AT',
        'DINSOS_SECURITY_REVIEW_CRITICAL_FINDINGS',
        'DINSOS_SECURITY_REVIEW_HIGH_FINDINGS',
        'DINSOS_COMPOSER_AUDIT_COMPLETED_AT',
        'DINSOS_NPM_AUDIT_COMPLETED_AT',
        'DINSOS_SECURITY_REVIEW_EVIDENCE',
    ];
}

function releaseGateSsoBlockers(): array
{
    return [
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
    ];
}

function releaseGatePdpBlockers(): array
{
    return array_merge(releaseGatePdpPolicyBlockers(), releaseGatePdpOperationalBlockers());
}

function releaseGatePdpPolicyBlockers(): array
{
    return [
        'DINSOS_PDP_DPO_CONTACT',
        'DINSOS_PDP_LEGAL_BASIS',
        'DINSOS_RETENSI_MASTER_PENERIMA',
        'DINSOS_RETENSI_PENYALURAN',
        'DINSOS_RETENSI_IMPORT',
        'DINSOS_RETENSI_AUDIT',
        'DINSOS_RETENSI_BACKUP',
        'DINSOS_AUDIT_ACCESS_INTERVAL',
    ];
}

function releaseGatePdpOperationalBlockers(): array
{
    return [
        'DINSOS_AUDIT_ACCESS_OWNER',
        'DINSOS_SECRET_STORE_PROVIDER',
        'DINSOS_SECRET_ROTATION_OWNER',
        'DINSOS_PDN_COMPUTE_REGION',
        'DINSOS_PDN_DATABASE_REGION',
        'DINSOS_PDN_OBJECT_STORAGE_REGION',
        'DINSOS_PDN_EVIDENCE',
        'DINSOS_DATA_RIGHT_OWNER',
        'DINSOS_DATA_RIGHT_SLA_DAYS',
    ];
}
