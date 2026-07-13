<?php

return [

    /*
    |--------------------------------------------------------------------------
    | PII Pepper
    |--------------------------------------------------------------------------
    |
    | Secret string mixed into the deterministic HMAC-SHA256 used to build
    | the nik_hash lookup column. Must stay stable for the lifetime of the
    | data; rotating it invalidates every existing nik_hash.
    |
    */

    'pii_pepper' => env('DINSOS_PII_PEPPER'),
    'import_disk' => env('DINSOS_IMPORT_DISK', env('FILESYSTEM_DISK', 'local')),
    'public_cache' => [
        'ttl_seconds' => (int) env('DINSOS_PUBLIC_CACHE_TTL_SECONDS', 60),
        'edge_ttl_seconds' => (int) env('DINSOS_PUBLIC_CACHE_EDGE_TTL_SECONDS', 300),
        'stale_ttl_seconds' => (int) env('DINSOS_PUBLIC_CACHE_STALE_TTL_SECONDS', 60),
    ],
    'capacity' => [
        'target_profile' => env('DINSOS_CAPACITY_TARGET_PROFILE', 'public_cached_10k_rps'),
        'target_rps' => (int) env('DINSOS_CAPACITY_TARGET_RPS', 10000),
        'cached_p95_ms' => env('DINSOS_CAPACITY_CACHED_P95_MS'),
        'origin_p95_ms' => env('DINSOS_CAPACITY_ORIGIN_P95_MS'),
        'error_rate_max' => env('DINSOS_CAPACITY_ERROR_RATE_MAX'),
        'public_cache_rule' => env('DINSOS_CAPACITY_PUBLIC_CACHE_RULE', 'TBD_CAPACITY_PUBLIC_CACHE_RULE'),
        'load_test_evidence' => env('DINSOS_CAPACITY_LOAD_TEST_EVIDENCE', 'TBD_CAPACITY_LOAD_TEST_EVIDENCE'),
        'origin_smoke_evidence' => env('DINSOS_CAPACITY_ORIGIN_SMOKE_EVIDENCE', 'TBD_CAPACITY_ORIGIN_SMOKE_EVIDENCE'),
        'db_explain_evidence' => env('DINSOS_CAPACITY_DB_EXPLAIN_EVIDENCE', 'TBD_CAPACITY_DB_EXPLAIN_EVIDENCE'),
        'no_pii_evidence' => env('DINSOS_CAPACITY_NO_PII_EVIDENCE', 'TBD_CAPACITY_NO_PII_EVIDENCE'),
        'no_cookie_evidence' => env('DINSOS_CAPACITY_NO_COOKIE_EVIDENCE', 'TBD_CAPACITY_NO_COOKIE_EVIDENCE'),
        'runbook' => env('DINSOS_CAPACITY_RUNBOOK', base_path('../docs/runbooks/performance-capacity.md')),
    ],
    'redis_runtime' => [
        'evidence' => env('DINSOS_REDIS_EVIDENCE', 'TBD_REDIS_EVIDENCE'),
    ],
    'db_pooler' => [
        'provider' => env('DINSOS_DB_POOLER_PROVIDER', 'TBD_DB_POOLER_PROVIDER'),
        'mode' => env('DINSOS_DB_POOLER_MODE', 'TBD_DB_POOLER_MODE'),
        'evidence' => env('DINSOS_DB_POOLER_EVIDENCE', 'TBD_DB_POOLER_EVIDENCE'),
    ],
    'deployment' => [
        'container_provider' => env('DINSOS_CONTAINER_PROVIDER', 'TBD_CONTAINER_PROVIDER'),
        'image_registry' => env('DINSOS_IMAGE_REGISTRY', 'TBD_IMAGE_REGISTRY'),
        'postgres_provider' => env('DINSOS_POSTGRES_PROVIDER', 'TBD_POSTGRES_PROVIDER'),
        'staging_base_url' => env('DINSOS_STAGING_BASE_URL', 'TBD_STAGING_BASE_URL'),
        'container_boot_evidence' => env('DINSOS_CONTAINER_BOOT_EVIDENCE', 'TBD_CONTAINER_BOOT_EVIDENCE'),
        'runtime_smoke_evidence' => env('DINSOS_RUNTIME_SMOKE_EVIDENCE', 'TBD_RUNTIME_SMOKE_EVIDENCE'),
        'queue_worker_evidence' => env('DINSOS_QUEUE_WORKER_EVIDENCE', 'TBD_QUEUE_WORKER_EVIDENCE'),
        'scheduler_evidence' => env('DINSOS_SCHEDULER_EVIDENCE', 'TBD_SCHEDULER_EVIDENCE'),
        'r2_storage_evidence' => env('DINSOS_R2_STORAGE_EVIDENCE', 'TBD_R2_STORAGE_EVIDENCE'),
        'runbook' => env('DINSOS_DEPLOYMENT_RUNBOOK', base_path('../docs/phases/03-deployment-infra.md')),
    ],
    'backup' => [
        'provider' => env('DINSOS_BACKUP_PROVIDER', 'TBD_BACKUP_PROVIDER'),
        'encrypted' => env('DINSOS_BACKUP_ENCRYPTED', false),
        'schedule' => env('DINSOS_BACKUP_SCHEDULE'),
        'retention_days' => env('DINSOS_BACKUP_RETENTION_DAYS'),
        'restore_tested_at' => env('DINSOS_BACKUP_RESTORE_TESTED_AT'),
        'restore_evidence' => env('DINSOS_BACKUP_RESTORE_EVIDENCE'),
        'runbook' => env('DINSOS_BACKUP_RUNBOOK', base_path('../docs/runbooks/backup-restore.md')),
    ],
    'monitoring' => [
        'provider' => env('DINSOS_MONITORING_PROVIDER', 'TBD_MONITORING_PROVIDER'),
        'error_tracking_enabled' => env('DINSOS_ERROR_TRACKING_ENABLED', false),
        'uptime_monitor_url' => env('DINSOS_UPTIME_MONITOR_URL'),
        'alert_channel' => env('DINSOS_ALERT_CHANNEL'),
        'tested_at' => env('DINSOS_MONITORING_TESTED_AT'),
        'evidence' => env('DINSOS_MONITORING_EVIDENCE'),
        'runbook' => env('DINSOS_MONITORING_RUNBOOK', base_path('../docs/runbooks/monitoring.md')),
    ],
    'captcha' => [
        'enabled' => env('DINSOS_CAPTCHA_ENABLED', false),
        'provider' => env('DINSOS_CAPTCHA_PROVIDER', 'TBD_CAPTCHA_PROVIDER'),
        'site_key' => env('DINSOS_CAPTCHA_SITE_KEY'),
        'secret' => env('DINSOS_CAPTCHA_SECRET'),
        'test_bypass_token' => env('DINSOS_CAPTCHA_TEST_BYPASS_TOKEN', 'test-captcha-token'),
    ],
    'waf' => [
        'enabled' => env('DINSOS_WAF_ENABLED', false),
        'provider' => env('DINSOS_WAF_PROVIDER', 'TBD_WAF_PROVIDER'),
        'public_api_rule' => env('DINSOS_WAF_PUBLIC_API_RULE'),
        'check_status_rule' => env('DINSOS_WAF_CHECK_STATUS_RULE'),
        'tested_at' => env('DINSOS_WAF_TESTED_AT'),
        'evidence' => env('DINSOS_WAF_EVIDENCE'),
        'runbook' => env('DINSOS_WAF_RUNBOOK', base_path('../docs/runbooks/cloudflare-waf.md')),
    ],
    'security_review' => [
        'completed_at' => env('DINSOS_SECURITY_REVIEW_COMPLETED_AT'),
        'critical_findings' => env('DINSOS_SECURITY_REVIEW_CRITICAL_FINDINGS'),
        'high_findings' => env('DINSOS_SECURITY_REVIEW_HIGH_FINDINGS'),
        'composer_audit_completed_at' => env('DINSOS_COMPOSER_AUDIT_COMPLETED_AT'),
        'npm_audit_completed_at' => env('DINSOS_NPM_AUDIT_COMPLETED_AT'),
        'evidence' => env('DINSOS_SECURITY_REVIEW_EVIDENCE'),
        'runbook' => env('DINSOS_SECURITY_REVIEW_RUNBOOK', base_path('../docs/runbooks/security-review.md')),
    ],
    'go_live' => [
        'cutover_evidence' => env('DINSOS_CUTOVER_EVIDENCE', 'TBD_CUTOVER_EVIDENCE'),
        'rollback_evidence' => env('DINSOS_ROLLBACK_EVIDENCE', 'TBD_ROLLBACK_EVIDENCE'),
        'prod_smoke_evidence' => env('DINSOS_PROD_SMOKE_EVIDENCE', 'TBD_PROD_SMOKE_EVIDENCE'),
        'data_onboarding_evidence' => env('DINSOS_DATA_ONBOARDING_EVIDENCE', 'TBD_DATA_ONBOARDING_EVIDENCE'),
        'evidence_template' => env('DINSOS_GOLIVE_EVIDENCE_TEMPLATE', base_path('../docs/evidence-templates/phase07-go-live.md')),
    ],
    'pdp' => [
        'dpo_contact' => env('DINSOS_PDP_DPO_CONTACT', 'TBD_DINSOS_DPO_CONTACT'),
        'legal_basis' => env('DINSOS_PDP_LEGAL_BASIS', 'TBD_PDP_LEGAL_BASIS'),
        'retention' => [
            'master_penerima' => env('DINSOS_RETENSI_MASTER_PENERIMA', 'TBD_RETENSI_MASTER_PENERIMA'),
            'penyaluran' => env('DINSOS_RETENSI_PENYALURAN', 'TBD_RETENSI_PENYALURAN'),
            'import' => env('DINSOS_RETENSI_IMPORT', 'TBD_RETENSI_IMPORT'),
            'audit' => env('DINSOS_RETENSI_AUDIT', 'TBD_RETENSI_AUDIT'),
            'backup' => env('DINSOS_RETENSI_BACKUP', 'TBD_RETENSI_BACKUP'),
        ],
        'audit_access' => [
            'interval' => env('DINSOS_AUDIT_ACCESS_INTERVAL', 'TBD_AUDIT_ACCESS_INTERVAL'),
            'owner' => env('DINSOS_AUDIT_ACCESS_OWNER', 'TBD_AUDIT_ACCESS_OWNER'),
        ],
        'secret_store' => [
            'provider' => env('DINSOS_SECRET_STORE_PROVIDER', 'TBD_SECRET_STORE_PROVIDER'),
            'rotation_owner' => env('DINSOS_SECRET_ROTATION_OWNER', 'TBD_SECRET_ROTATION_OWNER'),
        ],
        'residency' => [
            'compute_region' => env('DINSOS_PDN_COMPUTE_REGION', 'TBD_PDN_COMPUTE_REGION'),
            'database_region' => env('DINSOS_PDN_DATABASE_REGION', 'TBD_PDN_DATABASE_REGION'),
            'object_storage_region' => env('DINSOS_PDN_OBJECT_STORAGE_REGION', 'TBD_PDN_OBJECT_STORAGE_REGION'),
            'evidence' => env('DINSOS_PDN_EVIDENCE', 'TBD_PDN_EVIDENCE'),
        ],
        'data_right' => [
            'sla_days' => env('DINSOS_DATA_RIGHT_SLA_DAYS'),
            'owner' => env('DINSOS_DATA_RIGHT_OWNER', 'TBD_DATA_RIGHT_OWNER'),
        ],
    ],
    'privacy_notice' => [
        'version' => 'draft-pdp-2026-06',
        'portal' => [
            'Data pada portal ini ditampilkan untuk transparansi penyaluran bantuan sosial, desil, dan data difabel Kota Bontang.',
            'Data publik disamarkan atau diagregasi agar NIK, No.KK, alamat, dan detail individu tidak terbuka.',
            'Untuk fitur cek status warga, sistem memproses data pribadi yang diperlukan untuk mencocokkan identitas penerima dan menampilkan data milik warga tersebut.',
            'Dasar pemrosesan, kontak, dan alur hak subjek data mengikuti kebijakan DinSos Kota Bontang.',
            'Kontak pelindungan data: TBD_DINSOS_DPO_CONTACT.',
        ],
        'binding' => [
            'Saya memahami bahwa DinSos Kota Bontang memproses data pribadi saya untuk verifikasi identitas, cek status bantuan sosial, dan layanan terkait.',
            'Saya dapat mengajukan akses, koreksi, atau keberatan melalui kanal resmi DinSos.',
        ],
    ],

    // Upper bound for a single disbursement nominal (F-007). 0 disables the
    // ceiling. Consumed by the Store/Update requests and the import validator.
    'disbursement_max_nominal' => (int) env('DINSOS_DISBURSEMENT_MAX_NOMINAL', 100_000_000),

    // Let StagingUserSeeder run even under APP_ENV=production. Set true ONLY on a
    // staging box that mirrors the production env; default false keeps prod safe.
    'seed_staging_users' => (bool) env('DINSOS_SEED_STAGING_USERS', false),

];
