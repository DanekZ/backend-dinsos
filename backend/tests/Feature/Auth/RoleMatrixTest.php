<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function roleMatrixTokenHeaders(User $user, array $abilities): array
{
    return ['Authorization' => 'Bearer '.$user->createToken('matrix', $abilities)->plainTextToken];
}

function programPayload(): array
{
    return [
        'nama' => 'PKH 2026',
        'jenis' => 'pkh',
        'sumber_dana' => 'apbn',
        'periode_mulai' => '2026-01-01',
        'aktif' => true,
    ];
}

function routeMiddlewareFor(string $uri): string
{
    $route = collect(Route::getRoutes())->first(fn ($route) => $route->uri() === $uri);

    expect($route)->not->toBeNull();

    return implode('|', $route->gatherMiddleware());
}

function routeMiddlewareStartingWith(string $prefix): array
{
    return collect(Route::getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), $prefix))
        ->mapWithKeys(fn ($route) => [$route->uri() => implode('|', $route->gatherMiddleware())])
        ->all();
}

// --- Unauthenticated ---

it('returns 401 for unauthenticated access to a staff read route', function (): void {
    getJson('/api/staff/dashboard')->assertStatus(401);
});

it('returns 401 for unauthenticated access to a staff data-write route', function (): void {
    postJson('/api/staff/bansos-programs', programPayload())->assertStatus(401);
});

it('returns 401 for unauthenticated access to a staff admin route', function (): void {
    getJson('/api/staff/users')->assertStatus(401);
});

it('allows public routes without a token', function (): void {
    getJson('/api/public/dashboard')->assertOk();
});

it('keeps staff and penerima route guard inventory strict', function (): void {
    $staffMiddleware = routeMiddlewareFor('api/staff/dashboard');
    $penerimaMiddleware = routeMiddlewareFor('api/penerima/cek-status');

    expect($staffMiddleware)->toContain('auth:sanctum')
        ->toContain('ability:staff')
        ->toContain('role:admin,operator,viewer')
        ->and($penerimaMiddleware)->toContain('auth:sanctum')
        ->toContain('ability:penerima')
        ->toContain('role:penerima');
});

it('keeps every staff route behind staff auth, ability, and role guards', function (): void {
    foreach (routeMiddlewareStartingWith('api/staff') as $uri => $middleware) {
        expect($middleware, $uri)->toContain('auth:sanctum')
            ->toContain('ability:staff')
            ->toContain('role:admin,operator,viewer');
    }
});

it('keeps every penerima route behind penerima auth, ability, and role guards', function (): void {
    foreach (routeMiddlewareStartingWith('api/penerima') as $uri => $middleware) {
        expect($middleware, $uri)->toContain('auth:sanctum')
            ->toContain('ability:penerima')
            ->toContain('role:penerima');
    }
});

it('keeps every penerima auth action behind penerima guards', function (): void {
    foreach (['api/auth/pin/set', 'api/auth/recipient/bind'] as $uri) {
        expect(routeMiddlewareFor($uri), $uri)->toContain('auth:sanctum')
            ->toContain('ability:penerima')
            ->toContain('role:penerima');
    }
});

it('keeps public route inventory unauthenticated', function (): void {
    foreach (routeMiddlewareStartingWith('api/public') as $uri => $middleware) {
        expect($middleware, $uri)->not->toContain('auth:sanctum')
            ->not->toContain('ability:')
            ->not->toContain('role:');
    }
});

it('keeps admin-only staff routes behind admin role middleware', function (): void {
    $routes = routeMiddlewareStartingWith('api/staff/users') + ['api/staff/audit' => routeMiddlewareFor('api/staff/audit')];

    foreach ($routes as $uri => $middleware) {
        expect($middleware, $uri)->toContain('role:admin');
    }
});

it('rejects a penerima principal from staff routes even with staff ability', function (): void {
    $penerima = User::factory()->create(['role' => 'penerima']);

    getJson('/api/staff/dashboard', roleMatrixTokenHeaders($penerima, ['staff']))
        ->assertStatus(403);
});

it('rejects a staff principal from penerima routes even with penerima ability', function (): void {
    $admin = User::factory()->admin()->create();

    getJson('/api/penerima/cek-status', roleMatrixTokenHeaders($admin, ['penerima']))
        ->assertStatus(403);
});

it('rejects a staff route token without staff ability', function (): void {
    $admin = User::factory()->admin()->create();

    getJson('/api/staff/dashboard', roleMatrixTokenHeaders($admin, ['penerima']))
        ->assertStatus(403);
});

// --- Viewer: read-only ---

it('allows viewer to hit the read route', function (): void {
    $viewer = User::factory()->viewer()->create();

    actingAs($viewer, 'sanctum')
        ->getJson('/api/staff/dashboard')
        ->assertOk()
        ->assertJsonStructure(['summary']);
});

it('forbids viewer from the data-write route', function (): void {
    $viewer = User::factory()->viewer()->create();

    actingAs($viewer, 'sanctum')
        ->postJson('/api/staff/bansos-programs', programPayload())
        ->assertStatus(403);
});

it('forbids viewer from the admin route', function (): void {
    $viewer = User::factory()->viewer()->create();

    actingAs($viewer, 'sanctum')
        ->getJson('/api/staff/users')
        ->assertStatus(403);
});

// --- Operator: data + import, no user mgmt ---

it('allows operator to hit the read route', function (): void {
    $operator = User::factory()->operator()->create();

    actingAs($operator, 'sanctum')
        ->getJson('/api/staff/dashboard')
        ->assertOk()
        ->assertJsonStructure(['summary']);
});

it('allows operator to hit the data-write route', function (): void {
    $operator = User::factory()->operator()->create();

    actingAs($operator, 'sanctum')
        ->postJson('/api/staff/bansos-programs', programPayload())
        ->assertCreated()
        ->assertJsonPath('data.nama', 'PKH 2026');
});

it('forbids operator from the admin route', function (): void {
    $operator = User::factory()->operator()->create();

    actingAs($operator, 'sanctum')
        ->getJson('/api/staff/users')
        ->assertStatus(403);
});

// --- Admin: full access ---

it('allows admin to hit the read route', function (): void {
    $admin = User::factory()->admin()->create();

    actingAs($admin, 'sanctum')
        ->getJson('/api/staff/dashboard')
        ->assertOk()
        ->assertJsonStructure(['summary']);
});

it('allows admin to hit the data-write route', function (): void {
    $admin = User::factory()->admin()->create();

    actingAs($admin, 'sanctum')
        ->postJson('/api/staff/bansos-programs', programPayload())
        ->assertCreated()
        ->assertJsonPath('data.nama', 'PKH 2026');
});

it('allows admin to hit the admin route', function (): void {
    $admin = User::factory()->admin()->create();

    actingAs($admin, 'sanctum')
        ->getJson('/api/staff/users')
        ->assertOk();
});

it('returns a Bahasa Indonesia message when role is forbidden', function (): void {
    $viewer = User::factory()->viewer()->create();

    actingAs($viewer, 'sanctum')
        ->getJson('/api/staff/users')
        ->assertStatus(403)
        ->assertJson(['message' => 'Anda tidak memiliki hak akses untuk tindakan ini.']);
});
