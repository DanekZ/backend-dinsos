<?php

use App\Enums\LinkedVia;
use App\Enums\UserRole;
use App\Models\Kecamatan;
use App\Models\Kelurahan;
use App\Models\RecipientDevice;
use App\Models\RecipientLink;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('membuat user break-glass dengan role admin', function () {
    $kecamatan = Kecamatan::create(['nama' => 'Bontang Utara']);
    $kelurahan = Kelurahan::create([
        'kecamatan_id' => $kecamatan->id,
        'nama' => 'Bontang Kuala',
    ]);

    $user = User::create([
        'sso_sub' => 'sso-admin-001',
        'nama' => 'Admin Darurat',
        'email' => 'admin.darurat@example.test',
        'password' => bcrypt('rahasia-sintetis'),
        'role' => UserRole::admin,
        'kelurahan_scope_id' => $kelurahan->id,
        'is_break_glass' => true,
        'aktif' => true,
    ]);

    $user->refresh();

    expect($user->role)->toBe(UserRole::admin);
    expect($user->is_break_glass)->toBeTrue();
    expect($user->aktif)->toBeTrue();
    expect($user->kelurahan_scope_id)->toBe($kelurahan->id);
});

it('mengikat sso_sub ke nik_hash dengan linked_via manual', function () {
    $user = User::factory()->create(['role' => UserRole::penerima]);

    $link = RecipientLink::create([
        'user_id' => $user->id,
        'sso_sub' => 'sso-warga-001',
        'nik_hash' => str_repeat('a', 64),
        'linked_via' => LinkedVia::manual,
        'verified_at' => now(),
    ]);

    $link->refresh();

    expect($link->linked_via)->toBe(LinkedVia::manual);
    expect($link->user_id)->toBe($user->id);
    expect($link->nik_hash)->toBe(str_repeat('a', 64));
    expect($link->verified_at)->not->toBeNull();
});

it('menolak sso_sub ganda pada recipient_links', function () {
    RecipientLink::create([
        'sso_sub' => 'sso-warga-002',
        'nik_hash' => str_repeat('b', 64),
        'linked_via' => LinkedVia::auto,
    ]);

    RecipientLink::create([
        'sso_sub' => 'sso-warga-002',
        'nik_hash' => str_repeat('c', 64),
        'linked_via' => LinkedVia::manual,
    ]);
})->throws(QueryException::class);

it('menyimpan recipient_device dengan fcm_token', function () {
    $device = RecipientDevice::create([
        'sso_sub' => 'sso-warga-003',
        'fcm_token' => 'token-fcm-sintetis-abc',
        'verified_at' => now(),
    ]);

    $device->refresh();

    expect($device->fcm_token)->toBe('token-fcm-sintetis-abc');
    expect($device->verified_at)->not->toBeNull();
});
