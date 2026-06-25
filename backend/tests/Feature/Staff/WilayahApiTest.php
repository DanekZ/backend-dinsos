<?php

use App\Models\Kecamatan;
use App\Models\User;
use Database\Seeders\BontangGeographySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(BontangGeographySeeder::class);
});

it('rejects unauthenticated access to kecamatan list', function () {
    getJson('/api/staff/kecamatan')
        ->assertUnauthorized();
});

it('rejects unauthenticated access to kelurahan list', function () {
    getJson('/api/staff/kelurahan')
        ->assertUnauthorized();
});

it('returns seeded kecamatan with nested kelurahans for authenticated staff', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $response = getJson('/api/staff/kecamatan', [
        'Authorization' => "Bearer {$token}",
    ]);

    $response->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure([
            'data' => [
                ['id', 'nama', 'kelurahans' => [['id', 'nama', 'kecamatan_id']]],
            ],
        ]);

    $totalKelurahan = collect($response->json('data'))
        ->sum(fn ($k) => count($k['kelurahans']));
    expect($totalKelurahan)->toBe(15);
});

it('returns all 15 kelurahan for authenticated staff', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    getJson('/api/staff/kelurahan', [
        'Authorization' => "Bearer {$token}",
    ])
        ->assertOk()
        ->assertJsonCount(15, 'data')
        ->assertJsonStructure([
            'data' => [['id', 'nama', 'kecamatan_id']],
        ]);
});

it('narrows kelurahan list by kecamatan_id filter', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $utara = Kecamatan::where('nama', 'Bontang Utara')->firstOrFail();

    $response = getJson("/api/staff/kelurahan?kecamatan_id={$utara->id}", [
        'Authorization' => "Bearer {$token}",
    ]);

    $response->assertOk()
        ->assertJsonCount(6, 'data');

    collect($response->json('data'))->each(
        fn ($k) => expect($k['kecamatan_id'])->toBe($utara->id)
    );
});
