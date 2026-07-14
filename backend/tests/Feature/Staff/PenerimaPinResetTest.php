<?php // backend/tests/Feature/Staff/PenerimaPinResetTest.php

use App\Enums\UserRole;
use App\Models\PinCredential;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function seedOnboardedPenerima(string $nik = '3274010101900001'): string
{
    $nikHash = NikHasher::hash($nik);
    $user = User::factory()->create(['role' => UserRole::penerima, 'aktif' => true, 'password' => null]);
    \DB::table('recipient_links')->insert([
        'user_id' => $user->id, 'sso_sub' => null, 'nik_hash' => $nikHash,
        'linked_via' => 'manual', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $nikHash;
}

it('lets an operator reset a penerima PIN, returning a temp PIN once and flagging must_change', function () {
    $nikHash = seedOnboardedPenerima();
    $operator = User::factory()->create(['role' => UserRole::operator]);

    $res = actingAs($operator, 'sanctum')->postJson('/api/staff/penerima/reset-pin', ['nik' => '3274010101900001']);

    $res->assertOk()->assertJsonStructure(['message', 'temp_pin']);
    $temp = $res->json('temp_pin');
    expect($temp)->toMatch('/^\d{6}$/');

    $cred = PinCredential::where('nik_hash', $nikHash)->first();
    expect($cred)->not->toBeNull()
        ->and($cred->must_change)->toBeTrue()
        ->and($cred->temp_expires_at)->not->toBeNull()
        ->and(Hash::check($temp, $cred->getAttributes()['pin']))->toBeTrue();

    $this->assertDatabaseHas('audit_logs', ['action' => 'pin.reset', 'entity' => 'PinCredential']);
});

it('returns a generic 422 for a NIK that is not an onboarded penerima (no enumeration)', function () {
    $operator = User::factory()->create(['role' => UserRole::operator]);

    actingAs($operator, 'sanctum')
        ->postJson('/api/staff/penerima/reset-pin', ['nik' => '9999999999999999'])
        ->assertStatus(422);

    expect(PinCredential::count())->toBe(0);
});

it('forbids a viewer', function () {
    seedOnboardedPenerima();

    actingAs(User::factory()->create(['role' => UserRole::viewer]), 'sanctum')
        ->postJson('/api/staff/penerima/reset-pin', ['nik' => '3274010101900001'])->assertStatus(403);
});

it('forbids a penerima', function () {
    seedOnboardedPenerima();

    actingAs(User::factory()->create(['role' => UserRole::penerima]), 'sanctum')
        ->postJson('/api/staff/penerima/reset-pin', ['nik' => '3274010101900001'])->assertStatus(403);
});

it('rejects an unauthenticated request', function () {
    postJson('/api/staff/penerima/reset-pin', ['nik' => '3274010101900001'])->assertStatus(401);
});
