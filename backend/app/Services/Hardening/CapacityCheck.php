<?php

namespace App\Services\Hardening;

use App\Support\Security\EvidenceReferenceCheck;

class CapacityCheck
{
    public function report(): array
    {
        $failures = $this->failures();

        return [
            'ready' => $failures === [],
            'target_profile' => $this->targetProfileIsPublicCached(),
            'target_rps' => $this->targetRpsIsEnough(),
            'thresholds' => $this->thresholdsReady(),
            'octane_frankenphp' => $this->octaneFrankenphp(),
            'public_cache_ttl' => $this->publicCacheTtlReady(),
            'redis_runtime' => $this->redisRuntime(),
            'db_pooler' => $this->dbPoolerReady(),
            'runbook_exists' => $this->runbookExists(),
            'failures' => $failures,
        ];
    }

    public function failures(): array
    {
        return array_values(array_unique(array_filter([
            $this->targetProfileIsPublicCached() ? null : 'DINSOS_CAPACITY_TARGET_PROFILE',
            $this->targetRpsIsEnough() ? null : 'DINSOS_CAPACITY_TARGET_RPS',
            ...$this->thresholdFailures(),
            $this->octaneFrankenphp() ? null : 'OCTANE_SERVER',
            ...$this->publicCacheTtlFailures(),
            ...$this->redisFailures(),
            ...$this->dbPoolerFailures(),
            ...$this->capacityEvidenceFailures(),
            $this->runbookExists() ? null : 'DINSOS_CAPACITY_RUNBOOK',
        ])));
    }

    private function publicCacheTtlFailures(): array
    {
        return [
            $this->positiveInt('public_cache.ttl_seconds') ? null : 'DINSOS_PUBLIC_CACHE_TTL_SECONDS',
            $this->positiveInt('public_cache.edge_ttl_seconds') ? null : 'DINSOS_PUBLIC_CACHE_EDGE_TTL_SECONDS',
            $this->positiveInt('public_cache.stale_ttl_seconds') ? null : 'DINSOS_PUBLIC_CACHE_STALE_TTL_SECONDS',
            $this->edgeTtlCoversAppTtl() ? null : 'DINSOS_PUBLIC_CACHE_EDGE_TTL_SECONDS',
            $this->staleTtlWithinEdgeTtl() ? null : 'DINSOS_PUBLIC_CACHE_STALE_TTL_SECONDS',
        ];
    }

    private function publicCacheTtlReady(): bool
    {
        return array_values(array_filter($this->publicCacheTtlFailures())) === [];
    }

    private function thresholdFailures(): array
    {
        return [
            $this->positiveNumber('capacity.cached_p95_ms') ? null : 'DINSOS_CAPACITY_CACHED_P95_MS',
            $this->positiveNumber('capacity.origin_p95_ms') ? null : 'DINSOS_CAPACITY_ORIGIN_P95_MS',
            $this->ratio('capacity.error_rate_max') ? null : 'DINSOS_CAPACITY_ERROR_RATE_MAX',
        ];
    }

    private function thresholdsReady(): bool
    {
        return array_values(array_filter($this->thresholdFailures())) === [];
    }

    private function redisFailures(): array
    {
        return [
            config('cache.default') === 'redis' ? null : 'CACHE_STORE',
            config('queue.default') === 'redis' ? null : 'QUEUE_CONNECTION',
            config('session.driver') === 'redis' ? null : 'SESSION_DRIVER',
            $this->invalidText('redis_runtime.evidence', 'DINSOS_REDIS_EVIDENCE'),
            ...$this->evidenceFailures([['redis_runtime.evidence', 'DINSOS_REDIS_EVIDENCE']]),
        ];
    }

    private function dbPoolerFailures(): array
    {
        return [
            $this->invalidText('db_pooler.provider', 'DINSOS_DB_POOLER_PROVIDER'),
            $this->validPoolerMode() ? null : 'DINSOS_DB_POOLER_MODE',
            $this->invalidText('db_pooler.evidence', 'DINSOS_DB_POOLER_EVIDENCE'),
            ...$this->evidenceFailures([['db_pooler.evidence', 'DINSOS_DB_POOLER_EVIDENCE']]),
        ];
    }

    private function capacityEvidenceFailures(): array
    {
        $keys = [
            'public_cache_rule',
            'load_test_evidence',
            'origin_smoke_evidence',
            'db_explain_evidence',
            'no_pii_evidence',
            'no_cookie_evidence',
        ];

        return array_merge($this->invalidCapacityTexts($keys), $this->evidenceFailures($this->capacityRefs($keys)));
    }

    private function invalidCapacityTexts(array $keys): array
    {
        return array_map(fn (string $key) => $this->invalidText("capacity.$key", $this->envKey($key)), $keys);
    }

    private function capacityRefs(array $keys): array
    {
        return array_map(fn (string $key) => ["capacity.$key", $this->envKey($key)], $keys);
    }

    private function evidenceFailures(array $refs): array
    {
        return app(EvidenceReferenceCheck::class)->failures(array_map(
            fn (array $ref) => [$this->value($ref[0]), $ref[1]],
            $refs
        ));
    }

    private function targetProfileIsPublicCached(): bool
    {
        return $this->value('capacity.target_profile') === 'public_cached_10k_rps';
    }

    private function targetRpsIsEnough(): bool
    {
        return (int) $this->value('capacity.target_rps') >= 10000;
    }

    private function octaneFrankenphp(): bool
    {
        return class_exists(\Laravel\Octane\OctaneServiceProvider::class)
            && config('octane.server') === 'frankenphp'
            && defined('SIGINT');
    }

    private function redisRuntime(): bool
    {
        return array_values(array_filter($this->redisFailures())) === [];
    }

    private function dbPoolerReady(): bool
    {
        return array_values(array_filter($this->dbPoolerFailures())) === [];
    }

    private function validPoolerMode(): bool
    {
        return $this->value('db_pooler.mode') === 'transaction';
    }

    private function positiveInt(string $key): bool
    {
        return (int) $this->value($key) > 0;
    }

    private function positiveNumber(string $key): bool
    {
        $value = $this->value($key);

        return is_numeric($value) && (float) $value > 0;
    }

    private function ratio(string $key): bool
    {
        $value = $this->value($key);

        return is_numeric($value) && (float) $value >= 0 && (float) $value < 1;
    }

    private function edgeTtlCoversAppTtl(): bool
    {
        return (int) $this->value('public_cache.edge_ttl_seconds') >= (int) $this->value('public_cache.ttl_seconds');
    }

    private function staleTtlWithinEdgeTtl(): bool
    {
        return (int) $this->value('public_cache.stale_ttl_seconds') <= (int) $this->value('public_cache.edge_ttl_seconds');
    }

    private function invalidText(string $key, string $failure): ?string
    {
        return $this->validText($key) ? null : $failure;
    }

    private function validText(string $key): bool
    {
        $value = strtolower(trim((string) $this->value($key)));

        return $value !== '' && ! str_contains($value, 'tbd') && ! str_contains($value, 'placeholder');
    }

    private function runbookExists(): bool
    {
        return is_file($this->runbookPath());
    }

    private function runbookPath(): string
    {
        $path = trim((string) $this->value('capacity.runbook'));

        return str_starts_with($path, '/') ? $path : base_path('../'.$path);
    }

    private function envKey(string $key): string
    {
        return 'DINSOS_CAPACITY_'.strtoupper($key);
    }

    private function value(string $key): mixed
    {
        return config("dinsos.$key");
    }
}
