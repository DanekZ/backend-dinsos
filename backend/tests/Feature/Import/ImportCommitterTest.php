<?php

use App\Enums\ImportJenis;
use App\Enums\ImportStatus;
use App\Jobs\CommitImportJob;
use App\Models\AuditLog;
use App\Models\BansosDisbursement;
use App\Models\Household;
use App\Models\Individual;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Services\Import\ImportCommitter;
use App\Services\PublicPortal\PublicAggregateCache;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function makeKelurahan(): Kelurahan
{
    $kecamatan = Kecamatan::create(['nama' => 'Bontang Utara']);

    return Kelurahan::create([
        'kecamatan_id' => $kecamatan->id,
        'nama' => 'Bontang Baru',
    ]);
}

function stageBansosBatch(Kelurahan $kelurahan): ImportBatch
{
    $batch = ImportBatch::create([
        'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Preview,
        'file' => 'imports/test.csv',
        'total_rows' => 3,
        'ok_rows' => 2,
        'error_rows' => 1,
    ]);

    // Valid row 1
    ImportRow::create([
        'import_id' => $batch->id,
        'row_no' => 1,
        'raw_json' => [
            'nik' => '6474010101900001',
            'no_kk' => '6474019999000001',
            'nama' => 'Budi Santoso',
            'alamat' => 'Jl. Mawar No. 1',
            'kelurahan_id' => $kelurahan->id,
            'program' => 'PKH',
            'jumlah' => 600000,
            'periode' => '2024-01',
        ],
        'errors' => [],
        'is_valid' => true,
    ]);

    // Valid row 2
    ImportRow::create([
        'import_id' => $batch->id,
        'row_no' => 2,
        'raw_json' => [
            'nik' => '6474010101900002',
            'no_kk' => '6474019999000002',
            'nama' => 'Siti Aminah',
            'alamat' => 'Jl. Melati No. 2',
            'kelurahan_id' => $kelurahan->id,
            'program' => 'BPNT',
            'jumlah' => 200000,
            'periode' => '2024-01',
        ],
        'errors' => [],
        'is_valid' => true,
    ]);

    // Invalid row (must be skipped)
    ImportRow::create([
        'import_id' => $batch->id,
        'row_no' => 3,
        'raw_json' => [
            'nik' => '123',
            'nama' => 'Data Rusak',
        ],
        'errors' => ['NIK harus 16 digit.'],
        'is_valid' => false,
    ]);

    return $batch;
}

function committerRawRow(string $nik, string $noKk, ?int $kelurahanId): array
{
    return [
        'nik' => $nik, 'no_kk' => $noKk, 'nama' => 'Warga Impor',
        'alamat' => 'Jl. Impor', 'kelurahan_id' => $kelurahanId,
        'program' => 'PKH', 'jumlah' => 600000, 'periode' => '2026-01',
    ];
}

function committerBatch(array $rows): ImportBatch
{
    $batch = ImportBatch::create([
        'jenis' => ImportJenis::Bansos, 'status' => ImportStatus::Preview,
        'file' => 'imports/retry.csv', 'total_rows' => count($rows),
        'ok_rows' => count($rows), 'error_rows' => 0,
    ]);
    foreach ($rows as $index => $row) {
        ImportRow::create([
            'import_id' => $batch->id, 'row_no' => $index + 1,
            'raw_json' => $row, 'errors' => [], 'is_valid' => true,
        ]);
    }

    return $batch;
}

it('commits valid rows, skips invalid, sets status committed, writes error report, and audits', function () {
    Storage::fake('local');
    $kelurahan = makeKelurahan();
    $batch = stageBansosBatch($kelurahan);

    app(ImportCommitter::class)->commit($batch);

    // 2 valid individuals created, invalid skipped
    expect(Individual::count())->toBe(2);
    expect(Household::count())->toBe(2);

    // Status committed
    $batch->refresh();
    expect($batch->status)->toBe(ImportStatus::Committed);

    // Error report path saved and file exists on fake disk
    expect($batch->error_report)->not->toBeNull();
    Storage::disk('local')->assertExists($batch->error_report);

    // Audit log recorded
    expect(AuditLog::where('action', 'import.commit')
        ->where('entity', 'imports')
        ->where('entity_id', $batch->id)
        ->exists())->toBeTrue();
});

