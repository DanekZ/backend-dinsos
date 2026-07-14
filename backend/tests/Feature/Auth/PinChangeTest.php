<?php

use App\Enums\UserRole;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function penerimaWithPin(string $oldPin, bool $mustChange = true): User
{
    $nik = '3274010101900001';
    $nikHash = NikHasher::hash($nik);
    $user = User::factory()->create(['role' => UserRole::penerima, 'aktif' => true, 'password' => null]);
    \DB::table('recipient_links')->insert([
        'user_id' => $user->id, 'sso_sub' => null, 'nik_hash' => $nikHash,
        'linked_via' => 'manual', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    PinCredential::create([
        'nik_hash' => $nikHash, 'pin' => $oldPin,
        'must_change' => $mustChange, 'temp_expires_at' => $mustChange ? now()->addHours(72) : null,
    ]);

    return $user;
}

it('changes the PIN with a correct old PIN and clears the must_change flag', function () {
    $user = penerimaWithPin('111111');
    Sanctum::actingAs($user, ['penerima']);

    $this->postJson('/api/auth/pin/change', ['old_pin' => '111111', 'new_pin' => '481902'])
        ->assertOk();

    $cred = PinCredential::first();
    expect(Hash::check('481902', $cred->getAttributes()['pin']))->toBeTrue()
        ->and($cred->must_change)->toBeFalse()
        ->and($cred->temp_expires_at)->toBeNull();
});

it('rejects a wrong old PIN with a generic 422', function () {
    $user = penerimaWithPin('111111');
    Sanctum::actingAs($user, ['penerima']);

    $this->postJson('/api/auth/pin/change', ['old_pin' => '000000', 'new_pin' => '481902'])
        ->assertStatus(422);
});

it('rejects a weak new PIN (000000, 123456, all-same)', function () {
    $user = penerimaWithPin('111111');
    Sanctum::actingAs($user, ['penerima']);

    foreach (['000000', '123456', '111111'] as $weak) {
        $this->postJson('/api/auth/pin/change', ['old_pin' => '111111', 'new_pin' => $weak])
            ->assertStatus(422);
    }
});
