<?php

use App\Enums\DisabilityType;
use App\Http\Resources\Public\PublicIndividualResource;
use App\Models\Disability;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeIndividual(bool $withDisability = false): Individual
{
    $kecamatan = Kecamatan::create(['nama' => 'Bontang Utara']);
    $kelurahan = Kelurahan::create([
        'kecamatan_id' => $kecamatan->id,
        'nama' => 'Bontang Kuala',
    ]);
    $household = Household::create([
        'kelurahan_id' => $kelurahan->id,
        'no_kk' => '6471010101010001',
        'alamat' => 'Jalan Rahasia Nomor 7 RT 01',
    ]);
    $individual = Individual::create([
        'household_id' => $household->id,
        'nama' => 'Budi Santoso',
        'nik' => '6471010101010007',
        'tgl_lahir' => '1990-05-17',
        'is_difabel' => $withDisability,
    ]);
    if ($withDisability) {
        Disability::create([
            'individual_id' => $individual->id,
            'jenis' => DisabilityType::Netra->value,
            'tingkat' => 'ringan',
        ]);
    }

    return $individual->fresh(['household.kelurahan', 'disabilities']);
}

it('emits exactly the allowed public keys', function () {
    $individual = makeIndividual();

    $array = (new PublicIndividualResource($individual))->toArray(request());

    expect(array_keys($array))->toEqualCanonicalizing([
        'nama_mask',
        'kelurahan',
        'is_difabel',
    ]);
});

it('never leaks any PII plaintext in the serialized JSON', function () {
    $individual = makeIndividual(withDisability: true);

    $resource = new PublicIndividualResource($individual);
    $json = $resource->response()->getContent();

    expect($json)
        ->not->toContain('6471010101010007') // nik
        ->not->toContain('6471010101010001') // no_kk
        ->not->toContain('Jalan Rahasia Nomor 7 RT 01') // alamat
        ->not->toContain('1990-05-17') // tgl_lahir
        ->not->toContain('Budi Santoso'); // unmasked nama

    $array = $resource->toArray(request());
    expect($array['nama_mask'])->toBe('B*** S***')
        ->and($array['kelurahan'])->toBe('Bontang Kuala')
        ->and($array['is_difabel'])->toBeTrue();
});
