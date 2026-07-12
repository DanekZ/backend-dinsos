<?php

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Household;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

function makeHouseholdKelurahan(?string $kelurahanNama = null): Kelurahan
{
    $kecamatan = \App\Models\Kecamatan::firstOrCreate(['nama' => 'Bontang Utara']);

    return Kelurahan::create([
        'kecamatan_id' => $kecamatan->id,
        'nama' => $kelurahanNama ?? 'Bontang Baru ' . uniqid(),
    ]);
}

it('lets an operator create a household and writes an audit row with encrypted no_kk', function () {
    $operator = User::factory()->create(['role' => UserRole::operator]);
    $kelurahan = makeHouseholdKelurahan();

    $payload = [
        'no_kk' => '6474010101010001',
        'alamat' => 'Jl. Mawar No. 1',
        'kelurahan_id' => $kelurahan->id,
        'desil' => 3,
    ];

    $response = actingAs($operator, 'sanctum')
        ->postJson('/api/staff/households', $payload);

    $response->assertCreated()
        ->assertJsonPath('data.no_kk', '6474010101010001')
        ->assertJsonPath('data.alamat', 'Jl. Mawar No. 1')
        ->assertJsonPath('data.desil', 3)
        ->assertJsonPath('data.kelurahan_id', $kelurahan->id);

    $id = $response->json('data.id');

    $household = Household::findOrFail($id);
    expect($household->no_kk)->toBe('6474010101010001');
    expect($household->no_kk_hash)->not->toBeNull();

    // Encrypted at rest: raw column is not the plaintext.
    $raw = \DB::table('households')->where('id', $id)->value('no_kk');
    expect($raw)->not->toBe('6474010101010001');

    $audit = AuditLog::where('action', 'household.create')
        ->where('entity', 'households')
        ->where('entity_id', $id)
        ->first();
    expect($audit)->not->toBeNull();
});

