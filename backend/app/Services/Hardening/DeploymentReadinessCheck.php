<?php

namespace App\Services\Hardening;

use App\Support\Security\EvidenceReferenceCheck;

class DeploymentReadinessCheck
{
    public function report(): array
    {
        $failures = $this->failures();

        return array_merge([
            'dry_run' => true,
            'ready' => $failures === [],
        ], $this->deploymentStatus(), [
            'capacity_gate_ready' => $this->capacityFailures() === [],
            'runbook_exists' => $this->runbookExists(),
            'failures' => $failures,
        ]);
    }

    private function deploymentStatus(): array
    {
        return [
            'container_provider_configured' => $this->validText('container_provider'),
            'image_registry_configured' => $this->validText('image_registry'),
            'postgres_provider_configured' => $this->validText('postgres_provider'),
            'staging_base_url_public_https' => $this->validPublicHttpsUrl('staging_base_url'),
            'import_disk_is_s3' => $this->importDiskIsS3(),
            'container_boot_evidence_configured' => $this->validText('container_boot_evidence'),
            'runtime_smoke_evidence_configured' => $this->validText('runtime_smoke_evidence'),
            'queue_worker_evidence_configured' => $this->validText('queue_worker_evidence'),
            'scheduler_evidence_configured' => $this->validText('scheduler_evidence'),
            'r2_storage_evidence_configured' => $this->validText('r2_storage_evidence'),
        ];
    }

    public function failures(): array
    {
        return array_values(array_unique(array_filter([
            $this->invalidText('container_provider', 'DINSOS_CONTAINER_PROVIDER'),
            $this->invalidText('image_registry', 'DINSOS_IMAGE_REGISTRY'),
            $this->invalidText('postgres_provider', 'DINSOS_POSTGRES_PROVIDER'),
            $this->validPublicHttpsUrl('staging_base_url') ? null : 'DINSOS_STAGING_BASE_URL',
            $this->importDiskIsS3() ? null : 'DINSOS_IMPORT_DISK',
            $this->invalidText('container_boot_evidence', 'DINSOS_CONTAINER_BOOT_EVIDENCE'),
            $this->invalidText('runtime_smoke_evidence', 'DINSOS_RUNTIME_SMOKE_EVIDENCE'),
            $this->invalidText('queue_worker_evidence', 'DINSOS_QUEUE_WORKER_EVIDENCE'),
            $this->invalidText('scheduler_evidence', 'DINSOS_SCHEDULER_EVIDENCE'),
            $this->invalidText('r2_storage_evidence', 'DINSOS_R2_STORAGE_EVIDENCE'),
            ...$this->evidenceFailures(),
            ...$this->capacityFailures(),
            $this->runbookExists() ? null : 'DINSOS_DEPLOYMENT_RUNBOOK',
        ])));
    }

    private function evidenceFailures(): array
    {
        return app(EvidenceReferenceCheck::class)->failures([
            [$this->value('container_boot_evidence'), 'DINSOS_CONTAINER_BOOT_EVIDENCE'],
            [$this->value('runtime_smoke_evidence'), 'DINSOS_RUNTIME_SMOKE_EVIDENCE'],
            [$this->value('queue_worker_evidence'), 'DINSOS_QUEUE_WORKER_EVIDENCE'],
            [$this->value('scheduler_evidence'), 'DINSOS_SCHEDULER_EVIDENCE'],
            [$this->value('r2_storage_evidence'), 'DINSOS_R2_STORAGE_EVIDENCE'],
        ]);
    }

    private function capacityFailures(): array
    {
        return app(CapacityCheck::class)->failures();
    }

    private function importDiskIsS3(): bool
    {
        return config('dinsos.import_disk') === 's3';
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

    private function validPublicHttpsUrl(string $key): bool
    {
        $value = trim((string) $this->value($key));
        $parts = parse_url($value);

        if (! $this->validText($key) || ($parts['scheme'] ?? '') !== 'https') {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));

        return $this->publicHost($host);
    }

    private function publicHost(string $host): bool
    {
        if ($host === '' || $host === 'localhost') {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return str_contains($host, '.') && ! preg_match('/\.(test|local|localhost|invalid|example)$/', $host);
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

    private function value(string $key): mixed
    {
        return config("dinsos.deployment.$key");
    }
}
