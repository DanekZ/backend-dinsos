<?php

use Illuminate\Support\Facades\Artisan;

function setCapacityConfig(array $overrides = []): void
{
    config()->set('octane.server', $overrides['octane_server'] ?? 'roadrunner');
    config()->set('cache.default', $overrides['cache'] ?? 'database');
    config()->set('queue.default', $overrides['queue'] ?? 'database');
    config()->set('session.driver', $overrides['session'] ?? 'database');
    config()->set('dinsos.capacity', capacityConfig($overrides['capacity'] ?? []));
    config()->set('dinsos.redis_runtime', redisRuntimeConfig($overrides['redis'] ?? []));
    config()->set('dinsos.db_pooler', dbPoolerConfig($overrides['db_pooler'] ?? []));
}

function setReadyCapacityConfig(array $overrides = []): void
{
    setCapacityConfig(array_merge([
        'octane_server' => 'frankenphp',
        'cache' => 'redis',
        'queue' => 'redis',
        'session' => 'redis',
        'capacity' => readyCapacityConfig(),
        'redis' => ['evidence' => 'cap-redis-2026-06-30'],
        'db_pooler' => readyDbPoolerConfig(),
    ], $overrides));
}

function setPublicCacheTtlConfig(int $ttl, int $edge, int $stale): void
{
    config()->set('dinsos.public_cache', [
        'ttl_seconds' => $ttl,
        'edge_ttl_seconds' => $edge,
        'stale_ttl_seconds' => $stale,
    ]);
}

function capacityConfig(array $overrides = []): array
{
    return array_merge([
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
    ], $overrides);
}

function readyCapacityConfig(array $overrides = []): array
{
    return capacityConfig(array_merge([
        'target_profile' => 'public_cached_10k_rps',
        'target_rps' => 10000,
        'cached_p95_ms' => 300,
        'origin_p95_ms' => 1000,
        'error_rate_max' => 0.001,
        'public_cache_rule' => 'cap-cache-rule-2026-06-30',
        'load_test_evidence' => 'cap-load-2026-06-30',
        'origin_smoke_evidence' => 'cap-origin-2026-06-30',
        'db_explain_evidence' => 'cap-explain-2026-06-30',
        'no_pii_evidence' => 'cap-no-pii-2026-06-30',
        'no_cookie_evidence' => 'cap-no-cookie-2026-06-30',
    ], $overrides));
}

function redisRuntimeConfig(array $overrides = []): array
{
    return array_merge(['evidence' => 'TBD_REDIS_EVIDENCE'], $overrides);
}

function dbPoolerConfig(array $overrides = []): array
{
    return array_merge([
        'provider' => 'TBD_DB_POOLER_PROVIDER',
        'mode' => 'TBD_DB_POOLER_MODE',
        'evidence' => 'TBD_DB_POOLER_EVIDENCE',
    ], $overrides);
}

function readyDbPoolerConfig(): array
{
    return ['provider' => 'pgbouncer-managed', 'mode' => 'transaction', 'evidence' => 'cap-pooler-2026-06-30'];
}

it('fails capacity check when runtime and evidence are incomplete', function () {
    setCapacityConfig();

    $exitCode = Artisan::call('dinsos:capacity:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_CAPACITY_TARGET_PROFILE')
        ->toContain('DINSOS_CAPACITY_TARGET_RPS')
        ->toContain('DINSOS_CAPACITY_CACHED_P95_MS')
        ->toContain('DINSOS_CAPACITY_ORIGIN_P95_MS')
        ->toContain('DINSOS_CAPACITY_ERROR_RATE_MAX')
        ->toContain('OCTANE_SERVER')
        ->toContain('CACHE_STORE')
        ->toContain('QUEUE_CONNECTION')
        ->toContain('SESSION_DRIVER')
        ->toContain('DINSOS_REDIS_EVIDENCE')
        ->toContain('DINSOS_DB_POOLER_PROVIDER')
        ->toContain('DINSOS_DB_POOLER_MODE')
        ->toContain('DINSOS_DB_POOLER_EVIDENCE')
        ->toContain('DINSOS_CAPACITY_PUBLIC_CACHE_RULE')
        ->toContain('DINSOS_CAPACITY_LOAD_TEST_EVIDENCE')
        ->toContain('DINSOS_CAPACITY_ORIGIN_SMOKE_EVIDENCE')
        ->toContain('DINSOS_CAPACITY_DB_EXPLAIN_EVIDENCE')
        ->toContain('DINSOS_CAPACITY_NO_PII_EVIDENCE')
        ->toContain('DINSOS_CAPACITY_NO_COOKIE_EVIDENCE');
});

