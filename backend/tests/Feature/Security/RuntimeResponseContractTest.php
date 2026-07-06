<?php

use App\Models\User;
use Database\Seeders\BontangGeographySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

it('keeps main public endpoint runtime response contracts stable', function (): void {
    $contracts = [
        '/api/public/dashboard' => ['data' => ['summary', 'penerima_per_kelurahan', 'distribusi_desil', 'difabel_per_jenis', 'total_dana']],
        '/api/public/privacy-notice' => ['data' => ['version', 'portal', 'binding']],
        '/api/public/desil' => ['data' => ['distribusi']],
        '/api/public/difabel' => ['data' => ['total', 'per_jenis']],
    ];

    foreach ($contracts as $uri => $structure) {
        getJson($uri)->assertOk()->assertJsonStructure($structure);
    }
});

it('keeps main staff endpoint runtime response contracts stable', function (): void {
    $this->seed(BontangGeographySeeder::class);
    $admin = User::factory()->admin()->create();

    actingAs($admin, 'sanctum')->getJson('/api/staff/dashboard')
        ->assertOk()
        ->assertJsonStructure(['summary', 'penerima_per_kelurahan', 'distribusi_desil', 'difabel_per_jenis', 'total_dana']);

    actingAs($admin, 'sanctum')->getJson('/api/staff/kecamatan')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'nama', 'kelurahans' => [['id', 'nama', 'kecamatan_id']]]]]);

    actingAs($admin, 'sanctum')->getJson('/api/staff/imports')
        ->assertOk()
        ->assertJsonStructure(['data', 'links', 'meta']);
});
