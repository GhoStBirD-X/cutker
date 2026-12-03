<?php

namespace Database\Factories;

use App\Models\PosKerja;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PosKerja>
 */
class PosKerjaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama_pos' => 'Pos '.fake()->unique()->bothify('##??'),
            'keterangan' => fake()->optional()->sentence(4),
        ];
    }
}
