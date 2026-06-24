<?php

use App\Enums\BansosJenis;
use App\Enums\DisbursementStatus;
use App\Http\Resources\Public\PublicDisbursementResource;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeDisbursement(): BansosDisbursement
{
    $kecamatan = Kecamatan::create(['nama' => 'Bontang Selatan']);
    $kelurahan = Kelurahan::create([
        'kecamatan_id' => $kecamatan->id,
        'nama' => 'Tanjung Laut',
    ]);
    $household = Household::create([
        'kelurahan_id' => $kelurahan->id,
        'no_kk' => '6471020202020002',
        'alamat' => 'Jalan Tersembunyi Nomor 9 RT 02',
    ]);
    $individual = Individual::create([
        'household_id' => $household->id,
        'nama' => 'Siti Aminah',
        'nik' => '6471020202020009',
        'tgl_lahir' => '1985-11-03',
    ]);
    $program = BansosProgram::create([
        'nama' => 'Program Keluarga Harapan 2026',
        'jenis' => BansosJenis::Pkh->value,
        'sumber_dana' => 'apbn',
        'periode_mulai' => '2026-01-01',
    ]);

    $disbursement = BansosDisbursement::create([
        'individual_id' => $individual->id,
        'program_id' => $program->id,
        'periode' => '2026-Q1',
        'nominal' => 750000,
        'status' => DisbursementStatus::Disalurkan->value,
    ]);

    return $disbursement->fresh(['individual.household.kelurahan', 'program']);
}

it('emits exactly the allowed public disbursement keys', function () {
    $disbursement = makeDisbursement();

    $array = (new PublicDisbursementResource($disbursement))->toArray(request());

    expect(array_keys($array))->toEqualCanonicalizing([
        'nama_mask',
        'kelurahan',
        'program',
        'jenis',
        'periode',
        'status',
    ]);
});

it('never leaks any PII plaintext in the serialized disbursement JSON', function () {
    $disbursement = makeDisbursement();

    $resource = new PublicDisbursementResource($disbursement);
    $json = $resource->response()->getContent();

    expect($json)
        ->not->toContain('6471020202020009') // nik
        ->not->toContain('6471020202020002') // no_kk
        ->not->toContain('Jalan Tersembunyi Nomor 9 RT 02') // alamat
        ->not->toContain('1985-11-03') // tgl_lahir
        ->not->toContain('Siti Aminah'); // unmasked nama

    $array = $resource->toArray(request());
    expect($array['nama_mask'])->toBe('S*** A***')
        ->and($array['kelurahan'])->toBe('Tanjung Laut')
        ->and($array['program'])->toBe('Program Keluarga Harapan 2026')
        ->and($array['jenis'])->toBe('pkh')
        ->and($array['periode'])->toBe('2026-Q1')
        ->and($array['status'])->toBe('disalurkan');
});