it('keeps valid rows committed when another row fails during commit', function () {
    Storage::fake('local');
    $kelurahan = makeKelurahan();
    $batch = committerBatch([
        committerRawRow('6474010101900101', '6474019999000101', $kelurahan->id),
        committerRawRow('6474010101900102', '6474019999000102', null),
    ]);

    app(ImportCommitter::class)->commit($batch);

    expect(Individual::count())->toBe(1)
        ->and(Household::count())->toBe(1)
        ->and($batch->fresh()->status)->toBe(ImportStatus::Committed);

    $failed = ImportRow::where('row_no', 2)->firstOrFail();
    expect($failed->is_valid)->toBeFalse()
        ->and($failed->errors[0])->toBe('Gagal commit: data gagal diproses.')
        ->and($failed->errors[0])->not->toContain('SQLSTATE');
});

it('keeps import commit idempotent when a commit job is retried', function () {
    Storage::fake('local');
    $kelurahan = makeKelurahan();
    $batch = committerBatch([
        committerRawRow('6474010101900201', '6474019999000201', $kelurahan->id),
        committerRawRow('6474010101900202', '6474019999000202', $kelurahan->id),
    ]);

    (new CommitImportJob($batch))->handle(app(ImportCommitter::class));
    $batch->refresh()->update(['status' => ImportStatus::Preview]);
    (new CommitImportJob($batch->refresh()))->handle(app(ImportCommitter::class));

    expect(Individual::count())->toBe(2)
        ->and(Household::count())->toBe(2)
        ->and(BansosDisbursement::count())->toBe(2);
});

it('skips already committed batches without rewriting audit or report state', function () {
    Storage::fake('local');
    $batch = committerBatch([
        committerRawRow('6474010101900301', '6474019999000301', makeKelurahan()->id),
    ]);

    app(ImportCommitter::class)->commit($batch);
    $reportPath = $batch->fresh()->error_report;
    app(ImportCommitter::class)->commit($batch->fresh());

    expect(Individual::count())->toBe(1)
        ->and(BansosDisbursement::count())->toBe(1)
        ->and(AuditLog::where('action', 'import.commit')->count())->toBe(1)
        ->and($batch->fresh()->error_report)->toBe($reportPath);
});

it('writes error report to the configured import disk', function () {
    config(['dinsos.import_disk' => 'imports-test']);
    Storage::fake('imports-test');
    $batch = stageBansosBatch(makeKelurahan());

    app(ImportCommitter::class)->commit($batch);

    $batch->refresh();
    Storage::disk('imports-test')->assertExists($batch->error_report);
});

it('writes import error reports without raw source PII', function () {
    Storage::fake('local');
    $batch = ImportBatch::create([
        'jenis' => ImportJenis::Bansos, 'status' => ImportStatus::Preview,
        'file' => 'imports/sensitive.csv', 'total_rows' => 1, 'ok_rows' => 0, 'error_rows' => 1,
    ]);
    ImportRow::create([
        'import_id' => $batch->id, 'row_no' => 1,
        'raw_json' => [
            'nik' => '6474010101900999', 'no_kk' => '6474019999000999',
            'nama' => 'Nama Mentah', 'alamat' => 'Jl. Rahasia No. 9',
        ],
        'errors' => ['NIK duplikat.'], 'is_valid' => false,
    ]);

    app(ImportCommitter::class)->commit($batch);

    $report = Storage::disk('local')->get($batch->fresh()->error_report);
    expect($report)->toContain('row_id,row_no,errors')
        ->not->toContain('6474010101900999')
        ->not->toContain('6474019999000999')
        ->not->toContain('Nama Mentah')
        ->not->toContain('Jl. Rahasia');
});

it('clears public aggregate cache after commit', function () {
    Storage::fake('local');
    $cache = app(PublicAggregateCache::class);
    $cache->remember('dashboard', fn () => ['stale' => true]);

    app(ImportCommitter::class)->commit(stageBansosBatch(makeKelurahan()));

    expect($cache->remember('dashboard', fn () => ['fresh' => true]))->toBe(['fresh' => true]);
});

