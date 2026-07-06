<?php

namespace App\Services\Privacy;

use Illuminate\Support\Facades\DB;

class RetentionDryRun
{
    public function filterError(?string $periode, mixed $sourceImportId): ?string
    {
        if ($periode === null && $sourceImportId === null) {
            return 'Isi --periode atau --source-import-id.';
        }

        if ($periode !== null && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
            return 'Format --periode harus YYYY-MM.';
        }

        if ($sourceImportId !== null && ! preg_match('/^[1-9]\d*$/', (string) $sourceImportId)) {
            return 'Format --source-import-id harus integer positif.';
        }

        return null;
    }

    public function report(?string $periode, ?int $sourceImportId): array
    {
        return [
            'dry_run' => true,
            'approval_required' => true,
            'filters' => [
                'periode' => $periode,
                'source_import_id' => $sourceImportId,
            ],
            'counts' => [
                'households' => $this->countRows('households', ['source_import_id' => $sourceImportId]),
                'individuals' => $this->countRows('individuals', ['source_import_id' => $sourceImportId]),
                'disbursements' => $this->countDisbursements($periode, $sourceImportId),
                'import_batches' => $this->countRows('imports', ['id' => $sourceImportId]),
                'import_rows' => $this->countRows('import_rows', ['import_id' => $sourceImportId]),
            ],
        ];
    }

    private function countRows(string $table, array $filters): int
    {
        if (in_array(null, $filters, true)) {
            return 0;
        }

        $query = DB::table($table);

        foreach ($filters as $column => $value) {
            $query->where($column, $value);
        }

        return $query->count();
    }

    private function countDisbursements(?string $periode, ?int $sourceImportId): int
    {
        $query = DB::table('bansos_disbursements');

        $query->when($periode !== null, fn ($query) => $query->where('periode', $periode));
        $query->when($sourceImportId !== null, fn ($query) => $query->where('source_import_id', $sourceImportId));

        return $query->count();
    }
}
