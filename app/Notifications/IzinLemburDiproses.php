<?php

namespace App\Notifications;

use App\Enums\StatusIzinLembur;
use App\Models\IzinLembur;
use Illuminate\Notifications\Notification;

/**
 * Sengaja tidak ShouldQueue (lihat .ai/rules/notifications.md).
 */
class IzinLemburDiproses extends Notification
{
    public function __construct(
        public IzinLembur $izinLembur,
        public bool $untukPengganti = false,
    ) {}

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
        $tanggal = $izin->tanggal->toDateString();

        if ($this->untukPengganti) {
            $namaPengaju = $izin->karyawan?->nama ?? 'karyawan';

            return [
                'izin_lembur_id' => $izin->id,
                'tanggal' => $tanggal,
                'message' => "Anda ditunjuk menggantikan lembur {$namaPengaju} pada {$tanggal}.",
            ];
        }

        if ($izin->status === StatusIzinLembur::Disetujui) {
            $namaPengganti = $izin->pengganti?->nama ?? 'pengganti';

            return [
                'izin_lembur_id' => $izin->id,
                'tanggal' => $tanggal,
                'message' => "Izin tidak masuk lembur Anda pada {$tanggal} disetujui (digantikan oleh {$namaPengganti}).",
            ];
        }

        return [
            'izin_lembur_id' => $izin->id,
            'tanggal' => $tanggal,
            'message' => "Izin tidak masuk lembur Anda pada {$tanggal} ditolak.",
        ];
    }
}
