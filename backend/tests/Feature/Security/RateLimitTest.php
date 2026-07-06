<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function requestFromIp(string $ip)
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip]);
}

it('rate-limits public transparency APIs per IP', function (): void {
    for ($i = 0; $i < 60; $i++) {
        requestFromIp('198.51.100.10')->getJson('/api/public/dashboard')->assertOk();
    }

    requestFromIp('198.51.100.10')
        ->getJson('/api/public/dashboard')
        ->assertStatus(429);
});

it('rate-limits penerima cek-status access per authenticated user', function (): void {
    $user = User::factory()->create([
        'role' => UserRole::penerima,
        'aktif' => true,
    ]);
    $token = $user->createToken('penerima-token', ['penerima'])->plainTextToken;

    for ($i = 0; $i < 30; $i++) {
        requestFromIp('198.51.100.11')
            ->withToken($token)
            ->getJson('/api/penerima/cek-status')
            ->assertStatus(409);
    }

    requestFromIp('198.51.100.11')
        ->withToken($token)
        ->getJson('/api/penerima/cek-status')
        ->assertStatus(429);
});
