<?php

namespace App\Services\Hardening;

use App\Support\Security\EvidenceReferenceCheck;
use DateTimeImmutable;

class BackupRestoreCheck
{
    public function report(): array
    {
        $failures = $this->failures();

        return [
            'dry_run' => true,
            'ready' => $failures === [],
            'provider_configured' => $this->validText('provider'),
            'encrypted' => $this->encrypted(),
            'schedule_configured' => $this->validText('schedule'),
            'retention_days' => $this->safeRetentionDays(),
            'restore_tested_at' => $this->safeRestoreTestedAt(),
            'restore_evidence_configured' => $this->validText('restore_evidence'),
            'runbook_exists' => $this->runbookExists(),
            'failures' => $failures,
        ];
    }

    public function failures(): array
    {
        return array_values(array_filter([
            $this->invalidText('provider', 'DINSOS_BACKUP_PROVIDER'),
            $this->encrypted() ? null : 'DINSOS_BACKUP_ENCRYPTED',
            $this->invalidText('schedule', 'DINSOS_BACKUP_SCHEDULE'),
            $this->safeRetentionDays() === null ? 'DINSOS_BACKUP_RETENTION_DAYS' : null,
            $this->safeRestoreTestedAt() === null ? 'DINSOS_BACKUP_RESTORE_TESTED_AT' : null,
            $this->invalidText('restore_evidence', 'DINSOS_BACKUP_RESTORE_EVIDENCE'),
            ...$this->evidenceFailures(),
            $this->runbookExists() ? null : 'DINSOS_BACKUP_RUNBOOK',
        ]));
    }

    private function evidenceFailures(): array
    {
        return app(EvidenceReferenceCheck::class)->failures([
            [$this->value('restore_evidence'), 'DINSOS_BACKUP_RESTORE_EVIDENCE'],
        ]);
    }

    private function encrypted(): bool
    {
        return filter_var($this->value('encrypted'), FILTER_VALIDATE_BOOL) === true;
    }

    private function safeRetentionDays(): ?int
    {
        $days = filter_var($this->value('retention_days'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return $days === false ? null : $days;
    }

    private function safeRestoreTestedAt(): ?string
    {
        $value = trim((string) $this->value('restore_tested_at'));
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value ? $value : null;
    }

    private function runbookExists(): bool
    {
        $path = $this->runbookPath();

        return $this->validText('runbook') && is_file($path);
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
        return config("dinsos.backup.$key");
    }
}
