<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Sso\UserProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('sso.default_new_user_role', 'penerima');
});

it('creates a new penerima user from claims for an unknown sub', function () {
    $claims = [
        'sub' => 'sso-user-001',
        'email' => 'warga.satu@example.test',
        'name' => 'Warga Satu',
    ];

    $user = app(UserProvisioner::class)->fromClaims($claims);

    expect($user->exists)->toBeTrue()
        ->and($user->sso_sub)->toBe('sso-user-001')
        ->and($user->email)->toBe('warga.satu@example.test')
        ->and($user->nama)->toBe('Warga Satu')
        ->and($user->role)->toBe(UserRole::penerima)
        ->and($user->aktif)->toBeTrue();

    expect(User::where('sso_sub', 'sso-user-001')->count())->toBe(1);
});

it('uses given_name then email local-part as nama fallbacks', function () {
    $givenNameUser = app(UserProvisioner::class)->fromClaims([
        'sub' => 'sso-user-given',
        'email' => 'gn@example.test',
        'given_name' => 'Given Name',
    ]);
    expect($givenNameUser->nama)->toBe('Given Name');

    $localPartUser = app(UserProvisioner::class)->fromClaims([
        'sub' => 'sso-user-local',
        'email' => 'localpart@example.test',
    ]);
    expect($localPartUser->nama)->toBe('localpart');
});

it('updates email and nama for an existing sub but never changes the role', function () {
    $existing = User::factory()->create([
        'sso_sub' => 'sso-staff-009',
        'email' => 'old.operator@example.test',
        'nama' => 'Old Operator',
        'role' => UserRole::operator,
        'aktif' => true,
    ]);

    $user = app(UserProvisioner::class)->fromClaims([
        'sub' => 'sso-staff-009',
        'email' => 'new.operator@example.test',
        'name' => 'New Operator',
    ]);

    expect($user->id)->toBe($existing->id)
        ->and($user->email)->toBe('new.operator@example.test')
        ->and($user->nama)->toBe('New Operator')
        ->and($user->role)->toBe(UserRole::operator);

    expect(User::where('sso_sub', 'sso-staff-009')->count())->toBe(1);
});

it('never assigns a staff role even if claims try to inject one', function () {
    $user = app(UserProvisioner::class)->fromClaims([
        'sub' => 'sso-evil-001',
        'email' => 'evil@example.test',
        'name' => 'Evil',
        'role' => 'admin',
        'roles' => ['admin'],
        'is_staff' => true,
    ]);

    expect($user->role)->toBe(UserRole::penerima);
});

it('handles a missing email gracefully on create', function () {
    $user = app(UserProvisioner::class)->fromClaims([
        'sub' => 'sso-noemail-001',
        'name' => 'No Email',
    ]);

    expect($user->exists)->toBeTrue()
        ->and($user->email)->toBeNull()
        ->and($user->nama)->toBe('No Email')
        ->and($user->role)->toBe(UserRole::penerima);
});

it('falls back to the sub as nama when name, given_name and email are all missing', function () {
    $user = app(UserProvisioner::class)->fromClaims([
        'sub' => 'sso-bare-001',
    ]);

    expect($user->nama)->toBe('sso-bare-001')
        ->and($user->email)->toBeNull();
});
