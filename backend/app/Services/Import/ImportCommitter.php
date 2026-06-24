<?php

namespace App\Services\Import;

use App\Enums\BansosJenis;
use App\Enums\DisbursementStatus;
use App\Enums\ImportJenis;
use App\Enums\ImportStatus;
use App\Enums\SumberDana;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use App\Models\Household;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Individual;
use App\Support\Audit\AuditLogger;
use App\Support\Pii\NikHasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ImportCommitter
{
    public function commit(ImportBatch $batch): void
    {
        $committed = 0;
        $invalidRows = [];

        foreach ($batch->rows()->get() as $row) {
            // Skip invalid rows but keep them for the error report.
            if (! $row->is_valid || ! empty($row->errors)) {
                $invalidRows[] = $row;

                continue;
            }

            // Per-row transaction: a failure here must not roll back other rows.
            try {
                DB::transaction(function () use ($row, $batch): void {
                    $this->commitRow($batch, $row);
                });
                $committed++;
            } catch (\Throwable $e) {
                $row->errors = ['Gagal commit: '.$e->getMessage()];
                $row->is_valid = false;
                $row->save();
                $invalidRows[] = $row;
            }
        }

        $reportPath = $this->writeErrorReport($batch, $invalidRows);

        $batch->error_report = $reportPath;
        $batch->status = ImportStatus::Committed;
        $batch->save();

        AuditLogger::record(
            'import.commit',
            'imports',
            $batch->id,
            [],
            [
                'committed' => $committed,
                'skipped' => count($invalidRows),
                'error_report' => $reportPath,
            ],
        );
    }

    private function commitRow(ImportBatch $batch, ImportRow $row): void
    {
        $data = $row->raw_json;
        $nikHash = NikHasher::hash((string) $data['nik']);

        $household = Household::firstOrNew([
            'no_kk_hash' => NikHasher::hash((string) $data['no_kk']),
        ]);
        $household->no_kk = (string) $data['no_kk'];
        $household->kelurahan_id = $data['kelurahan_id'];
        $household->alamat = $data['alamat'];
        $household->source_import_id = $batch->id;
        $household->save();

        $individual = Individual::firstOrNew(['nik_hash' => $nikHash]);
        $individual->household_id = $household->id;
        $individual->nik = (string) $data['nik'];
        $individual->nama = $data['nama'];
        $individual->source_import_id = $batch->id;
        $individual->save();

        if ($batch->jenis === ImportJenis::Bansos) {
            $this->createDisbursement($data, $individual->id, $household->id, $batch->id);
        }
    }

    /**
     * Find or create a BansosProgram by name, then create a disbursement row.
     *
     * @param  array<string, mixed>  $data
     */
    private function createDisbursement(array $data, int $individualId, int $householdId, int $batchId): void
    {
        $programName = (string) ($data['program'] ?? 'Unknown');

        $program = BansosProgram::firstOrCreate(
            ['nama' => $programName],
            [
                'jenis' => BansosJenis::Daerah,
                'sumber_dana' => SumberDana::ApbdKota,
                'periode_mulai' => now()->startOfYear()->toDateString(),
                'aktif' => true,
            ],
        );

        BansosDisbursement::create([
            'program_id' => $program->id,
            'individual_id' => $individualId,
            'household_id' => $householdId,
            'periode' => (string) ($data['periode'] ?? now()->format('Y-m')),
            'nominal' => (int) ($data['jumlah'] ?? 0),
            'status' => DisbursementStatus::Disalurkan,
            'source_import_id' => $batchId,
        ]);
    }

    /**
     * @param  list<ImportRow>  $invalidRows
     */
    private function writeErrorReport(ImportBatch $batch, array $invalidRows): string
    {
        $path = 'imports/error-reports/batch-'.$batch->id.'.csv';

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['row_id', 'row_no', 'errors', 'data']);
        foreach ($invalidRows as $row) {
            fputcsv($handle, [
                $row->id,
                $row->row_no,
                implode('; ', (array) $row->errors),
                json_encode($row->raw_json, JSON_UNESCAPED_UNICODE),
            ]);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        Storage::disk('local')->put($path, $csv);

        return $path;
    }
}
