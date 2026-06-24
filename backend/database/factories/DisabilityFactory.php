<?php

namespace Database\Factories;

use App\Enums\DisabilityLevel;
use App\Enums\DisabilityType;
use App\Models\Individual;
use Illuminate\Database\Eloquent\Factories\Factory;

class DisabilityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'individual_id' => Individual::factory(),
            'jenis' => $this->faker->randomElement(DisabilityType::cases()),
            'tingkat' => $this->faker->randomElement(DisabilityLevel::cases()),
            'keterangan' => null,
        ];
    }
}
