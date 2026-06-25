<?php

use App\Http\Middleware\EnsureRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    Route::middleware(['auth:sanctum', 'role:admin'])
        ->get('/_test/admin-only', fn () => response()->json(['ok' => true]));

    Route::middleware(['auth:sanctum', 'role:admin,operator'])
        ->get('/_test/admin-or-operator', fn () => response()->json(['ok' => true]));
});

it('registers the role alias pointing at EnsureRole', function () {
    $aliases = app('router')->getMiddleware();

    expect($aliases)->toHaveKey('role')
        ->and($aliases['role'])->toBe(EnsureRole::class);
});

it('allows an admin through an admin-only route', function () {
    actingAs(User::factory()->create(), 'sanctum');

    getJson('/_test/admin-only')->assertOk()->assertJsonPath('ok', true);
});

it('forbids an operator on an admin-only route', function () {
    actingAs(User::factory()->operator()->create(), 'sanctum');

    getJson('/_test/admin-only')
        ->assertStatus(403)
        ->assertJsonPath('message', 'Anda tidak memiliki hak akses untuk tindakan ini.');
});

it('allows operator on an admin-or-operator route', function () {
    actingAs(User::factory()->operator()->create(), 'sanctum');

    getJson('/_test/admin-or-operator')->assertOk();
});

it('forbids a viewer on an admin-or-operator route', function () {
    actingAs(User::factory()->viewer()->create(), 'sanctum');

    getJson('/_test/admin-or-operator')->assertStatus(403);
});

it('rejects an unauthenticated request before role check', function () {
    getJson('/_test/admin-only')->assertStatus(401);
});
