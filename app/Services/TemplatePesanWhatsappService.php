<?php

namespace App\Services;

use App\Models\TemplatePesanWhatsapp;
use InvalidArgumentException;

/**
 * Katalog terpusat template pesan WhatsApp per skenario notifikasi beserta
 * renderer placeholder dan fallback bawaan sistem.
 */
class TemplatePesanWhatsappService
{
    public const PENGAJUAN_CUTI_DIAJUKAN = 'pengajuan_cuti_diajukan';

    public const PENGAJUAN_CUTI_DITERUSKAN = 'pengajuan_cuti_diteruskan';

    public const PENGAJUAN_CUTI_DISETUJUI = 'pengajuan_cuti_disetujui';

    public const PENGAJUAN_CUTI_DITOLAK = 'pengajuan_cuti_ditolak';

    public const PENGAJUAN_CUTI_DIBATALKAN = 'pengajuan_cuti_dibatalkan';

    /**
     * @return array<string, array{
     *     kode: string,
     *     nama: string,
     *     penerima: string,
     *     deskripsi: string,
     *     default: string,
     *     placeholders: list<array{kode: string, keterangan: string, contoh: string}>
     * }>
     */
    public function definisi(): array
    {
        return [
            self::PENGAJUAN_CUTI_DIAJUKAN => [
                'kode' => self::PENGAJUAN_CUTI_DIAJUKAN,
                'nama' => 'Pengajuan Cuti Baru',
                'penerima' => 'Approver (Kabag / HRD / Manager)',
                'deskripsi' => 'Dikirim otomatis ke approver ketika karyawan mengajukan cuti baru atau saat pengajuan diteruskan ke tahap approval berikutnya.',
                'default' => "Pengajuan Cuti Baru\n\n".
                    "Karyawan: *{nama_karyawan}*\n".
                    "Jenis Cuti: {jenis_cuti}\n".
                    "Tanggal: {tanggal_mulai} s/d {tanggal_selesai}\n".
                    "Alasan: {alasan}\n".
                    "{baris_lampiran}\n\n".
                    'Tinjau: {link}',
                'placeholders' => [
                    ['kode' => 'nama_karyawan', 'keterangan' => 'Nama karyawan pengaju', 'contoh' => 'Budi Santoso'],
                    ['kode' => 'jenis_cuti', 'keterangan' => 'Nama jenis cuti', 'contoh' => 'Cuti Tahunan'],
                    ['kode' => 'jumlah_hari', 'keterangan' => 'Jumlah hari kerja cuti', 'contoh' => '2'],
                    ['kode' => 'tanggal_mulai', 'keterangan' => 'Tanggal mulai cuti (YYYY-MM-DD)', 'contoh' => '2026-12-15'],
                    ['kode' => 'tanggal_selesai', 'keterangan' => 'Tanggal selesai cuti (YYYY-MM-DD)', 'contoh' => '2026-12-16'],
                    ['kode' => 'alasan', 'keterangan' => 'Alasan pengajuan cuti', 'contoh' => 'Keperluan keluarga'],
                    ['kode' => 'baris_lampiran', 'keterangan' => 'Baris info lampiran (otomatis kosong jika tidak ada lampiran)', 'contoh' => 'Lampiran: Ada — silakan lihat di aplikasi.'],
                    ['kode' => 'link', 'keterangan' => 'Tautan halaman Approval', 'contoh' => url('/approval')],
                ],
            ],
            self::PENGAJUAN_CUTI_DITERUSKAN => [
                'kode' => self::PENGAJUAN_CUTI_DITERUSKAN,
                'nama' => 'Pengajuan Disetujui & Diteruskan',
                'penerima' => 'Karyawan Pengaju',
                'deskripsi' => 'Dikirim ke pengaju setiap kali satu tahap approval (Kepala Bagian atau HRD) menyetujui dan meneruskan ke tahap berikutnya.',
                'default' => "Update Pengajuan Cuti\n\n".
                    "Pengajuan {jenis_cuti} Anda ({tanggal_mulai} s/d {tanggal_selesai}) telah *disetujui {level_disetujui}* ({nama_approver}).\n".
                    "Saat ini menunggu persetujuan *{level_berikutnya}*.\n".
                    "{baris_catatan}\n\n".
                    'Lihat detail: {link}',
                'placeholders' => [
                    ['kode' => 'nama_karyawan', 'keterangan' => 'Nama karyawan pengaju', 'contoh' => 'Budi Santoso'],
                    ['kode' => 'jenis_cuti', 'keterangan' => 'Nama jenis cuti', 'contoh' => 'Cuti Tahunan'],
                    ['kode' => 'jumlah_hari', 'keterangan' => 'Jumlah hari kerja cuti', 'contoh' => '2'],
                    ['kode' => 'tanggal_mulai', 'keterangan' => 'Tanggal mulai cuti', 'contoh' => '2026-12-15'],
                    ['kode' => 'tanggal_selesai', 'keterangan' => 'Tanggal selesai cuti', 'contoh' => '2026-12-16'],
                    ['kode' => 'level_disetujui', 'keterangan' => 'Tahap yang baru menyetujui (Kepala Bagian / HRD)', 'contoh' => 'Kepala Bagian'],
                    ['kode' => 'nama_approver', 'keterangan' => 'Nama approver yang menyetujui', 'contoh' => 'Pak Hendra'],
                    ['kode' => 'level_berikutnya', 'keterangan' => 'Tahap approval berikutnya (HRD / Manager)', 'contoh' => 'HRD'],
                    ['kode' => 'catatan', 'keterangan' => 'Isi catatan approver (kosong jika tidak ada)', 'contoh' => 'Silakan, pastikan handover pekerjaan'],
                    ['kode' => 'baris_catatan', 'keterangan' => 'Baris "Catatan: ..." (otomatis kosong jika tidak ada catatan)', 'contoh' => 'Catatan: Silakan, pastikan handover pekerjaan'],
                    ['kode' => 'link', 'keterangan' => 'Tautan detail pengajuan cuti', 'contoh' => url('/cuti/1')],
                ],
            ],
            self::PENGAJUAN_CUTI_DISETUJUI => [
                'kode' => self::PENGAJUAN_CUTI_DISETUJUI,
                'nama' => 'Pengajuan Cuti Disetujui Final',
                'penerima' => 'Karyawan Pengaju',
                'deskripsi' => 'Dikirim ke pengaju ketika pengajuan cuti sudah mendapat persetujuan final (Manager / disetujui langsung).',
                'default' => "Pengajuan Cuti Disetujui\n\n".
                    "Pengajuan {jenis_cuti} Anda selama {jumlah_hari} hari telah *disetujui final*.\n".
                    "Cuti dapat digunakan pada tanggal *{tanggal_mulai} s/d {tanggal_selesai}*.\n\n".
                    'Lihat detail: {link}',
                'placeholders' => [
                    ['kode' => 'nama_karyawan', 'keterangan' => 'Nama karyawan pengaju', 'contoh' => 'Budi Santoso'],
                    ['kode' => 'jenis_cuti', 'keterangan' => 'Nama jenis cuti', 'contoh' => 'Cuti Tahunan'],
                    ['kode' => 'jumlah_hari', 'keterangan' => 'Jumlah hari kerja cuti', 'contoh' => '2'],
                    ['kode' => 'tanggal_mulai', 'keterangan' => 'Tanggal mulai cuti', 'contoh' => '2026-12-15'],
                    ['kode' => 'tanggal_selesai', 'keterangan' => 'Tanggal selesai cuti', 'contoh' => '2026-12-16'],
                    ['kode' => 'link', 'keterangan' => 'Tautan detail pengajuan cuti', 'contoh' => url('/cuti/1')],
                ],
            ],
            self::PENGAJUAN_CUTI_DITOLAK => [
                'kode' => self::PENGAJUAN_CUTI_DITOLAK,
                'nama' => 'Pengajuan Cuti Ditolak',
                'penerima' => 'Karyawan Pengaju',
                'deskripsi' => 'Dikirim ke pengaju ketika pengajuan cuti ditolak oleh Kepala Bagian, HRD, atau Manager.',
                'default' => "Pengajuan Cuti Ditolak\n\n".
                    "Pengajuan {jenis_cuti} Anda ({tanggal_mulai} s/d {tanggal_selesai}) *ditolak{oleh_level}*.\n".
                    "{baris_catatan}\n\n".
                    'Lihat detail: {link}',
                'placeholders' => [
                    ['kode' => 'nama_karyawan', 'keterangan' => 'Nama karyawan pengaju', 'contoh' => 'Budi Santoso'],
                    ['kode' => 'jenis_cuti', 'keterangan' => 'Nama jenis cuti', 'contoh' => 'Cuti Tahunan'],
                    ['kode' => 'jumlah_hari', 'keterangan' => 'Jumlah hari kerja cuti', 'contoh' => '2'],
                    ['kode' => 'tanggal_mulai', 'keterangan' => 'Tanggal mulai cuti', 'contoh' => '2026-12-15'],
                    ['kode' => 'tanggal_selesai', 'keterangan' => 'Tanggal selesai cuti', 'contoh' => '2026-12-16'],
                    ['kode' => 'level_ditolak', 'keterangan' => 'Nama tahap yang menolak (Kepala Bagian / HRD / Manager)', 'contoh' => 'Kepala Bagian'],
                    ['kode' => 'oleh_level', 'keterangan' => 'Frasa " oleh <Tahap>" (kosong jika tidak diketahui)', 'contoh' => ' oleh Kepala Bagian'],
                    ['kode' => 'catatan', 'keterangan' => 'Alasan penolakan dari approver', 'contoh' => 'Beban kerja produksi sedang tinggi'],
                    ['kode' => 'baris_catatan', 'keterangan' => 'Baris "Catatan: ..." (otomatis kosong jika tidak ada catatan)', 'contoh' => 'Catatan: Beban kerja produksi sedang tinggi'],
                    ['kode' => 'link', 'keterangan' => 'Tautan detail pengajuan cuti', 'contoh' => url('/cuti/1')],
                ],
            ],
            self::PENGAJUAN_CUTI_DIBATALKAN => [
                'kode' => self::PENGAJUAN_CUTI_DIBATALKAN,
                'nama' => 'Pengajuan Cuti Dibatalkan Pengaju',
                'penerima' => 'Approver (Kabag / HRD / Manager)',
                'deskripsi' => 'Dikirim ke approver yang sedang menunggu atau sudah menyetujui ketika karyawan membatalkan pengajuannya sendiri.',
                'default' => "Pengajuan Cuti Dibatalkan\n\n".
                    "Karyawan: *{nama_karyawan}*\n".
                    "Jenis Cuti: {jenis_cuti}\n".
                    "Tanggal: {tanggal_mulai} s/d {tanggal_selesai}\n\n".
                    "Pengajuan ini *dibatalkan oleh pengaju* dan tidak perlu diproses lagi.\n\n".
                    'Lihat: {link}',
                'placeholders' => [
                    ['kode' => 'nama_karyawan', 'keterangan' => 'Nama karyawan pengaju', 'contoh' => 'Budi Santoso'],
                    ['kode' => 'jenis_cuti', 'keterangan' => 'Nama jenis cuti', 'contoh' => 'Cuti Tahunan'],
                    ['kode' => 'jumlah_hari', 'keterangan' => 'Jumlah hari kerja cuti', 'contoh' => '2'],
                    ['kode' => 'tanggal_mulai', 'keterangan' => 'Tanggal mulai cuti', 'contoh' => '2026-12-15'],
                    ['kode' => 'tanggal_selesai', 'keterangan' => 'Tanggal selesai cuti', 'contoh' => '2026-12-16'],
                    ['kode' => 'link', 'keterangan' => 'Tautan halaman Approval', 'contoh' => url('/approval')],
                ],
            ],
        ];
    }