it('keeps import commit chunked instead of eager-loading all rows', function () {
    $source = file_get_contents(app_path('Services/Import/ImportCommitter.php'));

    expect($source)->toContain('chunkById')
        ->not->toContain('rows()->get()');
});

it('commits large staged batches across chunk boundaries', function () {
    Storage::fake('local');
    $kelurahan = makeKelurahan();
    $rows = collect(range(1, 505))
        ->map(fn (int $i) => committerRawRow(
            sprintf('6474010101%06d', $i),
            sprintf('6474019999%06d', $i),
            $kelurahan->id,
        ))
        ->all();

    app(ImportCommitter::class)->commit(committerBatch($rows));

    expect(Individual::count())->toBe(505)
        ->and(Household::count())->toBe(505)
        ->and(BansosDisbursement::count())->toBe(505);
});

it('dedups by nik_hash: re-committing the same nik updates instead of duplicating', function () {
    Storage::fake('local');
    $kelurahan = makeKelurahan();

    app(ImportCommitter::class)->commit(stageBansosBatch($kelurahan));
    expect(Individual::count())->toBe(2);

    // Stage and commit a second batch reusing nik of Budi but new nama.
    // F-004: overwriting an existing master requires explicit reviewer confirmation.
    $batch2 = ImportBatch::create([
        'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Preview,
        'file' => 'imports/test2.csv',
        'total_rows' => 1,
        'ok_rows' => 1,
        'error_rows' => 0,
        'confirm_update' => true,
    ]);
    ImportRow::create([
        'import_id' => $batch2->id,
        'row_no' => 1,
        'raw_json' => [
            'nik' => '6474010101900001',
            'no_kk' => '6474019999000001',
            'nama' => 'Budi Santoso Updated',
            'alamat' => 'Jl. Mawar No. 1',
            'kelurahan_id' => $kelurahan->id,
            'program' => 'PKH',
            'jumlah' => 600000,
            'periode' => '2024-01',
        ],
        'errors' => [],
        'is_valid' => true,
    ]);

    app(ImportCommitter::class)->commit($batch2);

    // Still 2 individuals (updated, not duplicated)
    expect(Individual::count())->toBe(2);
    $updated = Individual::where('nik_hash', NikHasher::hash('6474010101900001'))->first();
    expect($updated->nama)->toBe('Budi Santoso Updated');
});

it('flags an existing master as a conflict without confirm_update, then resolve overwrites it (F-004)', function () {
    Storage::fake('local');
    $kelurahan = makeKelurahan();
    app(ImportCommitter::class)->commit(stageBansosBatch($kelurahan));
    $master = Individual::where('nik_hash', NikHasher::hash('6474010101900001'))->first();

    $batch2 = ImportBatch::create([
        'jenis' => ImportJenis::Bansos, 'status' => ImportStatus::Preview,
        'file' => 'imports/t2.csv', 'total_rows' => 1, 'ok_rows' => 1, 'error_rows' => 0,
        'confirm_update' => false,
    ]);
    ImportRow::create([
        'import_id' => $batch2->id, 'row_no' => 1,
        'raw_json' => ['nik' => '6474010101900001', 'no_kk' => '6474019999000001', 'nama' => 'Budi Direvisi', 'alamat' => 'Jl. Mawar No. 1', 'kelurahan_id' => $kelurahan->id, 'program' => 'PKH', 'jumlah' => 600000, 'periode' => '2024-02'],
        'errors' => [], 'is_valid' => true,
    ]);
    app(ImportCommitter::class)->commit($batch2);

    // Flagged, master NOT overwritten (was a silent overwrite before F-004).
    $row = ImportRow::where('import_id', $batch2->id)->first();
    expect($row->is_conflict)->toBeTrue()
        ->and($row->conflict['type'])->toBe('master_exists')
        ->and($master->fresh()->nama)->toBe('Budi Santoso');

    // Reviewer accepts -> master overwritten, conflict cleared.
    $resolved = app(ImportCommitter::class)->resolveConflicts($batch2->refresh());
    expect($resolved)->toBe(1)
        ->and($master->fresh()->nama)->toBe('Budi Direvisi')
        ->and(ImportRow::find($row->id)->is_conflict)->toBeFalse();
});

