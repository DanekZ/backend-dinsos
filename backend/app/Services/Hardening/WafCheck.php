<?php

namespace App\Services\Hardening;

use App\Support\Security\EvidenceReferenceCheck;
use DateTimeImmutable;

class WafCheck
{
    public function report(): array
    {
        $failures = $this->failures();

        return [
            'dry_run' => true,
            'ready' => $failures === [],
            'enabled' => $this->enabled(),
            'provider_cloudflare' => $this->cloudflare(),
            'public_api_rule_configured' => $this->validText('public_api_rule'),
            'check_status_rule_configured' => $this->validText('check_status_rule'),
            'tested_at' => $this->safeDate('tested_at'),
            'evidence_configured' => $this->validText('evidence'),
            'runbook_exists' => $this->runbookExists(),
            'failures' => $failures,
        ];
    }

    public function failures(): array
    {
        return array_values(array_filter([
            $this->enabled() ? null : 'DINSOS_WAF_ENABLED',
            $this->cloudflare() ? null : 'DINSOS_WAF_PROVIDER',
            $this->invalidText('public_api_rule', 'DINSOS_WAF_PUBLIC_API_RULE'),
            $this->invalidText('check_status_rule', 'DINSOS_WAF_CHECK_STATUS_RULE'),
            $this->safeDate('tested_at') === null ? 'DINSOS_WAF_TESTED_AT' : null,
            $this->invalidText('evidence', 'DINSOS_WAF_EVIDENCE'),
            ...$this->evidenceFailures(),
            $this->runbookExists() ? null : 'DINSOS_WAF_RUNBOOK',
        ]));
    }

    private function evidenceFailures(): array
    {
        return app(EvidenceReferenceCheck::class)->failures([
            [$this->value('evidence'), 'DINSOS_WAF_EVIDENCE'],
        ]);
    }

    private function enabled(): bool
    {
        return filter_var($this->value('enabled'), FILTER_VALIDATE_BOOL) === true;
    }

    private function cloudflare(): bool
    {
        return strtolower(trim((string) $this->value('provider'))) === 'cloudflare';
    }

    private function safeDate(string $key): ?string
    {
        $value = trim((string) $this->value($key));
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

    private function value(string $key): mixed
    {
        return config("dinsos.waf.$key");
    }
}
