<?php

namespace App\Models;

use App\Enums\MerekMesinAbsensi;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $karyawan_id
 * @property string|null $pin_mesin
 * @property string|null $nama_di_mesin
 * @property string|null $nama_normalisasi
 * @property MerekMesinAbsensi|null $merek_mesin
 * @property int|null $dibuat_oleh_id
 */
#[Fillable([
    'karyawan_id',
    'pin_mesin',
    'nama_di_mesin',
    'nama_normalisasi',
    'merek_mesin',
    'dibuat_oleh_id',
])]
class PemetaanAbsensiKaryawan extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'merek_mesin' => MerekMesinAbsensi::class,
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
     * @return BelongsTo<User, $this>
     */
    public function dibuatOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh_id');
    }
}
