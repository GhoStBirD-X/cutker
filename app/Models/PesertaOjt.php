<?php

namespace App\Models;

use Database\Factories\PesertaOjtFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Peserta OJT (On-the-Job Training / Orientasi) sementara yang hanya perlu
 * dijadwalkan di Jadwal Shift tanpa membuat akun karyawan maupun saldo cuti.
 *
 * @property int $id
 * @property string $nama
 * @property string|null $simbol
 * @property int|null $departemen_id
 * @property Carbon $tanggal_mulai
 * @property Carbon $tanggal_selesai
 * @property bool $aktif
 * @property string|null $catatan
 */
#[Fillable([
    'nama',
    'simbol',
    'departemen_id',
    'tanggal_mulai',
    'tanggal_selesai',
    'aktif',
    'catatan',
])]
class PesertaOjt extends Model
{
    /** @use HasFactory<PesertaOjtFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date:Y-m-d',
            'tanggal_selesai' => 'date:Y-m-d',
            'aktif' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Departemen, $this>
     */
    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class);
    }

    /**
     * @return HasMany<JadwalShift, $this>
     */
    public function jadwalShifts(): HasMany
    {
        return $this->hasMany(JadwalShift::class);
    }

    /**
     * Peserta OJT yang masih aktif dan belum melewati tanggal selesai OJT.
     *
     * @param  Builder<PesertaOjt>  $query
     * @return Builder<PesertaOjt>
     */
    public function scopeAktif(Builder $query, ?Carbon $padaTanggal = null): Builder
    {
        $tanggal = ($padaTanggal ?? today())->toDateString();

        return $query
            ->where('aktif', true)
            ->whereDate('tanggal_selesai', '>=', $tanggal);
    }

    public function masihAktif(?Carbon $padaTanggal = null): bool
    {
        $tanggal = ($padaTanggal ?? today())->toDateString();

        return $this->aktif && $this->tanggal_selesai->toDateString() >= $tanggal;
    }
}
