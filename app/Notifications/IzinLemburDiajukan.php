<?php

namespace App\Notifications;

use App\Models\IzinLembur;
use Illuminate\Notifications\Notification;

/**
 * Sengaja tidak ShouldQueue (lihat .ai/rules/notifications.md).
 */
class IzinLemburDiajukan extends Notification
{
    public function __construct(public IzinLembur $izinLembur) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $izin = $this->izinLembur;
        $nama = $izin->karyawan?->nama ?? 'Karyawan';
        $tanggal = $izin->tanggal->toDateString();

        return [
            'izin_lembur_id' => $izin->id,
            'tanggal' => $tanggal,
            'message' => "{$nama} mengajukan izin tidak masuk lembur pada {$tanggal}.",
        ];
    }
}
