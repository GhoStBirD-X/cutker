<?php

namespace App\Models;

use Database\Factories\PosKerjaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $nama_pos
 * @property string|null $keterangan
 */
#[Fillable(['nama_pos', 'keterangan'])]
class PosKerja extends Model
{
    /** @use HasFactory<PosKerjaFactory> */
    use HasFactory;

    /**
     * @return HasMany<JadwalShift, $this>
     */
    public function jadwalShifts(): HasMany
    {
        return $this->hasMany(JadwalShift::class);
    }
}
