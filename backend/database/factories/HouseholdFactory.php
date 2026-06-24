<?php

namespace Database\Factories;

use App\Models\Kelurahan;
use Illuminate\Database\Eloquent\Factories\Factory;

class HouseholdFactory extends Factory
{
    public function definition(): array
    {
        return [
            'no_kk' => (string) $this->faker->numerify('################'),
            'kelurahan_id' => Kelurahan::factory(),
            'alamat' => $this->faker->streetAddress(),
            'desil' => $this->faker->numberBetween(1, 10),
            'source_import_id' => null,
        ];
    }
}
