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

function makeHouseholdKelurahan(): Kelurahan
{
    $kecamatan = \App\Models\Kecamatan::create(['nama' => 'Bontang Utara']);

    return Kelurahan::create([
        'kecamatan_id' => $kecamatan->id,
        'nama' => 'Bontang Baru',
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

it('shows a single household with decrypted PII for staff', function () {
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
        ->assertJsonPath('data.no_kk', '6474010101010004')
        ->assertJsonPath('data.alamat', 'Jl. Melati');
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
