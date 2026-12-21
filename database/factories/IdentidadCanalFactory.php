<?php

namespace Database\Factories;

use App\Models\IdentidadCanal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Datos 100 % sintéticos.
 *
 * @extends Factory<IdentidadCanal>
 */
class IdentidadCanalFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'canal' => 'telegram',
            'identidad' => (string) fake()->unique()->numberBetween(900000, 999999),
            'user_id' => User::factory(),
        ];
    }
}
