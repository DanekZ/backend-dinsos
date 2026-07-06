<?php

use App\Services\AggregationService;
use App\Services\PublicPortal\PublicAggregateCache;
use Illuminate\Support\Facades\Cache;
use function Pest\Laravel\getJson;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => Cache::flush());

it('returns the public dashboard aggregate JSON with expected keys', function () {
    $this->mock(AggregationService::class, function ($mock) {
        $mock->shouldReceive('summary')->once()->andReturn(['total_penerima' => 10]);
        $mock->shouldReceive('penerimaPerKelurahan')->once()->andReturn([['kelurahan' => 'Bontang Baru', 'jumlah' => 5]]);
        $mock->shouldReceive('distribusiDesil')->once()->andReturn(['1' => 3, '2' => 7]);
        $mock->shouldReceive('difabelPerJenis')->once()->andReturn(['fisik' => 2]);
        $mock->shouldReceive('totalDana')->once()->andReturn(1500000);
    });

    $response = getJson('/api/public/dashboard');

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                'summary',
                'penerima_per_kelurahan',
                'distribusi_desil',
                'difabel_per_jenis',
                'total_dana',
            ],
        ])
        ->assertJsonPath('data.total_dana', 1500000)
        ->assertJsonPath('data.summary.total_penerima', 10);
});

it('does not require authentication for the dashboard', function () {
    $this->mock(AggregationService::class, function ($mock) {
        $mock->shouldReceive('summary')->andReturn([]);
        $mock->shouldReceive('penerimaPerKelurahan')->andReturn([]);
        $mock->shouldReceive('distribusiDesil')->andReturn([]);
        $mock->shouldReceive('difabelPerJenis')->andReturn([]);
        $mock->shouldReceive('totalDana')->andReturn(0);
    });

    getJson('/api/public/dashboard')->assertOk();
});

it('caches public dashboard aggregates with edge cache headers', function () {
    $this->mock(AggregationService::class, function ($mock) {
        $mock->shouldReceive('summary')->once()->andReturn(['total_penerima' => 10]);
        $mock->shouldReceive('penerimaPerKelurahan')->once()->andReturn([]);
        $mock->shouldReceive('distribusiDesil')->once()->andReturn([]);
        $mock->shouldReceive('difabelPerJenis')->once()->andReturn([]);
        $mock->shouldReceive('totalDana')->once()->andReturn(1500000);
    });

    $response = getJson('/api/public/dashboard')->assertOk();
    expect($response->headers->get('Cache-Control'))
        ->toContain('public')
        ->toContain('s-maxage=300')
        ->toContain('stale-while-revalidate=60');

    getJson('/api/public/dashboard')->assertOk()
        ->assertJsonPath('data.summary.total_penerima', 10);
});

it('rejects unknown public aggregate cache keys', function () {
    expect(fn () => app(PublicAggregateCache::class)->remember('unsafe', fn () => []))
        ->toThrow(InvalidArgumentException::class);
});
