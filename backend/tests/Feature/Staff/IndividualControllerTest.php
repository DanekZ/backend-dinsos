<?php

use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Disability;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

function makeIndividualHousehold(): Household
{
    $kec = Kecamatan::create(['nama' => 'Bontang Selatan ' . uniqid()]);
    $kel = Kelurahan::create(['kecamatan_id' => $kec->id, 'nama' => 'Tanjung Laut ' . uniqid()]);

    return Household::create([
        'no_kk' => '6474' . str_pad((string) random_int(1, 999999999999), 12, '0', STR_PAD_LEFT),
        'alamat' => 'Jl. Mawar No. 1',
        'kelurahan_id' => $kel->id,
    ]);
}

function adminUser(): User
{
    return User::factory()->create(['role' => UserRole::admin]);
}

function operatorUser(): User
{
    return User::factory()->create(['role' => UserRole::operator]);
}

function viewerUser(): User
{
    return User::factory()->create(['role' => UserRole::viewer]);
}

it('creates an individual with one disability and encrypts nik at rest', function () {
    $hh = makeIndividualHousehold();

    actingAs(adminUser(), 'sanctum');

    $payload = [
        'nik' => '6474010101010001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-05-17',
        'jenis_kelamin' => 'L',
        'household_id' => $hh->id,
        'hubungan_keluarga' => 'Kepala Keluarga',
        'is_difabel' => true,
        'disabilities' => [
            [
                'jenis' => DisabilityType::Fisik->value,
                'tingkat' => DisabilityLevel::Sedang->value,
                'keterangan' => 'Kaki kanan',
            ],
        ],
    ];

    $res = postJson('/api/staff/individuals', $payload);

    $res->assertCreated()
        ->assertJsonPath('data.nama', 'Budi Santoso')
        ->assertJsonPath('data.nik', '6474010101010001')
        ->assertJsonPath('data.disabilities.0.jenis', DisabilityType::Fisik->value);

    $id = $res->json('data.id');

    // nik encrypted at rest: raw column is not the plaintext
    $raw = \DB::table('individuals')->where('id', $id)->value('nik');
    expect($raw)->not->toBe('6474010101010001');

    // nik_hash auto-set
    $this->assertDatabaseHas('individuals', [
        'id' => $id,
        'nik_hash' => NikHasher::hash('6474010101010001'),
    ]);

    // disability persisted
    $this->assertDatabaseHas('disabilities', [
        'individual_id' => $id,
        'jenis' => DisabilityType::Fisik->value,
        'tingkat' => DisabilityLevel::Sedang->value,
    ]);

    // audit recorded
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'individual.create',
        'entity' => 'Individual',
        'entity_id' => $id,
    ]);

    // audit after_json must NOT contain plaintext nik
    $audit = AuditLog::where('action', 'individual.create')
        ->where('entity_id', $id)
        ->firstOrFail();

    $afterJson = json_encode($audit->after_json);
    expect($afterJson)->not->toContain('6474010101010001');
});

it('rejects a duplicate nik with a 422 and not a 500', function () {
    $hh = makeIndividualHousehold();

    Individual::create([
        'nik' => '6474010101010001',
        'nama' => 'Existing',
        'tgl_lahir' => '1985-01-01',
        'jenis_kelamin' => 'L',
        'household_id' => $hh->id,
    ]);

    actingAs(adminUser(), 'sanctum');

    $res = postJson('/api/staff/individuals', [
        'nik' => '6474010101010001',
        'nama' => 'Budi Baru',
        'tgl_lahir' => '1990-05-17',
        'jenis_kelamin' => 'L',
        'household_id' => $hh->id,
    ]);

    $res->assertStatus(422)
        ->assertJsonPath('errors.nik.0', 'NIK sudah terdaftar.');
});

