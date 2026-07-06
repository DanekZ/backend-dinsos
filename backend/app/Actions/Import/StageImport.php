<?php

namespace App\Actions\Import;

use App\Enums\ImportStatus;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Services\Import\DataSourceAdapter;
use App\Services\Import\ImportValidator;

class StageImport
{
    public function handle(ImportBatch $batch, DataSourceAdapter $adapter): ImportBatch
    {
        try {
            $this->stageBatch($batch, $adapter);
        } catch (\Throwable $e) {
            $batch->rows()->delete();
            throw $e;
        }

        return $batch->refresh();
    }

    private function stageBatch(ImportBatch $batch, DataSourceAdapter $adapter): void
    {
        $counts = $this->stageRows($batch, $adapter, new ImportValidator);

        $batch->update($counts + ['status' => ImportStatus::Preview]);
    }

    /** @return array{total_rows: int, ok_rows: int, error_rows: int} */
    private function stageRows(ImportBatch $batch, DataSourceAdapter $adapter, ImportValidator $validator): array
    {
        $counts = ['total_rows' => 0, 'ok_rows' => 0, 'error_rows' => 0];
        $rowNumber = 0;
        $buffer = [];

        foreach ($adapter->rows() as $row) {
            $buffer[] = $this->rowPayload($batch, $adapter, $validator, $row, ++$rowNumber, $counts);
            $this->flushRows($buffer);
        }
        $this->flushRows($buffer, true);

        return $counts;
    }

    /** @param array{total_rows: int, ok_rows: int, error_rows: int} $counts */
    private function rowPayload(ImportBatch $batch, DataSourceAdapter $adapter, ImportValidator $validator, array $row, int $rowNumber, array &$counts): array
    {
        $errors = $validator->validateRow($adapter->jenis(), $row);
        $isValid = $errors === [];
        $counts['total_rows']++;
        $counts[$isValid ? 'ok_rows' : 'error_rows']++;

        return [
            'import_id' => $batch->id,
            'row_no' => $rowNumber,
            'raw_json' => json_encode($row, JSON_THROW_ON_ERROR),
            'errors' => json_encode($errors, JSON_THROW_ON_ERROR),
            'is_valid' => $isValid,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function flushRows(array &$buffer, bool $force = false): void
    {
        if ($buffer === [] || (! $force && count($buffer) < 500)) {
            return;
        }

        ImportRow::insert($buffer);
        $buffer = [];
    }
}
