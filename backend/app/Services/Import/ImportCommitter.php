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
use App\Models\Scopes\KelurahanScope;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Individual;
use App\Services\PublicPortal\PublicAggregateCache;
use App\Support\Audit\AuditLogger;
use App\Support\Pii\NikHasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ImportCommitter
{
    public function commit(ImportBatch $batch): void
    {
        if ($batch->status === ImportStatus::Committed) {
            return;
        }

        // Suppress the model save-guard: this committer is the authoritative
        // kelurahan enforcer for imported rows, so the request-based guard must
        // not double-fire (and reject rows) under a sync queue.
        KelurahanScope::$enforceWriteGuard = false;

        try {
            $this->commitAndFinalize($batch);
        } finally {
            KelurahanScope::$enforceWriteGuard = true;
        }
    }

    private function commitAndFinalize(ImportBatch $batch): void
    {
        $handle = $this->openErrorReport();
        [$committed, $skipped] = $this->commitRows($batch, $handle);
        $reportPath = $this->storeErrorReport($batch, $handle);

        $batch->error_report = $reportPath;
        $batch->status = ImportStatus::Committed;
        $batch->save();
        app(PublicAggregateCache::class)->forgetAll();
        $this->auditCommit($batch, $committed, $skipped, $reportPath);
    }

    private function auditCommit(ImportBatch $batch, int $committed, int $skipped, string $reportPath): void
    {
        AuditLogger::record(
            'import.commit',
            'imports',
            $batch->id,
            [],
            [
                'committed' => $committed,
                'skipped' => $skipped,
                'error_report' => $reportPath,
            ],
        );
    }

    /**
     * @return array{0:int,1:int}
     */
    private function commitRows(ImportBatch $batch, mixed $handle): array
    {
        $counts = ['committed' => 0, 'skipped' => 0];

        $batch->rows()->orderBy('id')->chunkById(
            500,
            fn ($rows) => $this->commitChunk($batch, $rows, $handle, $counts)
        );

        return [$counts['committed'], $counts['skipped']];
    }

    private function commitChunk(ImportBatch $batch, iterable $rows, mixed $handle, array &$counts): void
    {
        foreach ($rows as $row) {
            $this->commitOneRow($batch, $row, $handle, $counts);
        }
    }

    private function commitOneRow(ImportBatch $batch, ImportRow $row, mixed $handle, array &$counts): void
    {
        if (! $row->is_valid || ! empty($row->errors)) {
            $this->skipRow($row, $handle, $counts);

            return;
        }

        try {
            DB::transaction(fn () => $this->commitRow($batch, $row));
            $counts['committed']++;
        } catch (\Throwable) {
            $this->markInvalid($row);
            $this->skipRow($row->refresh(), $handle, $counts);
        }
    }

    private function skipRow(ImportRow $row, mixed $handle, array &$counts): void
    {
        $counts['skipped']++;
        $this->writeErrorRow($handle, $row);
    }

    private function markInvalid(ImportRow $row): void
    {
        $row->errors = ['Gagal commit: data gagal diproses.'];
        $row->is_valid = false;
        $row->save();
    }

    private function commitRow(ImportBatch $batch, ImportRow $row): void
    {
        $data = $row->raw_json;
        $nikHash = NikHasher::hash((string) $data['nik']);
        $household = $this->upsertHousehold($batch, $data);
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
     * @param array<string, mixed> $data
     */
    private function upsertHousehold(ImportBatch $batch, array $data): Household
    {
        $household = Household::firstOrNew([
            'no_kk_hash' => NikHasher::hash((string) $data['no_kk']),
        ]);
        $household->no_kk = (string) $data['no_kk'];
        $household->kelurahan_id = $data['kelurahan_id'];
        $household->alamat = $data['alamat'];
        $household->source_import_id = $batch->id;
        $household->save();

        return $household;
    }

    /**
     * Find or create a BansosProgram by name, then create a disbursement row.
     *
     * @param  array<string, mixed>  $data
     */
    private function createDisbursement(array $data, int $individualId, int $householdId, int $batchId): void
    {
        $program = $this->programFor((string) ($data['program'] ?? 'Unknown'));
        BansosDisbursement::firstOrCreate([
            'program_id' => $program->id,
            'individual_id' => $individualId,
            'household_id' => $householdId,
            'periode' => (string) ($data['periode'] ?? now()->format('Y-m')),
            'source_import_id' => $batchId,
        ], [
            'nominal' => (int) ($data['jumlah'] ?? 0),
            'status' => DisbursementStatus::Disalurkan,
        ]);
    }

    private function programFor(string $name): BansosProgram
    {
        return BansosProgram::firstOrCreate(
            ['nama' => $name],
            [
                'jenis' => BansosJenis::Daerah,
                'sumber_dana' => SumberDana::ApbdKota,
                'periode_mulai' => now()->startOfYear()->toDateString(),
                'aktif' => true,
            ],
        );
    }

    private function openErrorReport(): mixed
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['row_id', 'row_no', 'errors']);

        return $handle;
    }

    private function storeErrorReport(ImportBatch $batch, mixed $handle): string
    {
        $path = 'imports/error-reports/batch-'.$batch->id.'.csv';

        rewind($handle);
        Storage::disk($this->importDisk())->put($path, $handle);
        fclose($handle);

        return $path;
    }

    private function writeErrorRow(mixed $handle, ImportRow $row): void
    {
        fputcsv($handle, [
            $row->id,
            $row->row_no,
            implode('; ', (array) $row->errors),
        ]);
    }

    private function importDisk(): string
    {
        return (string) config('dinsos.import_disk', 'local');
    }
}