it('updates an individual and syncs disabilities', function () {
    $hh = makeIndividualHousehold();

    $ind = Individual::create([
        'nik' => '6474010101010002',
        'nama' => 'Lama',
        'tgl_lahir' => '1980-02-02',
        'jenis_kelamin' => 'P',
        'household_id' => $hh->id,
    ]);
    Disability::create([
        'individual_id' => $ind->id,
        'jenis' => DisabilityType::Netra->value,
        'tingkat' => DisabilityLevel::Ringan->value,
    ]);

    actingAs(operatorUser(), 'sanctum');

    $res = putJson("/api/staff/individuals/{$ind->id}", [
        'nik' => '6474010101010002',
        'nama' => 'Baru',
        'tgl_lahir' => '1980-02-02',
        'jenis_kelamin' => 'P',
        'household_id' => $hh->id,
        'is_difabel' => true,
        'disabilities' => [
            [
                'jenis' => DisabilityType::Rungu->value,
                'tingkat' => DisabilityLevel::Berat->value,
            ],
        ],
    ]);

    $res->assertOk()->assertJsonPath('data.nama', 'Baru');

    expect(Disability::where('individual_id', $ind->id)->count())->toBe(1);
    $this->assertDatabaseHas('disabilities', [
        'individual_id' => $ind->id,
        'jenis' => DisabilityType::Rungu->value,
        'tingkat' => DisabilityLevel::Berat->value,
    ]);
    $this->assertDatabaseMissing('disabilities', [
        'individual_id' => $ind->id,
        'jenis' => DisabilityType::Netra->value,
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'individual.update',
        'entity_id' => $ind->id,
    ]);

    // audit before_json must NOT contain plaintext nik
    $audit = AuditLog::where('action', 'individual.update')
        ->where('entity_id', $ind->id)
        ->firstOrFail();

    $beforeJson = json_encode($audit->before_json);
    expect($beforeJson)->not->toContain('6474010101010002');
    expect($beforeJson)->toContain('nik_hash');
});

it('filters the index by is_difabel', function () {
    $hh = makeIndividualHousehold();

    $difabel = Individual::create([
        'nik' => '6474010101010010',
        'nama' => 'Difabel',
        'tgl_lahir' => '1991-03-03',
        'jenis_kelamin' => 'L',
        'household_id' => $hh->id,
        'is_difabel' => true,
    ]);
    Individual::create([
        'nik' => '6474010101010011',
        'nama' => 'Non Difabel',
        'tgl_lahir' => '1992-04-04',
        'jenis_kelamin' => 'P',
        'household_id' => $hh->id,
        'is_difabel' => false,
    ]);

    actingAs(viewerUser(), 'sanctum');

    $res = getJson('/api/staff/individuals?is_difabel=1');

    $res->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $difabel->id);
});

it('forbids a viewer from creating an individual', function () {
    $hh = makeIndividualHousehold();

    actingAs(viewerUser(), 'sanctum');

    $res = postJson('/api/staff/individuals', [
        'nik' => '6474010101010099',
        'nama' => 'X',
        'tgl_lahir' => '1990-01-01',
        'jenis_kelamin' => 'L',
        'household_id' => $hh->id,
    ]);

    $res->assertForbidden();
});

it('requires authentication', function () {
    $res = getJson('/api/staff/individuals');
    $res->assertUnauthorized();
});

it('deletes an individual and its disabilities', function () {
    $hh = makeIndividualHousehold();

    $ind = Individual::create([
        'nik' => '6474010101010020',
        'nama' => 'Hapus',
        'tgl_lahir' => '1979-06-06',
        'jenis_kelamin' => 'L',
        'household_id' => $hh->id,
    ]);
    Disability::create([
        'individual_id' => $ind->id,
        'jenis' => DisabilityType::Mental->value,
        'tingkat' => DisabilityLevel::Sedang->value,
    ]);

    actingAs(adminUser(), 'sanctum');

    deleteJson("/api/staff/individuals/{$ind->id}")->assertOk();

    $this->assertDatabaseMissing('individuals', ['id' => $ind->id]);
    $this->assertDatabaseMissing('disabilities', ['individual_id' => $ind->id]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'individual.delete',
        'entity_id' => $ind->id,
    ]);
});

it('caps per_page at 100 for individuals index', function () {
    $hh = makeIndividualHousehold();

    for ($i = 1; $i <= 3; $i++) {
        Individual::create([
            'nik' => '6474999999' . str_pad($i, 6, '0', STR_PAD_LEFT),
            'nama' => "Test $i",
            'tgl_lahir' => '1990-01-01',
            'jenis_kelamin' => 'L',
            'household_id' => $hh->id,
        ]);
    }

    actingAs(viewerUser(), 'sanctum');

    $res = getJson('/api/staff/individuals?per_page=99999');
    $res->assertOk();
    expect($res->json('meta.per_page'))->toBeLessThanOrEqual(100);
});
