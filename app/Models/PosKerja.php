<?php

namespace App\Models;

use Database\Factories\PosKerjaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $nama_pos
 * @property string|null $keterangan
 * @property int $urutan
 */
#[Fillable(['nama_pos', 'keterangan', 'urutan'])]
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

    /**
     * @return HasMany<Lembur, $this>
     */
    public function lemburs(): HasMany
    {
        return $this->hasMany(Lembur::class);
    }

    /**
     * Urutkan pos kerja sesuai urutan standar pabrik lalu abjad nama pos.
     *
     * @param  Builder<PosKerja>  $query
     * @return Builder<PosKerja>
     */
    public function scopeUrut(Builder $query): Builder
    {
        return $query->orderBy('urutan')->orderBy('nama_pos');
    }
}
