<?php

use App\Enums\ImportJenis;
use App\Enums\ImportStatus;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('membuat import batch dengan jenis dan status enum', function () {
    $uploader = User::create([
        'nama' => 'Test Uploader',
        'email' => 'uploader@test.com',
        'role' => 'admin',
        'aktif' => true,
    ]);

    $batch = ImportBatch::create([
        'file' => 'imports/bansos-juni.xlsx',
        'jenis' => ImportJenis::Bansos,
        'uploader_id' => $uploader->id,
        'status' => ImportStatus::Uploaded,
    ]);

    $fresh = ImportBatch::findOrFail($batch->id);

    expect($fresh->jenis)->toBe(ImportJenis::Bansos);
    expect($fresh->status)->toBe(ImportStatus::Uploaded);
    expect($fresh->total_rows)->toBe(0);
    expect($fresh->ok_rows)->toBe(0);
    expect($fresh->error_rows)->toBe(0);
    expect($fresh->error_report)->toBeNull();
    expect($fresh->uploader_id)->toBe($uploader->id);
});

it('menyimpan import row dengan raw_json dan errors sebagai array', function () {
    $batch = ImportBatch::create([
        'file' => 'imports/bansos-juni.xlsx',
        'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Uploaded,
    ]);

    $row = ImportRow::create([
        'import_id' => $batch->id,
        'row_no' => 1,
        'raw_json' => ['nik' => '1234567890123456', 'nama' => 'Budi'],
        'errors' => ['nik tidak valid'],
    ]);

    $fresh = ImportRow::findOrFail($row->id);

    expect($fresh->raw_json)->toBe(['nik' => '1234567890123456', 'nama' => 'Budi']);
    expect($fresh->errors)->toBe(['nik tidak valid']);
    expect($fresh->row_no)->toBe(1);
});

it('mengembalikan rows lewat relasi batch', function () {
    $batch = ImportBatch::create([
        'file' => 'imports/bansos-juni.xlsx',
        'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Uploaded,
    ]);

    ImportRow::create([
        'import_id' => $batch->id,
        'row_no' => 1,
        'raw_json' => ['nik' => '1234567890123456'],
        'errors' => null,
    ]);

    expect($batch->rows)->toHaveCount(1);
    expect($batch->rows->first()->batch->id)->toBe($batch->id);
});
