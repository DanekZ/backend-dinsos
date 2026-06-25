<?php

use App\Enums\BansosJenis;
use App\Enums\SumberDana;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\BansosProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

it('lets an operator create a PKH program', function () {
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $response = actingAs($operator, 'sanctum')->postJson('/api/staff/bansos-programs', [
        'nama' => 'PKH 2026',
        'jenis' => 'pkh',
        'sumber_dana' => 'apbn',
        'periode_mulai' => '2026-01-01',
        'aktif' => true,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.nama', 'PKH 2026')
        ->assertJsonPath('data.jenis', 'pkh')
        ->assertJsonPath('data.sumber_dana', 'apbn')
        ->assertJsonPath('data.aktif', true);

    $program = BansosProgram::firstOrFail();
    expect($program->jenis)->toBe(BansosJenis::Pkh);
    expect($program->sumber_dana)->toBe(SumberDana::Apbn);

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'program.create',
        'entity' => 'BansosProgram',
        'entity_id' => $program->id,
    ]);
});

it('rejects invalid jenis with Bahasa Indonesia message', function () {
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $response = actingAs($operator, 'sanctum')->postJson('/api/staff/bansos-programs', [
        'nama' => 'Program X',
        'jenis' => 'tidak-valid',
        'sumber_dana' => 'apbn',
        'periode_mulai' => '2026-01-01',
        'aktif' => true,
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['jenis']);
    expect($response->json('errors.jenis.0'))->toBe('Jenis bansos tidak valid.');
});

it('lists programs for any authenticated staff', function () {
    $viewer = User::factory()->create(['role' => UserRole::viewer]);
    BansosProgram::factory()->create(['nama' => 'BPNT 2026', 'jenis' => BansosJenis::Bpnt]);

    $response = actingAs($viewer, 'sanctum')->getJson('/api/staff/bansos-programs');

    $response->assertOk()
        ->assertJsonPath('data.0.nama', 'BPNT 2026')
        ->assertJsonPath('data.0.jenis', 'bpnt');
});

it('shows a single program', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $program = BansosProgram::factory()->create(['nama' => 'BLT 2026']);

    $response = actingAs($admin, 'sanctum')->getJson("/api/staff/bansos-programs/{$program->id}");

    $response->assertOk()->assertJsonPath('data.nama', 'BLT 2026');
});

it('lets an operator update a program to toggle aktif', function () {
    $operator = User::factory()->create(['role' => UserRole::operator]);
    $program = BansosProgram::factory()->create(['aktif' => true]);

    $response = actingAs($operator, 'sanctum')->putJson("/api/staff/bansos-programs/{$program->id}", [
        'nama' => $program->nama,
        'jenis' => $program->jenis->value,
        'sumber_dana' => $program->sumber_dana->value,
        'periode_mulai' => $program->periode_mulai->format('Y-m-d'),
        'aktif' => false,
    ]);

    $response->assertOk()->assertJsonPath('data.aktif', false);
    expect($program->fresh()->aktif)->toBeFalse();

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'program.update',
        'entity' => 'BansosProgram',
        'entity_id' => $program->id,
    ]);
});

it('forbids a viewer from creating a program', function () {
    $viewer = User::factory()->create(['role' => UserRole::viewer]);

    $response = actingAs($viewer, 'sanctum')->postJson('/api/staff/bansos-programs', [
        'nama' => 'Program X',
        'jenis' => 'pkh',
        'sumber_dana' => 'apbn',
        'periode_mulai' => '2026-01-01',
        'aktif' => true,
    ]);

    $response->assertStatus(403);
    expect(BansosProgram::count())->toBe(0);
});

it('lets an admin delete a program', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $program = BansosProgram::factory()->create();

    $response = actingAs($admin, 'sanctum')->deleteJson("/api/staff/bansos-programs/{$program->id}");

    $response->assertOk()->assertJsonPath('message', 'Program bansos berhasil dihapus.');
    expect(BansosProgram::find($program->id))->toBeNull();

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'program.delete',
        'entity' => 'BansosProgram',
        'entity_id' => $program->id,
    ]);
});

it('blocks unauthenticated access to the program index', function () {
    getJson('/api/staff/bansos-programs')->assertStatus(401);
});

it('lets an admin create a program', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);

    $response = actingAs($admin, 'sanctum')->postJson('/api/staff/bansos-programs', [
        'nama' => 'PBI JK 2026',
        'jenis' => 'pbi_jk',
        'sumber_dana' => 'apbd_prov',
        'periode_mulai' => '2026-03-01',
        'aktif' => true,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.nama', 'PBI JK 2026')
        ->assertJsonPath('data.jenis', 'pbi_jk');

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'program.create',
        'entity' => 'BansosProgram',
    ]);
});
