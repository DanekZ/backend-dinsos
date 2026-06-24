<?php

namespace Database\Factories;

use App\Enums\BansosJenis;
use App\Enums\SumberDana;
use App\Models\BansosProgram;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BansosProgram>
 */
class BansosProgramFactory extends Factory
{
    protected $model = BansosProgram::class;

    public function definition(): array
    {
        return [
            'nama' => 'Program ' . $this->faker->unique()->numerify('PRG-####'),
            'jenis' => $this->faker->randomElement(BansosJenis::cases()),
            'sumber_dana' => $this->faker->randomElement(SumberDana::cases()),
            'periode_mulai' => $this->faker->dateTimeBetween('-2 years', 'now')->format('Y-m-d'),
            'aktif' => true,
        ];
    }
}
