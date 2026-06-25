<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'nama' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => Hash::make('password'),
            'role' => UserRole::admin,
            'sso_sub' => null,
            'kelurahan_scope_id' => null,
            'is_break_glass' => false,
            'aktif' => true,
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => UserRole::admin]);
    }

    public function operator(): static
    {
        return $this->state(fn () => ['role' => UserRole::operator]);
    }

    public function viewer(): static
    {
        return $this->state(fn () => ['role' => UserRole::viewer]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['aktif' => false]);
    }
}
