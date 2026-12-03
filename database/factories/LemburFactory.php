<?php

namespace Database\Factories;

use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\PosKerja;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lembur>
 */
class LemburFactory extends Factory
{
    public function definition(): array
    {
        return [
            'karyawan_id' => Karyawan::factory(),
            'tanggal' => fake()->dateTimeBetween('now', '+1 month')->format('Y-m-d'),
            'shift_id' => Shift::factory(),
            'pos_kerja_id' => PosKerja::factory(),
            'jam_lembur' => 2.0,
            'catatan' => null,
        ];
    }
}
