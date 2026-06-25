<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('rejects a staff token from a penerima-ability route with 403', function () {
    $staff = User::factory()->create([
        'role' => UserRole::operator,
        'aktif' => true,
    ]);
    $token = $staff->createToken('staff-token', ['staff'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/penerima/cek-status')
        ->assertStatus(403)
        ->assertJson(['message' => 'Akses ditolak.']);
});

it('rejects a penerima token from a staff-ability route with 403', function () {
    $penerima = User::factory()->create([
        'role' => UserRole::penerima,
        'aktif' => true,
    ]);
    $token = $penerima->createToken('penerima-token', ['penerima'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/staff/users')
        ->assertStatus(403)
        ->assertJson(['message' => 'Akses ditolak.']);
});
