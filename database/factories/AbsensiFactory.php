<?php

namespace Database\Factories;

use App\Enums\MerekMesinAbsensi;
use App\Enums\StatusAbsensi;
use App\Models\Absensi;
use App\Models\Karyawan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Absensi>
 */
class AbsensiFactory extends Factory
{
    public function definition(): array
    {
        $tanggal = fake()->dateTimeBetween('-1 month', 'today');
        $tanggalStr = $tanggal->format('Y-m-d');

        return [
            'karyawan_id' => Karyawan::factory(),
            'import_absensi_id' => null,
            'tanggal' => $tanggalStr,
            'pin_mesin' => fake()->numerify('###'),
            'nama_di_mesin' => fake()->name(),
            'merek_mesin' => MerekMesinAbsensi::Zkteco,
            'jam_masuk' => "{$tanggalStr} 06:55:00",
            'jam_pulang' => "{$tanggalStr} 15:35:00",
            'durasi_kerja_menit' => 520,
            'log_scan' => ["{$tanggalStr} 06:55:00", "{$tanggalStr} 15:35:00"],
            'jadwal_shift_id' => null,
            'shift_id' => null,
            'pengajuan_cuti_id' => null,
            'konflik_cuti' => false,
            'status' => StatusAbsensi::Hadir,
            'menit_terlambat' => 0,
            'menit_pulang_cepat' => 0,
            'keterangan' => null,
        ];
    }
}
