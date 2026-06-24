<?php

use App\Models\Kecamatan;
use App\Models\Kelurahan;
use Database\Seeders\BontangGeographySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds exactly 3 kecamatan and 15 kelurahan', function () {
    $this->seed(BontangGeographySeeder::class);

    expect(Kecamatan::count())->toBe(3);
    expect(Kelurahan::count())->toBe(15);
});

it('links each kelurahan to its kecamatan', function () {
    $this->seed(BontangGeographySeeder::class);

    $kelurahan = Kelurahan::where('nama', 'Bontang Kuala')->first();

    expect($kelurahan)->not->toBeNull();
    expect($kelurahan->kecamatan)->toBeInstanceOf(Kecamatan::class);
    expect($kelurahan->kecamatan->nama)->toBe('Bontang Utara');
});

it('seeds the correct kelurahan under each kecamatan', function () {
    $this->seed(BontangGeographySeeder::class);

    $utara = Kecamatan::where('nama', 'Bontang Utara')->first();
    $selatan = Kecamatan::where('nama', 'Bontang Selatan')->first();
    $barat = Kecamatan::where('nama', 'Bontang Barat')->first();

    expect($utara->kelurahans()->count())->toBe(6);
    expect($selatan->kelurahans()->count())->toBe(6);
    expect($barat->kelurahans()->count())->toBe(3);
});
