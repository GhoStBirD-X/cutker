<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Override template pesan WhatsApp untuk tiap skenario notifikasi.
 * Jika suatu kode belum memiliki baris di tabel ini, TemplatePesanWhatsappService
 * akan memakai teks bawaan sistem secara otomatis.
 *
 * @property int $id
 * @property string $kode
 * @property string $isi_template
 * @property int|null $diubah_oleh_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'kode',
    'isi_template',
    'diubah_oleh_id',
])]
class TemplatePesanWhatsapp extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function diubahOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diubah_oleh_id');
    }
}
