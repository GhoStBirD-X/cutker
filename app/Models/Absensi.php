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
 * @property bool $terkunci_manual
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
    'terkunci_manual',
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

    /** Nominal insentif kehadiran penuh per periode (Rp 150.000). */
    public const INSENTIF_PENUH_RUPIAH = 150000;

    /** Nominal insentif kehadiran potongan 50% (Rp 75.000). */
    public const INSENTIF_SETENGAH_RUPIAH = 75000;

    /**
     * Menghitung insentif kehadiran per periode berdasarkan aturan perusahaan:
     * - Nominal penuh: Rp 150.000 (100%).
     * - Pelanggaran gugur langsung (Rp 0): pulang cepat ≥ 4 jam, sakit (dengan/tanpa surat dokter),
     *   alpha, atau ada hari kerja kosong/blank (di luar akhir pekan & hari libur).
     * - Sistem poin ekuivalen telat < 15 menit:
     *   - 1× telat < 15 mnt = 1 poin (1× ditoleransi → tetap Rp 150.000)
     *   - 1× telat ≥ 15 mnt = 2 poin (setara 2× telat < 15 mnt)
     *   - 1× pulang cepat < 4 jam = 2 poin (setara 2× telat < 15 mnt)
     * - 2 poin → potong setengah (Rp 75.000); ≥ 3 poin → tidak dapat insentif (Rp 0).
     *
     * @return array{
     *     poin: int,
     *     persen: int,
     *     nominal: int,
     *     status: 'penuh'|'setengah'|'gugur',
     *     alasan: string
     * }
     */
    public static function hitungInsentif(
        int $terlambatLt15,
        int $terlambatGte15,
        int $pulangCepatLt4Jam,
        int $pulangCepatGte4Jam,
        int $sakitDenganSurat,
        int $sakitTanpaSurat,
        int $alpha,
        int $hariKosong = 0,
    ): array {
        $poin = $terlambatLt15 + ($terlambatGte15 * 2) + ($pulangCepatLt4Jam * 2);

        $alasanGugur = [];
        if ($alpha > 0) {
            $alasanGugur[] = "Alpha {$alpha}×";
        }
        if ($hariKosong > 0) {
            $alasanGugur[] = "Blank {$hariKosong} hari kerja";
        }
        if ($sakitDenganSurat > 0) {
            $alasanGugur[] = "Sakit (SD) {$sakitDenganSurat}×";
        }
        if ($sakitTanpaSurat > 0) {
            $alasanGugur[] = "Sakit (ST) {$sakitTanpaSurat}×";
        }
        if ($pulangCepatGte4Jam > 0) {
            $alasanGugur[] = "Plg Cepat ≥ 4j {$pulangCepatGte4Jam}×";
        }
        if ($poin >= 3) {
            $alasanGugur[] = "{$poin} poin (≥ 3× telat < 15m)";
        }

        if ($alasanGugur !== []) {
            return [
                'poin' => $poin,
                'persen' => 0,
                'nominal' => 0,
                'status' => 'gugur',
                'alasan' => 'Gugur: '.implode(', ', $alasanGugur),
            ];
        }

        if ($poin === 2) {
            return [
                'poin' => $poin,
                'persen' => 50,
                'nominal' => self::INSENTIF_SETENGAH_RUPIAH,
                'status' => 'setengah',
                'alasan' => 'Potong 50% (setara 2× telat < 15m)',
            ];
        }

        return [
            'poin' => $poin,
            'persen' => 100,
            'nominal' => self::INSENTIF_PENUH_RUPIAH,
            'status' => 'penuh',
            'alasan' => $poin === 1
                ? 'Penuh (toleransi 1× telat < 15m)'
                : 'Penuh',
        ];
    }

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
            'terkunci_manual' => 'boolean',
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
