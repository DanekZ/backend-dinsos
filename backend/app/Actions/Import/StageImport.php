<?php

namespace App\Actions\Import;

use App\Enums\ImportStatus;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Services\Import\DataSourceAdapter;
use App\Services\Import\ImportValidator;
use Illuminate\Support\Facades\DB;

class StageImport
{
    public function handle(ImportBatch $batch, DataSourceAdapter $adapter): ImportBatch
    {
        $total = 0;
        $ok = 0;
        $error = 0;
        $validator = new ImportValidator();

        DB::transaction(function () use ($batch, $adapter, $validator, &$total, &$ok, &$error) {
            $rowNumber = 0;

            foreach ($adapter->rows() as $row) {
                $rowNumber++;
                $total++;

                $errors = $validator->validateRow($adapter->jenis(), $row);
                $isValid = $errors === [];

                if ($isValid) {
                    $ok++;
                } else {
                    $error++;
                }

                ImportRow::create([
                    'import_id' => $batch->id,
                    'row_no' => $rowNumber,
                    'raw_json' => $row,
                    'errors' => $errors,
                    'is_valid' => $isValid,
                ]);
            }

            $batch->update([
                'total_rows' => $total,
                'ok_rows' => $ok,
                'error_rows' => $error,
                'status' => ImportStatus::Preview,
            ]);
        });

        return $batch->refresh();
    }
}
