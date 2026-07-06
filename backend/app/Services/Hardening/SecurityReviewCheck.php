<?php

namespace App\Services\Hardening;

use App\Support\Security\EvidenceReferenceCheck;
use DateTimeImmutable;

class SecurityReviewCheck
{
    public function report(): array
    {
        $failures = $this->failures();

        return [
            'dry_run' => true,
            'ready' => $failures === [],
            'completed_at' => $this->safeDate('completed_at'),
            'critical_findings' => $this->zeroCount('critical_findings'),
            'high_findings' => $this->zeroCount('high_findings'),
            'composer_audit_completed_at' => $this->safeDate('composer_audit_completed_at'),
            'npm_audit_completed_at' => $this->safeDate('npm_audit_completed_at'),
            'evidence_configured' => $this->validText('evidence'),
            'runbook_exists' => $this->runbookExists(),
            'failures' => $failures,
        ];
    }

    public function failures(): array
    {
        return array_values(array_filter([
            $this->safeDate('completed_at') ? null : 'DINSOS_SECURITY_REVIEW_COMPLETED_AT',
            $this->zeroCount('critical_findings') === 0 ? null : 'DINSOS_SECURITY_REVIEW_CRITICAL_FINDINGS',
            $this->zeroCount('high_findings') === 0 ? null : 'DINSOS_SECURITY_REVIEW_HIGH_FINDINGS',
            $this->safeDate('composer_audit_completed_at') ? null : 'DINSOS_COMPOSER_AUDIT_COMPLETED_AT',
            $this->safeDate('npm_audit_completed_at') ? null : 'DINSOS_NPM_AUDIT_COMPLETED_AT',
            $this->validText('evidence') ? null : 'DINSOS_SECURITY_REVIEW_EVIDENCE',
            ...$this->evidenceFailures(),
            $this->runbookExists() ? null : 'DINSOS_SECURITY_REVIEW_RUNBOOK',
        ]));
    }

    private function evidenceFailures(): array
    {
        return app(EvidenceReferenceCheck::class)->failures([
            [$this->value('evidence'), 'DINSOS_SECURITY_REVIEW_EVIDENCE'],
        ]);
    }

    private function safeDate(string $key): ?string
    {
        $value = trim((string) $this->value($key));
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value ? $value : null;
    }

    private function zeroCount(string $key): ?int
    {
        $count = filter_var($this->value($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return $count === false ? null : $count;
    }

    private function runbookExists(): bool
    {
        return is_file($this->runbookPath());
    }

    private function runbookPath(): string
    {
        $path = trim((string) $this->value('runbook'));

        return str_starts_with($path, '/') ? $path : base_path('../'.$path);
    }

    private function validText(string $key): bool
    {
        $value = strtolower(trim((string) $this->value($key)));

        return $value !== '' && ! str_contains($value, 'tbd') && ! str_contains($value, 'placeholder');
    }

    private function value(string $key): mixed
    {
        return config("dinsos.security_review.$key");
    }
}