it('lists households paginated and filters by kelurahan_id', function () {
    $viewer = User::factory()->create(['role' => UserRole::viewer]);
    $kelA = makeHouseholdKelurahan();
    $kelB = \App\Models\Kelurahan::create([
        'kecamatan_id' => $kelA->kecamatan_id,
        'nama' => 'Belimbing',
    ]);

    Household::create(['no_kk' => '6474010101010002', 'alamat' => 'A', 'kelurahan_id' => $kelA->id, 'desil' => 1]);
    Household::create(['no_kk' => '6474010101010003', 'alamat' => 'B', 'kelurahan_id' => $kelB->id, 'desil' => 2]);

    actingAs($viewer, 'sanctum')
        ->getJson('/api/staff/households')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data', 'links', 'meta']);

    actingAs($viewer, 'sanctum')
        ->getJson('/api/staff/households?kelurahan_id=' . $kelA->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.kelurahan_id', $kelA->id);
});

it('masks no_kk for a viewer but shows other fields', function () {
    $viewer = User::factory()->create(['role' => UserRole::viewer]);
    $kelurahan = makeHouseholdKelurahan();
    $household = Household::create([
        'no_kk' => '6474010101010004',
        'alamat' => 'Jl. Melati',
        'kelurahan_id' => $kelurahan->id,
        'desil' => 5,
    ]);

    actingAs($viewer, 'sanctum')
        ->getJson('/api/staff/households/' . $household->id)
        ->assertOk()
        ->assertJsonPath('data.no_kk', '647401******0004')
        ->assertJsonPath('data.alamat', 'Jl. Melati');
});

it('shows raw no_kk to an operator (editor)', function () {
    $operator = User::factory()->create(['role' => UserRole::operator]);
    $kelurahan = makeHouseholdKelurahan();
    $household = Household::create([
        'no_kk' => '6474010101010004',
        'alamat' => 'Jl. Melati',
        'kelurahan_id' => $kelurahan->id,
        'desil' => 5,
    ]);

    actingAs($operator, 'sanctum')
        ->getJson('/api/staff/households/' . $household->id)
        ->assertOk()
        ->assertJsonPath('data.no_kk', '6474010101010004');
});

it('lets an operator update a household desil and writes an audit row', function () {
    $operator = User::factory()->create(['role' => UserRole::operator]);
    $kelurahan = makeHouseholdKelurahan();
    $household = Household::create([
        'no_kk' => '6474010101010005',
        'alamat' => 'Jl. Anggrek',
        'kelurahan_id' => $kelurahan->id,
        'desil' => 4,
    ]);

    actingAs($operator, 'sanctum')
        ->putJson('/api/staff/households/' . $household->id, [
            'no_kk' => '6474010101010005',
            'alamat' => 'Jl. Anggrek',
            'kelurahan_id' => $kelurahan->id,
            'desil' => 8,
        ])
        ->assertOk()
        ->assertJsonPath('data.desil', 8);

    expect(Household::find($household->id)->desil)->toBe(8);
    expect(AuditLog::where('action', 'household.update')->where('entity_id', $household->id)->exists())->toBeTrue();
});

it('forbids a viewer from creating a household', function () {
    $viewer = User::factory()->create(['role' => UserRole::viewer]);
    $kelurahan = makeHouseholdKelurahan();

    actingAs($viewer, 'sanctum')
        ->postJson('/api/staff/households', [
            'no_kk' => '6474010101010006',
            'alamat' => 'Jl. Kenanga',
            'kelurahan_id' => $kelurahan->id,
            'desil' => 2,
        ])
        ->assertForbidden();
});

it('validates payload with Bahasa Indonesia messages', function () {
    $operator = User::factory()->create(['role' => UserRole::operator]);

    actingAs($operator, 'sanctum')
        ->postJson('/api/staff/households', [
            'no_kk' => '123',
            'desil' => 99,
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.no_kk.0', 'No. KK harus terdiri dari 16 digit angka.')
        ->assertJsonPath('errors.alamat.0', 'Alamat wajib diisi.')
        ->assertJsonPath('errors.kelurahan_id.0', 'Kelurahan wajib dipilih.')
        ->assertJsonPath('errors.desil.0', 'Desil harus bernilai antara 1 sampai 10.');
});

it('lets an admin delete a household and writes an audit row', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $kelurahan = makeHouseholdKelurahan();
    $household = Household::create([
        'no_kk' => '6474010101010007',
        'alamat' => 'Jl. Dahlia',
        'kelurahan_id' => $kelurahan->id,
        'desil' => 6,
    ]);

    actingAs($admin, 'sanctum')
        ->deleteJson('/api/staff/households/' . $household->id)
        ->assertNoContent();

    expect(Household::find($household->id))->toBeNull();
    expect(AuditLog::where('action', 'household.delete')->where('entity_id', $household->id)->exists())->toBeTrue();
});

it('rejects unauthenticated access', function () {
    getJson('/api/staff/households')->assertUnauthorized();
});

it('lets an admin create a household (201)', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $kelurahan = makeHouseholdKelurahan();

    actingAs($admin, 'sanctum')
        ->postJson('/api/staff/households', [
            'no_kk'        => '6471000000000099',
            'alamat'       => 'Jl. Admin No. 1',
            'kelurahan_id' => $kelurahan->id,
            'desil'        => 1,
        ])
        ->assertCreated()
        ->assertJsonPath('data.desil', 1);
});

it('caps per_page at 100 to prevent full-table dumps', function () {
    $viewer = User::factory()->create(['role' => UserRole::viewer]);
    $kelurahan = makeHouseholdKelurahan();

    // Seed 5 rows — if per_page cap is enforced the response just has those 5
    for ($i = 1; $i <= 5; $i++) {
        Household::create([
            'no_kk'        => '647400000000' . str_pad($i, 4, '0', STR_PAD_LEFT),
            'alamat'       => "Jl. Test $i",
            'kelurahan_id' => $kelurahan->id,
            'desil'        => 1,
        ]);
    }

    // Request per_page=99999 — must be silently capped, not throw / return >100
    $response = actingAs($viewer, 'sanctum')
        ->getJson('/api/staff/households?per_page=99999')
        ->assertOk();

    expect($response->json('meta.per_page'))->toBeLessThanOrEqual(100);
});

it('audit after_json on create has no plaintext no_kk or alamat', function () {
    $operator  = User::factory()->create(['role' => UserRole::operator]);
    $kelurahan = makeHouseholdKelurahan();

    $knownNoKk = '6471000000000001';

    $response = actingAs($operator, 'sanctum')
        ->postJson('/api/staff/households', [
            'no_kk'        => $knownNoKk,
            'alamat'       => 'Jl. Rahasia No. 1',
            'kelurahan_id' => $kelurahan->id,
            'desil'        => 2,
        ])
        ->assertCreated();

    $id = $response->json('data.id');

    $audit = AuditLog::where('action', 'household.create')
        ->where('entity_id', $id)
        ->firstOrFail();

    $afterJson = json_encode($audit->after_json);

    // Non-vacuous: known plaintext must NOT appear
    expect($afterJson)->not->toContain($knownNoKk);
    expect($afterJson)->not->toContain('Jl. Rahasia No. 1');

    // Non-PII identifiers MUST be present
    $household = Household::findOrFail($id);
    expect($afterJson)->toContain((string) $household->no_kk_hash);
    expect($afterJson)->toContain((string) $kelurahan->id);
});

it('audit before_json on update has no plaintext no_kk or alamat', function () {
    $operator  = User::factory()->create(['role' => UserRole::operator]);
    $kelurahan = makeHouseholdKelurahan();

    $knownNoKk = '6471000000000002';

    $household = Household::create([
        'no_kk'        => $knownNoKk,
        'alamat'       => 'Jl. Rahasia Update',
        'kelurahan_id' => $kelurahan->id,
        'desil'        => 3,
    ]);

    actingAs($operator, 'sanctum')
        ->putJson('/api/staff/households/' . $household->id, [
            'no_kk'        => $knownNoKk,
            'alamat'       => 'Jl. Rahasia Update',
            'kelurahan_id' => $kelurahan->id,
            'desil'        => 5,
        ])
        ->assertOk();

    $audit = AuditLog::where('action', 'household.update')
        ->where('entity_id', $household->id)
        ->firstOrFail();

    $beforeJson = json_encode($audit->before_json);
    $afterJson  = json_encode($audit->after_json);

    // Plaintext no_kk must NOT appear in either snapshot
    expect($beforeJson)->not->toContain($knownNoKk);
    expect($afterJson)->not->toContain($knownNoKk);
    expect($beforeJson)->not->toContain('Jl. Rahasia Update');
    expect($afterJson)->not->toContain('Jl. Rahasia Update');

    // no_kk_hash and kelurahan_id MUST appear
    $household->refresh();
    expect($beforeJson)->toContain((string) $household->no_kk_hash);
    expect($afterJson)->toContain((string) $household->no_kk_hash);
});
