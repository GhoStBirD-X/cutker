<?php

namespace App\Models;

use App\Enums\MerekMesinAbsensi;
use App\Enums\StatusAbsensi;
use Database\Factories\AbsensiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $karyawan_id
 * @property int|null $import_absensi_id
 * @property Carbon $tanggal
 * @property string|null $pin_mesin
 * @property string|null $nama_di_mesin
 * @property MerekMesinAbsensi $merek_mesin
 * @property Carbon|null $jam_masuk
 * @property Carbon|null $jam_pulang
 * @property int|null $durasi_kerja_menit
 * @property array<int, string>|null $log_scan
 * @property int|null $jadwal_shift_id
 * @property int|null $shift_id
 * @property int|null $pengajuan_cuti_id
 * @property bool $konflik_cuti
 * @property StatusAbsensi $status
 * @property int $menit_terlambat
 * @property int $menit_pulang_cepat
 * @property string|null $keterangan
 */
#[Fillable([
    'karyawan_id',
    'import_absensi_id',
    'tanggal',
    'pin_mesin',
    'nama_di_mesin',
    'merek_mesin',
    'jam_masuk',
    'jam_pulang',
    'durasi_kerja_menit',
    'log_scan',
    'jadwal_shift_id',
    'shift_id',
    'pengajuan_cuti_id',
    'konflik_cuti',
    'status',
    'menit_terlambat',
    'menit_pulang_cepat',
    'keterangan',
])]
class Absensi extends Model
{
    /** @use HasFactory<AbsensiFactory> */
    use HasFactory;

    /** Batas keterlambatan ringan (< 15 menit) vs berat (≥ 15 menit) untuk rekap insentif. */
    public const BATAS_TELAT_RINGAN_MENIT = 15;

    /** Batas pulang cepat ringan (< 4 jam / 240 menit) vs berat (≥ 4 jam) untuk rekap insentif. */
    public const BATAS_PULANG_CEPAT_RINGAN_MENIT = 240;

    /**
     * Label kategori keterlambatan & pulang cepat untuk kebutuhan insentif.
     *
     * @return list<string>
     */
    public function labelKategoriInsentif(): array
    {
        $label = [];

        if ($this->menit_terlambat >= self::BATAS_TELAT_RINGAN_MENIT) {
            $label[] = 'Telat ≥ 15 mnt';
        } elseif ($this->menit_terlambat > 0) {
            $label[] = 'Telat < 15 mnt';
        }

        if ($this->menit_pulang_cepat >= self::BATAS_PULANG_CEPAT_RINGAN_MENIT) {
            $label[] = 'Plg Cepat ≥ 4 jam';
        } elseif ($this->menit_pulang_cepat > 0) {
            $label[] = 'Plg Cepat < 4 jam';
        }

        return $label;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
            'jam_masuk' => 'datetime',
            'jam_pulang' => 'datetime',
            'durasi_kerja_menit' => 'integer',
            'log_scan' => 'array',
            'merek_mesin' => MerekMesinAbsensi::class,
            'status' => StatusAbsensi::class,
            'konflik_cuti' => 'boolean',
            'menit_terlambat' => 'integer',
            'menit_pulang_cepat' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Karyawan, $this>
     */
    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }

    /**
     * @return BelongsTo<ImportAbsensi, $this>
     */
    public function importAbsensi(): BelongsTo
    {
        return $this->belongsTo(ImportAbsensi::class);
    }

    /**
     * @return BelongsTo<JadwalShift, $this>
     */
    public function jadwalShift(): BelongsTo
    {
        return $this->belongsTo(JadwalShift::class);
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<PengajuanCuti, $this>
     */
    public function pengajuanCuti(): BelongsTo
    {
        return $this->belongsTo(PengajuanCuti::class);
    }
}
