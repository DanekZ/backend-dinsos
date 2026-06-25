<?php

use App\Enums\UserRole;
use App\Models\Kelurahan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

it('lets admin list users', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    User::factory()->count(3)->create(['role' => UserRole::operator]);

    actingAs($admin, 'sanctum');

    $response = getJson('/api/staff/users');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(4);
    expect($response->json('data.0'))->not->toHaveKey('password');
});

it('lets admin create an operator user with a hashed password', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);

    actingAs($admin, 'sanctum');

    $response = postJson('/api/staff/users', [
        'nama' => 'Operator Baru',
        'email' => 'operator.baru@dinsos.test',
        'role' => 'operator',
        'password' => 'rahasia123',
        'aktif' => true,
    ]);

    $response->assertCreated();
    $response->assertJsonPath('data.nama', 'Operator Baru');
    $response->assertJsonPath('data.email', 'operator.baru@dinsos.test');
    $response->assertJsonPath('data.role', 'operator');
    $response->assertJsonMissingPath('data.password');

    $created = User::where('email', 'operator.baru@dinsos.test')->first();
    expect($created)->not->toBeNull();
    expect($created->password)->not->toBe('rahasia123');
    expect(Hash::check('rahasia123', $created->password))->toBeTrue();
});

it('records an audit entry on create without logging the password', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);

    actingAs($admin, 'sanctum');

    postJson('/api/staff/users', [
        'nama' => 'Operator Audit',
        'email' => 'operator.audit@dinsos.test',
        'role' => 'operator',
        'password' => 'rahasia123',
        'aktif' => true,
    ])->assertCreated();

    $log = \App\Models\AuditLog::where('action', 'user.create')->latest('id')->first();
    expect($log)->not->toBeNull();
    expect(json_encode($log->after_json))->not->toContain('rahasia123');
    expect(json_encode($log->after_json))->not->toContain('password');
});

it('forbids operators from the entire users resource', function () {
    $operator = User::factory()->create(['role' => UserRole::operator]);
    $target = User::factory()->create(['role' => UserRole::viewer]);

    actingAs($operator, 'sanctum');

    getJson('/api/staff/users')->assertForbidden();
    getJson("/api/staff/users/{$target->id}")->assertForbidden();
    postJson('/api/staff/users', [
        'nama' => 'X',
        'email' => 'x@dinsos.test',
        'role' => 'viewer',
    ])->assertForbidden();
    putJson("/api/staff/users/{$target->id}", ['nama' => 'Y'])->assertForbidden();
    deleteJson("/api/staff/users/{$target->id}")->assertForbidden();
});

it('rejects unauthenticated access to users', function () {
    getJson('/api/staff/users')->assertUnauthorized();
});

it('validates store payload in Bahasa Indonesia', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);

    actingAs($admin, 'sanctum');

    $response = postJson('/api/staff/users', [
        'nama' => '',
        'email' => 'bukan-email',
        'role' => 'superadmin',
        'password' => '123',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['nama', 'email', 'role', 'password']);
    expect($response->json('errors.nama.0'))->toBe('Nama wajib diisi.');
    expect($response->json('errors.email.0'))->toBe('Format email tidak valid.');
    expect($response->json('errors.role.0'))->toBe('Peran yang dipilih tidak valid.');
    expect($response->json('errors.password.0'))->toBe('Kata sandi minimal 8 karakter.');
});

it('rejects a duplicate email on create', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    User::factory()->create(['email' => 'dipakai@dinsos.test']);

    actingAs($admin, 'sanctum');

    $response = postJson('/api/staff/users', [
        'nama' => 'Duplikat',
        'email' => 'dipakai@dinsos.test',
        'role' => 'operator',
        'password' => 'rahasia123',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['email']);
    expect($response->json('errors.email.0'))->toBe('Email sudah digunakan.');
});

it('lets admin update role and aktif and records an audit entry', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $target = User::factory()->create([
        'role' => UserRole::viewer,
        'aktif' => true,
    ]);

    actingAs($admin, 'sanctum');

    $response = putJson("/api/staff/users/{$target->id}", [
        'role' => 'operator',
        'aktif' => false,
    ]);

    $response->assertOk();
    $response->assertJsonPath('data.role', 'operator');
    $response->assertJsonPath('data.aktif', false);

    $target->refresh();
    expect($target->role)->toBe(UserRole::operator);
    expect($target->aktif)->toBeFalse();

    $log = \App\Models\AuditLog::where('action', 'user.update')
        ->where('entity_id', $target->id)
        ->latest('id')->first();
    expect($log)->not->toBeNull();
});

it('keeps the existing password when update omits it', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $target = User::factory()->create([
        'role' => UserRole::viewer,
        'password' => Hash::make('lamasandi'),
    ]);

    actingAs($admin, 'sanctum');

    putJson("/api/staff/users/{$target->id}", ['nama' => 'Nama Baru'])->assertOk();

    $target->refresh();
    expect(Hash::check('lamasandi', $target->password))->toBeTrue();
});

it('hashes a new password on update when provided', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $target = User::factory()->create(['role' => UserRole::viewer]);

    actingAs($admin, 'sanctum');

    putJson("/api/staff/users/{$target->id}", ['password' => 'sandibaru1'])->assertOk();

    $target->refresh();
    expect(Hash::check('sandibaru1', $target->password))->toBeTrue();
});

it('lets admin delete another user and records an audit entry', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $target = User::factory()->create(['role' => UserRole::operator]);

    actingAs($admin, 'sanctum');

    deleteJson("/api/staff/users/{$target->id}")->assertNoContent();

    expect(User::find($target->id))->toBeNull();

    $log = \App\Models\AuditLog::where('action', 'user.delete')
        ->where('entity_id', $target->id)
        ->latest('id')->first();
    expect($log)->not->toBeNull();
});

it('update keeps own email without triggering a unique validation error', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);
    $target = User::factory()->create([
        'role' => UserRole::operator,
        'email' => 'target@dinsos.test',
        'aktif' => true,
    ]);

    actingAs($admin, 'sanctum');

    $response = putJson("/api/staff/users/{$target->id}", [
        'email' => 'target@dinsos.test', // unchanged — must not fire unique 422
        'aktif' => false,
    ]);

    $response->assertOk();
    $response->assertJsonPath('data.aktif', false);
});

it('forbids viewers from the entire users resource', function () {
    $viewer = User::factory()->create(['role' => UserRole::viewer]);
    $target = User::factory()->create(['role' => UserRole::operator]);

    actingAs($viewer, 'sanctum');

    getJson('/api/staff/users')->assertForbidden();
    postJson('/api/staff/users', [
        'nama' => 'X',
        'email' => 'x@dinsos.test',
        'role' => 'operator',
    ])->assertForbidden();
});

it('forbids an admin from deleting their own account with a Bahasa message', function () {
    $admin = User::factory()->create(['role' => UserRole::admin]);

    actingAs($admin, 'sanctum');

    $response = deleteJson("/api/staff/users/{$admin->id}");

    $response->assertUnprocessable();
    expect($response->json('message'))->toBe('Anda tidak dapat menghapus akun Anda sendiri.');
    expect(User::find($admin->id))->not->toBeNull();
});
