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

    /**
     * Reviewer accepts the flagged master_exists overwrites for a committed
     * batch: sets confirm_update and re-processes only those conflict rows, so
     * the F-004 conflict-review columns are not write-only. Returns the count.
     */
    public function resolveConflicts(ImportBatch $batch): int
    {
        $batch->confirm_update = true;
        $batch->save();

        KelurahanScope::$enforceWriteGuard = false;

        try {
            $resolved = 0;
            foreach ($batch->rows()->where('is_conflict', true)->get() as $row) {
                $resolved += $this->resolveRow($batch, $row);
            }
            AuditLogger::record('import.resolve_conflicts', 'imports', $batch->id, [], ['resolved' => $resolved]);

            return $resolved;
        } finally {
            KelurahanScope::$enforceWriteGuard = true;
        }
    }

    private function resolveRow(ImportBatch $batch, ImportRow $row): int
    {
        $type = is_array($row->conflict) ? ($row->conflict['type'] ?? null) : null;
        if ($type !== 'master_exists') {
            return 0; // out_of_scope etc. are hard boundaries, not reviewer-resolvable
        }

        $row->is_conflict = false;
        $row->conflict = null;
        $row->save();

        return DB::transaction(fn () => $this->commitRow($batch, $row)) ? 1 : 0;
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
            $committed = DB::transaction(fn () => $this->commitRow($batch, $row));
        } catch (\Throwable) {
            $this->markInvalid($row);
            $this->skipRow($row->refresh(), $handle, $counts);

            return;
        }

        $committed ? $counts['committed']++ : $this->skipRow($row->refresh(), $handle, $counts);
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

    /**
     * F-004: an existing individual (NIK) is the identity-poisoning concern —
     * never overwrite a real person without explicit reviewer confirmation; flag
     * it for review instead of silently mutating the master. Returns false when
     * the row was flagged (skipped), true when committed.
     */
    private function commitRow(ImportBatch $batch, ImportRow $row): bool
    {
        $data = $row->raw_json;
        $household = Household::withoutGlobalScope(KelurahanScope::class)
            ->firstWhere('no_kk_hash', NikHasher::hash((string) $data['no_kk']));
        $individual = Individual::withoutGlobalScope(KelurahanScope::class)
            ->firstWhere('nik_hash', NikHasher::hash((string) $data['nik']));

        if ($individual !== null && ! $batch->confirm_update) {
            return $this->flagConflict($row, $household, $individual);
        }

        $household = $this->writeHousehold($household, $data, $batch->id, (bool) $batch->confirm_update);
        $individual = $this->writeIndividual($individual, $household->id, $data, $batch->id);
        if ($batch->jenis === ImportJenis::Bansos) {
            $this->createDisbursement($data, $individual->id, $household->id, $batch->id);
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function writeHousehold(?Household $household, array $data, int $batchId, bool $allowOverwrite): Household
    {
        // Reuse an existing household for a new member (link-only); only a new
        // household or a reviewer-confirmed overwrite writes the row's values.
        if ($household !== null && ! $allowOverwrite) {
            return $household;
        }

        $household ??= new Household();
        $household->no_kk = (string) $data['no_kk'];
        $household->kelurahan_id = $data['kelurahan_id'];
        $household->alamat = $data['alamat'];
        $household->source_import_id = $batchId;
        $household->save();

        return $household;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function writeIndividual(?Individual $individual, int $householdId, array $data, int $batchId): Individual
    {
        $individual ??= new Individual();
        $individual->household_id = $householdId;
        $individual->nik = (string) $data['nik'];
        $individual->nama = $data['nama'];
        $individual->source_import_id = $batchId;
        $individual->save();

        return $individual;
    }

    private function flagConflict(ImportRow $row, ?Household $household, ?Individual $individual): bool
    {
        $row->is_conflict = true;
        $row->conflict = [
            'type' => 'master_exists',
            'before' => $this->masterSnapshot($household, $individual),
        ];
        $row->save();

        return false;
    }

    /** @return array<string, mixed> */
    private function masterSnapshot(?Household $household, ?Individual $individual): array
    {
        $snapshot = [];

        if ($household !== null) {
            $snapshot['household'] = ['id' => $household->id, 'kelurahan_id' => $household->kelurahan_id];
        }
        if ($individual !== null) {
            $snapshot['individual'] = ['id' => $individual->id, 'nama' => $individual->nama];
        }

        return $snapshot;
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
