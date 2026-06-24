<?php

use App\Actions\Import\StageImport;
use App\Enums\ImportJenis;
use App\Enums\ImportStatus;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Services\Import\ExcelImportAdapter;
use App\Services\Import\ImportValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    ImportValidator::resetCache();
});

it('menyusun (stage) CSV 3 baris menjadi import_rows dengan hitungan benar', function () {
    $kecamatan = Kecamatan::create(['nama' => 'Bontang Utara']);
    Kelurahan::create([
        'kecamatan_id' => $kecamatan->id,
        'nama' => 'Bontang Kuala',
    ]);

    $csv = "nik,nama,tgl_lahir,desil,kelurahan\n"
        . "1234567890123456,Budi Santoso,1990-01-01,3,Bontang Kuala\n"
        . "2234567890123456,Siti Aminah,1985-05-12,7,Bontang Kuala\n"
        . "999,Data Salah,1990-01-01,3,Bontang Kuala\n";

    $path = tempnam(sys_get_temp_dir(), 'import_') . '.csv';
    file_put_contents($path, $csv);

    $mapping = [
        'nik' => 'nik',
        'nama' => 'nama',
        'tgl_lahir' => 'tgl_lahir',
        'desil' => 'desil',
        'kelurahan' => 'kelurahan',
    ];

    $batch = ImportBatch::create([
        'file' => 'imports/test-bansos.csv',
        'jenis' => ImportJenis::Bansos,
        'status' => ImportStatus::Uploaded,
        'total_rows' => 0,
        'ok_rows' => 0,
        'error_rows' => 0,
    ]);

    $adapter = new ExcelImportAdapter($path, ImportJenis::Bansos, $mapping);

    $result = (new StageImport())->handle($batch, $adapter);

    expect($result->total_rows)->toBe(3)
        ->and($result->ok_rows)->toBe(2)
        ->and($result->error_rows)->toBe(1)
        ->and($result->status)->toBe(ImportStatus::Preview);

    expect(ImportRow::where('import_id', $batch->id)->count())->toBe(3);

    $invalidRow = ImportRow::where('import_id', $batch->id)
        ->where('is_valid', false)
        ->first();

    expect($invalidRow)->not->toBeNull()
        ->and($invalidRow->errors)->toContain('NIK harus 16 digit angka.');

    @unlink($path);
});
