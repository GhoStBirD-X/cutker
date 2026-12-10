<?php

namespace Tests\Unit\Absensi;

use App\Enums\MerekMesinAbsensi;
use App\Enums\StatusAbsensi;
use App\Enums\StatusPengajuan;
use App\Models\HariLibur;
use App\Models\JadwalShift;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\PengajuanCuti;
use App\Models\Shift;
use App\Services\Absensi\AbsensiRekonsiliasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AbsensiRekonsiliasiServiceTest extends TestCase
{
    use RefreshDatabase;

    private AbsensiRekonsiliasiService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AbsensiRekonsiliasiService;
    }

    public function test_shift_malam_lintas_hari_digabung_menjadi_satu_absensi_hadir(): void
    {
        $shiftMalam = Shift::factory()->create([
            'nama_shift' => 'Malam',
            'jam_mulai' => '23:00',
            'jam_selesai' => '07:30',
            'jam_selesai_jumat' => null,
        ]);
        $karyawan = Karyawan::factory()->create(['nip' => 'K-0001', 'nama' => 'Budi']);

        JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->id,
            'shift_id' => $shiftMalam->id,
            'tanggal' => '2026-12-01',
        ]);

        $matched = [
            [
                'karyawan' => $karyawan,
                'sumber_cocok' => 'pin',
                'record' => [
                    'tipe' => 'log_scan',
                    'pin' => '1',
                    'nama' => 'Budi',
                    'tanggal' => '2026-12-01',
                    'waktu_scan' => '2026-12-01 22:55:00',
                    'status_io' => 'in',
                ],
            ],
            [
                'karyawan' => $karyawan,
                'sumber_cocok' => 'pin',
                'record' => [
                    'tipe' => 'log_scan',
                    'pin' => '1',
                    'nama' => 'Budi',
                    'tanggal' => '2026-12-02',
                    'waktu_scan' => '2026-12-02 07:35:00',
                    'status_io' => 'out',
                ],
            ],
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);

        $this->assertCount(1, $hasil['rows']);
        $row = $hasil['rows'][0];
        $this->assertSame('2026-12-01', $row['tanggal']);
        $this->assertSame('2026-12-01 22:55:00', $row['jam_masuk']);
        $this->assertSame('2026-12-02 07:35:00', $row['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $row['status']);
        $this->assertSame(520, $row['durasi_kerja_menit']);
    }

    public function test_toleransi_keterlambatan_jam_jumat_dan_double_tap_scan_tidak_lengkap(): void
    {
        $shiftPagi = Shift::factory()->create([
            'nama_shift' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:30',
            'jam_selesai_jumat' => '16:30',
        ]);
        $karyawan = Karyawan::factory()->create(['nip' => 'K-0002', 'nama' => 'Siti']);

        // 2026-12-04 adalah hari Jumat -> jam selesai 16:30
        JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->id,
            'shift_id' => $shiftPagi->id,
            'tanggal' => '2026-12-04',
        ]);
        JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->id,
            'shift_id' => $shiftPagi->id,
            'tanggal' => '2026-12-07',
        ]);

        $matched = [
            // Jumat: masuk 07:08 (masih dalam toleransi 10m -> tidak telat), pulang 15:40 (50m lebih cepat dari 16:30)
            [
                'karyawan' => $karyawan,
                'sumber_cocok' => 'pin',
                'record' => [
                    'tipe' => 'rekap_harian',
                    'pin' => '2',
                    'nama' => 'Siti',
                    'tanggal' => '2026-12-04',
                    'jam_masuk' => '2026-12-04 07:08:00',
                    'jam_pulang' => '2026-12-04 15:40:00',
                    'semua_scan' => ['2026-12-04 07:08:00', '2026-12-04 15:40:00'],
                ],
            ],
            // Senin: double-tap 2 menit dianggap 1 scan -> Scan Tidak Lengkap
            [
                'karyawan' => $karyawan,
                'sumber_cocok' => 'pin',
                'record' => [
                    'tipe' => 'log_scan',
                    'pin' => '2',
                    'nama' => 'Siti',
                    'tanggal' => '2026-12-07',
                    'waktu_scan' => '2026-12-07 06:58:00',
                    'status_io' => 'in',
                ],
            ],
            [
                'karyawan' => $karyawan,
                'sumber_cocok' => 'pin',
                'record' => [
                    'tipe' => 'log_scan',
                    'pin' => '2',
                    'nama' => 'Siti',
                    'tanggal' => '2026-12-07',
                    'waktu_scan' => '2026-12-07 07:00:00',
                    'status_io' => 'in',
                ],
            ],
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Zkteco, 10, false);

        $byTgl = collect($hasil['rows'])->keyBy('tanggal');
        $this->assertSame(StatusAbsensi::PulangCepat->value, $byTgl['2026-12-04']['status']);
        $this->assertSame(0, $byTgl['2026-12-04']['menit_terlambat']);
        $this->assertSame(50, $byTgl['2026-12-04']['menit_pulang_cepat']);

        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $byTgl['2026-12-07']['status']);
    }

    public function test_rekonsiliasi_cuti_disetujui_pending_konflik_dan_alpha(): void
    {
        $shiftPagi = Shift::factory()->create([
            'nama_shift' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:30',
        ]);
        $jenisCuti = JenisCuti::factory()->create(['nama_jenis' => 'Cuti Tahunan']);

        $kCuti = Karyawan::factory()->create(['nip' => 'K-0010', 'nama' => 'Andi']);
        $kPending = Karyawan::factory()->create(['nip' => 'K-0011', 'nama' => 'Deni']);
        $kKonflik = Karyawan::factory()->create(['nip' => 'K-0012', 'nama' => 'Eka']);
        $kAlpha = Karyawan::factory()->create(['nip' => 'K-0013', 'nama' => 'Fajar']);

        foreach ([$kCuti, $kPending, $kKonflik, $kAlpha] as $k) {
            JadwalShift::factory()->create([
                'karyawan_id' => $k->id,
                'shift_id' => $shiftPagi->id,
                'tanggal' => '2026-12-08',
            ]);
        }

        PengajuanCuti::factory()->create([
            'karyawan_id' => $kCuti->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => '2026-12-08',
            'tanggal_selesai' => '2026-12-08',
            'status' => StatusPengajuan::Disetujui,
        ]);
        PengajuanCuti::factory()->create([
            'karyawan_id' => $kPending->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => '2026-12-08',
            'tanggal_selesai' => '2026-12-08',
            'status' => StatusPengajuan::Pending,
        ]);
        PengajuanCuti::factory()->create([
            'karyawan_id' => $kKonflik->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => '2026-12-08',
            'tanggal_selesai' => '2026-12-08',
            'status' => StatusPengajuan::Disetujui,
        ]);

        // Hari libur pada 2026-12-09 (tidak dijadwalkan shift)
        HariLibur::factory()->create(['tanggal' => '2026-12-09', 'keterangan' => 'Libur Perusahaan']);

        // Hanya Eka yang scan (padahal cuti disetujui -> konflik!)
        $matched = [
            [
                'karyawan' => $kKonflik,
                'sumber_cocok' => 'pin',
                'record' => [
                    'tipe' => 'rekap_harian',
                    'pin' => '12',
                    'nama' => 'Eka',
                    'tanggal' => '2026-12-08',
                    'jam_masuk' => '2026-12-08 06:55:00',
                    'jam_pulang' => '2026-12-08 15:35:00',
                    'semua_scan' => ['2026-12-08 06:55:00', '2026-12-08 15:35:00'],
                ],
            ],
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Solution, 0, true);
        $byKaryawan = collect($hasil['rows'])->keyBy('karyawan_id');

        $this->assertSame(StatusAbsensi::Cuti->value, $byKaryawan[$kCuti->id]['status']);
        $this->assertFalse($byKaryawan[$kCuti->id]['konflik_cuti']);

        $this->assertSame(StatusAbsensi::Alpha->value, $byKaryawan[$kPending->id]['status']);
        $this->assertNotNull($byKaryawan[$kPending->id]['pengajuan_cuti_id']);
        $this->assertStringContainsString('menunggu persetujuan', (string) $byKaryawan[$kPending->id]['keterangan']);

        $this->assertSame(StatusAbsensi::Hadir->value, $byKaryawan[$kKonflik->id]['status']);
        $this->assertTrue($byKaryawan[$kKonflik->id]['konflik_cuti']);

        $this->assertSame(StatusAbsensi::Alpha->value, $byKaryawan[$kAlpha->id]['status']);
    }
}
