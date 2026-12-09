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
class PengajuanCutiDisetujui extends Notification
{
    /**
     * @param  bool  $tanpaWhatsapp  true untuk kiriman massal (Cuti Massal) — puluhan WA sekaligus membuat nomor kantor di-suspend WhatsApp
     */
    public function __construct(
        public PengajuanCuti $pengajuanCuti,
        public bool $tanpaWhatsapp = false,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        if ($this->tanpaWhatsapp) {
            return ['database', 'mail'];
        }

        return ['database', 'mail', WhatsAppChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $pengajuan = $this->pengajuanCuti;

        return (new MailMessage)
            ->subject('Pengajuan Cuti Anda Disetujui')
            ->line("Pengajuan {$pengajuan->jenisCuti->nama_jenis} Anda selama {$pengajuan->jumlah_hari} hari telah disetujui.")
            ->line("Tanggal: {$pengajuan->tanggal_mulai->toDateString()} s/d {$pengajuan->tanggal_selesai->toDateString()}")
            ->action('Lihat Detail', url('/cuti/'.$pengajuan->id));
    }

    public function toWhatsApp(object $notifiable): string
    {
        $pengajuan = $this->pengajuanCuti;

        return app(TemplatePesanWhatsappService::class)->render(
            TemplatePesanWhatsappService::PENGAJUAN_CUTI_DISETUJUI,
            [
                'nama_karyawan' => $pengajuan->karyawan->nama,
                'jenis_cuti' => $pengajuan->jenisCuti->nama_jenis,
                'jumlah_hari' => $pengajuan->jumlah_hari,
                'tanggal_mulai' => $pengajuan->tanggal_mulai->toDateString(),
                'tanggal_selesai' => $pengajuan->tanggal_selesai->toDateString(),
                'link' => url('/cuti/'.$pengajuan->id),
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
            'jenis_cuti' => $pengajuan->jenisCuti->nama_jenis,
            'tanggal_mulai' => $pengajuan->tanggal_mulai->toDateString(),
            'tanggal_selesai' => $pengajuan->tanggal_selesai->toDateString(),
            'message' => "Pengajuan cuti {$pengajuan->jenisCuti->nama_jenis} Anda telah disetujui.",
        ];
    }
}
