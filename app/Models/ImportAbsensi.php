<?php

namespace App\Models;

use App\Enums\FormatLaporanAbsensi;
use App\Enums\MerekMesinAbsensi;
use Database\Factories\ImportAbsensiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $nama_file
 * @property MerekMesinAbsensi $merek_mesin
 * @property FormatLaporanAbsensi $format_laporan
 * @property Carbon|null $periode_mulai
 * @property Carbon|null $periode_selesai
 * @property int $toleransi_terlambat_menit
 * @property int $total_baris_mentah
 * @property int $jumlah_tersimpan
 * @property int $jumlah_tidak_cocok
 * @property int $jumlah_gagal
 * @property int|null $diimpor_oleh_id
 * @property string|null $catatan
 */
#[Fillable([
    'nama_file',
    'merek_mesin',
    'format_laporan',
    'periode_mulai',
    'periode_selesai',
    'toleransi_terlambat_menit',
    'total_baris_mentah',
    'jumlah_tersimpan',
    'jumlah_tidak_cocok',
    'jumlah_gagal',
    'diimpor_oleh_id',
    'catatan',
])]
class ImportAbsensi extends Model
{
    /** @use HasFactory<ImportAbsensiFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'merek_mesin' => MerekMesinAbsensi::class,
            'format_laporan' => FormatLaporanAbsensi::class,
            'periode_mulai' => 'date:Y-m-d',
            'periode_selesai' => 'date:Y-m-d',
            'toleransi_terlambat_menit' => 'integer',
            'total_baris_mentah' => 'integer',
            'jumlah_tersimpan' => 'integer',
            'jumlah_tidak_cocok' => 'integer',
            'jumlah_gagal' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function diimporOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diimpor_oleh_id');
    }

    /**
     * @return HasMany<Absensi, $this>
     */
    public function absensis(): HasMany
    {
        return $this->hasMany(Absensi::class);
    }
}
