<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $template_jadwal_shift_id
 * @property int $karyawan_id
 * @property int $shift_id
 * @property int|null $pos_kerja_id
 */
#[Fillable(['template_jadwal_shift_id', 'karyawan_id', 'shift_id', 'pos_kerja_id'])]
class TemplateJadwalShiftItem extends Model
{
    /**
     * @return BelongsTo<TemplateJadwalShift, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(TemplateJadwalShift::class, 'template_jadwal_shift_id');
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
}
