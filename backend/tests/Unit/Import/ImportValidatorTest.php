<?php

use App\Enums\ImportJenis;
use App\Services\Import\ImportValidator;

it('menolak NIK yang bukan 16 digit', function () {
    $errors = (new ImportValidator())->validateRow(ImportJenis::Bansos, [
        'nik' => '123456789012345', // 15 digit
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
        'desil' => '3',
        'kelurahan' => 'Tidak Diperiksa',
    ]);

    expect($errors)->toContain('NIK harus 16 digit angka.');
});

it('menolak desil di luar rentang 1 sampai 10', function () {
    $errors = (new ImportValidator())->validateRow(ImportJenis::Bansos, [
        'nik' => '1234567890123456',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
        'desil' => '11',
        'kelurahan' => 'Tidak Diperiksa',
    ]);

    expect($errors)->toContain('Desil harus berupa angka 1 sampai 10.');
});

it('menerima baris bansos yang valid', function () {
    $errors = (new ImportValidator())->validateRow(ImportJenis::Bansos, [
        'nik' => '1234567890123456',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
        'desil' => '5',
        'kelurahan' => 'Tidak Diperiksa',
    ]);

    expect($errors)->toBe([]);
});
