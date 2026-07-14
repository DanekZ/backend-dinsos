<?php

use App\Enums\UserRole;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function penerimaMustChange(bool $mustChange): User
{
    $nikHash = NikHasher::hash('3274010101900001');
    $user = User::factory()->create(['role' => UserRole::penerima, 'aktif' => true, 'password' => null]);
    \DB::table('recipient_links')->insert([
        'user_id' => $user->id, 'sso_sub' => null, 'nik_hash' => $nikHash,
        'linked_via' => 'manual', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    PinCredential::create(['nik_hash' => $nikHash, 'pin' => '222222', 'must_change' => $mustChange]);

    return $user;
}

it('blocks cek-status while must_change is set, then allows it after changing', function () {
    $user = penerimaMustChange(true);
    Sanctum::actingAs($user, ['penerima']);

    $this->getJson('/api/penerima/cek-status')->assertStatus(403);

    // pin/change is NOT under the penerima prefix, so it is reachable.
    $this->postJson('/api/auth/pin/change', ['old_pin' => '222222', 'new_pin' => '481902'])->assertOk();

    $this->getJson('/api/penerima/cek-status')->assertStatus(409); // 409 = "belum tertaut ke data" (no Individual seeded); NOT 403
});

it('does not block a penerima whose PIN is not temporary', function () {
    $user = penerimaMustChange(false);
    Sanctum::actingAs($user, ['penerima']);

    $this->getJson('/api/penerima/cek-status')->assertStatus(409); // reaches the controller, not 403
});

it('blocks pin/set while must_change is set, forcing the warga through pin/change', function () {
    \Laravel\Sanctum\Sanctum::actingAs(penerimaMustChange(true), ['penerima']);

    $this->postJson('/api/auth/pin/set', ['pin' => '481902'])->assertStatus(403);
});
