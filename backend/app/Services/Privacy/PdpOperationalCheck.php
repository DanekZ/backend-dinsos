<?php

namespace App\Services\Privacy;

use App\Support\Security\EvidenceReferenceCheck;

class PdpOperationalCheck
{
    public function failures(): array
    {
        return array_values(array_filter([
            ...$this->requiredTextFailures(),
            ...$this->evidenceFailures(),
            $this->positiveInt('data_right.sla_days') ? null : 'DINSOS_DATA_RIGHT_SLA_DAYS',
        ]));
    }

    private function evidenceFailures(): array
    {
        return app(EvidenceReferenceCheck::class)->failures([
            [$this->value('residency.evidence'), 'DINSOS_PDN_EVIDENCE'],
        ]);
    }

    private function requiredTextFailures(): array
    {
        return array_map(
            fn (array $config) => $this->invalidText(...$config),
            $this->requiredTextConfig()
        );
    }

    private function requiredTextConfig(): array
    {
        return array_merge(
            $this->policyConfig(),
            $this->retentionConfig(),
            $this->operationsConfig(),
        );
    }

    private function policyConfig(): array
    {
        return [
            ['dpo_contact', 'DINSOS_PDP_DPO_CONTACT'],
            ['legal_basis', 'DINSOS_PDP_LEGAL_BASIS'],
        ];
    }

    private function retentionConfig(): array
    {
        return [
            ['retention.master_penerima', 'DINSOS_RETENSI_MASTER_PENERIMA'],
            ['retention.penyaluran', 'DINSOS_RETENSI_PENYALURAN'],
            ['retention.import', 'DINSOS_RETENSI_IMPORT'],
            ['retention.audit', 'DINSOS_RETENSI_AUDIT'],
            ['retention.backup', 'DINSOS_RETENSI_BACKUP'],
        ];
    }

    private function operationsConfig(): array
    {
        return [
            ['audit_access.interval', 'DINSOS_AUDIT_ACCESS_INTERVAL'],
            ['audit_access.owner', 'DINSOS_AUDIT_ACCESS_OWNER'],
            ['secret_store.provider', 'DINSOS_SECRET_STORE_PROVIDER'],
            ['secret_store.rotation_owner', 'DINSOS_SECRET_ROTATION_OWNER'],
            ['residency.compute_region', 'DINSOS_PDN_COMPUTE_REGION'],
            ['residency.database_region', 'DINSOS_PDN_DATABASE_REGION'],
            ['residency.object_storage_region', 'DINSOS_PDN_OBJECT_STORAGE_REGION'],
            ['residency.evidence', 'DINSOS_PDN_EVIDENCE'],
            ['data_right.owner', 'DINSOS_DATA_RIGHT_OWNER'],
        ];
    }

    private function invalidText(string $key, string $failure): ?string
    {
        return $this->validText($key) ? null : $failure;
    }

    private function validText(string $key): bool
    {
        $value = strtolower(trim((string) $this->value($key)));

        return $value !== '' && ! $this->hasPlaceholder($value);
    }

    private function positiveInt(string $key): bool
    {
        return filter_var($this->value($key), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]) !== false;
    }

    private function hasPlaceholder(string $value): bool
    {
        return str_contains($value, 'tbd')
            || str_contains($value, 'change_me')
            || str_contains($value, 'placeholder');
    }

    private function value(string $key): mixed
    {
        return config("dinsos.pdp.$key");
    }
}