it('rejects capacity evidence containing URL token or PII', function () {
    setReadyCapacityConfig(['capacity' => readyCapacityConfig([
        'public_cache_rule' => 'https://evidence.test/rule?token=secret-token',
        'db_explain_evidence' => 'explain-6472010101010001',
        'no_cookie_evidence' => 'headers cookie token=secret-token',
    ])]);

    $exitCode = Artisan::call('dinsos:capacity:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_CAPACITY_PUBLIC_CACHE_RULE')
        ->toContain('DINSOS_CAPACITY_DB_EXPLAIN_EVIDENCE')
        ->toContain('DINSOS_CAPACITY_NO_COOKIE_EVIDENCE')
        ->not->toContain('secret-token')
        ->not->toContain('6472010101010001');
});

it('rejects missing or invalid capacity thresholds', function () {
    setReadyCapacityConfig(['capacity' => readyCapacityConfig([
        'cached_p95_ms' => 0,
        'origin_p95_ms' => 'fast',
        'error_rate_max' => 1,
    ])]);

    $exitCode = Artisan::call('dinsos:capacity:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_CAPACITY_CACHED_P95_MS')
        ->toContain('DINSOS_CAPACITY_ORIGIN_P95_MS')
        ->toContain('DINSOS_CAPACITY_ERROR_RATE_MAX')
        ->toContain('"thresholds": false');
});

it('rejects invalid public cache ttl config', function () {
    setReadyCapacityConfig();
    setPublicCacheTtlConfig(0, -1, 0);

    $exitCode = Artisan::call('dinsos:capacity:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_PUBLIC_CACHE_TTL_SECONDS')
        ->toContain('DINSOS_PUBLIC_CACHE_EDGE_TTL_SECONDS')
        ->toContain('DINSOS_PUBLIC_CACHE_STALE_TTL_SECONDS')
        ->toContain('"public_cache_ttl": false');
});

it('requires transaction pooler mode for capacity claim', function () {
    setReadyCapacityConfig(['db_pooler' => [
        'provider' => 'pgbouncer-managed',
        'mode' => 'session',
        'evidence' => 'cap-pooler-2026-06-30',
    ]]);

    $exitCode = Artisan::call('dinsos:capacity:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_DB_POOLER_MODE')
        ->toContain('"db_pooler": false');
});

it('rejects public cache ttl ordering that weakens edge caching', function () {
    setReadyCapacityConfig();
    setPublicCacheTtlConfig(300, 60, 120);

    $exitCode = Artisan::call('dinsos:capacity:check');

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('DINSOS_PUBLIC_CACHE_EDGE_TTL_SECONDS')
        ->toContain('DINSOS_PUBLIC_CACHE_STALE_TTL_SECONDS')
        ->not->toContain('DINSOS_PUBLIC_CACHE_TTL_SECONDS');
});

it('passes capacity check when runtime and evidence are ready', function () {
    setReadyCapacityConfig();

    $exitCode = Artisan::call('dinsos:capacity:check');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('"ready": true')
        ->toContain('"thresholds": true')
        ->toContain('"octane_frankenphp": true')
        ->toContain('"public_cache_ttl": true')
        ->toContain('"redis_runtime": true')
        ->toContain('"db_pooler": true');
});
