<?php

use App\Enums\BansosJenis;
use App\Enums\DisabilityType;
use App\Enums\DisbursementStatus;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use App\Models\Disability;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

function aggregatePdfFixture(): void
{
    $kelurahan = Kelurahan::factory()->create(['nama' => 'Bontang Baru']);
    $household = Household::factory()->create([
        'kelurahan_id' => $kelurahan->id,
        'no_kk' => '6474010101010001',
        'alamat' => 'Jalan Rahasia',
        'desil' => 2,
    ]);
    $individual = Individual::factory()->create([
        'household_id' => $household->id,
        'nama' => 'Budi Santoso',
        'nik' => '6474010101900001',
        'is_difabel' => true,
    ]);
    $program = BansosProgram::factory()->create(['jenis' => BansosJenis::Pkh]);
    Disability::factory()->create(['individual_id' => $individual->id, 'jenis' => DisabilityType::Fisik]);
    BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'household_id' => $household->id,
        'nominal' => 250000,
        'status' => DisbursementStatus::Disalurkan,
    ]);
}

function expectAggregatePdfSafe(string $body): void
{
    expect($body)->toStartWith('%PDF-1.4')
        ->toContain('Laporan')
        ->not->toContain('6474010101900001')
        ->not->toContain('6474010101010001')
        ->not->toContain('Jalan Rahasia')
        ->not->toContain('Budi Santoso');
}

it('returns public aggregate PDF without PII sentinels', function () {
    aggregatePdfFixture();

    $response = get('/api/public/reports/aggregate.pdf');

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->headers->get('Cache-Control'))->toContain('s-maxage=300');
    expectAggregatePdfSafe($response->getContent());
});

it('returns staff aggregate PDF without row-level PII sentinels', function () {
    aggregatePdfFixture();
    $staff = User::factory()->create();

    $response = actingAs($staff, 'sanctum')->get('/api/staff/reports/aggregate.pdf');

    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($response->headers->get('Cache-Control') ?? '')->not->toContain('s-maxage');
    expectAggregatePdfSafe($response->getContent());
});

it('rejects unauthenticated staff aggregate PDF access', function () {
    get('/api/staff/reports/aggregate.pdf')->assertUnauthorized();
});
