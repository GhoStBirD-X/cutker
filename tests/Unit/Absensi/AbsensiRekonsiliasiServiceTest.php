<?php

namespace Tests\Unit\Absensi;

use App\Enums\MerekMesinAbsensi;
use App\Enums\StatusAbsensi;
use App\Enums\StatusPengajuan;
use App\Models\HariLibur;
use App\Models\JadwalShift;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\Lembur;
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
}
