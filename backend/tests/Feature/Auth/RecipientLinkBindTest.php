<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Individual;
use App\Models\User;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * Create a penerima User and authenticate it with a Sanctum token
 * carrying the 'penerima' ability (mirrors the real login flow).
 */
function actingAsPenerima(?string $ssoSub = null): User
{
    $user = User::factory()->create([
        'sso_sub' => $ssoSub ?? 'sso-sub-'.fake()->uuid(),
        'role' => UserRole::penerima,
        'aktif' => true,
        'password' => null,
    ]);

    Sanctum::actingAs($user, ['penerima']);

    return $user;
}

function makeIndividualForBind(array $overrides = []): Individual
{
    $nik = $overrides['nik'] ?? '6471010101900001';

    $data = array_merge([
        'nik' => $nik,
        'nik_hash' => NikHasher::hash($nik),
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ], array_diff_key($overrides, ['nik' => null]));

    $data['nik'] = $nik;

    return Individual::factory()->create($data);
}

beforeEach(function () {
    // Each test creates a fresh user via RefreshDatabase, so the throttle key
    // `recipient-bind:{userId}:{ip}` is naturally isolated per test run.
    // No explicit cache flush needed; RateLimiter state is per-user-per-ip.
});

it('binds a matching penerima to their bansos record', function () {
    $user = actingAsPenerima('sso-sub-budi');
    makeIndividualForBind();

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'budi santoso',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertOk()
        ->assertJsonPath('message', 'Akun berhasil ditautkan dengan data bansos Anda.');

    $this->assertDatabaseHas('recipient_links', [
        'user_id' => $user->getKey(),
        'sso_sub' => 'sso-sub-budi',
        'nik_hash' => NikHasher::hash('6471010101900001'),
        'linked_via' => 'manual',
    ]);

    $link = DB::table('recipient_links')->where('sso_sub', 'sso-sub-budi')->first();
    expect($link->verified_at)->not->toBeNull();
});

it('rejects a name mismatch with a generic message and no field leak', function () {
    actingAsPenerima();
    makeIndividualForBind();

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Orang Lain',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Data yang Anda masukkan tidak cocok dengan data bansos. Periksa kembali NIK, nama, dan tanggal lahir Anda.');

    // No field-level leak: errors must not reveal which field mismatched.
    expect($response->json('errors'))->toBeNull();
    $this->assertDatabaseMissing('recipient_links', [
        'nik_hash' => NikHasher::hash('6471010101900001'),
    ]);
});

it('rejects a tgl_lahir mismatch with the same generic message', function () {
    actingAsPenerima();
    makeIndividualForBind();

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1991-12-31',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Data yang Anda masukkan tidak cocok dengan data bansos. Periksa kembali NIK, nama, dan tanggal lahir Anda.');

    // No field-level leak: errors must not reveal which field mismatched.
    expect($response->json('errors'))->toBeNull();
});

it('rejects an unknown NIK with the same generic message (no enumeration)', function () {
    actingAsPenerima();
    makeIndividualForBind();

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '9999999999999999',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Data yang Anda masukkan tidak cocok dengan data bansos. Periksa kembali NIK, nama, dan tanggal lahir Anda.');

    // No field-level leak: errors must not reveal which field mismatched.
    expect($response->json('errors'))->toBeNull();
});

it('rejects when this user is already linked', function () {
    $user = actingAsPenerima('sso-sub-budi');
    makeIndividualForBind();

    DB::table('recipient_links')->insert([
        'sso_sub' => 'sso-sub-budi',
        'nik_hash' => NikHasher::hash('6471010101900001'),
        'linked_via' => 'manual',
        'verified_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertStatus(409)
        ->assertJsonPath('message', 'Akun Anda sudah ditautkan dengan data bansos.');
});

it('rejects when the bansos record is already claimed by another user', function () {
    actingAsPenerima('sso-sub-baru');
    makeIndividualForBind();

    DB::table('recipient_links')->insert([
        'sso_sub' => 'sso-sub-lama',
        'nik_hash' => NikHasher::hash('6471010101900001'),
        'linked_via' => 'manual',
        'verified_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertStatus(409)
        ->assertJsonPath('message', 'Data bansos ini sudah ditautkan dengan akun lain.');

    $this->assertDatabaseMissing('recipient_links', [
        'sso_sub' => 'sso-sub-baru',
    ]);
});

it('validates the request body', function () {
    actingAsPenerima();

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '123',
        'nama' => '',
        'tgl_lahir' => 'bukan-tanggal',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['nik', 'nama', 'tgl_lahir']);
});

it('rate-limits after too many failed attempts and locks out', function () {
    $user = actingAsPenerima('sso-sub-spam');
    makeIndividualForBind();

    // 5 wrong attempts are allowed (each returns 422 generic mismatch).
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/auth/recipient/bind', [
            'nik' => '6471010101900001',
            'nama' => 'Salah Nama',
            'tgl_lahir' => '1990-01-01',
        ])->assertStatus(422);
    }

    // 6th attempt is locked out, even with correct data.
    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertStatus(429)
        ->assertJsonPath('message', 'Terlalu banyak percobaan. Coba lagi nanti.');

    $this->assertDatabaseMissing('recipient_links', [
        'sso_sub' => 'sso-sub-spam',
    ]);
});

it('rejects staff tokens (wrong ability) from binding', function () {
    $staff = User::factory()->create([
        'role' => UserRole::operator,
        'aktif' => true,
    ]);
    Sanctum::actingAs($staff, ['staff']);
    makeIndividualForBind();

    $response = $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ]);

    $response->assertStatus(403);
});

it('requires authentication', function () {
    makeIndividualForBind();

    $this->postJson('/api/auth/recipient/bind', [
        'nik' => '6471010101900001',
        'nama' => 'Budi Santoso',
        'tgl_lahir' => '1990-01-01',
    ])->assertStatus(401);
});
