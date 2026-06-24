<?php

use App\Enums\ImportJenis;
use App\Enums\ImportStatus;
use App\Jobs\CommitImportJob;
use App\Models\AuditLog;
use App\Models\Household;
use App\Models\Individual;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Services\Import\ImportCommitter;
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
        'file' => 'imports/test.xlsx',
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

it('dedups by nik_hash: re-committing the same nik updates instead of duplicating', function () {
    Storage::fake('local');
    $kelurahan = makeKelurahan();

    app(ImportCommitter::class)->commit(stageBansosBatch($kelurahan));
    expect(Individual::count())->toBe(2);

    // Stage and commit a second batch reusing nik of Budi but new nama
    $batch2 = ImportBatch::create([
        'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Preview,
        'file' => 'imports/test2.xlsx',
        'total_rows' => 1,
        'ok_rows' => 1,
        'error_rows' => 0,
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

it('CommitImportJob runs the committer and commits the batch', function () {
    Storage::fake('local');
    $kelurahan = makeKelurahan();
    $batch = stageBansosBatch($kelurahan);

    (new CommitImportJob($batch))->handle(app(ImportCommitter::class));

    $batch->refresh();
    expect($batch->status)->toBe(ImportStatus::Committed);
    expect(Individual::count())->toBe(2);
});
