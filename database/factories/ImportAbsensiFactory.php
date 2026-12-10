<?php

namespace Database\Factories;

use App\Enums\FormatLaporanAbsensi;
use App\Enums\MerekMesinAbsensi;
use App\Models\ImportAbsensi;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ImportAbsensi>
 */
class ImportAbsensiFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nama_file' => 'absensi-'.fake()->date('Y-m').'.xlsx',
            'merek_mesin' => MerekMesinAbsensi::Zkteco,
            'format_laporan' => FormatLaporanAbsensi::RekapHarian,
            'periode_mulai' => now()->startOfMonth()->toDateString(),
            'periode_selesai' => now()->endOfMonth()->toDateString(),
            'toleransi_terlambat_menit' => 0,
            'total_baris_mentah' => 10,
            'jumlah_tersimpan' => 10,
            'jumlah_tidak_cocok' => 0,
            'jumlah_gagal' => 0,
            'diimpor_oleh_id' => User::factory(),
            'catatan' => null,
        ];
    }
}
