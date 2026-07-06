<?php

namespace App\Support\Logging;

use Illuminate\Log\Logger as LaravelLogger;
use Monolog\Logger as MonologLogger;
use Monolog\LogRecord;

class RedactSensitiveLogData
{
    private const MASK = '[REDACTED]';

    private const SENSITIVE_KEYS = [
        'actor_nik', 'authorization', 'callback_url', 'client_secret', 'code',
        'id_token', 'logout_token', 'nik', 'no_kk', 'password', 'pin',
        'redirect_uri', 'refresh_token', 'token', 'url',
    ];

    private const MESSAGE_PATTERNS = [
        '/https?:\/\/\S*callback\S*/i' => '[REDACTED_CALLBACK_URL]',
        '/\b\d{16}\b/' => '[REDACTED_NIK]',
        '/Bearer\s+[A-Za-z0-9._~+\/=-]+/i' => 'Bearer [REDACTED]',
        '/([?&](?:code|state|token|access_token|id_token|refresh_token|logout_token|client_secret|pin|password)=)[^&\s]+/i' => '$1[REDACTED]',
        '/\b[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\b/' => '[REDACTED_JWT]',
    ];

    public function __invoke(LaravelLogger $logger): void
    {
        $monolog = $logger->getLogger();

        if ($monolog instanceof MonologLogger) {
            $monolog->pushProcessor(fn (LogRecord $record): LogRecord => $this->redactRecord($record));
        }
    }

    private function redactRecord(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->redactString($record->message),
            context: $this->redactValue($record->context),
            extra: $this->redactValue($record->extra),
        );
    }

    private function redactValue(mixed $value): mixed
    {
        return match (true) {
            is_array($value) => $this->redactArray($value),
            is_string($value) => $this->redactString($value),
            default => $value,
        };
    }

    private function redactArray(array $value): array
    {
        foreach ($value as $key => $item) {
            $value[$key] = $this->isSensitiveKey($key)
                ? self::MASK
                : $this->redactValue($item);
        }

        return $value;
    }

    private function isSensitiveKey(string|int $key): bool
    {
        $key = strtolower((string) $key);

        return in_array($key, self::SENSITIVE_KEYS, true)
            || str_contains($key, 'secret')
            || str_contains($key, 'token')
            || str_contains($key, 'password');
    }

    private function redactString(string $value): string
    {
        foreach (self::MESSAGE_PATTERNS as $pattern => $replacement) {
            $value = (string) preg_replace($pattern, $replacement, $value);
        }

        return $value;
    }
}
