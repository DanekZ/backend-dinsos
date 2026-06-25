<?php

use App\Enums\DisbursementStatus;
use App\Enums\UserRole;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

function makeDisbursementIndividual(): Individual
{
    $kecamatan = Kecamatan::factory()->create();
    $kelurahan = Kelurahan::factory()->create(['kecamatan_id' => $kecamatan->id]);
    $household = Household::factory()->create(['kelurahan_id' => $kelurahan->id]);

    return Individual::factory()->create(['household_id' => $household->id]);
}

it('creates a disbursement linked to a program and individual', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $program = BansosProgram::factory()->create();
    $individual = makeDisbursementIndividual();

    $response = actingAs($admin, 'sanctum')->postJson('/api/staff/disbursements', [
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'periode' => '2026-06',
        'nominal' => 5000000000, // > 2^31, must survive as int
        'status' => 'disalurkan',
        'tanggal_salur' => '2026-06-10',
        'metode' => 'transfer',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.program_id', $program->id)
        ->assertJsonPath('data.individual_id', $individual->id)
        ->assertJsonPath('data.nominal', 5000000000)
        ->assertJsonPath('data.status', 'disalurkan');

    $row = BansosDisbursement::first();
    expect($row->nominal)->toBe(5000000000)
        ->and($row->status)->toBe(DisbursementStatus::Disalurkan);

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'disbursement.create',
        'entity' => 'BansosDisbursement',
    ]);
});

it('rejects when neither individual_id nor household_id is provided', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $program = BansosProgram::factory()->create();

    $response = actingAs($admin, 'sanctum')->postJson('/api/staff/disbursements', [
        'program_id' => $program->id,
        'periode' => '2026-06',
        'nominal' => 100000,
        'status' => 'pending',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['individual_id']);
});

it('validates program_id exists, status enum, and nominal >= 0', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $individual = makeDisbursementIndividual();

    $response = actingAs($admin, 'sanctum')->postJson('/api/staff/disbursements', [
        'program_id' => 999999,
        'individual_id' => $individual->id,
        'periode' => '2026-06',
        'nominal' => -5,
        'status' => 'tidak_valid',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['program_id', 'nominal', 'status']);
});

it('filters index by status=disalurkan', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $program = BansosProgram::factory()->create();
    $individual = makeDisbursementIndividual();

    BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'status' => DisbursementStatus::Disalurkan,
    ]);
    BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'status' => DisbursementStatus::Pending,
    ]);

    $response = actingAs($admin, 'sanctum')->getJson('/api/staff/disbursements?status=disalurkan');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'disalurkan');
});

it('filters index by program_id and individual_id', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $programA = BansosProgram::factory()->create();
    $programB = BansosProgram::factory()->create();
    $individual = makeDisbursementIndividual();

    BansosDisbursement::factory()->create([
        'program_id' => $programA->id,
        'individual_id' => $individual->id,
    ]);
    BansosDisbursement::factory()->create([
        'program_id' => $programB->id,
        'individual_id' => $individual->id,
    ]);

    actingAs($admin, 'sanctum')
        ->getJson('/api/staff/disbursements?program_id=' . $programA->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.program_id', $programA->id);

    actingAs($admin, 'sanctum')
        ->getJson('/api/staff/disbursements?individual_id=' . $individual->id)
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

it('updates a disbursement status', function () {
    $operator = User::factory()->create(['role' => UserRole::operator]);
    $program = BansosProgram::factory()->create();
    $individual = makeDisbursementIndividual();
    $disbursement = BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'status' => DisbursementStatus::Pending,
    ]);

    $response = actingAs($operator, 'sanctum')->putJson(
        '/api/staff/disbursements/' . $disbursement->id,
        ['status' => 'disalurkan']
    );

    $response->assertOk()
        ->assertJsonPath('data.status', 'disalurkan');

    expect($disbursement->fresh()->status)->toBe(DisbursementStatus::Disalurkan);

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'disbursement.update',
        'entity' => 'BansosDisbursement',
        'entity_id' => $disbursement->id,
    ]);
});

it('deletes a disbursement and writes an audit log', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $program = BansosProgram::factory()->create();
    $individual = makeDisbursementIndividual();
    $disbursement = BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
    ]);

    $response = actingAs($admin, 'sanctum')->deleteJson('/api/staff/disbursements/' . $disbursement->id);

    $response->assertOk();
    expect(BansosDisbursement::find($disbursement->id))->toBeNull();
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'disbursement.delete',
        'entity' => 'BansosDisbursement',
        'entity_id' => $disbursement->id,
    ]);
});

it('forbids a viewer from creating a disbursement', function () {
    $viewer = User::factory()->create(['role' => UserRole::viewer]);
    $program = BansosProgram::factory()->create();
    $individual = makeDisbursementIndividual();

    actingAs($viewer, 'sanctum')->postJson('/api/staff/disbursements', [
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'periode' => '2026-06',
        'nominal' => 100000,
        'status' => 'pending',
    ])->assertStatus(403);
});

it('forbids a viewer from updating or deleting a disbursement', function () {
    $viewer = User::factory()->create(['role' => UserRole::viewer]);
    $program = BansosProgram::factory()->create();
    $individual = makeDisbursementIndividual();
    $disbursement = BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
    ]);

    actingAs($viewer, 'sanctum')
        ->putJson('/api/staff/disbursements/' . $disbursement->id, ['status' => 'gagal'])
        ->assertStatus(403);

    actingAs($viewer, 'sanctum')
        ->deleteJson('/api/staff/disbursements/' . $disbursement->id)
        ->assertStatus(403);
});

it('requires authentication for the disbursements index', function () {
    getJson('/api/staff/disbursements')->assertStatus(401);
});

it('rejects update that clears both individual_id and household_id', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $program = BansosProgram::factory()->create();
    $individual = makeDisbursementIndividual();
    $disbursement = BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'household_id' => null,
    ]);

    $response = actingAs($admin, 'sanctum')->putJson(
        '/api/staff/disbursements/' . $disbursement->id,
        ['individual_id' => null, 'household_id' => null]
    );

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['individual_id']);
});

it('accepts update that sets household_id while nulling individual_id', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $program = BansosProgram::factory()->create();
    $individual = makeDisbursementIndividual();
    $kecamatan = Kecamatan::factory()->create();
    $kelurahan = Kelurahan::factory()->create(['kecamatan_id' => $kecamatan->id]);
    $household = Household::factory()->create(['kelurahan_id' => $kelurahan->id]);
    $disbursement = BansosDisbursement::factory()->create([
        'program_id' => $program->id,
        'individual_id' => $individual->id,
        'household_id' => null,
    ]);

    $response = actingAs($admin, 'sanctum')->putJson(
        '/api/staff/disbursements/' . $disbursement->id,
        ['individual_id' => null, 'household_id' => $household->id]
    );

    $response->assertOk()
        ->assertJsonPath('data.household_id', $household->id);

    expect($disbursement->fresh()->individual_id)->toBeNull()
        ->and($disbursement->fresh()->household_id)->toBe($household->id);
});
