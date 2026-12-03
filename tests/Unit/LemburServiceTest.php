<?php

namespace Tests\Unit;

use App\Models\Shift;
use App\Services\LemburService;
use Tests\TestCase;

class LemburServiceTest extends TestCase
{
    protected LemburService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new LemburService;
    }

    public function test_hitung_tul_hari_kerja_sesuai_pp_35_2021_pasal_31_ayat_1(): void
    {
        // 0.5 jam: 0.5 x 1.5 = 0.75
        $this->assertSame(0.75, $this->service->hitungTul(0.5, false)['poin_tul']);

        // 1 jam: 1 x 1.5 = 1.5
        $this->assertSame(1.5, $this->service->hitungTul(1.0, false)['poin_tul']);

        // 1.25 jam (pecahan bukan kelipatan 0.5): 1 x 1.5 + 0.25 x 2 = 2.0
        $this->assertSame(2.0, $this->service->hitungTul(1.25, false)['poin_tul']);

        // 45 menit (0.75 jam): 0.75 x 1.5 = 1.125
        $hasil45 = $this->service->hitungTul(0.75, false);
        $this->assertSame('hari_kerja', $hasil45['jenis_hari']);
        $this->assertSame(1.125, $hasil45['poin_tul']);
        $this->assertFalse($hasil45['melebihi_batas_harian']);
        $this->assertFalse($hasil45['berhak_makan']);

        // 1 jam 30 menit (1.5 jam): 1 x 1.5 + 0.5 x 2 = 2.5
        $hasil90 = $this->service->hitungTul(1.5, false);
        $this->assertSame(2.5, $hasil90['poin_tul']);

        // 2 jam 15 menit (2.25 jam): 1 x 1.5 + 1.25 x 2 = 4.0
        $hasil135 = $this->service->hitungTul(2.25, false);
        $this->assertSame(4.0, $hasil135['poin_tul']);

        // 3 jam: 1 x 1.5 + 2 x 2 = 5.5
        $hasil180 = $this->service->hitungTul(3.0, false);
        $this->assertSame(5.5, $hasil180['poin_tul']);
        $this->assertFalse($hasil180['berhak_makan']);

        // 4 jam 30 menit (4.5 jam): 1 x 1.5 + 3.5 x 2 = 8.5, melebihi batas harian & berhak makan
        $hasil270 = $this->service->hitungTul(4.5, false);
        $this->assertSame(8.5, $hasil270['poin_tul']);
        $this->assertTrue($hasil270['melebihi_batas_harian']);
        $this->assertTrue($hasil270['berhak_makan']);
    }

    public function test_hitung_tul_hari_libur_sabtu_minggu_tanggal_merah_17_tul_untuk_8_jam(): void
    {
        // 4 jam: 4 x 2 = 8.0
        $hasil4 = $this->service->hitungTul(4.0, true);
        $this->assertSame('libur', $hasil4['jenis_hari']);
        $this->assertSame(8.0, $hasil4['poin_tul']);
        $this->assertFalse($hasil4['melebihi_batas_harian']);
        $this->assertTrue($hasil4['berhak_makan']);

        // 7 jam: 7 x 2 = 14.0
        $this->assertSame(14.0, $this->service->hitungTul(7.0, true)['poin_tul']);

        // 8 jam (1 shift penuh Sabtu/Minggu/Tanggal Merah): 7 x 2 + 1 x 3 = 17.0 TUL
        $hasil8 = $this->service->hitungTul(8.0, true);
        $this->assertSame(17.0, $hasil8['poin_tul']);
        $this->assertFalse($hasil8['melebihi_batas_harian']);
        $this->assertTrue($hasil8['berhak_makan']);

        // 9 jam (8 jam shift + 1 jam tambahan): 7 x 2 + 1 x 3 + 1 x 4 = 21.0 TUL
        $this->assertSame(21.0, $this->service->hitungTul(9.0, true)['poin_tul']);

        // 10 jam (8 jam shift + 2 jam tambahan): 7 x 2 + 1 x 3 + 2 x 4 = 25.0 TUL
        $this->assertSame(25.0, $this->service->hitungTul(10.0, true)['poin_tul']);

        // 12 jam (8 jam shift + 4 jam tambahan): 7 x 2 + 1 x 3 + 4 x 4 = 33.0 TUL
        $hasil12 = $this->service->hitungTul(12.0, true);
        $this->assertSame(33.0, $hasil12['poin_tul']);
        $this->assertFalse($hasil12['melebihi_batas_harian']);
        $this->assertTrue($hasil12['berhak_makan']);
    }

    public function test_jam_lembur_efektif_menggunakan_jam_input_langsung_tanpa_otomatis_8_jam(): void
    {
        $this->assertSame(0.0, $this->service->jamLemburEfektif(0.0));
        $this->assertSame(0.0, $this->service->jamLemburEfektif(-2.0));
        $this->assertSame(1.5, $this->service->jamLemburEfektif(1.5));
        $this->assertSame(8.0, $this->service->jamLemburEfektif(8.0));
        $this->assertSame(0.6667, $this->service->jamLemburEfektif(0.666666));
    }

    public function test_konversi_tul_ke_jam_dan_round_trip_akurat_untuk_hari_kerja_dan_hari_libur(): void
    {
        // Hari kerja: 3.5 TUL <-> 2 jam, 1 TUL <-> 0.6667 jam (40 menit) -> hitungTul kembali tepat 1.0 TUL
        $this->assertSame(2.0, $this->service->tulKeJam(3.5, false));
        $this->assertSame(3.0, $this->service->tulKeJam(5.5, false));
        $jamSatuTul = $this->service->tulKeJam(1.0, false);
        $this->assertSame(0.6667, $jamSatuTul);
        $this->assertSame(1.0, $this->service->hitungTul($jamSatuTul, false)['poin_tul']);

        // Hari kerja kumulatif: sudah ada 2 jam (3.5 TUL), tambah 2 TUL -> 1 jam tambahan (total 3 jam = 5.5 TUL)
        $this->assertSame(1.0, $this->service->tulKeJam(2.0, false, 2.0));

        // Hari libur: 17 TUL <-> 8 jam, 15 TUL <-> 7.3333 jam -> hitungTul kembali tepat 15.0 TUL
        $this->assertSame(8.0, $this->service->tulKeJam(17.0, true));
        $this->assertSame(10.0, $this->service->tulKeJam(25.0, true));
        $jamLimaBelasTul = $this->service->tulKeJam(15.0, true);
        $this->assertSame(7.3333, $jamLimaBelasTul);
        $this->assertSame(15.0, $this->service->hitungTul($jamLimaBelasTul, true)['poin_tul']);

        // Hari libur kumulatif: sudah ada 8 jam (17 TUL), tambah 8 TUL -> 2 jam tambahan (total 10 jam = 25 TUL)
        $this->assertSame(2.0, $this->service->tulKeJam(8.0, true, 8.0));
    }

    public function test_rentang_lembur_memberi_jeda_istirahat_15_menit_setelah_selesai_shift_dan_16_30_hari_jumat(): void
    {
        $shiftPagi = new Shift([
            'nama_shift' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:30',
            'jam_selesai_jumat' => '16:30',
        ]);

        // 2030-01-03 = Kamis -> selesai shift 15:30, istirahat 15:30-15:45, lembur 1.5 jam = 15:45-17:15
        $kamis = $this->service->hitungRentangLembur($shiftPagi, '2030-01-03', 1.5);
        $this->assertSame('15:30', $kamis['istirahat_mulai']);
        $this->assertSame('15:45', $kamis['istirahat_selesai']);
        $this->assertSame(15, $kamis['istirahat_menit']);
        $this->assertSame('15:45', $kamis['jam_mulai_lembur']);
        $this->assertSame('17:15', $kamis['jam_selesai_lembur']);
        $this->assertFalse($kamis['lewat_hari']);

        // 2030-01-04 = Jumat -> selesai shift 16:30 (Jum'atan), istirahat 16:30-16:45, lembur 1.5 jam = 16:45-18:15
        $jumat = $this->service->hitungRentangLembur($shiftPagi, '2030-01-04', 1.5);
        $this->assertSame('16:30', $jumat['istirahat_mulai']);
        $this->assertSame('16:45', $jumat['istirahat_selesai']);
        $this->assertSame('16:45', $jumat['jam_mulai_lembur']);
        $this->assertSame('18:15', $jumat['jam_selesai_lembur']);
        $this->assertFalse($jumat['lewat_hari']);

        // Shift Siang (tanpa jam_selesai_jumat) selesai 23:30, istirahat 23:30-23:45, lembur 1.5 jam = 23:45-01:15 (+1 hari)
        $shiftSiang = new Shift([
            'nama_shift' => 'Siang',
            'jam_mulai' => '15:00',
            'jam_selesai' => '23:30',
            'jam_selesai_jumat' => null,
        ]);

        $malam = $this->service->hitungRentangLembur($shiftSiang, '2030-01-04', 1.5);
        $this->assertSame('23:30', $malam['istirahat_mulai']);
        $this->assertSame('23:45', $malam['istirahat_selesai']);
        $this->assertSame('23:45', $malam['jam_mulai_lembur']);
        $this->assertSame('01:15', $malam['jam_selesai_lembur']);
        $this->assertTrue($malam['lewat_hari']);
    }
}
