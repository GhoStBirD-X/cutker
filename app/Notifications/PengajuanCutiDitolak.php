<?php

namespace App\Notifications;

use App\Models\PengajuanCuti;
use App\Notifications\Channels\WhatsAppChannel;
use App\Services\ApprovalService;
use App\Services\TemplatePesanWhatsappService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sengaja tidak ShouldQueue — dikirim sinkron supaya tidak diam-diam hilang
 * kalau queue worker tidak berjalan (lihat .ai/rules untuk detail).
 */
class PengajuanCutiDitolak extends Notification
{
    public function __construct(
        public PengajuanCuti $pengajuanCuti,
        public ?string $catatan = null,
        public ?int $levelDitolak = null,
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
            ->subject('Pengajuan Cuti Anda Ditolak')
            ->line("Pengajuan {$pengajuan->jenisCuti->nama_jenis} Anda selama {$pengajuan->jumlah_hari} hari ditolak.")
            ->line("Tanggal: {$pengajuan->tanggal_mulai->toDateString()} s/d {$pengajuan->tanggal_selesai->toDateString()}");

        if ($this->catatan) {
            $mail->line("Catatan: {$this->catatan}");
        }

        return $mail->action('Lihat Detail', url('/cuti/'.$pengajuan->id));
    }

    public function toWhatsApp(object $notifiable): string
    {
        $pengajuan = $this->pengajuanCuti;
        $namaLevel = $this->levelDitolak ? ApprovalService::namaLevel($this->levelDitolak) : '';
        $olehLevel = $namaLevel !== '' ? ' oleh '.$namaLevel : '';

        return app(TemplatePesanWhatsappService::class)->render(
            TemplatePesanWhatsappService::PENGAJUAN_CUTI_DITOLAK,
            [
                'nama_karyawan' => $pengajuan->karyawan->nama,
                'jenis_cuti' => $pengajuan->jenisCuti->nama_jenis,
                'jumlah_hari' => $pengajuan->jumlah_hari,
                'tanggal_mulai' => $pengajuan->tanggal_mulai->toDateString(),
                'tanggal_selesai' => $pengajuan->tanggal_selesai->toDateString(),
                'level_ditolak' => $namaLevel,
                'oleh_level' => $olehLevel,
                'catatan' => $this->catatan ?? '',
                'baris_catatan' => $this->catatan ? "Catatan: {$this->catatan}" : '',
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
            'catatan' => $this->catatan,
            'message' => "Pengajuan cuti {$pengajuan->jenisCuti->nama_jenis} Anda ditolak.",
        ];
    }
}
