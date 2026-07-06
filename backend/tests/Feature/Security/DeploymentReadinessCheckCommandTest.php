<?php

use Illuminate\Support\Facades\Artisan;

function setDeploymentConfig(array $overrides = []): void
{
    config()->set('dinsos.import_disk', $overrides['import_disk'] ?? 'local');
    unset($overrides['import_disk']);
    config()->set('dinsos.deployment', array_merge([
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
    ], $overrides));
}

function setReadyDeploymentConfig(array $overrides = []): void
{
    setReadyDeploymentCapacityConfig();
    setDeploymentConfig(array_merge([
        'import_disk' => 's3',
        'container_provider' => 'pdn-container-runtime',
        'image_registry' => 'ghcr-dinsos',
        'postgres_provider' => 'managed-postgres-id',
        'staging_base_url' => 'https://staging-dinsos.bontang.id',
        'container_boot_evidence' => 'deploy-container-boot-2026-06-29',
        'runtime_smoke_evidence' => 'deploy-runtime-smoke-2026-06-29',
        'queue_worker_evidence' => 'deploy-queue-worker-2026-06-29',
        'scheduler_evidence' => 'deploy-scheduler-2026-06-29',
        'r2_storage_evidence' => 'deploy-r2-storage-2026-06-29',
    ], $overrides));
}

function setReadyDeploymentCapacityConfig(): void
{
    config()->set('octane.server', 'frankenphp');
    config()->set('cache.default', 'redis');
    config()->set('queue.default', 'redis');
    config()->set('session.driver', 'redis');
    config()->set('dinsos.public_cache', ['ttl_seconds' => 60, 'edge_ttl_seconds' => 300, 'stale_ttl_seconds' => 60]);
    config()->set('dinsos.redis_runtime', ['evidence' => 'deploy-redis-2026-06-29']);
    config()->set('dinsos.db_pooler', ['provider' => 'pgbouncer', 'mode' => 'transaction', 'evidence' => 'deploy-pooler-2026-06-29']);
    config()->set('dinsos.capacity', readyDeploymentCapacityEvidence());
}

function readyDeploymentCapacityEvidence(): array
{
    return [
        'target_profile' => 'public_cached_10k_rps',
        'target_rps' => 10000,
        'cached_p95_ms' => 300,
        'origin_p95_ms' => 1000,
        'error_rate_max' => 0.001,
        'public_cache_rule' => 'deploy-cache-rule-2026-06-29',
        'load_test_evidence' => 'deploy-load-2026-06-29',
        'origin_smoke_evidence' => 'deploy-origin-2026-06-29',
        'db_explain_evidence' => 'deploy-explain-2026-06-29',
        'no_pii_evidence' => 'deploy-no-pii-2026-06-29',
        'no_cookie_evidence' => 'deploy-no-cookie-2026-06-29',
        'runbook' => base_path('../docs/runbooks/performance-capacity.md'),
    ];
}

it('fails deployment check when infra evidence is incomplete', function () {
    setDeploymentConfig();

    $exitCode = Artisan::call('dinsos:deployment:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_CONTAINER_PROVIDER')
        ->toContain('DINSOS_IMAGE_REGISTRY')
        ->toContain('DINSOS_POSTGRES_PROVIDER')
        ->toContain('DINSOS_STAGING_BASE_URL')
        ->toContain('DINSOS_IMPORT_DISK')
        ->toContain('DINSOS_CONTAINER_BOOT_EVIDENCE')
        ->toContain('DINSOS_RUNTIME_SMOKE_EVIDENCE')
        ->toContain('DINSOS_QUEUE_WORKER_EVIDENCE')
        ->toContain('DINSOS_SCHEDULER_EVIDENCE')
        ->toContain('DINSOS_R2_STORAGE_EVIDENCE')
        ->toContain('DINSOS_CAPACITY_LOAD_TEST_EVIDENCE');
});

it('rejects invalid deployment evidence without leaking values', function () {
    setReadyDeploymentConfig([
        'container_provider' => 'placeholder-provider-secret',
        'staging_base_url' => 'http://127.0.0.1:8000',
        'runbook' => base_path('../docs/missing-secret-deployment.md'),
    ]);

    $exitCode = Artisan::call('dinsos:deployment:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_CONTAINER_PROVIDER')
        ->toContain('DINSOS_STAGING_BASE_URL')
        ->toContain('DINSOS_DEPLOYMENT_RUNBOOK')
        ->not->toContain('placeholder-provider-secret')
        ->not->toContain('127.0.0.1')
        ->not->toContain('missing-secret-deployment');
});

it('rejects deployment evidence containing token or PII', function () {
    setReadyDeploymentConfig([
        'queue_worker_evidence' => 'https://evidence.example.test/run?token=secret-token',
        'scheduler_evidence' => 'review-nik-6472010101010001',
        'runtime_smoke_evidence' => 'runtime secret=secret-token',
    ]);

    $exitCode = Artisan::call('dinsos:deployment:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_QUEUE_WORKER_EVIDENCE')
        ->toContain('DINSOS_SCHEDULER_EVIDENCE')
        ->toContain('DINSOS_RUNTIME_SMOKE_EVIDENCE')
        ->not->toContain('secret-token')
        ->not->toContain('6472010101010001');
});

it('passes deployment check when staging evidence exists', function () {
    setReadyDeploymentConfig();

    $exitCode = Artisan::call('dinsos:deployment:check');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('"ready": true')
        ->toContain('"import_disk_is_s3": true')
        ->toContain('"runtime_smoke_evidence_configured": true')
        ->toContain('"capacity_gate_ready": true')
        ->toContain('"queue_worker_evidence_configured": true')
        ->toContain('"scheduler_evidence_configured": true');
});
