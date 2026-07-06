<?php

use App\Enums\BansosJenis;
use App\Enums\DisbursementStatus;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kelurahan;
use function Pest\Laravel\getJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function makePublicDisbursement(string $nama, string $nik, string $alamat, Kelurahan $kelurahan, BansosProgram $program): BansosDisbursement
{
    $household = Household::factory()->create([
        'kelurahan_id' => $kelurahan->id,
        'alamat' => $alamat,
    ]);

    $individual = Individual::factory()->create([
        'household_id' => $household->id,
        'nama' => $nama,
        'nik' => $nik,
    ]);

    return BansosDisbursement::factory()->create([
        'individual_id' => $individual->id,
        'program_id' => $program->id,
        'periode' => '2026-01',
        'status' => DisbursementStatus::Disalurkan,
        'nominal' => 200000,
    ]);
}

it('returns masked rows and never exposes plaintext PII', function () {
    $kelurahan = Kelurahan::factory()->create(['nama' => 'Bontang Baru']);
    $program = BansosProgram::factory()->create(['nama' => 'PKH', 'jenis' => BansosJenis::Pkh]);

    makePublicDisbursement('Budi Santoso', '6474010101900001', 'Jalan Rahasia No 7', $kelurahan, $program);

    $response = getJson('/api/public/penerima');

    $response->assertOk();

    $body = $response->getContent();
    expect($body)->toContain('B*** S***');
    expect($body)->not->toContain('Budi');
    expect($body)->not->toContain('6474010101900001');
    expect($body)->not->toContain('Jalan Rahasia No 7');

    $response->assertJsonPath('data.0.nama_mask', 'B*** S***')
        ->assertJsonPath('data.0.kelurahan', 'Bontang Baru')
        ->assertJsonPath('data.0.program', 'PKH');
});

it('does not add public cache headers to the penerima list', function () {
    $response = getJson('/api/public/penerima');

    expect($response->headers->get('Cache-Control') ?? '')->not->toContain('s-maxage');
});

it('exposes pagination metadata', function () {
    $kelurahan = Kelurahan::factory()->create();
    $program = BansosProgram::factory()->create();

    for ($i = 0; $i < 3; $i++) {
        makePublicDisbursement("Nama {$i}", "647401010190000{$i}", "Alamat {$i}", $kelurahan, $program);
    }

    $response = getJson('/api/public/penerima');

    $response->assertOk()
        ->assertJsonStructure([
            'data',
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['current_page', 'per_page', 'total'],
        ]);
});

it('narrows results when filtered by kelurahan_id', function () {
    $kelA = Kelurahan::factory()->create(['nama' => 'Bontang Baru']);
    $kelB = Kelurahan::factory()->create(['nama' => 'Berbas Pantai']);
    $program = BansosProgram::factory()->create();

    makePublicDisbursement('Andi Wijaya', '6474010101900010', 'Alamat A', $kelA, $program);
    makePublicDisbursement('Citra Dewi', '6474010101900011', 'Alamat B', $kelB, $program);

    $response = getJson('/api/public/penerima?kelurahan_id=' . $kelA->id);

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.kelurahan', 'Bontang Baru');
});

it('filters by program_id, periode, and jenis', function () {
    $kelurahan = Kelurahan::factory()->create();
    $pkh = BansosProgram::factory()->create(['nama' => 'PKH', 'jenis' => BansosJenis::Pkh]);
    $blt = BansosProgram::factory()->create(['nama' => 'BLT', 'jenis' => BansosJenis::Blt]);

    $d1 = makePublicDisbursement('Eka Putri', '6474010101900020', 'Alamat E', $kelurahan, $pkh);
    makePublicDisbursement('Fajar Nugraha', '6474010101900021', 'Alamat F', $kelurahan, $blt);

    getJson('/api/public/penerima?program_id=' . $pkh->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.program', 'PKH');

    getJson('/api/public/penerima?jenis=blt')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.program', 'BLT');

    $d1->update(['periode' => '2026-02']);
    getJson('/api/public/penerima?periode=2026-02')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.nama_mask', 'E*** P***');
});
