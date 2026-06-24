<?php

namespace Database\Factories;

use App\Models\Household;
use Illuminate\Database\Eloquent\Factories\Factory;

class IndividualFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nik' => (string) $this->faker->numerify('################'),
            'nama' => $this->faker->name(),
            'tgl_lahir' => $this->faker->date(),
            'jenis_kelamin' => $this->faker->randomElement(['L', 'P']),
            'household_id' => Household::factory(),
            'hubungan_keluarga' => $this->faker->randomElement(['kepala keluarga', 'istri', 'anak']),
            'is_difabel' => false,
            'source_import_id' => null,
        ];
    }
}
