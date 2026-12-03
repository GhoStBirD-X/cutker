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

    public function test_hitung_tul_hari_libur_lima_hari_kerja_sesuai_pp_35_2021_pasal_31_ayat_3(): void
    {
        // 3 jam: 3 x 2 = 6.0
        $hasil3 = $this->service->hitungTul(3.0, true);
        $this->assertSame('libur', $hasil3['jenis_hari']);
        $this->assertSame(6.0, $hasil3['poin_tul']);
        $this->assertFalse($hasil3['melebihi_batas_harian']);
        $this->assertFalse($hasil3['berhak_makan']);

        // 8.25 jam: 8 x 2 + 0.25 x 3 = 16.75
        $hasil825 = $this->service->hitungTul(8.25, true);
        $this->assertSame(16.75, $hasil825['poin_tul']);
        $this->assertFalse($hasil825['melebihi_batas_harian']);
        $this->assertTrue($hasil825['berhak_makan']);

        // 9 jam: 8 x 2 + 1 x 3 = 19.0
        $hasil9 = $this->service->hitungTul(9.0, true);
        $this->assertSame(19.0, $hasil9['poin_tul']);

        // 9.75 jam: 8 x 2 + 1 x 3 + 0.75 x 4 = 22.0
        $hasil975 = $this->service->hitungTul(9.75, true);
        $this->assertSame(22.0, $hasil975['poin_tul']);

        // 12 jam: 8 x 2 + 1 x 3 + 3 x 4 = 31.0
        $hasil12 = $this->service->hitungTul(12.0, true);
        $this->assertSame(31.0, $hasil12['poin_tul']);
        $this->assertFalse($hasil12['melebihi_batas_harian']);
        $this->assertTrue($hasil12['berhak_makan']);
    }

    public function test_rentang_lembur_shift_1_jumat_dimulai_dari_16_30_karena_jumatan(): void
    {
        $shiftPagi = new Shift([
            'nama_shift' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:30',
            'jam_selesai_jumat' => '16:30',
        ]);

        // 2030-01-03 = Kamis -> selesai normal 15:30
        $kamis = $this->service->hitungRentangLembur($shiftPagi, '2030-01-03', 1.5);
        $this->assertSame('15:30', $kamis['jam_mulai_lembur']);
        $this->assertSame('17:00', $kamis['jam_selesai_lembur']);
        $this->assertFalse($kamis['lewat_hari']);

        // 2030-01-04 = Jumat -> selesai 16:30 karena Jum'atan
        $jumat = $this->service->hitungRentangLembur($shiftPagi, '2030-01-04', 1.5);
        $this->assertSame('16:30', $jumat['jam_mulai_lembur']);
        $this->assertSame('18:00', $jumat['jam_selesai_lembur']);
        $this->assertFalse($jumat['lewat_hari']);

        // Shift Siang (tanpa jam_selesai_jumat) lewat tengah malam
        $shiftSiang = new Shift([
            'nama_shift' => 'Siang',
            'jam_mulai' => '15:00',
            'jam_selesai' => '23:30',
            'jam_selesai_jumat' => null,
        ]);

        $malam = $this->service->hitungRentangLembur($shiftSiang, '2030-01-04', 1.5);
        $this->assertSame('23:30', $malam['jam_mulai_lembur']);
        $this->assertSame('01:00', $malam['jam_selesai_lembur']);
        $this->assertTrue($malam['lewat_hari']);
    }
}
