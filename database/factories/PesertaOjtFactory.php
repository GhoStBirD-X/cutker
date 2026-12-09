<?php

namespace Database\Factories;

use App\Models\PesertaOjt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PesertaOjt>
 */
class PesertaOjtFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nama' => fake()->name(),
            'simbol' => '(OJT)',
            'departemen_id' => null,
            'tanggal_mulai' => today()->toDateString(),
            'tanggal_selesai' => today()->addDays(13)->toDateString(),
            'aktif' => true,
            'catatan' => null,
        ];
    }

    public function selesai(): static
    {
        return $this->state(fn (array $attributes) => [
            'tanggal_mulai' => today()->subDays(15)->toDateString(),
            'tanggal_selesai' => today()->subDay()->toDateString(),
        ]);
    }

    public function nonaktif(): static
    {
        return $this->state(fn (array $attributes) => [
            'aktif' => false,
        ]);
    }
}
