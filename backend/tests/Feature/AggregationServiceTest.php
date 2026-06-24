<?php

use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use App\Enums\DisbursementStatus;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use App\Models\Disability;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Services\AggregationService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function seedAggregationDataset(): array
{
    $kec = Kecamatan::factory()->create(['nama' => 'Bontang Utara']);
    $kelA = Kelurahan::factory()->create(['kecamatan_id' => $kec->id, 'nama' => 'Bontang Kuala']);
    $kelB = Kelurahan::factory()->create(['kecamatan_id' => $kec->id, 'nama' => 'Guntung']);

    // Households: desil values across buckets, distributed over two kelurahan.
    $hhA1 = Household::factory()->create(['kelurahan_id' => $kelA->id, 'desil' => 1]);
    $hhA2 = Household::factory()->create(['kelurahan_id' => $kelA->id, 'desil' => 1]);
    $hhA3 = Household::factory()->create(['kelurahan_id' => $kelA->id, 'desil' => 3]);
    $hhB1 = Household::factory()->create(['kelurahan_id' => $kelB->id, 'desil' => 2]);
    $hhB2 = Household::factory()->create(['kelurahan_id' => $kelB->id, 'desil' => 10]);

    // Individuals. is_difabel flag set explicitly.
    $iA1 = Individual::factory()->create(['household_id' => $hhA1->id, 'is_difabel' => true]);
    $iA2 = Individual::factory()->create(['household_id' => $hhA2->id, 'is_difabel' => false]);
    $iA3 = Individual::factory()->create(['household_id' => $hhA3->id, 'is_difabel' => true]);
    $iB1 = Individual::factory()->create(['household_id' => $hhB1->id, 'is_difabel' => true]);
    $iB2 = Individual::factory()->create(['household_id' => $hhB2->id, 'is_difabel' => false]);

    // Disabilities for difabel individuals.
    Disability::factory()->create(['individual_id' => $iA1->id, 'jenis' => DisabilityType::Fisik, 'tingkat' => DisabilityLevel::Ringan]);
    Disability::factory()->create(['individual_id' => $iA3->id, 'jenis' => DisabilityType::Netra, 'tingkat' => DisabilityLevel::Berat]);
    Disability::factory()->create(['individual_id' => $iB1->id, 'jenis' => DisabilityType::Fisik, 'tingkat' => DisabilityLevel::Sedang]);

    // Shared program for disbursements (program_id is required).
    $program = BansosProgram::factory()->create();

    // Disbursements. Penerima = distinct individuals with a 'disalurkan' disbursement.
    // iA1: two disalurkan rows (must be counted once). iA2: one disalurkan. iA3: only pending (not a penerima).
    // iB1: one disalurkan. iB2: no disbursement.
    BansosDisbursement::factory()->create(['program_id' => $program->id, 'individual_id' => $iA1->id, 'nominal' => 200000, 'status' => DisbursementStatus::Disalurkan]);
    BansosDisbursement::factory()->create(['program_id' => $program->id, 'individual_id' => $iA1->id, 'nominal' => 300000, 'status' => DisbursementStatus::Disalurkan]);
    BansosDisbursement::factory()->create(['program_id' => $program->id, 'individual_id' => $iA2->id, 'nominal' => 150000, 'status' => DisbursementStatus::Disalurkan]);
    BansosDisbursement::factory()->create(['program_id' => $program->id, 'individual_id' => $iA3->id, 'nominal' => 999000, 'status' => DisbursementStatus::Pending]);
    BansosDisbursement::factory()->create(['program_id' => $program->id, 'individual_id' => $iB1->id, 'nominal' => 500000, 'status' => DisbursementStatus::Disalurkan]);

    return compact('kelA', 'kelB');
}

it('summary returns correct penerima, dana and difabel totals', function () {
    seedAggregationDataset();

    $result = app(AggregationService::class)->summary();

    // Distinct penerima with disalurkan: iA1, iA2, iB1 => 3.
    // Total dana disalurkan: 200000+300000+150000+500000 = 1150000.
    // Difabel individuals: iA1, iA3, iB1 => 3.
    expect($result)->toBe([
        'total_penerima' => 3,
        'total_dana' => 1150000,
        'jumlah_difabel' => 3,
    ]);
});

it('penerimaPerKelurahan counts distinct penerima per kelurahan name', function () {
    seedAggregationDataset();

    $result = app(AggregationService::class)->penerimaPerKelurahan();

    // Bontang Kuala: iA1, iA2 disalurkan => 2. Guntung: iB1 => 1.
    expect($result)->toBe([
        'Bontang Kuala' => 2,
        'Guntung' => 1,
    ]);
});

it('distribusiDesil counts households per desil bucket 1..10', function () {
    seedAggregationDataset();

    $result = app(AggregationService::class)->distribusiDesil();

    // desil 1 => 2 households, desil 2 => 1, desil 3 => 1, desil 10 => 1, rest 0.
    expect($result)->toBe([
        1 => 2,
        2 => 1,
        3 => 1,
        4 => 0,
        5 => 0,
        6 => 0,
        7 => 0,
        8 => 0,
        9 => 0,
        10 => 1,
    ]);
});

it('difabelPerJenis counts disabilities per type value', function () {
    seedAggregationDataset();

    $result = app(AggregationService::class)->difabelPerJenis();

    // fisik: iA1 + iB1 => 2. netra: iA3 => 1.
    expect($result['fisik'])->toBe(2);
    expect($result['netra'])->toBe(1);
    // Exact key set: no stray disability type should appear.
    expect(array_keys($result))->toEqualCanonicalizing(['fisik', 'netra']);
});

it('totalDana sums only disalurkan nominal', function () {
    seedAggregationDataset();

    expect(app(AggregationService::class)->totalDana())->toBe(1150000);
});

it('aggregation results expose no individual PII from seeded data', function () {
    seedAggregationDataset();

    // Seed an individual with known synthetic plaintext PII who is a penerima.
    $knownNik  = '3500000000000001';
    $knownNama = 'Penanda Rahasia';

    $kec    = Kecamatan::factory()->create(['nama' => 'Kec PII Test']);
    $kel    = Kelurahan::factory()->create(['kecamatan_id' => $kec->id, 'nama' => 'Kel PII Test']);
    $hh     = Household::factory()->create(['kelurahan_id' => $kel->id, 'desil' => 5]);
    $indPii = Individual::factory()->create([
        'household_id' => $hh->id,
        'nik'          => $knownNik,
        'nama'         => $knownNama,
        'is_difabel'   => false,
    ]);
    $program = BansosProgram::factory()->create();
    BansosDisbursement::factory()->create([
        'program_id'    => $program->id,
        'individual_id' => $indPii->id,
        'nominal'       => 100000,
        'status'        => DisbursementStatus::Disalurkan,
    ]);

    $service = app(AggregationService::class);
    $blob = json_encode([
        $service->summary(),
        $service->penerimaPerKelurahan(),
        $service->distribusiDesil(),
        $service->difabelPerJenis(),
        $service->totalDana(),
    ]);

    // Aggregates must never surface individual NIK or nama.
    expect($blob)->not->toContain($knownNik);
    expect($blob)->not->toContain($knownNama);
});
