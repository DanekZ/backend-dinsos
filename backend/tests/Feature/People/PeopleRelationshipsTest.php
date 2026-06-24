<?php

use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use App\Models\Disability;
use App\Models\Household;
use App\Models\Individual;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('mengembalikan individu milik satu keluarga', function () {
    $household = Household::factory()->create();
    Individual::factory()->count(3)->create(['household_id' => $household->id]);

    expect($household->individuals)->toHaveCount(3);
    expect($household->individuals->first())->toBeInstanceOf(Individual::class);
});

it('mengembalikan disabilitas milik satu individu dengan enum cast', function () {
    $individual = Individual::factory()->create();
    Disability::factory()->create([
        'individual_id' => $individual->id,
        'jenis' => DisabilityType::Netra,
        'tingkat' => DisabilityLevel::Berat,
    ]);

    $disability = $individual->disabilities->first();

    expect($individual->disabilities)->toHaveCount(1);
    expect($disability->jenis)->toBe(DisabilityType::Netra);
    expect($disability->tingkat)->toBe(DisabilityLevel::Berat);
});
