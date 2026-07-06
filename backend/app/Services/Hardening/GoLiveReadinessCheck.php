<?php

namespace App\Services\Hardening;

use App\Support\Security\EvidenceReferenceCheck;

class GoLiveReadinessCheck
{
    public function report(): array
    {
        $failures = $this->failures();

        return [
            'dry_run' => true,
            'ready' => $failures === [],
            'cutover_evidence_configured' => $this->validText('cutover_evidence'),
            'rollback_evidence_configured' => $this->validText('rollback_evidence'),
            'prod_smoke_evidence_configured' => $this->validText('prod_smoke_evidence'),
            'data_onboarding_evidence_configured' => $this->validText('data_onboarding_evidence'),
            'template_exists' => $this->templateExists(),
            'failures' => $failures,
        ];
    }

    public function failures(): array
    {
        return array_values(array_filter([
            $this->invalidText('cutover_evidence', 'DINSOS_CUTOVER_EVIDENCE'),
            $this->invalidText('rollback_evidence', 'DINSOS_ROLLBACK_EVIDENCE'),
            $this->invalidText('prod_smoke_evidence', 'DINSOS_PROD_SMOKE_EVIDENCE'),
            $this->invalidText('data_onboarding_evidence', 'DINSOS_DATA_ONBOARDING_EVIDENCE'),
            ...$this->evidenceFailures(),
            $this->templateExists() ? null : 'DINSOS_GOLIVE_EVIDENCE_TEMPLATE',
        ]));
    }

    private function evidenceFailures(): array
    {
        return app(EvidenceReferenceCheck::class)->failures([
            [$this->value('cutover_evidence'), 'DINSOS_CUTOVER_EVIDENCE'],
            [$this->value('rollback_evidence'), 'DINSOS_ROLLBACK_EVIDENCE'],
            [$this->value('prod_smoke_evidence'), 'DINSOS_PROD_SMOKE_EVIDENCE'],
            [$this->value('data_onboarding_evidence'), 'DINSOS_DATA_ONBOARDING_EVIDENCE'],
        ]);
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

    private function templateExists(): bool
    {
        return $this->validText('evidence_template') && is_file($this->templatePath());
    }

    private function templatePath(): string
    {
        $path = trim((string) $this->value('evidence_template'));

        return str_starts_with($path, '/') ? $path : base_path('../'.$path);
    }

    private function value(string $key): mixed
    {
        return config("dinsos.go_live.$key");
    }
}