it('dedups by no_kk_hash: two individuals sharing the same no_kk produce exactly one household', function () {
    Storage::fake('local');
    $kelurahan = makeKelurahan();

    $batch = ImportBatch::create([
        'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Preview,
        'file' => 'imports/test-dedup.csv',
        'total_rows' => 2,
        'ok_rows' => 2,
        'error_rows' => 0,
    ]);

    // Two different individuals (different NIK) but the same KK
    ImportRow::create([
        'import_id' => $batch->id,
        'row_no' => 1,
        'raw_json' => [
            'nik' => '6474010101900010',
            'no_kk' => '6474019999000010',
            'nama' => 'Kepala Keluarga',
            'alamat' => 'Jl. Anggrek No. 10',
            'kelurahan_id' => $kelurahan->id,
            'program' => 'PKH',
            'jumlah' => 600000,
            'periode' => '2024-01',
        ],
        'errors' => [],
        'is_valid' => true,
    ]);

    ImportRow::create([
        'import_id' => $batch->id,
        'row_no' => 2,
        'raw_json' => [
            'nik' => '6474010101900011',
            'no_kk' => '6474019999000010', // same no_kk as row 1
            'nama' => 'Anggota Keluarga',
            'alamat' => 'Jl. Anggrek No. 10',
            'kelurahan_id' => $kelurahan->id,
            'program' => 'PKH',
            'jumlah' => 600000,
            'periode' => '2024-01',
        ],
        'errors' => [],
        'is_valid' => true,
    ]);

    app(ImportCommitter::class)->commit($batch);

    // Two distinct individuals were created
    expect(Individual::count())->toBe(2);

    // But only ONE household exists for that KK (dedup worked)
    expect(Household::count())->toBe(1);
});

it('dedups by no_kk_hash: re-committing the same no_kk across two batches produces exactly one household', function () {
    Storage::fake('local');
    $kelurahan = makeKelurahan();

    // First batch
    $batch1 = ImportBatch::create([
        'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Preview,
        'file' => 'imports/test-dedup-b1.csv',
        'total_rows' => 1,
        'ok_rows' => 1,
        'error_rows' => 0,
    ]);
    ImportRow::create([
        'import_id' => $batch1->id,
        'row_no' => 1,
        'raw_json' => [
            'nik' => '6474010101900020',
            'no_kk' => '6474019999000020',
            'nama' => 'Orang Pertama',
            'alamat' => 'Jl. Melur No. 20',
            'kelurahan_id' => $kelurahan->id,
            'program' => 'PKH',
            'jumlah' => 600000,
            'periode' => '2024-01',
        ],
        'errors' => [],
        'is_valid' => true,
    ]);

    app(ImportCommitter::class)->commit($batch1);
    expect(Household::count())->toBe(1);

    // Second batch — same no_kk, different NIK (new family member)
    $batch2 = ImportBatch::create([
        'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Preview,
        'file' => 'imports/test-dedup-b2.csv',
        'total_rows' => 1,
        'ok_rows' => 1,
        'error_rows' => 0,
    ]);
    ImportRow::create([
        'import_id' => $batch2->id,
        'row_no' => 1,
        'raw_json' => [
            'nik' => '6474010101900021',
            'no_kk' => '6474019999000020', // same KK
            'nama' => 'Orang Kedua',
            'alamat' => 'Jl. Melur No. 20',
            'kelurahan_id' => $kelurahan->id,
            'program' => 'PKH',
            'jumlah' => 600000,
            'periode' => '2024-01',
        ],
        'errors' => [],
        'is_valid' => true,
    ]);

    app(ImportCommitter::class)->commit($batch2);

    // Still only ONE household despite two batches with the same no_kk
    expect(Household::count())->toBe(1);
    // But both individuals exist
    expect(Individual::count())->toBe(2);
});

it('CommitImportJob runs the committer and commits the batch', function () {
    Storage::fake('local');
    $kelurahan = makeKelurahan();
    $batch = stageBansosBatch($kelurahan);

    (new CommitImportJob($batch))->handle(app(ImportCommitter::class));

    $batch->refresh();
    expect($batch->status)->toBe(ImportStatus::Committed);
    expect(Individual::count())->toBe(2);
});
