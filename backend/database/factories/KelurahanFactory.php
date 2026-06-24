<?php

namespace Database\Factories;

use App\Models\Kecamatan;
use Illuminate\Database\Eloquent\Factories\Factory;

class KelurahanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'kecamatan_id' => Kecamatan::factory(),
            'nama' => $this->faker->city(),
        ];
    }
}
