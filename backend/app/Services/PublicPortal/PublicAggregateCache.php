<?php

namespace App\Services\PublicPortal;

use Closure;
use Illuminate\Support\Facades\Cache;

class PublicAggregateCache
{
    private const KEYS = ['dashboard', 'desil', 'difabel', 'privacy_notice', 'public_aggregate_pdf'];

    public function remember(string $key, Closure $callback): mixed
    {
        $this->assertKnownKey($key);

        return Cache::remember($this->key($key), $this->ttl(), $callback);
    }

    public function forgetAll(): void
    {
        foreach (self::KEYS as $key) {
            Cache::forget($this->key($key));
        }
    }

    public function cacheControl(): string
    {
        return sprintf('public, max-age=%d, s-maxage=%d, stale-while-revalidate=%d',
            $this->ttl(), $this->edgeTtl(), $this->staleTtl());
    }

    private function key(string $key): string
    {
        return 'dinsos:public:'.$key;
    }

    private function assertKnownKey(string $key): void
    {
        if (! in_array($key, self::KEYS, true)) {
            throw new \InvalidArgumentException('Unknown public aggregate cache key.');
        }
    }

    private function ttl(): int
    {
        return (int) config('dinsos.public_cache.ttl_seconds', 60);
    }

    private function edgeTtl(): int
    {
        return (int) config('dinsos.public_cache.edge_ttl_seconds', 300);
    }

    private function staleTtl(): int
    {
        return (int) config('dinsos.public_cache.stale_ttl_seconds', 60);
    }
}
