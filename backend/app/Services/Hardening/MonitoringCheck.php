<?php

namespace App\Services\Hardening;

use App\Support\Security\EvidenceReferenceCheck;
use DateTimeImmutable;

class MonitoringCheck
{
    public function report(): array
    {
        $failures = $this->failures();

        return [
            'dry_run' => true,
            'ready' => $failures === [],
            'provider_configured' => $this->validText('provider'),
            'error_tracking_enabled' => $this->enabled('error_tracking_enabled'),
            'uptime_monitor_configured' => $this->validUrl('uptime_monitor_url'),
            'alert_channel_configured' => $this->validText('alert_channel'),
            'tested_at' => $this->safeTestedAt(),
            'evidence_configured' => $this->validText('evidence'),
            'runbook_exists' => $this->runbookExists(),
            'failures' => $failures,
        ];
    }

    public function failures(): array
    {
        return array_values(array_filter([
            $this->invalidText('provider', 'DINSOS_MONITORING_PROVIDER'),
            $this->enabled('error_tracking_enabled') ? null : 'DINSOS_ERROR_TRACKING_ENABLED',
            $this->validUrl('uptime_monitor_url') ? null : 'DINSOS_UPTIME_MONITOR_URL',
            $this->invalidText('alert_channel', 'DINSOS_ALERT_CHANNEL'),
            $this->safeTestedAt() === null ? 'DINSOS_MONITORING_TESTED_AT' : null,
            $this->invalidText('evidence', 'DINSOS_MONITORING_EVIDENCE'),
            ...$this->evidenceFailures(),
            $this->runbookExists() ? null : 'DINSOS_MONITORING_RUNBOOK',
        ]));
    }

    private function evidenceFailures(): array
    {
        return app(EvidenceReferenceCheck::class)->failures([
            [$this->value('evidence'), 'DINSOS_MONITORING_EVIDENCE'],
        ]);
    }

    private function enabled(string $key): bool
    {
        return filter_var($this->value($key), FILTER_VALIDATE_BOOL) === true;
    }

    private function safeTestedAt(): ?string
    {
        $value = trim((string) $this->value('tested_at'));
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value ? $value : null;
    }

    private function runbookExists(): bool
    {
        return $this->validText('runbook') && is_file($this->runbookPath());
    }

    private function runbookPath(): string
    {
        $path = trim((string) $this->value('runbook'));

        return str_starts_with($path, '/') ? $path : base_path('../'.$path);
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

    private function validUrl(string $key): bool
    {
        $value = strtolower(trim((string) $this->value($key)));

        return filter_var($value, FILTER_VALIDATE_URL) !== false
            && ! str_contains($value, 'tbd')
            && ! str_contains($value, 'placeholder');
    }

    private function value(string $key): mixed
    {
        return config("dinsos.monitoring.$key");
    }
}
