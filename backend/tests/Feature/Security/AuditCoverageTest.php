<?php

use App\Enums\ImportJenis;
use App\Enums\ImportStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Household;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Individual;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Models\PinCredential;
use App\Models\User;
use App\Services\Import\ImportCommitter;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function auditCoverageKelurahan(): Kelurahan
{
    $kecamatan = Kecamatan::create(['nama' => 'Bontang Utara']);

    return Kelurahan::create(['kecamatan_id' => $kecamatan->id, 'nama' => 'Guntung']);
}

function auditCoverageRawRow(int $kelurahanId): array
{
    return [
        'nik' => '6474010101900101',
        'no_kk' => '6474019999000101',
        'nama' => 'Warga Audit',
        'alamat' => 'Jl. Audit',
        'kelurahan_id' => $kelurahanId,
        'program' => 'PKH',
        'jumlah' => 100000,
        'periode' => '2026-01',
    ];
}

function auditCoverageImportBatch(int $kelurahanId): ImportBatch
{
    $batch = ImportBatch::create([
        'jenis' => ImportJenis::Bansos, 'status' => ImportStatus::Preview,
        'file' => 'imports/audit.csv', 'total_rows' => 1, 'ok_rows' => 1, 'error_rows' => 0,
    ]);
    ImportRow::create([
        'import_id' => $batch->id, 'row_no' => 1,
        'raw_json' => auditCoverageRawRow($kelurahanId), 'errors' => [], 'is_valid' => true,
    ]);

    return $batch;
}

it('audits successful staff password login', function (): void {
    User::factory()->create([
        'email' => 'audit-login@dinsos.test',
        'password' => Hash::make('rahasia123'),
    ]);

    postJson('/api/auth/login', ['email' => 'audit-login@dinsos.test', 'password' => 'rahasia123'])
        ->assertOk();

    expect(AuditLog::where('action', 'auth.login')->exists())->toBeTrue();
});

it('audits successful penerima PIN login without plaintext credentials', function (): void {
    $nik = '6474010101900103';
    $nikHash = NikHasher::hash($nik);
    Individual::factory()->create(['nik' => $nik, 'nik_hash' => $nikHash]);
    PinCredential::create(['nik_hash' => $nikHash, 'pin' => '654321']);

    postJson('/api/auth/pin/login', ['nik' => $nik, 'pin' => '654321'])->assertOk();

    $audit = AuditLog::where('action', 'pin.login.success')->firstOrFail();
    expect(json_encode($audit->after_json))->not->toContain($nik)->not->toContain('654321');
});

it('audits import commit without plaintext source data', function (): void {
    Storage::fake('local');
    $admin = User::factory()->admin()->create();
    actingAs($admin, 'sanctum');

    app(ImportCommitter::class)->commit(auditCoverageImportBatch(auditCoverageKelurahan()->id));

    $audit = AuditLog::where('action', 'import.commit')->firstOrFail();
    expect(json_encode($audit->after_json))->not->toContain('6474010101900101');
});

it('audits staff report export', function (): void {
    $admin = User::factory()->admin()->create();

    actingAs($admin, 'sanctum')->get('/api/staff/reports/aggregate.pdf')->assertOk();

    expect(AuditLog::where('action', 'report.staff_aggregate.export')->exists())->toBeTrue();
});

it('audits staff detail access to PII', function (): void {
    $household = Household::factory()->create();
    $individual = Individual::factory()->create(['household_id' => $household->id, 'nik' => '6474010101900102']);
    $admin = User::factory()->admin()->create();

    actingAs($admin, 'sanctum')->getJson("/api/staff/individuals/{$individual->id}")->assertOk();

    $audit = AuditLog::where('action', 'individual.view_detail')->firstOrFail();
    expect(json_encode($audit->after_json))->not->toContain('6474010101900102');
});

it('audits sensitive staff data changes', function (): void {
    $operator = User::factory()->create(['role' => UserRole::operator]);

    actingAs($operator, 'sanctum')->postJson('/api/staff/bansos-programs', [
        'nama' => 'PKH Audit', 'jenis' => 'pkh', 'sumber_dana' => 'apbn',
        'periode_mulai' => '2026-01-01', 'aktif' => true,
    ])->assertCreated();

    expect(AuditLog::where('action', 'program.create')->exists())->toBeTrue();
});
