<?php

namespace Database\Factories;

use App\Enums\DisbursementStatus;
use App\Models\BansosDisbursement;
use App\Models\BansosProgram;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BansosDisbursement>
 */
class BansosDisbursementFactory extends Factory
{
    protected $model = BansosDisbursement::class;

    public function definition(): array
    {
        return [
            'program_id' => BansosProgram::factory(),
            'individual_id' => null,
            'household_id' => null,
            'periode' => $this->faker->numerify('2026-##'),
            'nominal' => $this->faker->numberBetween(100000, 3000000),
            'status' => $this->faker->randomElement(DisbursementStatus::cases()),
            'tanggal_salur' => $this->faker->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'metode' => $this->faker->randomElement(['transfer', 'tunai']),
            'source_import_id' => null,
        ];
    }
}
