<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

it('creates a user via the restored factory with sane defaults', function () {
    $user = User::factory()->create();

    expect($user->role)->toBe(UserRole::admin)
        ->and($user->aktif)->toBeTrue()
        ->and($user->is_break_glass)->toBeFalse()
        ->and(Hash::check('password', $user->password))->toBeTrue();
});

it('logs in a break-glass user with correct credentials and returns a token', function () {
    $user = User::factory()->create([
        'email' => 'admin@dinsos.test',
        'password' => Hash::make('rahasia123'),
        'is_break_glass' => true,
        'aktif' => true,
    ]);

    $response = postJson('/api/auth/login', [
        'email' => 'admin@dinsos.test',
        'password' => 'rahasia123',
    ]);

    $response->assertOk()
        ->assertJsonStructure([
            'token',
            'user' => ['id', 'nama', 'email', 'role'],
        ])
        ->assertJsonPath('user.email', 'admin@dinsos.test')
        ->assertJsonPath('user.role', 'admin');

    expect($user->fresh()->tokens()->count())->toBe(1);
});

it('rejects login with a wrong password', function () {
    User::factory()->create([
        'email' => 'admin@dinsos.test',
        'password' => Hash::make('rahasia123'),
    ]);

    postJson('/api/auth/login', [
        'email' => 'admin@dinsos.test',
        'password' => 'salah-password',
    ])->assertStatus(422)
      ->assertJsonPath('message', 'Email atau kata sandi salah.');
});

it('rejects login for an inactive user even with correct credentials', function () {
    User::factory()->create([
        'email' => 'nonaktif@dinsos.test',
        'password' => Hash::make('rahasia123'),
        'aktif' => false,
    ]);

    postJson('/api/auth/login', [
        'email' => 'nonaktif@dinsos.test',
        'password' => 'rahasia123',
    ])->assertStatus(403)
      ->assertJsonPath('message', 'Akun Anda tidak aktif.');
});

it('validates required login fields with Bahasa messages', function () {
    postJson('/api/auth/login', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['email', 'password']);
});

it('returns the current user from /api/auth/me with a valid token', function () {
    $user = User::factory()->create([
        'email' => 'me@dinsos.test',
        'password' => Hash::make('rahasia123'),
    ]);

    $token = $user->createToken('test')->plainTextToken;

    getJson('/api/auth/me', ['Authorization' => "Bearer {$token}"])
        ->assertOk()
        ->assertJsonPath('user.email', 'me@dinsos.test')
        ->assertJsonPath('user.role', 'admin');
});

it('rejects /api/auth/me without a token', function () {
    getJson('/api/auth/me')->assertStatus(401);
});

it('rejects /api/auth/me with a valid token when the user is later deactivated', function () {
    $user = User::factory()->create([
        'email' => 'deactivated@dinsos.test',
        'password' => Hash::make('rahasia123'),
        'aktif' => true,
    ]);

    $token = $user->createToken('test')->plainTextToken;

    // Token is valid while the user is active
    getJson('/api/auth/me', ['Authorization' => "Bearer {$token}"])
        ->assertOk();

    // Deactivate the user after the token was issued
    $user->update(['aktif' => false]);

    // Reset cached guard state so the next request re-authenticates from scratch
    app('auth')->forgetGuards();

    // The same token must now be rejected
    getJson('/api/auth/me', ['Authorization' => "Bearer {$token}"])
        ->assertStatus(401);
});

it('revokes the current token on logout', function () {
    $user = User::factory()->create([
        'email' => 'logout@dinsos.test',
        'password' => Hash::make('rahasia123'),
    ]);

    $token = $user->createToken('test')->plainTextToken;
    expect($user->fresh()->tokens()->count())->toBe(1);

    postJson('/api/auth/logout', [], ['Authorization' => "Bearer {$token}"])
        ->assertOk()
        ->assertJsonPath('message', 'Berhasil keluar.');

    expect($user->fresh()->tokens()->count())->toBe(0);
});
