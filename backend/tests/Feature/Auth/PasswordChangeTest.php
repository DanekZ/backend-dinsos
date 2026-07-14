<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function staffToken(User $user, string $name = 'staff-api'): string
{
    return $user->createToken($name, ['staff'])->plainTextToken;
}

function authHeader(string $token): array
{
    return ['Authorization' => "Bearer {$token}"];
}

$valid = ['current_password' => 'oldpass123', 'new_password' => 'newpass456', 'new_password_confirmation' => 'newpass456'];

it('changes the password, keeps the current session, revokes the others', function () use ($valid) {
    $user = User::factory()->create(['password' => Hash::make('oldpass123')]);
    $keep = staffToken($user, 'current');
    $other = staffToken($user, 'other');

    postJson('/api/auth/password', $valid, authHeader($keep))->assertOk();

    expect(Hash::check('newpass456', $user->fresh()->password))->toBeTrue();
    getJson('/api/auth/me', authHeader($keep))->assertOk();          // current survives
    app('auth')->forgetGuards();
    getJson('/api/auth/me', authHeader($other))->assertStatus(401);   // other revoked
});

it('writes an audit row without leaking the password', function () use ($valid) {
    $user = User::factory()->create(['password' => Hash::make('oldpass123')]);
    postJson('/api/auth/password', $valid, authHeader(staffToken($user)))->assertOk();

    $row = DB::table('audit_logs')->where('action', 'auth.password.change')->latest('id')->first();
    expect($row)->not->toBeNull();
    expect(json_encode($row))->not->toContain('newpass456')->not->toContain('oldpass123');
});

it('rejects a wrong current password with 422', function () {
    $user = User::factory()->create(['password' => Hash::make('oldpass123')]);
    postJson('/api/auth/password', [
        'current_password' => 'salah', 'new_password' => 'newpass456', 'new_password_confirmation' => 'newpass456',
    ], authHeader(staffToken($user)))->assertStatus(422);
});

it('rejects a weak new password with 422', function () {
    $user = User::factory()->create(['password' => Hash::make('oldpass123')]);
    postJson('/api/auth/password', [
        'current_password' => 'oldpass123', 'new_password' => 'short', 'new_password_confirmation' => 'short',
    ], authHeader(staffToken($user)))->assertStatus(422);
});

it('rejects reusing the current password with 422', function () {
    $user = User::factory()->create(['password' => Hash::make('oldpass123')]);
    postJson('/api/auth/password', [
        'current_password' => 'oldpass123', 'new_password' => 'oldpass123', 'new_password_confirmation' => 'oldpass123',
    ], authHeader(staffToken($user)))->assertStatus(422);
});

it('forbids a penerima (non-staff ability) from changing a password', function () use ($valid) {
    $user = User::factory()->create(['role' => UserRole::penerima, 'password' => null]);
    $token = $user->createToken('penerima-pin', ['penerima'])->plainTextToken;

    postJson('/api/auth/password', $valid, authHeader($token))->assertStatus(403);
});

it('rejects an unauthenticated change-password', function () use ($valid) {
    postJson('/api/auth/password', $valid)->assertStatus(401);
});
