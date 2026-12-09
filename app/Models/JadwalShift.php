<?php

namespace App\Models;

use Database\Factories\JadwalShiftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $karyawan_id
 * @property int|null $peserta_ojt_id
 * @property int $shift_id
 * @property int|null $pos_kerja_id
 * @property Carbon $tanggal
 * @property string|null $jam_lembur
 * @property string|null $catatan_lembur
 */
#[Fillable(['karyawan_id', 'peserta_ojt_id', 'shift_id', 'pos_kerja_id', 'tanggal', 'jam_lembur', 'catatan_lembur'])]
class JadwalShift extends Model
{
    /** @use HasFactory<JadwalShiftFactory> */
    use HasFactory;

    /**
     * Simpan kolom tanggal sebagai "Y-m-d" murni (bukan default "Y-m-d H:i:s"
     * dari grammar koneksi), supaya query pencarian/where dengan string
     * tanggal polos (mis. updateOrCreate, whereBetween) cocok persis dengan
     * nilai yang tersimpan di database.
     *
     * @var string
     */
    protected $dateFormat = 'Y-m-d';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Format eksplisit di cast (bukan cuma $dateFormat) supaya
            // serialisasi ke array/JSON untuk frontend juga "Y-m-d" polos,
            // bukan default ISO datetime bawaan Eloquent (mis.
            // "2026-09-16T00:00:00.000000Z") yang tidak akan pernah cocok
            // dengan string tanggal "YYYY-MM-DD" yang dipakai di kalender.
            'tanggal' => 'date:Y-m-d',
            'jam_lembur' => 'decimal:4',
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
     * @return BelongsTo<PesertaOjt, $this>
     */
    public function pesertaOjt(): BelongsTo
    {
        return $this->belongsTo(PesertaOjt::class);
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<PosKerja, $this>
     */
    public function posKerja(): BelongsTo
    {
        return $this->belongsTo(PosKerja::class);
    }
}
