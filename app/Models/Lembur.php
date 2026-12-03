<?php

namespace App\Models;

use Database\Factories\LemburFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Penugasan lembur (OT) terpisah dari jadwal shift reguler sehingga satu
 * karyawan dapat ditempatkan OT pada Pos Kerja yang berbeda (atau di lebih
 * dari satu pos pada hari yang sama).
 *
 * @property int $id
 * @property int $karyawan_id
 * @property Carbon $tanggal
 * @property int $shift_id
 * @property int|null $pos_kerja_id
 * @property string $jam_lembur
 * @property string|null $catatan
 */
#[Fillable(['karyawan_id', 'tanggal', 'shift_id', 'pos_kerja_id', 'jam_lembur', 'catatan'])]
class Lembur extends Model
{
    /** @use HasFactory<LemburFactory> */
    use HasFactory;

    /**
     * Simpan kolom tanggal sebagai "Y-m-d" murni supaya cocok persis dengan
     * query string tanggal polos di backend & frontend.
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
            'tanggal' => 'date:Y-m-d',
            'jam_lembur' => 'decimal:2',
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
