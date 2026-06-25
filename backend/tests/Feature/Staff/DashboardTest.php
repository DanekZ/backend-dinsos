<?php

use App\Enums\BansosJenis;
use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use App\Enums\DisbursementStatus;
use App\Enums\SumberDana;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use App\Models\Disability;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

function seedDashboardDataset(): Kelurahan
{
    $kecamatan = Kecamatan::create(['nama' => 'Bontang Utara']);
    $kelurahan = Kelurahan::create([
        'kecamatan_id' => $kecamatan->id,
        'nama' => 'Guntung',
    ]);

    $household = Household::create([
        'no_kk' => '6474010101010001',
        'alamat' => 'Jl. Mawar No. 1',
        'kelurahan_id' => $kelurahan->id,
        'desil' => 1,
    ]);

    $individual = Individual::create([
        'nik' => '6474010101010001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
        'jenis_kelamin' => 'L',
        'household_id' => $household->id,
        'hubungan_keluarga' => 'kepala',
        'is_difabel' => true,
    ]);

    Disability::create([
        'individual_id' => $individual->id,
        'jenis' => DisabilityType::Fisik,
        'tingkat' => DisabilityLevel::Sedang,
        'keterangan' => 'sintetis',
    ]);

    $program = BansosProgram::create([
        'nama' => 'PKH 2026',
        'jenis' => BansosJenis::Pkh,
        'sumber_dana' => SumberDana::Apbn,
        'periode_mulai' => '2026-01-01',
        'aktif' => true,
    ]);

    BansosDisbursement::create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'household_id' => $household->id,
        'periode' => '2026-01',
        'nominal' => 750000,
        'status' => DisbursementStatus::Disalurkan,
        'tanggal_salur' => '2026-01-15',
        'metode' => 'transfer',
    ]);

    return $kelurahan;
}

it('returns the full aggregate dashboard for authenticated staff', function () {
    seedDashboardDataset();
    $staff = User::factory()->create();

    $response = actingAs($staff, 'sanctum')->getJson('/api/staff/dashboard');

    $response->assertOk()
        ->assertJsonStructure([
            'summary',
            'penerima_per_kelurahan',
            'distribusi_desil',
            'difabel_per_jenis',
            'total_dana',
        ]);

    expect($response->json('total_dana'))->toBe(750000);
    expect($response->json('summary'))->toBeArray()->not->toBeEmpty();
    expect($response->json('penerima_per_kelurahan'))->toBeArray()->not->toBeEmpty();
    expect($response->json('distribusi_desil'))->toBeArray()->not->toBeEmpty();
    expect($response->json('difabel_per_jenis'))->toBeArray()->not->toBeEmpty();
});

it('does not expose row-level PII in the dashboard payload', function () {
    seedDashboardDataset();
    $staff = User::factory()->create();

    $response = actingAs($staff, 'sanctum')->getJson('/api/staff/dashboard');

    $response->assertOk();
    $body = $response->getContent();

    expect($body)->not->toContain('6474010101010001');
    expect($body)->not->toContain('Jl. Mawar No. 1');
});

it('rejects unauthenticated access with 401', function () {
    seedDashboardDataset();

    getJson('/api/staff/dashboard')
        ->assertUnauthorized();
});