    public function kodeValid(string $kode): bool
    {
        return array_key_exists($kode, $this->definisi());
    }

    /**
     * Daftar lengkap seluruh template (gabungan bawaan & kustom DB) untuk tampilan UI.
     *
     * @return list<array{
     *     kode: string,
     *     nama: string,
     *     penerima: string,
     *     deskripsi: string,
     *     isi_template: string,
     *     default_template: string,
     *     dikustomisasi: bool,
     *     updated_at: string|null,
     *     diubah_oleh: string|null,
     *     placeholders: list<array{kode: string, keterangan: string, contoh: string}>
     * }>
     */
    public function semuaUntukUi(): array
    {
        $overrides = TemplatePesanWhatsapp::query()
            ->with('diubahOleh:id,name')
            ->get()
            ->keyBy('kode');

        $hasil = [];

        foreach ($this->definisi() as $kode => $def) {
            /** @var TemplatePesanWhatsapp|null $override */
            $override = $overrides->get($kode);

            $hasil[] = [
                'kode' => $kode,
                'nama' => $def['nama'],
                'penerima' => $def['penerima'],
                'deskripsi' => $def['deskripsi'],
                'isi_template' => $override !== null ? $override->isi_template : $def['default'],
                'default_template' => $def['default'],
                'dikustomisasi' => $override !== null,
                'updated_at' => $override?->updated_at?->toIso8601String(),
                'diubah_oleh' => $override?->diubahOleh?->name,
                'placeholders' => $def['placeholders'],
            ];
        }

        return $hasil;
    }

