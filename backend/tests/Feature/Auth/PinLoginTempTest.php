<?php

use App\Enums\UserRole;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function seedTempCred(string $pin, $expiresAt): void
{
    $nikHash = NikHasher::hash('3274010101900001');
    $user = User::factory()->create(['role' => UserRole::penerima, 'aktif' => true, 'password' => null]);
    \DB::table('recipient_links')->insert([
        'user_id' => $user->id, 'sso_sub' => null, 'nik_hash' => $nikHash,
        'linked_via' => 'manual', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    PinCredential::create([
        'nik_hash' => $nikHash, 'pin' => $pin, 'must_change' => true, 'temp_expires_at' => $expiresAt,
    ]);
}

it('logs in with a valid temp PIN and flags must_change in the response', function () {
    seedTempCred('222222', now()->addHours(1));

    postJson('/api/auth/pin/login', ['nik' => '3274010101900001', 'pin' => '222222'])
        ->assertOk()
        ->assertJsonPath('must_change', true)
        ->assertJsonStructure(['token']);
});

it('rejects an expired temp PIN with a distinct message', function () {
    seedTempCred('222222', now()->subMinute());

    postJson('/api/auth/pin/login', ['nik' => '3274010101900001', 'pin' => '222222'])
        ->assertStatus(422)
        ->assertJsonPath('errors.nik.0', 'PIN sementara sudah kedaluwarsa. Minta reset ke petugas.');
});

it('returns the generic message (not the expiry message) when the PIN is wrong on an expired temp', function () {
    seedTempCred('222222', now()->subMinute());

    postJson('/api/auth/pin/login', ['nik' => '3274010101900001', 'pin' => '999999'])
        ->assertStatus(422)
        ->assertJsonPath('errors.nik.0', 'NIK atau PIN salah.');
});
