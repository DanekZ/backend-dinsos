<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function bearer(string $token): array
{
    return ['Authorization' => "Bearer {$token}"];
}

it('rotates a valid token: new token works, old token is revoked', function () {
    $user = User::factory()->create();
    $old = $user->createToken('staff-api', ['staff'])->plainTextToken;

    $res = postJson('/api/auth/refresh', [], bearer($old))->assertOk()
        ->assertJsonStructure(['token', 'user' => ['id', 'email', 'role']]);
    $new = $res->json('token');

    expect($new)->not->toBe($old);
    getJson('/api/auth/me', bearer($new))->assertOk();
    app('auth')->forgetGuards();
    getJson('/api/auth/me', bearer($old))->assertStatus(401);
    expect($user->fresh()->tokens()->count())->toBe(1);
});

it('preserves the exact abilities of the replaced token', function () {
    $user = User::factory()->create(['role' => UserRole::penerima, 'password' => null]);
    $old = $user->createToken('penerima-pin', ['penerima'])->plainTextToken;

    postJson('/api/auth/refresh', [], bearer($old))->assertOk();

    expect($user->fresh()->tokens()->sole()->abilities)->toBe(['penerima']);
});

it('rejects refresh for a token older than the TTL', function () {
    config(['sanctum.expiration' => 480]);
    $user = User::factory()->create();
    $token = $user->createToken('staff-api', ['staff'])->plainTextToken;
    $user->tokens()->update(['created_at' => now()->subMinutes(481)]);

    postJson('/api/auth/refresh', [], bearer($token))->assertStatus(401);
});

it('rejects a protected route with a token older than the TTL', function () {
    config(['sanctum.expiration' => 480]);
    $user = User::factory()->create();
    $token = $user->createToken('staff-api', ['staff'])->plainTextToken;
    $user->tokens()->update(['created_at' => now()->subMinutes(481)]);

    getJson('/api/auth/me', bearer($token))->assertStatus(401);
});

it('rejects refresh for a deactivated user', function () {
    $user = User::factory()->create(['aktif' => true]);
    $token = $user->createToken('staff-api', ['staff'])->plainTextToken;
    $user->update(['aktif' => false]);
    app('auth')->forgetGuards();

    postJson('/api/auth/refresh', [], bearer($token))->assertStatus(401);
});

it('rejects refresh without a token', function () {
    postJson('/api/auth/refresh')->assertStatus(401);
});
