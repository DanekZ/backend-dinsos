<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

// --- Unauthenticated ---

it('returns 401 for unauthenticated access to a staff read route', function (): void {
    getJson('/api/staff/_probe/read')->assertStatus(401);
});

it('returns 401 for unauthenticated access to a staff data-write route', function (): void {
    postJson('/api/staff/_probe/data')->assertStatus(401);
});

it('returns 401 for unauthenticated access to a staff admin route', function (): void {
    postJson('/api/staff/_probe/admin')->assertStatus(401);
});

// --- Viewer: read-only ---

it('allows viewer to hit the read route', function (): void {
    $viewer = User::factory()->viewer()->create();

    actingAs($viewer, 'sanctum')
        ->getJson('/api/staff/_probe/read')
        ->assertOk()
        ->assertJson(['ok' => true, 'scope' => 'read']);
});

it('forbids viewer from the data-write route', function (): void {
    $viewer = User::factory()->viewer()->create();

    actingAs($viewer, 'sanctum')
        ->postJson('/api/staff/_probe/data')
        ->assertStatus(403);
});

it('forbids viewer from the admin route', function (): void {
    $viewer = User::factory()->viewer()->create();

    actingAs($viewer, 'sanctum')
        ->postJson('/api/staff/_probe/admin')
        ->assertStatus(403);
});

// --- Operator: data + import, no user mgmt ---

it('allows operator to hit the read route', function (): void {
    $operator = User::factory()->operator()->create();

    actingAs($operator, 'sanctum')
        ->getJson('/api/staff/_probe/read')
        ->assertOk()
        ->assertJson(['ok' => true, 'scope' => 'read']);
});

it('allows operator to hit the data-write route', function (): void {
    $operator = User::factory()->operator()->create();

    actingAs($operator, 'sanctum')
        ->postJson('/api/staff/_probe/data')
        ->assertOk()
        ->assertJson(['ok' => true, 'scope' => 'data']);
});

it('forbids operator from the admin route', function (): void {
    $operator = User::factory()->operator()->create();

    actingAs($operator, 'sanctum')
        ->postJson('/api/staff/_probe/admin')
        ->assertStatus(403);
});

// --- Admin: full access ---

it('allows admin to hit the read route', function (): void {
    $admin = User::factory()->admin()->create();

    actingAs($admin, 'sanctum')
        ->getJson('/api/staff/_probe/read')
        ->assertOk()
        ->assertJson(['ok' => true, 'scope' => 'read']);
});

it('allows admin to hit the data-write route', function (): void {
    $admin = User::factory()->admin()->create();

    actingAs($admin, 'sanctum')
        ->postJson('/api/staff/_probe/data')
        ->assertOk()
        ->assertJson(['ok' => true, 'scope' => 'data']);
});

it('allows admin to hit the admin route', function (): void {
    $admin = User::factory()->admin()->create();

    actingAs($admin, 'sanctum')
        ->postJson('/api/staff/_probe/admin')
        ->assertOk()
        ->assertJson(['ok' => true, 'scope' => 'admin']);
});

it('returns a Bahasa Indonesia message when role is forbidden', function (): void {
    $viewer = User::factory()->viewer()->create();

    actingAs($viewer, 'sanctum')
        ->postJson('/api/staff/_probe/admin')
        ->assertStatus(403)
        ->assertJson(['message' => 'Anda tidak memiliki hak akses untuk tindakan ini.']);
});
