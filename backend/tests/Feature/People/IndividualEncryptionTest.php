<?php

use App\Models\Individual;
use App\Support\Pii\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('menyimpan nik terenkripsi namun atribut model tetap terbaca', function () {
    $individual = Individual::factory()->create(['nik' => '6474010101900001']);

    $rawNik = DB::table('individuals')->where('id', $individual->id)->value('nik');

    expect($rawNik)->not->toBe('6474010101900001');
    expect($individual->fresh()->nik)->toBe('6474010101900001');
});

it('mengisi nik_hash otomatis saat disimpan dan dapat dicari', function () {
    $individual = Individual::factory()->create(['nik' => '6474010101900001']);

    $expectedHash = NikHasher::hash('6474010101900001');

    expect($individual->nik_hash)->toBe($expectedHash);

    $found = Individual::where('nik_hash', $expectedHash)->first();

    expect($found)->not->toBeNull();
    expect($found->id)->toBe($individual->id);
});
