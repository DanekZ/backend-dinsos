<?php

use App\Enums\UserRole;
use App\Models\BansosDisbursement;
use App\Models\Individual;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Helper: create a penerima user, an Individual with disbursements,
 * link them via recipient_links, and return [User $user, string $token, Individual $ind].
 */
function makeCekStatusPenerima(string $nik, string $nama): array
{
    $user = User::factory()->create([
        'role' => UserRole::penerima,
        'aktif' => true,
    ]);

    $ind = Individual::factory()->create([
        'nik' => $nik,
        'nama' => $nama,
        'is_difabel' => false,
    ]);

    $nikHash = NikHasher::hash($nik);

    DB::table('recipient_links')->insert([
        'user_id' => $user->id,
        'sso_sub' => null,
        'nik_hash' => $nikHash,
        'linked_via' => 'manual',
        'verified_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    BansosDisbursement::factory()->count(2)->create([
        'individual_id' => $ind->id,
    ]);

    $token = $user->createToken('penerima-token', ['penerima'])->plainTextToken;

    return [$user, $token, $ind];
}

it('returns the linked penerima own profile and disbursements', function () {
    [$userA, $tokenA, $indA] = makeCekStatusPenerima('3174010101900001', 'Andi');

    $response = $this->withHeader('Authorization', "Bearer {$tokenA}")
        ->getJson('/api/penerima/cek-status')
        ->assertOk();

    $response->assertJsonPath('data.profil.nama', 'Andi');
    $response->assertJsonPath('data.difabel', false);
    $response->assertJsonCount(2, 'data.disbursements');
});

it('never exposes another penerima disbursements (strict own-data scoping)', function () {
    [$userA, $tokenA, $indA] = makeCekStatusPenerima('3174010101900001', 'Andi');
    [$userB, $tokenB, $indB] = makeCekStatusPenerima('3174010101900002', 'Budi');

    $idsB = BansosDisbursement::where('individual_id', $indB->id)->pluck('id')->all();

    $response = $this->withHeader('Authorization', "Bearer {$tokenA}")
        ->getJson('/api/penerima/cek-status')
        ->assertOk();

    $returnedIds = collect($response->json('data.disbursements'))->pluck('id')->all();

    foreach ($idsB as $idB) {
        expect($returnedIds)->not->toContain($idB);
    }
    foreach ($returnedIds as $id) {
        expect(BansosDisbursement::find($id)->individual_id)->toBe($indA->id);
    }
});

it('returns 409 in Bahasa when the penerima account is not linked', function () {
    $user = User::factory()->create([
        'role' => UserRole::penerima,
        'aktif' => true,
    ]);
    $token = $user->createToken('penerima-token', ['penerima'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/penerima/cek-status')
        ->assertStatus(409)
        ->assertJson(['message' => 'Akun belum tertaut ke data penerima.']);
});
