<?php

namespace App\Notifications;

use App\Models\PengajuanCuti;
use App\Notifications\Channels\WhatsAppChannel;
use App\Services\TemplatePesanWhatsappService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sengaja tidak ShouldQueue — dikirim sinkron supaya tidak diam-diam hilang
 * kalau queue worker tidak berjalan (lihat .ai/rules untuk detail).
 */
class PengajuanCutiDiajukan extends Notification
{
    public const KETERANGAN_LAMPIRAN = 'Lampiran: Ada — silakan lihat di aplikasi.';

    public function __construct(
        public PengajuanCuti $pengajuanCuti,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail', WhatsAppChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $pengajuan = $this->pengajuanCuti;

        $mail = (new MailMessage)
            ->subject('Pengajuan Cuti Menunggu Persetujuan Anda')
            ->line("{$pengajuan->karyawan->nama} mengajukan {$pengajuan->jenisCuti->nama_jenis} selama {$pengajuan->jumlah_hari} hari.")
            ->line("Tanggal: {$pengajuan->tanggal_mulai->toDateString()} s/d {$pengajuan->tanggal_selesai->toDateString()}")
            ->line("Alasan: {$pengajuan->alasan}");

        if ($pengajuan->lampiran) {
            $mail->line(self::KETERANGAN_LAMPIRAN);
        }

        return $mail->action('Tinjau Pengajuan', url('/approval'));
    }

    public function toWhatsApp(object $notifiable): string
    {
        $pengajuan = $this->pengajuanCuti;

        return app(TemplatePesanWhatsappService::class)->render(
            TemplatePesanWhatsappService::PENGAJUAN_CUTI_DIAJUKAN,
            [
                'nama_karyawan' => $pengajuan->karyawan->nama,
                'jenis_cuti' => $pengajuan->jenisCuti->nama_jenis,
                'jumlah_hari' => $pengajuan->jumlah_hari,
                'tanggal_mulai' => $pengajuan->tanggal_mulai->toDateString(),
                'tanggal_selesai' => $pengajuan->tanggal_selesai->toDateString(),
                'alasan' => $pengajuan->alasan,
                'baris_lampiran' => $pengajuan->lampiran ? self::KETERANGAN_LAMPIRAN : '',
                'link' => url('/approval'),
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $pengajuan = $this->pengajuanCuti;

        return [
            'pengajuan_cuti_id' => $pengajuan->id,
            'karyawan_nama' => $pengajuan->karyawan->nama,
            'jenis_cuti' => $pengajuan->jenisCuti->nama_jenis,
            'tanggal_mulai' => $pengajuan->tanggal_mulai->toDateString(),
            'tanggal_selesai' => $pengajuan->tanggal_selesai->toDateString(),
            'message' => "{$pengajuan->karyawan->nama} mengajukan cuti dan menunggu persetujuan Anda.",
        ];
    }
}