    /**
     * Ambil teks template aktif (kustom dari DB jika ada, selain itu bawaan)
     * lalu substitusi seluruh placeholder `{nama}` dengan nilai dinamis.
     *
     * @param  array<string, string|int|null>  $variabel
     */
    public function render(string $kode, array $variabel): string
    {
        $definisi = $this->definisi();

        if (! array_key_exists($kode, $definisi)) {
            throw new InvalidArgumentException("Kode template WhatsApp tidak dikenal: {$kode}");
        }

        $override = TemplatePesanWhatsapp::query()
            ->where('kode', $kode)
            ->value('isi_template');

        $template = is_string($override) && trim($override) !== ''
            ? $override
            : $definisi[$kode]['default'];

        $teks = str_replace(["\r\n", "\r"], "\n", $template);

        // Untuk placeholder opsional bertipe baris (mis. {baris_lampiran}, {baris_catatan}),
        // kalau nilainya kosong dan berdiri sendiri di satu baris, hapus baris kosong berlebih
        // agar tidak meninggalkan jarak kosong yang aneh di WhatsApp.
        foreach ($variabel as $kunci => $nilai) {
            $token = '{'.$kunci.'}';
            $strNilai = (string) ($nilai ?? '');

            if ($strNilai === '' && str_starts_with($kunci, 'baris_')) {
                $teks = str_replace("{$token}\n", '', $teks);
                $teks = str_replace($token, '', $teks);

                continue;
            }

            if ($strNilai !== '' && str_starts_with($kunci, 'baris_')) {
                $teks = str_replace($token, rtrim($strNilai, "\n"), $teks);

                continue;
            }

            $teks = str_replace($token, $strNilai, $teks);
        }

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $teks));
    }
}
