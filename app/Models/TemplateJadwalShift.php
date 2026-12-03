<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $nama
 * @property string|null $keterangan
 * @property int|null $dibuat_oleh_id
 */
#[Fillable(['nama', 'keterangan', 'dibuat_oleh_id'])]
class TemplateJadwalShift extends Model
{
    /**
     * @return HasMany<TemplateJadwalShiftItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(TemplateJadwalShiftItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function dibuatOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh_id');
    }
}
