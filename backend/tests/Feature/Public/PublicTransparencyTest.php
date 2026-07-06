<?php

use App\Enums\BansosJenis;
use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use App\Enums\DisbursementStatus;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use App\Models\Disability;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kelurahan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

function publicHouseholdFixture(): array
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
        'nama' => 'Andi Purnama',
        'nik' => '6474010101900001',
        'is_difabel' => true,
    ]);

    return compact('household', 'individual', 'kelurahan');
}

function publicDisbursementFixture(): array
{
    $fixture = publicHouseholdFixture();
    $program = BansosProgram::factory()->create(['nama' => 'PKH Tahap 1', 'jenis' => BansosJenis::Pkh]);
    $disbursement = BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $fixture['individual']->id,
        'household_id' => $fixture['household']->id,
        'periode' => '2026-01',
        'nominal' => 250000,
        'status' => DisbursementStatus::Disalurkan,
    ]);

    return [...$fixture, 'disbursement' => $disbursement, 'program' => $program];
}

function expectPublicContentNotToContainPii(string $content): void
{
    expect($content)->not->toContain('6474010101900001')
        ->not->toContain('6474010101010001')
        ->not->toContain('Jalan Rahasia')
        ->not->toContain('token');
}

function expectPublicRecipientKeys(array $recipient): void
{
    expect(array_keys($recipient))->toBe([
        'nama_mask', 'kelurahan', 'program', 'jenis', 'periode', 'status',
    ]);
}

function publicGetUris(): array
{
    return collect(Route::getRoutes())
        ->filter(fn ($route) => in_array('GET', $route->methods(), true))
        ->map(fn ($route) => $route->uri())
        ->filter(fn (string $uri) => str_starts_with($uri, 'api/public/'))
        ->values()
        ->all();
}

it('returns public desil transparency without PII', function () {
    Household::factory()->create(['desil' => 1, 'alamat' => 'Jalan Rahasia']);
    Household::factory()->create(['desil' => 1, 'no_kk' => '6474010101010001']);
    Household::factory()->create(['desil' => 3]);

    $response = getJson('/api/public/desil');

    $response->assertOk()
        ->assertJsonPath('data.distribusi.1', 2)
        ->assertJsonPath('data.distribusi.2', 0)
        ->assertJsonPath('data.distribusi.3', 1);

    expect($response->getContent())->not->toContain('Jalan Rahasia')
        ->not->toContain('6474010101010001');
});

it('returns public disability transparency without PII', function () {
    $individual = Individual::factory()->create([
        'nama' => 'Budi Santoso',
        'nik' => '6474010101900001',
        'is_difabel' => true,
    ]);
    Disability::factory()->create([
        'individual_id' => $individual->id,
        'jenis' => DisabilityType::Fisik,
        'tingkat' => DisabilityLevel::Berat,
    ]);

    $response = getJson('/api/public/difabel');

    $response->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.per_jenis.fisik', 1);

    expect($response->getContent())->not->toContain('Budi')
        ->not->toContain('6474010101900001');
});

it('returns public dashboard contract from real data without PII', function () {
    $fixture = publicDisbursementFixture();
    Disability::factory()->create([
        'individual_id' => $fixture['individual']->id,
        'jenis' => DisabilityType::Fisik,
    ]);

    $response = getJson('/api/public/dashboard');

    $response->assertOk()
        ->assertJsonPath('data.summary.total_penerima', 1)
        ->assertJsonPath('data.summary.total_dana', 250000)
        ->assertJsonPath('data.summary.jumlah_difabel', 1)
        ->assertJsonPath('data.penerima_per_kelurahan.Bontang Baru', 1)
        ->assertJsonPath('data.distribusi_desil.2', 1)
        ->assertJsonPath('data.difabel_per_jenis.fisik', 1);
    expectPublicContentNotToContainPii($response->getContent());
});

it('returns public privacy notice draft for portal and binding without PII', function () {
    $response = getJson('/api/public/privacy-notice');

    $response->assertOk()
        ->assertJsonPath('data.version', 'draft-pdp-2026-06');

    expect($response->json('data.portal'))->toHaveCount(5)
        ->and($response->json('data.binding'))->toHaveCount(2)
        ->and($response->getContent())->toContain('TBD_DINSOS_DPO_CONTACT');
    expectPublicContentNotToContainPii($response->getContent());
});

it('adds edge cache headers only to public aggregate routes', function () {
    foreach (publicCacheSafeUris() as $uri) {
        $response = get($uri)->assertOk();

        expect($response->headers->get('Cache-Control'))
            ->toContain('public')
            ->toContain('s-maxage=300');
    }

    expect(getJson('/api/public/penerima')->headers->get('Cache-Control') ?? '')
        ->not->toContain('s-maxage');
});

it('keeps every public GET API response free from synthetic PII sentinels', function () {
    publicDisbursementFixture();

    foreach (publicGetUris() as $uri) {
        $response = getJson('/'.$uri);
        $response->assertOk();
        expectPublicContentNotToContainPii($response->getContent());
    }
});

it('returns public recipient list contract without PII', function () {
    publicDisbursementFixture();

    $response = getJson('/api/public/penerima');

    $response->assertOk()
        ->assertJsonPath('data.0.nama_mask', 'A*** P***')
        ->assertJsonPath('data.0.kelurahan', 'Bontang Baru')
        ->assertJsonPath('data.0.program', 'PKH Tahap 1')
        ->assertJsonPath('data.0.jenis', 'pkh')
        ->assertJsonPath('data.0.periode', '2026-01')
        ->assertJsonPath('data.0.status', 'disalurkan');
    expectPublicRecipientKeys($response->json('data.0'));
    expectPublicContentNotToContainPii($response->getContent());
});

function publicCacheSafeUris(): array
{
    return [
        '/api/public/dashboard',
        '/api/public/desil',
        '/api/public/difabel',
        '/api/public/privacy-notice',
        '/api/public/reports/aggregate.pdf',
    ];
}
