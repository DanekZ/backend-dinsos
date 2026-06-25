<?php

use App\Enums\UserRole;
use App\Models\Individual;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function makeLinkedPenerima(string $nik = '3274010101900001'): array
{
    $nikHash = NikHasher::hash($nik);

    Individual::factory()->create([
        'nik' => $nik,
        'nik_hash' => $nikHash,
    ]);

    $user = User::factory()->create([
        'role' => UserRole::penerima,
        'aktif' => true,
        'password' => null,
    ]);

    DB::table('recipient_links')->insert([
        'user_id' => $user->id,
        'sso_sub' => null,
        'nik_hash' => $nikHash,
        'linked_via' => 'manual',
        'verified_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [$user, $nikHash, $nik];
}

it('lets an authenticated linked penerima set a 6-digit PIN, stored hashed', function () {
    [$user, $nikHash] = makeLinkedPenerima();
    Sanctum::actingAs($user, ['penerima']);

    $response = $this->postJson('/api/auth/pin/set', ['pin' => '135790']);

    $response->assertOk()->assertJson(['message' => 'PIN berhasil disimpan.']);

    $cred = PinCredential::where('nik_hash', $nikHash)->first();
    expect($cred)->not->toBeNull();
    expect($cred->getAttributes()['pin'])->not->toBe('135790');
    expect(Hash::check('135790', $cred->getAttributes()['pin']))->toBeTrue();
});

it('rejects a PIN that is not exactly 6 digits', function () {
    [$user] = makeLinkedPenerima();
    Sanctum::actingAs($user, ['penerima']);

    $this->postJson('/api/auth/pin/set', ['pin' => '12ab'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('pin');

    $this->postJson('/api/auth/pin/set', ['pin' => '1234567'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('pin');
});

it('updates the existing PIN when called again', function () {
    [$user, $nikHash] = makeLinkedPenerima();
    Sanctum::actingAs($user, ['penerima']);

    $this->postJson('/api/auth/pin/set', ['pin' => '111111'])->assertOk();
    $this->postJson('/api/auth/pin/set', ['pin' => '222222'])->assertOk();

    expect(PinCredential::where('nik_hash', $nikHash)->count())->toBe(1);
    $cred = PinCredential::where('nik_hash', $nikHash)->first();
    expect(Hash::check('222222', $cred->getAttributes()['pin']))->toBeTrue();
});

it('rejects setting a PIN when the caller has no linked nik_hash', function () {
    $user = User::factory()->create(['role' => UserRole::penerima, 'aktif' => true]);
    Sanctum::actingAs($user, ['penerima']);

    $this->postJson('/api/auth/pin/set', ['pin' => '135790'])
        ->assertStatus(422)
        ->assertJson(['message' => 'NIK belum tertaut. Lakukan penautan terlebih dahulu.']);
});

it('rejects a staff token without the penerima ability', function () {
    $staff = User::factory()->create(['role' => UserRole::operator, 'aktif' => true]);
    Sanctum::actingAs($staff, ['staff']);

    $this->postJson('/api/auth/pin/set', ['pin' => '135790'])->assertStatus(403);
});

it('rejects an unauthenticated request', function () {
    $this->postJson('/api/auth/pin/set', ['pin' => '135790'])->assertStatus(401);
});

it('rejects a real staff Bearer token on POST /api/auth/pin/set with 403', function () {
    $staff = User::factory()->create(['role' => UserRole::operator, 'aktif' => true, 'password' => \Illuminate\Support\Facades\Hash::make('password')]);
    // Mint a token exactly as break-glass login does (ability:staff only).
    $token = $staff->createToken('staff-api', ['staff'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/auth/pin/set', ['pin' => '135790'])
        ->assertStatus(403);
});
