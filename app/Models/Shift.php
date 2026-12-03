<?php

namespace App\Models;

use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $nama_shift
 * @property Carbon $jam_mulai
 * @property Carbon $jam_selesai
 * @property Carbon|null $jam_selesai_jumat
 */
#[Fillable(['nama_shift', 'jam_mulai', 'jam_selesai', 'jam_selesai_jumat'])]
class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jam_mulai' => 'datetime:H:i',
            'jam_selesai' => 'datetime:H:i',
            'jam_selesai_jumat' => 'datetime:H:i',
        ];
    }

    /**
     * Jam selesai efektif pada tanggal tertentu (memakai jam_selesai_jumat
     * pada hari Jumat bila diatur, mis. Shift 1 Pagi 16:30 karena Jum'atan).
     */
    public function jamSelesaiPada(Carbon|string $tanggal): string
    {
        $carbon = $tanggal instanceof Carbon ? $tanggal : Carbon::parse($tanggal);

        if ($carbon->isFriday() && $this->jam_selesai_jumat !== null) {
            return $this->jam_selesai_jumat->format('H:i');
        }

        return $this->jam_selesai->format('H:i');
    }

    /**
     * @return HasMany<JadwalShift, $this>
     */
    public function jadwalShifts(): HasMany
    {
        return $this->hasMany(JadwalShift::class);
    }
}
