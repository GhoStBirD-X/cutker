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
}
