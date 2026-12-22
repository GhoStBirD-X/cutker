<?php

namespace Tests\Unit\Absensi;

use App\Enums\MerekMesinAbsensi;
use App\Enums\StatusAbsensi;
use App\Enums\StatusPengajuan;
use App\Models\Absensi;
use App\Models\HariLibur;
use App\Models\ImportAbsensi;
use App\Models\JadwalShift;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\PengajuanCuti;
use App\Models\Shift;
use App\Services\Absensi\AbsensiRekonsiliasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

    public function test_double_human_error_dua_kali_finger_masuk_dan_lupa_absen_pulang(): void
    {
        $shiftPagi = Shift::factory()->create([
            'nama_shift' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:30',
        ]);
        $karyawan = Karyawan::factory()->create(['nip' => 'K-0050', 'nama' => 'Budi Alfianto']);

        foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04'] as $tgl) {
            JadwalShift::factory()->create([
                'karyawan_id' => $karyawan->id,
                'shift_id' => $shiftPagi->id,
                'tanggal' => $tgl,
            ]);
        }

        $matched = [
            // Hari 1: 2x finger masuk jeda 7 menit (06:32 & 06:39) + lupa absen pulang -> SK (bukan Pulang Cepat!)
            ['karyawan' => $karyawan, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '15', 'nama' => 'BUDI ALFIANTO', 'tanggal' => '2026-12-01', 'waktu_scan' => '2026-12-01 06:32:00', 'status_io' => null]],
            ['karyawan' => $karyawan, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '15', 'nama' => 'BUDI ALFIANTO', 'tanggal' => '2026-12-01', 'waktu_scan' => '2026-12-01 06:39:00', 'status_io' => null]],

            // Hari 2: 2x finger masuk di zona Masuk jeda 90 menit (06:45 & 08:15) + lupa absen pulang -> SK
            ['karyawan' => $karyawan, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '15', 'nama' => 'BUDI ALFIANTO', 'tanggal' => '2026-12-02', 'waktu_scan' => '2026-12-02 06:45:00', 'status_io' => null]],
            ['karyawan' => $karyawan, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '15', 'nama' => 'BUDI ALFIANTO', 'tanggal' => '2026-12-02', 'waktu_scan' => '2026-12-02 08:15:00', 'status_io' => null]],

            // Hari 3: Benar-benar pulang cepat (sakit jam 10:30, jeda 3,5 jam) -> Pulang Cepat
            ['karyawan' => $karyawan, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '15', 'nama' => 'BUDI ALFIANTO', 'tanggal' => '2026-12-03', 'waktu_scan' => '2026-12-03 06:55:00', 'status_io' => null]],
            ['karyawan' => $karyawan, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '15', 'nama' => 'BUDI ALFIANTO', 'tanggal' => '2026-12-03', 'waktu_scan' => '2026-12-03 10:30:00', 'status_io' => null]],

            // Hari 4: Lupa absen masuk, hanya scan pulang sore 17:35 tanpa kolom IO -> jam_pulang terisi, jam_masuk null
            ['karyawan' => $karyawan, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '15', 'nama' => 'BUDI ALFIANTO', 'tanggal' => '2026-12-04', 'waktu_scan' => '2026-12-04 17:35:00', 'status_io' => null]],
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byTgl = collect($hasil['rows'])->keyBy('tanggal');

        // Hari 1
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $byTgl['2026-12-01']['status']);
        $this->assertSame('2026-12-01 06:32:00', $byTgl['2026-12-01']['jam_masuk']);
        $this->assertNull($byTgl['2026-12-01']['jam_pulang']);
        $this->assertCount(2, $byTgl['2026-12-01']['log_scan']);
        $this->assertStringContainsString('lupa absen pulang', (string) $byTgl['2026-12-01']['keterangan']);

        // Hari 2
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $byTgl['2026-12-02']['status']);
        $this->assertSame('2026-12-02 06:45:00', $byTgl['2026-12-02']['jam_masuk']);
        $this->assertNull($byTgl['2026-12-02']['jam_pulang']);

        // Hari 3
        $this->assertSame(StatusAbsensi::PulangCepat->value, $byTgl['2026-12-03']['status']);
        $this->assertSame('2026-12-03 10:30:00', $byTgl['2026-12-03']['jam_pulang']);

        // Hari 4
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $byTgl['2026-12-04']['status']);
        $this->assertNull($byTgl['2026-12-04']['jam_masuk']);
        $this->assertSame('2026-12-04 17:35:00', $byTgl['2026-12-04']['jam_pulang']);
    }

    public function test_shift_malam_lupa_masuk_telat_lewat_tengah_malam_dan_heuristik_tanpa_jadwal(): void
    {
        $shiftMalam = Shift::factory()->create([
            'nama_shift' => 'Malam',
            'jam_mulai' => '23:00',
            'jam_selesai' => '07:30',
        ]);
        $kJadwal = Karyawan::factory()->create(['nip' => 'K-0060', 'nama' => 'Slamet Shift 3']);
        $kTanpaJadwal = Karyawan::factory()->create(['nip' => 'K-0061', 'nama' => 'Yuni Tanpa Jadwal']);

        // Jadwal Shift Malam pada 01 Des (lupa absen masuk) dan 03 Des (masuk telat lewat tengah malam 00:15)
        JadwalShift::factory()->create(['karyawan_id' => $kJadwal->id, 'shift_id' => $shiftMalam->id, 'tanggal' => '2026-12-01']);
        JadwalShift::factory()->create(['karyawan_id' => $kJadwal->id, 'shift_id' => $shiftMalam->id, 'tanggal' => '2026-12-03']);

        $matched = [
            // Shift 3 tgl 01 Des: lupa masuk malam, hanya scan pulang pagi 02 Des 07:35 (tanpa status_io!)
            ['karyawan' => $kJadwal, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '60', 'nama' => 'Slamet', 'tanggal' => '2026-12-02', 'waktu_scan' => '2026-12-02 07:35:00', 'status_io' => null]],

            // Shift 3 tgl 03 Des: masuk telat lewat tengah malam 04 Des 00:15, pulang 04 Des 07:35
            ['karyawan' => $kJadwal, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '60', 'nama' => 'Slamet', 'tanggal' => '2026-12-04', 'waktu_scan' => '2026-12-04 00:15:00', 'status_io' => null]],
            ['karyawan' => $kJadwal, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '60', 'nama' => 'Slamet', 'tanggal' => '2026-12-04', 'waktu_scan' => '2026-12-04 07:35:00', 'status_io' => null]],

            // Tanpa JadwalShift: heuristik lintas hari memasangkan 05 Des 22:50 + 06 Des 07:30 ke tanggal 05 Des
            ['karyawan' => $kTanpaJadwal, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '61', 'nama' => 'Yuni', 'tanggal' => '2026-12-05', 'waktu_scan' => '2026-12-05 22:50:00', 'status_io' => null]],
            ['karyawan' => $kTanpaJadwal, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '61', 'nama' => 'Yuni', 'tanggal' => '2026-12-06', 'waktu_scan' => '2026-12-06 07:30:00', 'status_io' => null]],
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byKey = collect($hasil['rows'])->keyBy(fn (array $r): string => $r['karyawan_id'].'|'.$r['tanggal']);

        // 01 Des: ditarik ke tgl 01 sebagai jam_pulang, status SK
        $r1 = $byKey[$kJadwal->id.'|2026-12-01'];
        $this->assertNull($r1['jam_masuk']);
        $this->assertSame('2026-12-02 07:35:00', $r1['jam_pulang']);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $r1['status']);

        // 03 Des: telat lewat tengah malam 75 menit
        $r3 = $byKey[$kJadwal->id.'|2026-12-03'];
        $this->assertSame('2026-12-04 00:15:00', $r3['jam_masuk']);
        $this->assertSame('2026-12-04 07:35:00', $r3['jam_pulang']);
        $this->assertSame(StatusAbsensi::Terlambat->value, $r3['status']);
        $this->assertSame(75, $r3['menit_terlambat']);

        // 05 Des tanpa jadwal: heuristik menggabungkan 22:50 + 07:30 (+1) -> Hadir 520m
        $r5 = $byKey[$kTanpaJadwal->id.'|2026-12-05'];
        $this->assertSame('2026-12-05 22:50:00', $r5['jam_masuk']);
        $this->assertSame('2026-12-06 07:30:00', $r5['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $r5['status']);
        $this->assertSame(520, $r5['durasi_kerja_menit']);
    }

    public function test_shift_3_masuk_2225_pulang_0742_lalu_masuk_lagi_1824_tidak_salah_pasangan(): void
    {
        $k1 = Karyawan::factory()->create(['nip' => 'K-0070', 'nama' => 'Operator Shift 3 A']);
        $k2 = Karyawan::factory()->create(['nip' => 'K-0071', 'nama' => 'Operator Shift 3 B']);

        // Kasus A (file berakhir tgl 24): 23 Des 22:25 -> 24 Des 07:42, lalu masuk lagi 24 Des 18:24
        // Kasus B (lanjut sampai tgl 25): 23 Des 22:25 -> 24 Des 07:42, lalu 24 Des 18:24 -> 25 Des 07:30
        $matched = [
            ['karyawan' => $k1, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '70', 'nama' => 'Op A', 'tanggal' => '2026-12-23', 'waktu_scan' => '2026-12-23 22:25:00', 'status_io' => null]],
            ['karyawan' => $k1, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '70', 'nama' => 'Op A', 'tanggal' => '2026-12-24', 'waktu_scan' => '2026-12-24 07:42:00', 'status_io' => null]],
            ['karyawan' => $k1, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '70', 'nama' => 'Op A', 'tanggal' => '2026-12-24', 'waktu_scan' => '2026-12-24 18:24:00', 'status_io' => null]],

            ['karyawan' => $k2, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '71', 'nama' => 'Op B', 'tanggal' => '2026-12-23', 'waktu_scan' => '2026-12-23 22:25:00', 'status_io' => null]],
            ['karyawan' => $k2, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '71', 'nama' => 'Op B', 'tanggal' => '2026-12-24', 'waktu_scan' => '2026-12-24 07:42:00', 'status_io' => null]],
            ['karyawan' => $k2, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '71', 'nama' => 'Op B', 'tanggal' => '2026-12-24', 'waktu_scan' => '2026-12-24 18:24:00', 'status_io' => null]],
            ['karyawan' => $k2, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '71', 'nama' => 'Op B', 'tanggal' => '2026-12-25', 'waktu_scan' => '2026-12-25 07:30:00', 'status_io' => null]],
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byKey = collect($hasil['rows'])->keyBy(fn (array $r): string => $r['karyawan_id'].'|'.$r['tanggal']);

        // K1: 23 Des = 22:25 -> 07:42 (+1) Hadir; 24 Des = masuk 18:24 (SK), BUKAN 07:42 -> 18:24!
        $a23 = $byKey[$k1->id.'|2026-12-23'];
        $this->assertSame('2026-12-23 22:25:00', $a23['jam_masuk']);
        $this->assertSame('2026-12-24 07:42:00', $a23['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $a23['status']);
        $this->assertSame(557, $a23['durasi_kerja_menit']);

        $a24 = $byKey[$k1->id.'|2026-12-24'];
        $this->assertSame('2026-12-24 18:24:00', $a24['jam_masuk']);
        $this->assertNull($a24['jam_pulang']);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $a24['status']);

        // K2: 24 Des 18:24 otomatis berpasangan dengan 25 Des 07:30 (+1)
        $b24 = $byKey[$k2->id.'|2026-12-24'];
        $this->assertSame('2026-12-24 18:24:00', $b24['jam_masuk']);
        $this->assertSame('2026-12-25 07:30:00', $b24['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $b24['status']);
    }

    public function test_lembur_minggu_shift_3_dilanjutkan_senin_shift_3_berpasangan_lengkap(): void
    {
        $shiftMalam = Shift::factory()->create([
            'nama_shift' => 'Shift Malam',
            'jam_mulai' => '23:00',
            'jam_selesai' => '07:30',
        ]);

        // Karyawan A: Minggu 01 Nov lembur Shift 3 (TANPA JadwalShift & TANPA record Lembur),
        // Senin 02 Nov terjadwal Shift Malam.
        $kTanpaLembur = Karyawan::factory()->create(['nip' => 'K-0080', 'nama' => 'Operator Lembur Minggu']);
        JadwalShift::factory()->create([
            'karyawan_id' => $kTanpaLembur->id,
            'shift_id' => $shiftMalam->id,
            'tanggal' => '2026-11-02',
        ]);

        // Karyawan B: Minggu 01 Nov ada record Lembur Shift Malam, tapi lupa scan masuk malam (hanya pulang 07:48),
        // Senin 02 Nov terjadwal Shift Malam (masuk 22:43, pulang 07:53 tgl 3).
        $kDenganLembur = Karyawan::factory()->create(['nip' => 'K-0081', 'nama' => 'Operator Lembur Lupa Masuk']);
        Lembur::factory()->create([
            'karyawan_id' => $kDenganLembur->id,
            'shift_id' => $shiftMalam->id,
            'tanggal' => '2026-11-01',
        ]);
        JadwalShift::factory()->create([
            'karyawan_id' => $kDenganLembur->id,
            'shift_id' => $shiftMalam->id,
            'tanggal' => '2026-11-02',
        ]);

        // Karyawan C: File export baru dimulai tgl 02 Nov (tgl 01 tidak ada & tidak ada record Lembur),
        // sehingga 02 Nov memiliki scan pulang nyasar 07:48 + masuk asli 22:43 + pulang 03 Nov 07:53.
        $kAwalPeriode = Karyawan::factory()->create(['nip' => 'K-0082', 'nama' => 'Operator Awal Periode']);
        JadwalShift::factory()->create([
            'karyawan_id' => $kAwalPeriode->id,
            'shift_id' => $shiftMalam->id,
            'tanggal' => '2026-11-02',
        ]);

        $matched = [
            // Karyawan A (persis kasus user: Minggu 22:30 -> Senin 07:48, Senin 22:43 -> Selasa 07:53)
            ['karyawan' => $kTanpaLembur, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '80', 'nama' => 'Op A', 'tanggal' => '2026-11-01', 'waktu_scan' => '2026-11-01 22:30:00', 'status_io' => null]],
            ['karyawan' => $kTanpaLembur, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '80', 'nama' => 'Op A', 'tanggal' => '2026-11-02', 'waktu_scan' => '2026-11-02 07:48:00', 'status_io' => null]],
            ['karyawan' => $kTanpaLembur, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '80', 'nama' => 'Op A', 'tanggal' => '2026-11-02', 'waktu_scan' => '2026-11-02 22:43:00', 'status_io' => null]],
            ['karyawan' => $kTanpaLembur, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '80', 'nama' => 'Op A', 'tanggal' => '2026-11-03', 'waktu_scan' => '2026-11-03 07:53:00', 'status_io' => null]],

            // Karyawan B (Lembur Minggu tercatat di tabel lemburs, lupa scan masuk Minggu)
            ['karyawan' => $kDenganLembur, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '81', 'nama' => 'Op B', 'tanggal' => '2026-11-02', 'waktu_scan' => '2026-11-02 07:48:00', 'status_io' => null]],
            ['karyawan' => $kDenganLembur, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '81', 'nama' => 'Op B', 'tanggal' => '2026-11-02', 'waktu_scan' => '2026-11-02 22:43:00', 'status_io' => null]],
            ['karyawan' => $kDenganLembur, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '81', 'nama' => 'Op B', 'tanggal' => '2026-11-03', 'waktu_scan' => '2026-11-03 07:53:00', 'status_io' => null]],

            // Karyawan C (awal periode tanpa konteks Minggu sama sekali)
            ['karyawan' => $kAwalPeriode, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '82', 'nama' => 'Op C', 'tanggal' => '2026-11-02', 'waktu_scan' => '2026-11-02 07:48:00', 'status_io' => null]],
            ['karyawan' => $kAwalPeriode, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '82', 'nama' => 'Op C', 'tanggal' => '2026-11-02', 'waktu_scan' => '2026-11-02 22:43:00', 'status_io' => null]],
            ['karyawan' => $kAwalPeriode, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'log_scan', 'pin' => '82', 'nama' => 'Op C', 'tanggal' => '2026-11-03', 'waktu_scan' => '2026-11-03 07:53:00', 'status_io' => null]],
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byKey = collect($hasil['rows'])->keyBy(fn (array $r): string => $r['karyawan_id'].'|'.$r['tanggal']);

        // Karyawan A: Minggu 01 Nov = 22:30 -> 07:48 (+1) Hadir; Senin 02 Nov = 22:43 -> 07:53 (+1) Hadir!
        $a1 = $byKey[$kTanpaLembur->id.'|2026-11-01'];
        $this->assertSame('2026-11-01 22:30:00', $a1['jam_masuk']);
        $this->assertSame('2026-11-02 07:48:00', $a1['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $a1['status']);
        $this->assertSame(558, $a1['durasi_kerja_menit']);

        $a2 = $byKey[$kTanpaLembur->id.'|2026-11-02'];
        $this->assertSame('2026-11-02 22:43:00', $a2['jam_masuk']);
        $this->assertSame('2026-11-03 07:53:00', $a2['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $a2['status']);
        $this->assertSame(550, $a2['durasi_kerja_menit']);

        // Karyawan B: 07:48 ditarik ke Minggu 01 Nov (SK lupa masuk), Senin 02 Nov = 22:43 -> 07:53 (+1) Hadir
        $b1 = $byKey[$kDenganLembur->id.'|2026-11-01'];
        $this->assertNull($b1['jam_masuk']);
        $this->assertSame('2026-11-02 07:48:00', $b1['jam_pulang']);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $b1['status']);

        $b2 = $byKey[$kDenganLembur->id.'|2026-11-02'];
        $this->assertSame('2026-11-02 22:43:00', $b2['jam_masuk']);
        $this->assertSame('2026-11-03 07:53:00', $b2['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $b2['status']);

        // Karyawan C: pelindung Shift Malam mengabaikan 07:48 nyasar, Senin 02 Nov tetap 22:43 -> 07:53 (+1) Hadir
        $c2 = $byKey[$kAwalPeriode->id.'|2026-11-02'];
        $this->assertSame('2026-11-02 22:43:00', $c2['jam_masuk']);
        $this->assertSame('2026-11-03 07:53:00', $c2['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $c2['status']);
        $this->assertSame(550, $c2['durasi_kerja_menit']);
    }

    public function test_shift_malam_aktual_pada_jadwal_shift_pagi_dan_lupa_masuk_tidak_dianggap_shift_1(): void
    {
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30', 'jam_selesai_jumat' => '16:30']);
        Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $karyawan = Karyawan::factory()->create(['nip' => 'K-0090', 'nama' => 'Agus Tukar Shift Malam']);

        // Jadwal di sistem keliru masih tercatat Shift Pagi (Sen–Jum), padahal aktualnya bekerja Shift Malam!
        foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'] as $tgl) {
            JadwalShift::factory()->create([
                'karyawan_id' => $karyawan->id,
                'shift_id' => $shiftPagi->id,
                'tanggal' => $tgl,
            ]);
        }

        $matched = [
            // Senin 07 Des: 22:50 -> Selasa 07:35
            $this->scan($karyawan, '2026-12-07 22:50:00'),
            $this->scan($karyawan, '2026-12-08 07:35:00'),
            // Selasa 08 Des: 22:55 -> Rabu 07:30
            $this->scan($karyawan, '2026-12-08 22:55:00'),
            $this->scan($karyawan, '2026-12-09 07:30:00'),
            // Rabu 09 Des: LUPA ABSEN MASUK malam, hanya pulang Kamis 07:35!
            $this->scan($karyawan, '2026-12-10 07:35:00'),
            // Kamis 10 Des: 22:50 -> Jumat 07:35
            $this->scan($karyawan, '2026-12-10 22:50:00'),
            $this->scan($karyawan, '2026-12-11 07:35:00'),
            // Jumat 11 Des: LUPA ABSEN MASUK malam (hari terakhir minggu), hanya pulang Sabtu 07:35!
            $this->scan($karyawan, '2026-12-12 07:35:00'),
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byTgl = collect($hasil['rows'])->keyBy('tanggal');

        // Tidak boleh muncul baris hantu Sabtu sebagai "Shift 1 lupa prik pulang"!
        $this->assertFalse($byTgl->has('2026-12-12'));
        $this->assertCount(5, $byTgl);

        // Senin, Selasa, Kamis: Hadir dengan shift aktual Malam + catatan transparansi
        foreach (['2026-12-07', '2026-12-08', '2026-12-10'] as $tglHadir) {
            $this->assertSame(StatusAbsensi::Hadir->value, $byTgl[$tglHadir]['status']);
            $this->assertSame($shiftMalam->id, $byTgl[$tglHadir]['shift_id']);
            $this->assertSame(0, $byTgl[$tglHadir]['menit_terlambat']);
            $this->assertStringContainsString('Terdeteksi aktual Shift Malam', (string) $byTgl[$tglHadir]['keterangan']);
        }

        // Rabu & Jumat: ditarik sebagai pulang Shift Malam (lupa masuk), bukan Shift 1 hari berikutnya!
        $this->assertNull($byTgl['2026-12-09']['jam_masuk']);
        $this->assertSame('2026-12-10 07:35:00', $byTgl['2026-12-09']['jam_pulang']);
        $this->assertSame($shiftMalam->id, $byTgl['2026-12-09']['shift_id']);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $byTgl['2026-12-09']['status']);

        $this->assertNull($byTgl['2026-12-11']['jam_masuk']);
        $this->assertSame('2026-12-12 07:35:00', $byTgl['2026-12-11']['jam_pulang']);
        $this->assertSame($shiftMalam->id, $byTgl['2026-12-11']['shift_id']);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $byTgl['2026-12-11']['status']);
    }

    public function test_shift_malam_tanpa_jadwal_dengan_scan_pagi_nyasar_dan_lupa_masuk_tidak_cascade(): void
    {
        Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $karyawan = Karyawan::factory()->create(['nip' => 'K-0091', 'nama' => 'Heri Shift 3 Tanpa Jadwal']);

        $matched = [
            // Sisa pulang pagi hari Minggu di awal file export (Senin 07:35)
            $this->scan($karyawan, '2026-12-07 07:35:00'),
            // Senin malam 22:50 -> Selasa 07:35
            $this->scan($karyawan, '2026-12-07 22:50:00'),
            $this->scan($karyawan, '2026-12-08 07:35:00'),
            // Selasa malam lupa masuk -> hanya pulang Rabu 07:35
            $this->scan($karyawan, '2026-12-09 07:35:00'),
            // Rabu malam 22:50 -> Kamis 07:35
            $this->scan($karyawan, '2026-12-09 22:50:00'),
            $this->scan($karyawan, '2026-12-10 07:35:00'),
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byTgl = collect($hasil['rows'])->keyBy('tanggal');

        $this->assertCount(3, $byTgl);

        $this->assertSame('2026-12-07 22:50:00', $byTgl['2026-12-07']['jam_masuk']);
        $this->assertSame('2026-12-08 07:35:00', $byTgl['2026-12-07']['jam_pulang']);
        $this->assertSame($shiftMalam->id, $byTgl['2026-12-07']['shift_id']);
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-12-07']['status']);
        $this->assertContains('2026-12-07 07:35:00', $byTgl['2026-12-07']['log_scan']);

        $this->assertNull($byTgl['2026-12-08']['jam_masuk']);
        $this->assertSame('2026-12-09 07:35:00', $byTgl['2026-12-08']['jam_pulang']);
        $this->assertSame($shiftMalam->id, $byTgl['2026-12-08']['shift_id']);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $byTgl['2026-12-08']['status']);

        $this->assertSame('2026-12-09 22:50:00', $byTgl['2026-12-09']['jam_masuk']);
        $this->assertSame('2026-12-10 07:35:00', $byTgl['2026-12-09']['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-12-09']['status']);
    }

    public function test_shift_2_lembur_pulang_lewat_tengah_malam_scan_istirahat_dan_lupa_masuk(): void
    {
        Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $karyawan = Karyawan::factory()->create(['nip' => 'K-0092', 'nama' => 'Dodi Shift 2 OT']);

        foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10'] as $tgl) {
            JadwalShift::factory()->create([
                'karyawan_id' => $karyawan->id,
                'shift_id' => $shiftSiang->id,
                'tanggal' => $tgl,
            ]);
        }

        $matched = [
            // Senin: Shift 2 dengan scan istirahat 19:00 & 19:30, pulang OT lewat 00:00 jam 01:30 (+1)
            $this->scan($karyawan, '2026-12-07 14:55:00'),
            $this->scan($karyawan, '2026-12-07 19:00:00'),
            $this->scan($karyawan, '2026-12-07 19:30:00'),
            $this->scan($karyawan, '2026-12-08 01:30:00'),
            // Selasa: Shift 2 OT 4 jam penuh pulang 03:45 (+1)
            $this->scan($karyawan, '2026-12-08 14:55:00'),
            $this->scan($karyawan, '2026-12-09 03:45:00'),
            // Rabu: Lupa absen masuk Shift 2, pulang OT lewat 00:00 jam 01:15 (+1)
            $this->scan($karyawan, '2026-12-10 01:15:00'),
            // Kamis: Shift 2 normal 14:55 -> 23:35
            $this->scan($karyawan, '2026-12-10 14:55:00'),
            $this->scan($karyawan, '2026-12-10 23:35:00'),
            // Sabtu (tanpa JadwalShift): OT Shift 2 pulang 02:10 (+1)
            $this->scan($karyawan, '2026-12-12 14:55:00'),
            $this->scan($karyawan, '2026-12-13 02:10:00'),
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byTgl = collect($hasil['rows'])->keyBy('tanggal');

        $this->assertCount(5, $byTgl);

        // Senin
        $this->assertSame('2026-12-07 14:55:00', $byTgl['2026-12-07']['jam_masuk']);
        $this->assertSame('2026-12-08 01:30:00', $byTgl['2026-12-07']['jam_pulang']);
        $this->assertSame(635, $byTgl['2026-12-07']['durasi_kerja_menit']);
        $this->assertCount(4, $byTgl['2026-12-07']['log_scan']);
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-12-07']['status']);

        // Selasa
        $this->assertSame('2026-12-08 14:55:00', $byTgl['2026-12-08']['jam_masuk']);
        $this->assertSame('2026-12-09 03:45:00', $byTgl['2026-12-08']['jam_pulang']);
        $this->assertSame(770, $byTgl['2026-12-08']['durasi_kerja_menit']);
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-12-08']['status']);

        // Rabu: lupa masuk Shift 2, pulang 01:15 (+1)
        $this->assertNull($byTgl['2026-12-09']['jam_masuk']);
        $this->assertSame('2026-12-10 01:15:00', $byTgl['2026-12-09']['jam_pulang']);
        $this->assertSame($shiftSiang->id, $byTgl['2026-12-09']['shift_id']);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $byTgl['2026-12-09']['status']);

        // Kamis
        $this->assertSame('2026-12-10 14:55:00', $byTgl['2026-12-10']['jam_masuk']);
        $this->assertSame('2026-12-10 23:35:00', $byTgl['2026-12-10']['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-12-10']['status']);

        // Sabtu tanpa JadwalShift
        $this->assertSame('2026-12-12 14:55:00', $byTgl['2026-12-12']['jam_masuk']);
        $this->assertSame('2026-12-13 02:10:00', $byTgl['2026-12-12']['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-12-12']['status']);
    }

    public function test_izin_masuk_cepat_dan_pulang_cepat_geser_jam_dan_proteksi_penyalahgunaan(): void
    {
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30', 'jam_selesai_jumat' => '16:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $karyawan = Karyawan::factory()->create(['nip' => 'K-0093', 'nama' => 'Rina Geser Jam']);

        // Sen–Jum Shift Pagi, Sabtu Shift Siang, Minggu Shift Malam
        foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'] as $tgl) {
            JadwalShift::factory()->create(['karyawan_id' => $karyawan->id, 'shift_id' => $shiftPagi->id, 'tanggal' => $tgl]);
        }
        JadwalShift::factory()->create(['karyawan_id' => $karyawan->id, 'shift_id' => $shiftSiang->id, 'tanggal' => '2026-12-12']);
        JadwalShift::factory()->create(['karyawan_id' => $karyawan->id, 'shift_id' => $shiftMalam->id, 'tanggal' => '2026-12-13']);

        $matched = [
            // Senin: masuk 05:30 (90m awal) & pulang 14:30 (60m awal) -> durasi 9j >= 8j30m -> Hadir (Geser Jam)
            $this->scan($karyawan, '2026-12-07 05:30:00'),
            $this->scan($karyawan, '2026-12-07 14:30:00'),
            // Selasa: masuk 06:00 (60m awal) & pulang 14:30 (60m awal) -> tepat 8j30m -> Hadir (Geser Jam)
            $this->scan($karyawan, '2026-12-08 06:00:00'),
            $this->scan($karyawan, '2026-12-08 14:30:00'),
            // Rabu (guardrail): datang biasa 06:30 (30m awal < 45m) & curi pulang 15:00 -> TETAP Pulang Cepat 30m!
            $this->scan($karyawan, '2026-12-09 06:30:00'),
            $this->scan($karyawan, '2026-12-09 15:00:00'),
            // Kamis (guardrail): masuk 05:00 tapi pulang setengah hari 11:00 (270m > 180m) -> TETAP Pulang Cepat 270m!
            $this->scan($karyawan, '2026-12-10 05:00:00'),
            $this->scan($karyawan, '2026-12-10 11:00:00'),
            // Jumat (selesai 16:30): masuk 05:30 (90m awal) & pulang 14:30 (120m awal) -> kompensasi sisa kurang 30m
            $this->scan($karyawan, '2026-12-11 05:30:00'),
            $this->scan($karyawan, '2026-12-11 14:30:00'),
            // Sabtu Shift Siang: masuk 13:45 (75m awal) & pulang 22:30 (60m awal) -> Hadir (Geser Jam)
            $this->scan($karyawan, '2026-12-12 13:45:00'),
            $this->scan($karyawan, '2026-12-12 22:30:00'),
            // Minggu Shift Malam: masuk 21:45 (75m awal) & pulang 06:30 (+1, 60m awal) -> Hadir (Geser Jam)
            $this->scan($karyawan, '2026-12-13 21:45:00'),
            $this->scan($karyawan, '2026-12-14 06:30:00'),
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byTgl = collect($hasil['rows'])->keyBy('tanggal');

        // Senin
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-12-07']['status']);
        $this->assertSame(0, $byTgl['2026-12-07']['menit_pulang_cepat']);
        $this->assertSame(540, $byTgl['2026-12-07']['durasi_kerja_menit']);
        $this->assertStringContainsString('Geser jam', (string) $byTgl['2026-12-07']['keterangan']);

        // Selasa
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-12-08']['status']);
        $this->assertSame(0, $byTgl['2026-12-08']['menit_pulang_cepat']);

        // Rabu (guardrail)
        $this->assertSame(StatusAbsensi::PulangCepat->value, $byTgl['2026-12-09']['status']);
        $this->assertSame(30, $byTgl['2026-12-09']['menit_pulang_cepat']);

        // Kamis (guardrail)
        $this->assertSame(StatusAbsensi::PulangCepat->value, $byTgl['2026-12-10']['status']);
        $this->assertSame(270, $byTgl['2026-12-10']['menit_pulang_cepat']);

        // Jumat (kompensasi parsial 120 - 90 = 30m)
        $this->assertSame(StatusAbsensi::PulangCepat->value, $byTgl['2026-12-11']['status']);
        $this->assertSame(30, $byTgl['2026-12-11']['menit_pulang_cepat']);
        $this->assertStringContainsString('kurang 30 mnt', (string) $byTgl['2026-12-11']['keterangan']);

        // Sabtu Shift Siang & Minggu Shift Malam
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-12-12']['status']);
        $this->assertSame(0, $byTgl['2026-12-12']['menit_pulang_cepat']);
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-12-13']['status']);
        $this->assertSame(0, $byTgl['2026-12-13']['menit_pulang_cepat']);
    }

    public function test_rekap_harian_terpecah_lintas_hari_shift_malam_dan_shift_2_ot_disatukan_otomatis(): void
    {
        Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $kMalam = Karyawan::factory()->create(['nip' => 'K-0094', 'nama' => 'Tono Rekap Malam']);
        $kSiang = Karyawan::factory()->create(['nip' => 'K-0095', 'nama' => 'Wawan Rekap Siang']);

        JadwalShift::factory()->create(['karyawan_id' => $kMalam->id, 'shift_id' => $shiftMalam->id, 'tanggal' => '2026-12-01']);
        JadwalShift::factory()->create(['karyawan_id' => $kMalam->id, 'shift_id' => $shiftMalam->id, 'tanggal' => '2026-12-02']);
        JadwalShift::factory()->create(['karyawan_id' => $kSiang->id, 'shift_id' => $shiftSiang->id, 'tanggal' => '2026-12-04']);
        JadwalShift::factory()->create(['karyawan_id' => $kSiang->id, 'shift_id' => $shiftSiang->id, 'tanggal' => '2026-12-05']);

        $matched = [
            // Export Rekap Harian mesin memecah Shift Malam per tanggal kalender
            ['karyawan' => $kMalam, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'rekap_harian', 'pin' => '94', 'nama' => 'Tono', 'tanggal' => '2026-12-01', 'jam_masuk' => '2026-12-01 22:50:00', 'jam_pulang' => null, 'semua_scan' => ['2026-12-01 22:50:00']]],
            ['karyawan' => $kMalam, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'rekap_harian', 'pin' => '94', 'nama' => 'Tono', 'tanggal' => '2026-12-02', 'jam_masuk' => '2026-12-02 07:35:00', 'jam_pulang' => '2026-12-02 22:55:00', 'semua_scan' => ['2026-12-02 07:35:00', '2026-12-02 22:55:00']]],
            ['karyawan' => $kMalam, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'rekap_harian', 'pin' => '94', 'nama' => 'Tono', 'tanggal' => '2026-12-03', 'jam_masuk' => '2026-12-03 07:30:00', 'jam_pulang' => null, 'semua_scan' => ['2026-12-03 07:30:00']]],

            // Export Rekap Harian mesin memecah Shift 2 OT lewat tengah malam
            ['karyawan' => $kSiang, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'rekap_harian', 'pin' => '95', 'nama' => 'Wawan', 'tanggal' => '2026-12-04', 'jam_masuk' => '2026-12-04 14:55:00', 'jam_pulang' => null, 'semua_scan' => ['2026-12-04 14:55:00']]],
            ['karyawan' => $kSiang, 'sumber_cocok' => 'pin', 'record' => ['tipe' => 'rekap_harian', 'pin' => '95', 'nama' => 'Wawan', 'tanggal' => '2026-12-05', 'jam_masuk' => '2026-12-05 01:20:00', 'jam_pulang' => '2026-12-05 23:35:00', 'semua_scan' => ['2026-12-05 01:20:00', '2026-12-05 14:55:00', '2026-12-05 23:35:00']]],
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byKey = collect($hasil['rows'])->keyBy(fn (array $r): string => $r['karyawan_id'].'|'.$r['tanggal']);

        $m1 = $byKey[$kMalam->id.'|2026-12-01'];
        $this->assertSame('2026-12-01 22:50:00', $m1['jam_masuk']);
        $this->assertSame('2026-12-02 07:35:00', $m1['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $m1['status']);

        $m2 = $byKey[$kMalam->id.'|2026-12-02'];
        $this->assertSame('2026-12-02 22:55:00', $m2['jam_masuk']);
        $this->assertSame('2026-12-03 07:30:00', $m2['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $m2['status']);

        $s4 = $byKey[$kSiang->id.'|2026-12-04'];
        $this->assertSame('2026-12-04 14:55:00', $s4['jam_masuk']);
        $this->assertSame('2026-12-05 01:20:00', $s4['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $s4['status']);

        $s5 = $byKey[$kSiang->id.'|2026-12-05'];
        $this->assertSame('2026-12-05 14:55:00', $s5['jam_masuk']);
        $this->assertSame('2026-12-05 23:35:00', $s5['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $s5['status']);
    }

    public function test_mesin_default_status_io_in_semua_double_shift_dan_ot_pagi_shift_3_hingga_siang(): void
    {
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $kIoRusak = Karyawan::factory()->create(['nip' => 'K-0096', 'nama' => 'Joko IO Default In']);
        $kDouble = Karyawan::factory()->create(['nip' => 'K-0097', 'nama' => 'Bambang Double Shift']);

        JadwalShift::factory()->create(['karyawan_id' => $kDouble->id, 'shift_id' => $shiftPagi->id, 'tanggal' => '2026-12-07']);

        $matched = [
            // Mesin menulis status_io = 'in' di SEMUA scan! Shift 3 tetap terdeteksi akurat termasuk OT pagi sampai 11:50 (+1)
            $this->scan($kIoRusak, '2026-12-07 22:55:00', 'in'),
            $this->scan($kIoRusak, '2026-12-08 11:50:00', 'in'), // OT 4 jam pagi sampai 11:50!
            // Selasa lupa masuk malam -> hanya pulang Rabu 07:35 dengan status_io = 'in'
            $this->scan($kIoRusak, '2026-12-09 07:35:00', 'in'),
            $this->scan($kIoRusak, '2026-12-09 22:50:00', 'in'),
            $this->scan($kIoRusak, '2026-12-10 07:35:00', 'in'),

            // Double shift: Shift 1 + Shift 2 (06:55 -> 23:35 = 16j 40m)
            $this->scan($kDouble, '2026-12-07 06:55:00'),
            $this->scan($kDouble, '2026-12-07 23:35:00'),
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Zkteco, 0, false);
        $byKey = collect($hasil['rows'])->keyBy(fn (array $r): string => $r['karyawan_id'].'|'.$r['tanggal']);

        // OT pagi Shift 3 sampai 11:50 (+1) tidak terpotong batas jam 11:00
        $io1 = $byKey[$kIoRusak->id.'|2026-12-07'];
        $this->assertSame('2026-12-07 22:55:00', $io1['jam_masuk']);
        $this->assertSame('2026-12-08 11:50:00', $io1['jam_pulang']);
        $this->assertSame(775, $io1['durasi_kerja_menit']);
        $this->assertSame(StatusAbsensi::Hadir->value, $io1['status']);

        // Selasa lupa masuk malam walau status_io = 'in' -> tetap jam_pulang Rabu 07:35 (Shift Malam)
        $io2 = $byKey[$kIoRusak->id.'|2026-12-08'];
        $this->assertNull($io2['jam_masuk']);
        $this->assertSame('2026-12-09 07:35:00', $io2['jam_pulang']);
        $this->assertSame($shiftMalam->id, $io2['shift_id']);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $io2['status']);

        // Double shift 16j 40m
        $dbl = $byKey[$kDouble->id.'|2026-12-07'];
        $this->assertSame('2026-12-07 06:55:00', $dbl['jam_masuk']);
        $this->assertSame('2026-12-07 23:35:00', $dbl['jam_pulang']);
        $this->assertSame(1000, $dbl['durasi_kerja_menit']);
        $this->assertSame(StatusAbsensi::Hadir->value, $dbl['status']);
    }

    public function test_scan_tunggal_2336_di_tengah_minggu_shift_2_ditempatkan_sebagai_jam_pulang_saat_import_dan_sinkron(): void
    {
        Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $karyawan = Karyawan::factory()->create(['nip' => 'K-0098', 'nama' => 'Operator Shift 2 Lupa Masuk']);

        // 1. Saat import baru (tanpa JadwalShift sekalipun): 23:36 dikelilingi 14:xx–23:35 -> jam_pulang (bawah), jam_masuk null (atas)!
        $matched = [
            $this->scan($karyawan, '2026-12-07 14:51:00'),
            $this->scan($karyawan, '2026-12-07 23:35:00'),
            $this->scan($karyawan, '2026-12-08 23:36:00'),
            $this->scan($karyawan, '2026-12-09 14:37:00'),
            $this->scan($karyawan, '2026-12-09 23:35:00'),
            $this->scan($karyawan, '2026-12-10 14:36:00'),
            $this->scan($karyawan, '2026-12-10 23:34:00'),
            $this->scan($karyawan, '2026-12-11 14:35:00'),
            $this->scan($karyawan, '2026-12-11 23:35:00'),
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byTgl = collect($hasil['rows'])->keyBy('tanggal');

        $this->assertNull($byTgl['2026-12-08']['jam_masuk']);
        $this->assertSame('2026-12-08 23:36:00', $byTgl['2026-12-08']['jam_pulang']);
        $this->assertSame($shiftSiang->id, $byTgl['2026-12-08']['shift_id']);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $byTgl['2026-12-08']['status']);
        $this->assertSame('Tidak ada scan masuk', $byTgl['2026-12-08']['keterangan']);

        // 2. Saat "Sinkronkan Ulang" pada data lama di DB yang terlanjur menaruh 23:36 di jam_masuk (posisi atas)
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-07',
            'jam_masuk' => '2026-12-07 14:51:00',
            'jam_pulang' => '2026-12-07 23:35:00',
            'shift_id' => null,
            'status' => StatusAbsensi::Hadir,
        ]);
        $rowSalah = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-08',
            'jam_masuk' => '2026-12-08 23:36:00',
            'jam_pulang' => null,
            'log_scan' => ['2026-12-08 23:36:00'],
            'shift_id' => null,
            'status' => StatusAbsensi::ScanTidakLengkap,
            'keterangan' => 'Tidak ada scan pulang',
        ]);
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-09',
            'jam_masuk' => '2026-12-09 14:37:00',
            'jam_pulang' => '2026-12-09 23:35:00',
            'shift_id' => null,
            'status' => StatusAbsensi::Hadir,
        ]);

        $diperbarui = $this->service->sinkronkanRentang(
            Carbon::parse('2026-12-07'),
            Carbon::parse('2026-12-09'),
        );

        $this->assertGreaterThanOrEqual(1, $diperbarui);
        $rowSalah->refresh();
        $this->assertNull($rowSalah->jam_masuk);
        $this->assertSame('2026-12-08 23:36:00', $rowSalah->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame($shiftSiang->id, $rowSalah->shift_id);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap, $rowSalah->status);
        $this->assertSame('Tidak ada scan masuk', $rowSalah->keterangan);
    }

    public function test_sinkronkan_lintas_sumber_beda_bulan_memperbaiki_shift_3_terpecah_dan_menjaga_edit_manual(): void
    {
        Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $karyawan = Karyawan::factory()->create(['nip' => 'K-0099', 'nama' => 'Operator Shift 3 Beda Bulan']);
        $karyawanManual = Karyawan::factory()->create(['nip' => 'K-0100', 'nama' => 'Karyawan Edit Manual']);

        $importNov = ImportAbsensi::factory()->create(['nama_file' => 'november.xls']);
        $importDes = ImportAbsensi::factory()->create(['nama_file' => 'desember.xls']);

        // Kondisi rusak di DB akibat 2 file beda bulan (persis pola screenshot user: 30 Nov – 05 Des):
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $importNov->id,
            'tanggal' => '2026-11-30',
            'jam_masuk' => null,
            'jam_pulang' => '2026-11-30 18:47:00',
            'log_scan' => ['2026-11-30 18:47:00'],
            'shift_id' => null,
            'status' => StatusAbsensi::ScanTidakLengkap,
        ]);
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $importDes->id,
            'tanggal' => '2026-12-01',
            'jam_masuk' => '2026-12-01 07:01:00',
            'jam_pulang' => '2026-12-01 22:36:00',
            'log_scan' => ['2026-12-01 07:01:00', '2026-12-01 22:36:00'],
            'shift_id' => null,
            'status' => StatusAbsensi::Hadir,
        ]);
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $importDes->id,
            'tanggal' => '2026-12-02',
            'jam_masuk' => '2026-12-02 07:42:00',
            'jam_pulang' => '2026-12-02 18:56:00',
            'log_scan' => ['2026-12-02 07:42:00', '2026-12-02 18:56:00'],
            'shift_id' => null,
            'status' => StatusAbsensi::Hadir,
        ]);
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $importDes->id,
            'tanggal' => '2026-12-03',
            'jam_masuk' => '2026-12-03 07:08:00',
            'jam_pulang' => '2026-12-03 20:55:00',
            'log_scan' => ['2026-12-03 07:08:00', '2026-12-03 20:55:00'],
            'shift_id' => null,
            'status' => StatusAbsensi::Hadir,
        ]);
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $importDes->id,
            'tanggal' => '2026-12-04',
            'jam_masuk' => '2026-12-04 07:21:00',
            'jam_pulang' => '2026-12-04 22:45:00',
            'log_scan' => ['2026-12-04 07:21:00', '2026-12-04 22:45:00'],
            'shift_id' => null,
            'status' => StatusAbsensi::Hadir,
        ]);
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $importDes->id,
            'tanggal' => '2026-12-05',
            'jam_masuk' => '2026-12-05 07:32:00',
            'jam_pulang' => null,
            'log_scan' => ['2026-12-05 07:32:00'],
            'shift_id' => null,
            'status' => StatusAbsensi::ScanTidakLengkap,
        ]);

        // Baris yang sudah dikoreksi manual oleh HRD (jam_pulang tidak berasal dari log_scan)
        $barisManual = Absensi::factory()->create([
            'karyawan_id' => $karyawanManual->id,
            'import_absensi_id' => $importDes->id,
            'tanggal' => '2026-12-01',
            'jam_masuk' => '2026-12-01 06:55:00',
            'jam_pulang' => '2026-12-01 15:30:00',
            'log_scan' => ['2026-12-01 06:55:00'],
            'status' => StatusAbsensi::Hadir,
            'keterangan' => 'Koreksi pulang manual HRD',
        ]);

        $diperbarui = $this->service->sinkronkanRentang(
            Carbon::parse('2026-11-21'),
            Carbon::parse('2026-12-20'),
        );

        $this->assertGreaterThanOrEqual(6, $diperbarui);

        $rows = Absensi::query()
            ->where('karyawan_id', $karyawan->id)
            ->orderBy('tanggal')
            ->get()
            ->keyBy(fn (Absensi $a): string => $a->tanggal->toDateString());

        // Sab 05 Des (baris hantu bekas pulang Shift Malam Jum 04 Des) harus hilang!
        $this->assertFalse($rows->has('2026-12-05'));
        $this->assertCount(5, $rows);

        $ekspektasi = [
            '2026-11-30' => ['2026-11-30 18:47:00', '2026-12-01 07:01:00'],
            '2026-12-01' => ['2026-12-01 22:36:00', '2026-12-02 07:42:00'],
            '2026-12-02' => ['2026-12-02 18:56:00', '2026-12-03 07:08:00'],
            '2026-12-03' => ['2026-12-03 20:55:00', '2026-12-04 07:21:00'],
            '2026-12-04' => ['2026-12-04 22:45:00', '2026-12-05 07:32:00'],
        ];

        foreach ($ekspektasi as $tgl => [$in, $out]) {
            $r = $rows[$tgl];
            $this->assertSame($in, $r->jam_masuk?->format('Y-m-d H:i:s'), "Jam masuk {$tgl}");
            $this->assertSame($out, $r->jam_pulang?->format('Y-m-d H:i:s'), "Jam pulang {$tgl}");
            $this->assertSame($shiftMalam->id, $r->shift_id, "Shift {$tgl}");
            $this->assertSame(StatusAbsensi::Hadir, $r->status, "Status {$tgl}");
        }

        // Koreksi manual HRD TIDAK boleh hilang!
        $barisManual->refresh();
        $this->assertSame('2026-12-01 06:55:00', $barisManual->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-01 15:30:00', $barisManual->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame(StatusAbsensi::Hadir, $barisManual->status);
    }

    public function test_shift_3_lembur_masuk_awal_1840_pulang_0703_pada_jadwal_shift_pagi_atau_siang_tidak_dianggap_terlambat(): void
    {
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $kJadwalSiang = Karyawan::factory()->create(['nip' => 'K-0101', 'nama' => 'Operator OT Awal Shift 3 (Jadwal Siang)']);
        $kJadwalPagi = Karyawan::factory()->create(['nip' => 'K-0102', 'nama' => 'Operator OT Awal Shift 3 (Jadwal Pagi)']);
        $kShift2Telat = Karyawan::factory()->create(['nip' => 'K-0103', 'nama' => 'Operator Shift 2 Telat Asli']);

        // Jadwal di sistem keliru tercatat Shift Siang (atau Shift Pagi), padahal aktualnya Shift 3 + OT awal 18:4x -> 07:0x (+1)!
        foreach (['2026-12-07', '2026-12-08', '2026-12-09'] as $tgl) {
            JadwalShift::factory()->create(['karyawan_id' => $kJadwalSiang->id, 'shift_id' => $shiftSiang->id, 'tanggal' => $tgl]);
            JadwalShift::factory()->create(['karyawan_id' => $kJadwalPagi->id, 'shift_id' => $shiftPagi->id, 'tanggal' => $tgl]);
        }
        JadwalShift::factory()->create(['karyawan_id' => $kShift2Telat->id, 'shift_id' => $shiftSiang->id, 'tanggal' => '2026-12-07']);

        $matched = [
            // Karyawan A (jadwal Siang, aktual Shift 3 + OT masuk awal 18:40 -> 07:03, 18:44 -> 07:16, 22:42 -> 07:31)
            $this->scan($kJadwalSiang, '2026-12-07 18:40:00'),
            $this->scan($kJadwalSiang, '2026-12-08 07:03:00'),
            $this->scan($kJadwalSiang, '2026-12-08 18:44:00'),
            $this->scan($kJadwalSiang, '2026-12-09 07:16:00'),
            $this->scan($kJadwalSiang, '2026-12-09 22:42:00'),
            $this->scan($kJadwalSiang, '2026-12-10 07:31:00'),

            // Karyawan B (jadwal Pagi, aktual Shift 3 + OT masuk awal 18:41 -> 07:01)
            $this->scan($kJadwalPagi, '2026-12-07 18:41:00'),
            $this->scan($kJadwalPagi, '2026-12-08 07:01:00'),

            // Guardrail: Shift 2 asli yang terlambat 2 jam (17:00) + OT 2 jam (01:30 +1) HARUS tetap Shift Siang Terlambat 120m
            $this->scan($kShift2Telat, '2026-12-07 17:00:00'),
            $this->scan($kShift2Telat, '2026-12-08 01:30:00'),
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byKey = collect($hasil['rows'])->keyBy(fn (array $r): string => $r['karyawan_id'].'|'.$r['tanggal']);

        foreach (['2026-12-07', '2026-12-08', '2026-12-09'] as $tgl) {
            $r = $byKey[$kJadwalSiang->id.'|'.$tgl];
            $this->assertSame($shiftMalam->id, $r['shift_id']);
            $this->assertSame(StatusAbsensi::Hadir->value, $r['status']);
            $this->assertSame(0, $r['menit_terlambat']);
            $this->assertSame(0, $r['menit_pulang_cepat']);
        }

        $rPagi = $byKey[$kJadwalPagi->id.'|2026-12-07'];
        $this->assertSame($shiftMalam->id, $rPagi['shift_id']);
        $this->assertSame(StatusAbsensi::Hadir->value, $rPagi['status']);
        $this->assertSame(0, $rPagi['menit_terlambat']);
        $this->assertSame(0, $rPagi['menit_pulang_cepat']);

        // Guardrail Shift 2 terlambat asli
        $rTelat = $byKey[$kShift2Telat->id.'|2026-12-07'];
        $this->assertSame($shiftSiang->id, $rTelat['shift_id']);
        $this->assertSame(StatusAbsensi::Terlambat->value, $rTelat['status']);
        $this->assertSame(120, $rTelat['menit_terlambat']);
    }

    public function test_karyawan_rutin_shift_1_lupa_masuk_kamis_dan_lupa_pulang_jumat_tidak_digabung_menjadi_shift_malam(): void
    {
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30', 'jam_selesai_jumat' => '16:30']);
        Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        // Karyawan A (persis pola screenshot: rutin 08:00–17:00, Kam lupa masuk pulang 17:35, Jum masuk 07:58 lupa pulang)
        $kA = Karyawan::factory()->create(['nip' => 'K-0104', 'nama' => 'Staff Office A']);
        // Karyawan B (lebih ekstrem: Kam lembur lupa masuk pulang 18:35, Jum masuk 07:58 lupa pulang)
        $kB = Karyawan::factory()->create(['nip' => 'K-0105', 'nama' => 'Staff Office B']);

        $matched = [
            // Karyawan A: Sen–Rab normal, Kam 17:35 (lupa masuk), Jum 07:58 (lupa pulang), Sen–Rab berikutnya normal
            $this->scan($kA, '2026-12-07 08:09:00'), $this->scan($kA, '2026-12-07 16:54:00'),
            $this->scan($kA, '2026-12-08 07:52:00'), $this->scan($kA, '2026-12-08 17:04:00'),
            $this->scan($kA, '2026-12-09 08:01:00'), $this->scan($kA, '2026-12-09 16:44:00'),
            $this->scan($kA, '2026-12-10 17:35:00'),
            $this->scan($kA, '2026-12-11 07:58:00'),
            $this->scan($kA, '2026-12-14 07:55:00'), $this->scan($kA, '2026-12-14 17:10:00'),
            $this->scan($kA, '2026-12-15 07:46:00'), $this->scan($kA, '2026-12-15 17:16:00'),

            // Karyawan B: Kam 18:35 (lupa masuk + lembur sore), Jum 07:58 (lupa pulang)
            $this->scan($kB, '2026-12-07 08:09:00'), $this->scan($kB, '2026-12-07 16:54:00'),
            $this->scan($kB, '2026-12-08 07:52:00'), $this->scan($kB, '2026-12-08 17:04:00'),
            $this->scan($kB, '2026-12-09 08:01:00'), $this->scan($kB, '2026-12-09 16:44:00'),
            $this->scan($kB, '2026-12-10 18:35:00'),
            $this->scan($kB, '2026-12-11 07:58:00'),
            $this->scan($kB, '2026-12-14 07:55:00'), $this->scan($kB, '2026-12-14 17:10:00'),
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byKey = collect($hasil['rows'])->keyBy(fn (array $r): string => $r['karyawan_id'].'|'.$r['tanggal']);

        // Karyawan A: Kamis = SK (— / 17:35), Jumat = SK (07:58 / —), BUKAN H +1 Shift Malam!
        $aKam = $byKey[$kA->id.'|2026-12-10'];
        $this->assertNull($aKam['jam_masuk']);
        $this->assertSame('2026-12-10 17:35:00', $aKam['jam_pulang']);
        $this->assertSame($shiftPagi->id, $aKam['shift_id']);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $aKam['status']);

        $aJum = $byKey[$kA->id.'|2026-12-11'];
        $this->assertSame('2026-12-11 07:58:00', $aJum['jam_masuk']);
        $this->assertNull($aJum['jam_pulang']);
        $this->assertSame($shiftPagi->id, $aJum['shift_id']);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $aJum['status']);

        // Karyawan B (18:35 + 07:58): tetap dipisah jadi 2 SK Shift Pagi, tidak dikawinkan jadi Shift Malam fiktif
        $bKam = $byKey[$kB->id.'|2026-12-10'];
        $this->assertNull($bKam['jam_masuk']);
        $this->assertSame('2026-12-10 18:35:00', $bKam['jam_pulang']);
        $this->assertSame($shiftPagi->id, $bKam['shift_id']);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $bKam['status']);

        $bJum = $byKey[$kB->id.'|2026-12-11'];
        $this->assertSame('2026-12-11 07:58:00', $bJum['jam_masuk']);
        $this->assertNull($bJum['jam_pulang']);
        $this->assertSame($shiftPagi->id, $bJum['shift_id']);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap->value, $bJum['status']);
    }

    public function test_rekonsiliasi_dan_sinkronkan_rentang_membuat_baris_cuti_disetujui_meski_tanpa_jadwal_shift(): void
    {
        $jenisCuti = JenisCuti::factory()->create(['nama_jenis' => 'Cuti Tahunan']);
        $karyawan = Karyawan::factory()->create(['nip' => 'K-0091', 'nama' => 'Siti Cuti Baru']);

        // Hari libur pada Selasa 2026-12-08
        HariLibur::factory()->create(['tanggal' => '2026-12-08', 'keterangan' => 'Libur Nasional']);

        // Cuti disetujui Jum 04 Des s.d. Sel 08 Des TANPA JadwalShift (karena ApprovalService menghapus JadwalShift!)
        $cuti = PengajuanCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => '2026-12-04',
            'tanggal_selesai' => '2026-12-08',
            'status' => StatusPengajuan::Disetujui,
        ]);

        // Sinkronkan rentang meski tabel absensis masih kosong total
        $jumlah = $this->service->sinkronkanRentang(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));

        // Hanya hari kerja (Jum 04 Des & Sen 07 Des) yang dibuat; Sab 05, Min 06, & Hari Libur Sel 08 dilewati
        $this->assertSame(2, $jumlah);

        $rows = Absensi::query()
            ->where('karyawan_id', $karyawan->id)
            ->orderBy('tanggal')
            ->get()
            ->keyBy(fn (Absensi $a): string => $a->tanggal->toDateString());

        $this->assertSame(['2026-12-04', '2026-12-07'], $rows->keys()->all());
        $this->assertSame(StatusAbsensi::Cuti, $rows['2026-12-04']->status);
        $this->assertSame($cuti->id, $rows['2026-12-04']->pengajuan_cuti_id);
        $this->assertSame('Cuti Tahunan', $rows['2026-12-04']->keterangan);
        $this->assertSame(StatusAbsensi::Cuti, $rows['2026-12-07']->status);

        // Jika cuti dibatalkan, baris cuti otomatis (tanpa jadwal & tanpa scan) ikut dibersihkan
        $cuti->update(['status' => StatusPengajuan::Dibatalkan]);
        $this->assertDatabaseCount('absensis', 0);
    }

    public function test_deteksi_potensi_ot_membedakan_hadir_normal_geser_jam_ot_pulang_ot_masuk_awal_dan_akhir_pekan(): void
    {
        $shiftPagi = Shift::factory()->create([
            'nama_shift' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:30',
        ]);
        $shiftMalam = Shift::factory()->create([
            'nama_shift' => 'Malam',
            'jam_mulai' => '23:00',
            'jam_selesai' => '07:30',
        ]);
        $karyawan = Karyawan::factory()->create();

        // 1. Normal hari kerja (pulang +5m) -> bukan potensi OT
        $normal = Absensi::factory()->make([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-01',
            'jam_masuk' => '2026-12-01 06:55:00',
            'jam_pulang' => '2026-12-01 15:35:00',
            'durasi_kerja_menit' => 520,
            'menit_terlambat' => 0,
        ]);
        $this->assertFalse($this->service->deteksiPotensiOt($normal, $shiftPagi, false, false)['potensi_ot']);

        // 2. Geser jam (05:30 - 14:30, durasi 540m vs 510m = +30m < 45m) -> bukan potensi OT
        $geserJam = Absensi::factory()->make([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-02',
            'jam_masuk' => '2026-12-02 05:30:00',
            'jam_pulang' => '2026-12-02 14:30:00',
            'durasi_kerja_menit' => 540,
            'menit_terlambat' => 0,
        ]);
        $this->assertFalse($this->service->deteksiPotensiOt($geserJam, $shiftPagi, false, false)['potensi_ot']);

        // 3. Pulang lembur Shift 1 (+2j 05m = 125m) -> potensi OT pulang_lebih
        $otPulang = Absensi::factory()->make([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-03',
            'jam_masuk' => '2026-12-03 06:55:00',
            'jam_pulang' => '2026-12-03 17:35:00',
            'durasi_kerja_menit' => 640,
            'menit_terlambat' => 0,
        ]);
        $hasilPulang = $this->service->deteksiPotensiOt($otPulang, $shiftPagi, false, false, 2.0);
        $this->assertTrue($hasilPulang['potensi_ot']);
        $this->assertSame('pulang_lebih', $hasilPulang['tipe_potensi_ot']);
        $this->assertSame(125, $hasilPulang['menit_potensi_ot']);
        $this->assertStringContainsString('OT terjadwal 2 jam', (string) $hasilPulang['keterangan_ot']);

        // 4. Masuk awal OT Shift 3 (18:47 -> 07:01 +1, durasi 734m vs 510m = +224m) -> potensi OT masuk_awal
        $otMasukAwal = Absensi::factory()->make([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-03',
            'jam_masuk' => '2026-12-03 18:47:00',
            'jam_pulang' => '2026-12-04 07:01:00',
            'durasi_kerja_menit' => 734,
            'menit_terlambat' => 0,
        ]);
        $hasilMasukAwal = $this->service->deteksiPotensiOt($otMasukAwal, $shiftMalam, false, false);
        $this->assertTrue($hasilMasukAwal['potensi_ot']);
        $this->assertSame('masuk_awal', $hasilMasukAwal['tipe_potensi_ot']);
        $this->assertSame(224, $hasilMasukAwal['menit_potensi_ot']);
        $this->assertStringContainsString('Belum ada data lembur', (string) $hasilMasukAwal['keterangan_ot']);

        // 5. Hadir di akhir pekan (Sabtu 2026-12-05) -> potensi OT akhir_pekan
        $otSabtu = Absensi::factory()->make([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-05',
            'jam_masuk' => '2026-12-05 07:00:00',
            'jam_pulang' => '2026-12-05 15:30:00',
            'durasi_kerja_menit' => 510,
        ]);
        $hasilSabtu = $this->service->deteksiPotensiOt($otSabtu, $shiftPagi, true, false);
        $this->assertTrue($hasilSabtu['potensi_ot']);
        $this->assertSame('akhir_pekan', $hasilSabtu['tipe_potensi_ot']);
        $this->assertSame(510, $hasilSabtu['menit_potensi_ot']);
    }

    public function test_keterlambatan_tetap_dihitung_pada_hari_kerja_tanpa_jadwal_shift_namun_tidak_di_akhir_pekan_atau_libur(): void
    {
        Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30', 'jam_selesai_jumat' => '16:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        HariLibur::factory()->create(['tanggal' => '2026-11-30', 'keterangan' => 'Libur Khusus']);

        $karyawan = Karyawan::factory()->create(['nip' => 'K-513', 'nama' => 'Muhammad Affan']);

        // Kasus persis user: Jumat 27 Nov 2026 TANPA JadwalShift, masuk 15:03 -> pulang 23:32 (Shift Siang 15:00–23:30)
        // Bandingkan dengan Sabtu 28 Nov (akhir pekan) & Senin 30 Nov (HariLibur) yang sama-sama 15:03–23:32
        $matched = [
            $this->scan($karyawan, '2026-11-27 15:03:00'),
            $this->scan($karyawan, '2026-11-27 23:32:00'),
            $this->scan($karyawan, '2026-11-28 15:03:00'),
            $this->scan($karyawan, '2026-11-28 23:32:00'),
            $this->scan($karyawan, '2026-11-30 15:03:00'),
            $this->scan($karyawan, '2026-11-30 23:32:00'),
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byTgl = collect($hasil['rows'])->keyBy('tanggal');

        // Jumat 27 Nov (hari kerja biasa): terdeteksi Shift Siang & terlambat 3 menit!
        $this->assertSame($shiftSiang->id, $byTgl['2026-11-27']['shift_id']);
        $this->assertSame(StatusAbsensi::Terlambat->value, $byTgl['2026-11-27']['status']);
        $this->assertSame(3, $byTgl['2026-11-27']['menit_terlambat']);
        $this->assertSame(0, $byTgl['2026-11-27']['menit_pulang_cepat']);

        // Sabtu 28 Nov (akhir pekan) & Senin 30 Nov (HariLibur) tanpa jadwal: tidak dikenai penalti telat
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-11-28']['status']);
        $this->assertSame(0, $byTgl['2026-11-28']['menit_terlambat']);

        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-11-30']['status']);
        $this->assertSame(0, $byTgl['2026-11-30']['menit_terlambat']);
    }

    public function test_sabtu_dan_ahad_tidak_dijadikan_referensi_shift_sehingga_ot_pagi_sabtu_tidak_merusak_shift_malam_minggu_hingga_kamis(): void
    {
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30', 'jam_selesai_jumat' => '16:30']);
        Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $karyawan = Karyawan::factory()->create(['nip' => 'K-520', 'nama' => 'Operator OT Sabtu ke Shift 3']);

        // Kasus persis screenshot user:
        // Sab 05 Des: OT Shift Pagi 06:51 – 15:48
        // Min 06 Des: OT awal Shift 3 18:32 -> Sen 07 Des 07:04
        // Sen 07 Des: Shift 3 22:34 -> Sel 08 Des 07:35
        // Sel 08 Des: OT awal Shift 3 18:50 -> Rab 09 Des 07:04
        // Rab 09 Des: OT awal Shift 3 18:45 -> Kam 10 Des 07:13
        // Kam 10 Des: OT awal Shift 3 18:42 -> Jum 11 Des 07:01
        $matched = [
            $this->scan($karyawan, '2026-12-05 06:51:00'),
            $this->scan($karyawan, '2026-12-05 15:48:00'),
            $this->scan($karyawan, '2026-12-06 18:32:00'),
            $this->scan($karyawan, '2026-12-07 07:04:00'),
            $this->scan($karyawan, '2026-12-07 22:34:00'),
            $this->scan($karyawan, '2026-12-08 07:35:00'),
            $this->scan($karyawan, '2026-12-08 18:50:00'),
            $this->scan($karyawan, '2026-12-09 07:04:00'),
            $this->scan($karyawan, '2026-12-09 18:45:00'),
            $this->scan($karyawan, '2026-12-10 07:13:00'),
            $this->scan($karyawan, '2026-12-10 18:42:00'),
            $this->scan($karyawan, '2026-12-11 07:01:00'),
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byTgl = collect($hasil['rows'])->keyBy('tanggal');

        // Jumat 11 Des TIDAK boleh muncul sebagai baris SK hantu 07:01 / —
        $this->assertFalse($byTgl->has('2026-12-11'));
        $this->assertCount(6, $byTgl);

        // Sab 05 Des: Shift Pagi 06:51 -> 15:48 Hadir
        $this->assertSame($shiftPagi->id, $byTgl['2026-12-05']['shift_id']);
        $this->assertSame('2026-12-05 06:51:00', $byTgl['2026-12-05']['jam_masuk']);
        $this->assertSame('2026-12-05 15:48:00', $byTgl['2026-12-05']['jam_pulang']);
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-12-05']['status']);

        // Min 06 Des s.d. Kam 10 Des: seluruhnya Shift Malam lintas hari (+1) Hadir!
        $pasanganShift3 = [
            '2026-12-06' => ['2026-12-06 18:32:00', '2026-12-07 07:04:00'],
            '2026-12-07' => ['2026-12-07 22:34:00', '2026-12-08 07:35:00'],
            '2026-12-08' => ['2026-12-08 18:50:00', '2026-12-09 07:04:00'],
            '2026-12-09' => ['2026-12-09 18:45:00', '2026-12-10 07:13:00'],
            '2026-12-10' => ['2026-12-10 18:42:00', '2026-12-11 07:01:00'],
        ];

        foreach ($pasanganShift3 as $tgl => [$masuk, $pulang]) {
            $this->assertSame($shiftMalam->id, $byTgl[$tgl]['shift_id'], "Tanggal {$tgl} harus Shift Malam");
            $this->assertSame($masuk, $byTgl[$tgl]['jam_masuk'], "Jam masuk {$tgl}");
            $this->assertSame($pulang, $byTgl[$tgl]['jam_pulang'], "Jam pulang {$tgl}");
            $this->assertSame(StatusAbsensi::Hadir->value, $byTgl[$tgl]['status'], "Status {$tgl} harus Hadir");
        }
    }

    public function test_shift_3_ot_awal_penuh_termasuk_masuk_1725_pulang_0616_diapit_ot_sabtu_pagi(): void
    {
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30', 'jam_selesai_jumat' => '16:30']);
        Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $karyawan = Karyawan::factory()->create(['nip' => 'K-521', 'nama' => 'Operator Shift 3 OT 1725']);

        // Kasus persis screenshot user:
        // Sab 05 Des: OT Pagi 06:48 – 15:50
        // Min 06 Des: Shift 3 OT awal 18:22 -> Sen 07 Des 07:03
        // Sen 07 Des: Shift 3 OT awal 18:37 -> Sel 08 Des 07:12
        // Sel 08 Des: Shift 3 OT awal 18:37 -> Rab 09 Des 07:02
        // Rab 09 Des: Shift 3 OT awal 18:41 -> Kam 10 Des 07:10
        // Kam 10 Des: Shift 3 OT awal 17:25 -> Jum 11 Des 06:16 (masuk awal 5j 35m!)
        // Sab 12 Des: OT Pagi 06:47 – 15:40
        $matched = [
            $this->scan($karyawan, '2026-12-05 06:48:00'),
            $this->scan($karyawan, '2026-12-05 15:50:00'),
            $this->scan($karyawan, '2026-12-06 18:22:00'),
            $this->scan($karyawan, '2026-12-07 07:03:00'),
            $this->scan($karyawan, '2026-12-07 18:37:00'),
            $this->scan($karyawan, '2026-12-08 07:12:00'),
            $this->scan($karyawan, '2026-12-08 18:37:00'),
            $this->scan($karyawan, '2026-12-09 07:02:00'),
            $this->scan($karyawan, '2026-12-09 18:41:00'),
            $this->scan($karyawan, '2026-12-10 07:10:00'),
            $this->scan($karyawan, '2026-12-10 17:25:00'),
            $this->scan($karyawan, '2026-12-11 06:16:00'),
            $this->scan($karyawan, '2026-12-12 06:47:00'),
            $this->scan($karyawan, '2026-12-12 15:40:00'),
        ];

        $hasil = $this->service->rekonsiliasi($matched, MerekMesinAbsensi::Fingerspot, 0, false);
        $byTgl = collect($hasil['rows'])->keyBy('tanggal');

        // Jumat 11 Des tidak boleh muncul sebagai SK 06:16 / —
        $this->assertFalse($byTgl->has('2026-12-11'));
        $this->assertCount(7, $byTgl);

        // Kedua Sabtu tetap Shift Pagi Hadir
        $this->assertSame($shiftPagi->id, $byTgl['2026-12-05']['shift_id']);
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-12-05']['status']);
        $this->assertSame($shiftPagi->id, $byTgl['2026-12-12']['shift_id']);
        $this->assertSame(StatusAbsensi::Hadir->value, $byTgl['2026-12-12']['status']);

        // Min 06 Des s.d. Kam 10 Des: seluruhnya Shift Malam (+1) Hadir termasuk 17:25 -> 06:16!
        $pasanganShift3 = [
            '2026-12-06' => ['2026-12-06 18:22:00', '2026-12-07 07:03:00'],
            '2026-12-07' => ['2026-12-07 18:37:00', '2026-12-08 07:12:00'],
            '2026-12-08' => ['2026-12-08 18:37:00', '2026-12-09 07:02:00'],
            '2026-12-09' => ['2026-12-09 18:41:00', '2026-12-10 07:10:00'],
            '2026-12-10' => ['2026-12-10 17:25:00', '2026-12-11 06:16:00'],
        ];

        foreach ($pasanganShift3 as $tgl => [$masuk, $pulang]) {
            $this->assertSame($shiftMalam->id, $byTgl[$tgl]['shift_id'], "Tanggal {$tgl} harus Shift Malam");
            $this->assertSame($masuk, $byTgl[$tgl]['jam_masuk'], "Jam masuk {$tgl}");
            $this->assertSame($pulang, $byTgl[$tgl]['jam_pulang'], "Jam pulang {$tgl}");
            $this->assertSame(StatusAbsensi::Hadir->value, $byTgl[$tgl]['status'], "Status {$tgl} harus Hadir");
        }
    }

    /**
     * @return array{karyawan: Karyawan, sumber_cocok: string, record: array<string, mixed>}
     */
    private function scan(Karyawan $karyawan, string $waktuScan, ?string $statusIo = null): array
    {
        return [
            'karyawan' => $karyawan,
            'sumber_cocok' => 'pin',
            'record' => [
                'tipe' => 'log_scan',
                'pin' => (string) $karyawan->id,
                'nama' => $karyawan->nama,
                'tanggal' => substr($waktuScan, 0, 10),
                'waktu_scan' => $waktuScan,
                'status_io' => $statusIo,
            ],
        ];
    }
}
