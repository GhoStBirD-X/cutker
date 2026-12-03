<?php

namespace App\Models;

use App\Enums\StatusIzinLembur;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $jadwal_shift_id
 * @property int|null $lembur_id
 * @property int $karyawan_id
 * @property Carbon $tanggal
 * @property int $shift_id
 * @property int|null $pos_kerja_id
 * @property string $jam_lembur
 * @property string|null $catatan_lembur
 * @property string $alasan
 * @property int|null $pengganti_usulan_id
 * @property int|null $pengganti_id
 * @property StatusIzinLembur $status
 * @property int|null $diproses_oleh_id
 * @property Carbon|null $diproses_pada
 * @property string|null $catatan_approval
 */
#[Fillable([
    'jadwal_shift_id',
    'lembur_id',
    'karyawan_id',
    'tanggal',
    'shift_id',
    'pos_kerja_id',
    'jam_lembur',
    'catatan_lembur',
    'alasan',
    'pengganti_usulan_id',
    'pengganti_id',
    'status',
    'diproses_oleh_id',
    'diproses_pada',
    'catatan_approval',
])]
class IzinLembur extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
            'jam_lembur' => 'decimal:2',
            'status' => StatusIzinLembur::class,
            'diproses_pada' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<JadwalShift, $this>
     */
    public function jadwalShift(): BelongsTo
    {
        return $this->belongsTo(JadwalShift::class);
    }

    /**
     * @return BelongsTo<Lembur, $this>
     */
    public function lembur(): BelongsTo
    {
        return $this->belongsTo(Lembur::class);
    }

    /**
     * @return BelongsTo<Karyawan, $this>
     */
    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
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

    /**
     * @return BelongsTo<Karyawan, $this>
     */
    public function penggantiUsulan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'pengganti_usulan_id');
    }

    /**
     * @return BelongsTo<Karyawan, $this>
     */
    public function pengganti(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'pengganti_id');
    }

    /**
     * @return BelongsTo<Karyawan, $this>
     */
    public function diprosesOleh(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class, 'diproses_oleh_id');
    }
}
