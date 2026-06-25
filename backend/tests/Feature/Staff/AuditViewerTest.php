<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

function seedAuditLogs(): void
{
    AuditLog::create([
        'actor_sub' => 'sub-001',
        'actor_nik' => '6474010101010001',
        'action' => 'create',
        'entity' => 'household',
        'entity_id' => 10,
        'before_json' => [],
        'after_json' => ['no_kk_hash' => 'abc'],
        'ip' => '10.0.0.1',
        'created_at' => now()->subMinutes(30),
        'updated_at' => now()->subMinutes(30),
    ]);

    AuditLog::create([
        'actor_sub' => 'sub-002',
        'actor_nik' => '6474010101010002',
        'action' => 'update',
        'entity' => 'individual',
        'entity_id' => 20,
        'before_json' => ['nama' => 'A'],
        'after_json' => ['nama' => 'B'],
        'ip' => '10.0.0.2',
        'created_at' => now()->subMinutes(10),
        'updated_at' => now()->subMinutes(10),
    ]);

    AuditLog::create([
        'actor_sub' => 'sub-001',
        'actor_nik' => '6474010101010001',
        'action' => 'delete',
        'entity' => 'household',
        'entity_id' => 30,
        'before_json' => ['no_kk_hash' => 'xyz'],
        'after_json' => [],
        'ip' => '10.0.0.3',
        'created_at' => now()->subMinutes(1),
        'updated_at' => now()->subMinutes(1),
    ]);
}

it('returns paginated audit logs newest first for admin', function () {
    seedAuditLogs();
    $admin = User::factory()->create(['role' => UserRole::admin]);

    $response = getJson('/api/staff/audit', [
        'Authorization' => 'Bearer '.$admin->createToken('test')->plainTextToken,
    ]);

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id', 'actor_sub', 'actor_nik', 'action',
                    'entity', 'entity_id', 'before_json', 'after_json',
                    'ip', 'created_at',
                ],
            ],
            'links',
            'meta',
        ])
        ->assertJsonPath('data.0.entity', 'household')
        ->assertJsonPath('data.0.action', 'delete')
        ->assertJsonPath('data.1.action', 'update')
        ->assertJsonPath('data.2.action', 'create')
        ->assertJsonPath('meta.total', 3);
});

it('filters audit logs by entity', function () {
    seedAuditLogs();
    $admin = User::factory()->create(['role' => UserRole::admin]);

    $response = getJson('/api/staff/audit?entity=household', [
        'Authorization' => 'Bearer '.$admin->createToken('test')->plainTextToken,
    ]);

    $response->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonCount(2, 'data');
});

it('filters audit logs by action', function () {
    seedAuditLogs();
    $admin = User::factory()->create(['role' => UserRole::admin]);

    $response = getJson('/api/staff/audit?action=update', [
        'Authorization' => 'Bearer '.$admin->createToken('test')->plainTextToken,
    ]);

    $response->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.action', 'update');
});

it('filters audit logs by actor_sub', function () {
    seedAuditLogs();
    $admin = User::factory()->create(['role' => UserRole::admin]);

    $response = getJson('/api/staff/audit?actor_sub=sub-001', [
        'Authorization' => 'Bearer '.$admin->createToken('test')->plainTextToken,
    ]);

    $response->assertOk()
        ->assertJsonPath('meta.total', 2);
});

it('forbids operator from viewing audit logs', function () {
    seedAuditLogs();
    $operator = User::factory()->create(['role' => UserRole::operator]);

    getJson('/api/staff/audit', [
        'Authorization' => 'Bearer '.$operator->createToken('test')->plainTextToken,
    ])->assertForbidden();
});

it('forbids viewer from viewing audit logs', function () {
    seedAuditLogs();
    $viewer = User::factory()->create(['role' => UserRole::viewer]);

    getJson('/api/staff/audit', [
        'Authorization' => 'Bearer '.$viewer->createToken('test')->plainTextToken,
    ])->assertForbidden();
});

it('rejects unauthenticated access to audit logs', function () {
    seedAuditLogs();

    getJson('/api/staff/audit')->assertUnauthorized();
});
