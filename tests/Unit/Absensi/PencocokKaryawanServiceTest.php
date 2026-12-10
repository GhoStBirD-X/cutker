<?php

namespace Tests\Unit\Absensi;

use App\Models\Karyawan;
use App\Models\PemetaanAbsensiKaryawan;
use App\Services\Absensi\PencocokKaryawanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PencocokKaryawanServiceTest extends TestCase
{
    use RefreshDatabase;

    private PencocokKaryawanService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PencocokKaryawanService;
    }

    public function test_cocok_via_pin_absensi_walau_nama_mesin_berbeda_total(): void
    {
        $karyawan = Karyawan::factory()->create([
            'nip' => 'K-0010',
            'pin_absensi' => '999',
            'nama' => 'Muhammad Rizky Pratama',
        ]);

        $hasil = $this->service->cocokkan([
            ['pin' => '999', 'nama' => 'M RIZKY P'],
        ]);

        $this->assertCount(1, $hasil['matched']);
        $this->assertSame($karyawan->id, $hasil['matched'][0]['karyawan']->id);
        $this->assertSame('pin', $hasil['matched'][0]['sumber_cocok']);
    }

    public function test_cocok_via_angka_npk_berprefix_k_dengan_proteksi_cek_silang_nama(): void
    {
        $siti = Karyawan::factory()->create([
            'nip' => 'K-00123',
            'nama' => 'Siti Aminah',
        ]);
        $budi = Karyawan::factory()->create([
            'nip' => 'K-00999',
            'nama' => 'Budi Santoso',
        ]);

        // Kasus 1: ID mesin 123 (atau 00123) + nama cocok/mirip Siti -> otomatis cocok!
        $cocok = $this->service->cocokkan([
            ['pin' => '123', 'nama' => 'SITI AMINAH'],
            ['pin' => '00123', 'nama' => null],
        ]);
        $this->assertCount(2, $cocok['matched']);
        $this->assertSame($siti->id, $cocok['matched'][0]['karyawan']->id);
        $this->assertSame('npk_angka', $cocok['matched'][0]['sumber_cocok']);

        // Kasus 2: ID mesin 123 sama dengan angka NPK Siti, TAPI nama di mesin "BUDI SANTOSO" -> JANGAN auto-assign!
        $konflik = $this->service->cocokkan([
            ['pin' => '123', 'nama' => 'BUDI SANTOSO'],
        ]);
        $this->assertCount(0, $konflik['matched']);
        $this->assertCount(1, $konflik['unmatched']);
        $this->assertNotNull($konflik['unmatched'][0]['peringatan']);
        $this->assertSame($budi->id, $konflik['unmatched'][0]['saran'][0]['karyawan_id']);
    }

    public function test_cocok_via_memori_alias_pemetaan_dan_normalisasi_nama(): void
    {
        $agus = Karyawan::factory()->create([
            'nip' => 'K-0020',
            'nama' => 'Moh. Agus Setiawan, S.T.',
        ]);
        $rina = Karyawan::factory()->create([
            'nip' => 'K-0021',
            'nama' => 'Rina Kusuma',
        ]);

        PemetaanAbsensiKaryawan::query()->create([
            'karyawan_id' => $rina->id,
            'pin_mesin' => '77',
            'nama_di_mesin' => 'RINA KSM',
            'nama_normalisasi' => $this->service->normalisasiNama('RINA KSM'),
        ]);

        $hasil = $this->service->cocokkan([
            // Normalisasi nama menghapus gelar S.T. dan teks dalam kurung (PROD)
            ['pin' => null, 'nama' => 'MOH AGUS SETIAWAN (PROD)'],
            // Memori alias langsung cocok pada import berikutnya
            ['pin' => null, 'nama' => 'RINA KSM'],
        ]);

        $this->assertCount(2, $hasil['matched']);
        $this->assertSame($agus->id, $hasil['matched'][0]['karyawan']->id);
        $this->assertSame('nama', $hasil['matched'][0]['sumber_cocok']);
        $this->assertSame($rina->id, $hasil['matched'][1]['karyawan']->id);
        $this->assertSame('alias', $hasil['matched'][1]['sumber_cocok']);
    }

    public function test_fuzzy_suggestion_untuk_nama_terpotong_singkatan_dan_typo_tidak_auto_assign(): void
    {
        $rizky = Karyawan::factory()->create([
            'nip' => 'K-0030',
            'nama' => 'Muhammad Rizky Pratama',
        ]);
        $aisyah = Karyawan::factory()->create([
            'nip' => 'K-0031',
            'nama' => 'Siti Aisyah',
        ]);

        $hasil = $this->service->cocokkan([
            ['pin' => '501', 'nama' => 'MUHAMMAD RIZKY P'],
            ['pin' => '502', 'nama' => 'M. RIZKY'],
            ['pin' => '503', 'nama' => 'SITI AISAH'],
        ]);

        // Semua tidak boleh auto-assign tanpa konfirmasi HRD
        $this->assertCount(0, $hasil['matched']);
        $this->assertCount(3, $hasil['unmatched']);

        // Masing-masing mendapat saran teratas yang tepat
        $this->assertSame($rizky->id, $hasil['unmatched'][0]['saran'][0]['karyawan_id']);
        $this->assertGreaterThanOrEqual(80, $hasil['unmatched'][0]['saran'][0]['skor']);

        $this->assertSame($rizky->id, $hasil['unmatched'][1]['saran'][0]['karyawan_id']);
        $this->assertSame($aisyah->id, $hasil['unmatched'][2]['saran'][0]['karyawan_id']);
        $this->assertGreaterThanOrEqual(80, $hasil['unmatched'][2]['saran'][0]['skor']);
    }
}
