<?php

namespace App\Services\Hardening;

use Illuminate\Support\Facades\Http;
use Throwable;

class PublicApiSmoke
{
    private const SENSITIVE_KEY_PARTS = ['nik', 'no_kk', 'alamat', 'token', 'password', 'secret'];

    public function report(string $baseUrl, int $requests, int $maxMs, int $warmups = 1): array
    {
        $failures = $this->inputFailures($baseUrl, $requests, $maxMs, $warmups);

        if ($failures !== []) {
            return $this->reportPayload(false, $requests, $maxMs, $warmups, [], $failures);
        }

        $checks = $this->checks($baseUrl, $requests, $maxMs, $warmups);
        $failures = array_values(array_filter(array_column($checks, 'failure')));

        return $this->reportPayload($failures === [], $requests, $maxMs, $warmups, $checks, $failures);
    }

    private function checks(string $baseUrl, int $requests, int $maxMs, int $warmups): array
    {
        return array_map(
            fn (string $path) => $this->checkEndpoint($baseUrl, $path, $requests, $maxMs, $warmups),
            $this->endpoints()
        );
    }

    private function checkEndpoint(string $baseUrl, string $path, int $requests, int $maxMs, int $warmups): array
    {
        $warmupAttempts = $this->attempts($baseUrl, $path, $warmups);
        $attempts = $this->attempts($baseUrl, $path, $requests);
        $allAttempts = array_merge($warmupAttempts, $attempts);

        return $this->endpointPayload($path, $attempts, $this->failure($path, $allAttempts, $attempts, $maxMs));
    }

    private function attempts(string $baseUrl, string $path, int $count): array
    {
        if ($count === 0) {
            return [];
        }

        return array_map(fn (int $_) => $this->request($baseUrl, $path), range(1, $count));
    }

    private function request(string $baseUrl, string $path): array
    {
        $started = microtime(true);

        try {
            $response = Http::timeout(5)->acceptJson()->get(rtrim($baseUrl, '/').$path);
            return [
                'status' => $response->status(),
                'ms' => $this->elapsedMs($started),
                'json_content_type' => $this->isJsonContentType($response->header('Content-Type')),
                'valid_body' => $this->validBody($response->body()),
                'sensitive_body' => $this->sensitiveBody($response->body()),
            ];
        } catch (Throwable) {
            return $this->failedRequest($started);
        }
    }

    private function failure(string $path, array $allAttempts, array $measuredAttempts, int $maxMs): ?string
    {
        if (array_filter($allAttempts, fn (array $attempt) => $attempt['status'] < 200 || $attempt['status'] >= 300)) {
            return $path.':STATUS';
        }

        if (array_filter($allAttempts, fn (array $attempt) => ! $attempt['json_content_type'])) {
            return $path.':CONTENT_TYPE';
        }

        if (array_filter($allAttempts, fn (array $attempt) => $attempt['sensitive_body'])) {
            return $path.':SENSITIVE_BODY';
        }

        if (array_filter($allAttempts, fn (array $attempt) => ! $attempt['valid_body'])) {
            return $path.':BODY_CONTRACT';
        }

        return max(array_column($measuredAttempts, 'ms') ?: [0]) > $maxMs ? $path.':SLOW' : null;
    }

    private function endpointPayload(string $path, array $attempts, ?string $failure): array
    {
        return [
            'path' => $path,
            'requests' => count($attempts),
            'max_ms' => max(array_column($attempts, 'ms') ?: [0]),
            'failure' => $failure,
        ];
    }

    private function reportPayload(bool $ready, int $requests, int $maxMs, int $warmups, array $endpoints, array $failures): array
    {
        return [
            'ready' => $ready,
            'requests' => $requests,
            'warmups' => $warmups,
            'max_ms' => $maxMs,
            'endpoints' => $endpoints,
            'failures' => $failures,
        ];
    }

    private function inputFailures(string $baseUrl, int $requests, int $maxMs, int $warmups): array
    {
        return array_values(array_filter([
            filter_var($baseUrl, FILTER_VALIDATE_URL) === false ? 'SMOKE_BASE_URL' : null,
            $requests < 1 ? 'SMOKE_REQUESTS' : null,
            $maxMs < 1 ? 'SMOKE_MAX_MS' : null,
            $warmups < 0 ? 'SMOKE_WARMUPS' : null,
        ]));
    }

    private function elapsedMs(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }

    private function validBody(string $body): bool
    {
        $decoded = json_decode($body, true);

        return is_array($decoded) && array_key_exists('data', $decoded);
    }

    private function failedRequest(float $started): array
    {
        return [
            'status' => 0,
            'ms' => $this->elapsedMs($started),
            'json_content_type' => false,
            'valid_body' => false,
            'sensitive_body' => false,
        ];
    }

    private function isJsonContentType(?string $contentType): bool
    {
        return str_contains(strtolower((string) $contentType), 'json');
    }

    private function sensitiveBody(string $body): bool
    {
        $decoded = json_decode($body, true);

        return preg_match('/\b\d{16}\b/', $body) === 1
            || (is_array($decoded) && $this->hasSensitiveKey($decoded));
    }

    private function hasSensitiveKey(array $value): bool
    {
        foreach ($value as $key => $item) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                return true;
            }
            if (is_array($item) && $this->hasSensitiveKey($item)) {
                return true;
            }
        }

        return false;
    }

    private function isSensitiveKey(string $key): bool
    {
        foreach (self::SENSITIVE_KEY_PARTS as $part) {
            if (str_contains(strtolower($key), $part)) {
                return true;
            }
        }

        return false;
    }

    public function endpoints(): array
    {
        return [
            '/api/public/dashboard',
            '/api/public/privacy-notice',
            '/api/public/desil',
            '/api/public/difabel',
        ];
    }
}
