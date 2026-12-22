<?php

namespace Tests\Feature\Absensi;

use App\Enums\MerekMesinAbsensi;
use App\Enums\StatusAbsensi;
use App\Enums\StatusPengajuan;
use App\Models\Absensi;
use App\Models\Departemen;
use App\Models\HariLibur;
use App\Models\ImportAbsensi;
use App\Models\JadwalShift;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\PemetaanAbsensiKaryawan;
use App\Models\PengajuanCuti;
use App\Models\Shift;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\InteractsWithKaryawan;
use Tests\TestCase;

class AbsensiImportTest extends TestCase
{
    use InteractsWithKaryawan;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_alur_lengkap_pratinjau_pemetaan_simpan_upsert_dan_memori_alias(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $shiftPagi = Shift::factory()->create([
            'nama_shift' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:30',
        ]);

        $budi = Karyawan::factory()->create([
            'nip' => 'K-00101',
            'nama' => 'Budi Santoso',
        ]);
        $rizky = Karyawan::factory()->create([
            'nip' => 'K-00102',
            'nama' => 'Muhammad Rizky Pratama',
        ]);

        JadwalShift::factory()->create([
            'karyawan_id' => $budi->id,
            'shift_id' => $shiftPagi->id,
            'tanggal' => '2026-12-01',
        ]);
        JadwalShift::factory()->create([
            'karyawan_id' => $rizky->id,
            'shift_id' => $shiftPagi->id,
            'tanggal' => '2026-12-01',
        ]);

        $file = $this->buatUploadXlsx([
            ['AC-No.', 'Name', 'Date', 'Clock In', 'Clock Out'],
            ['101', 'Budi Santoso', '01/12/2026', '06:55', '15:35'],
            ['888', 'MUHAMMAD RIZKY P', '01/12/2026', '07:15', '15:30'],
        ], 'zkteco-desember.xlsx');

        // 1. Pratinjau: Budi cocok otomatis via NPK angka (K-00101 <-> 101), Rizky masuk unmatched dengan saran
        $resPratinjau = $this->actingAs($hrd)->postJson(route('absensi.import.pratinjau'), [
            'file' => $file,
            'merek_mesin' => 'auto',
        ]);

        $resPratinjau->assertOk()
            ->assertJsonPath('merek_mesin', 'zkteco')
            ->assertJsonPath('jumlah_tidak_cocok', 1);

        $token = (string) $resPratinjau->json('token');
        $kunciRizky = (string) $resPratinjau->json('unmatched.0.kunci');
        $this->assertSame($rizky->id, $resPratinjau->json('unmatched.0.saran.0.karyawan_id'));

        // 2. Ulang Pratinjau dengan pemetaan manual untuk Rizky
        $resUlang = $this->actingAs($hrd)->postJson(route('absensi.import.ulang-pratinjau'), [
            'token' => $token,
            'pemetaan_manual' => [$kunciRizky => $rizky->id],
            'sertakan_alpha_dan_cuti' => false,
        ]);

        $resUlang->assertOk()
            ->assertJsonPath('jumlah_tidak_cocok', 0)
            ->assertJsonPath('total_siap_simpan', 2);

        // 3. Simpan ke Database + ingat pemetaan
        $resSimpan = $this->actingAs($hrd)->post(route('absensi.import.simpan'), [
            'token' => $token,
            'pemetaan_manual' => [$kunciRizky => $rizky->id],
            'sertakan_alpha_dan_cuti' => false,
            'simpan_pemetaan' => true,
            'catatan' => 'Import pertama',
        ]);

        $resSimpan->assertRedirect(route('absensi.index'));

        $this->assertDatabaseCount('import_absensis', 1);
        $this->assertDatabaseCount('absensis', 2);
        $this->assertDatabaseHas('absensis', [
            'karyawan_id' => $budi->id,
            'tanggal' => '2026-12-01',
            'status' => StatusAbsensi::Hadir->value,
        ]);
        $this->assertDatabaseHas('absensis', [
            'karyawan_id' => $rizky->id,
            'tanggal' => '2026-12-01',
            'status' => StatusAbsensi::Terlambat->value,
            'menit_terlambat' => 15,
        ]);
        // PIN & memori pemetaan tersimpan otomatis
        $this->assertSame('888', $rizky->fresh()->pin_absensi);
        $this->assertDatabaseHas('pemetaan_absensi_karyawans', [
            'karyawan_id' => $rizky->id,
            'pin_mesin' => '888',
        ]);

        // 4. Import ulang file yang sama: Rizky langsung cocok otomatis (0 unmatched) dan upsert tidak duplikat!
        $file2 = $this->buatUploadXlsx([
            ['AC-No.', 'Name', 'Date', 'Clock In', 'Clock Out'],
            ['101', 'Budi Santoso', '01/12/2026', '06:50', '15:40'],
            ['888', 'MUHAMMAD RIZKY P', '01/12/2026', '07:00', '15:30'],
        ], 'zkteco-revisi.xlsx');

        $resPratinjau2 = $this->actingAs($hrd)->postJson(route('absensi.import.pratinjau'), [
            'file' => $file2,
        ]);
        $resPratinjau2->assertOk()->assertJsonPath('jumlah_tidak_cocok', 0);

        $this->actingAs($hrd)->post(route('absensi.import.simpan'), [
            'token' => $resPratinjau2->json('token'),
            'sertakan_alpha_dan_cuti' => false,
        ])->assertRedirect(route('absensi.index'));

        $this->assertDatabaseCount('absensis', 2);
        $this->assertDatabaseHas('absensis', [
            'karyawan_id' => $rizky->id,
            'tanggal' => '2026-12-01',
            'status' => StatusAbsensi::Hadir->value,
        ]);
    }

    public function test_sinkronisasi_otomatis_saat_cuti_disetujui_dan_dibatalkan_pasca_import(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = Karyawan::factory()->create();
        $jenisCuti = JenisCuti::factory()->create(['nama_jenis' => 'Cuti Tahunan']);
        $shift = Shift::factory()->create(['jam_mulai' => '07:00', 'jam_selesai' => '15:30']);

        $jadwal = JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => '2026-12-05',
        ]);

        $absensi = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-05',
            'jam_masuk' => null,
            'jam_pulang' => null,
            'durasi_kerja_menit' => null,
            'jadwal_shift_id' => $jadwal->id,
            'shift_id' => $shift->id,
            'status' => StatusAbsensi::Alpha,
        ]);

        // Buat cuti disetujui pasca-import -> PengajuanCutiObserver langsung ubah Alpha jadi Cuti!
        $pengajuan = PengajuanCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => '2026-12-05',
            'tanggal_selesai' => '2026-12-05',
            'status' => StatusPengajuan::Disetujui,
        ]);

        $absensi->refresh();
        $this->assertSame(StatusAbsensi::Cuti, $absensi->status);
        $this->assertSame($pengajuan->id, $absensi->pengajuan_cuti_id);

        // Batalkan cuti -> otomatis kembali menjadi Alpha
        $pengajuan->update(['status' => StatusPengajuan::Dibatalkan]);
        $absensi->refresh();
        $this->assertSame(StatusAbsensi::Alpha, $absensi->status);

        // Endpoint sinkronkan manual juga bekerja
        $this->actingAs($hrd)->post(route('absensi.sinkronkan'), [
            'dari' => '2026-12-01',
            'sampai' => '2026-12-31',
        ])->assertRedirect();
    }

    public function test_otorisasi_role_dan_scoping_departemen_kepala_bagian(): void
    {
        $deptA = Departemen::factory()->create(['nama_departemen' => 'Produksi']);
        $deptB = Departemen::factory()->create(['nama_departemen' => 'Gudang']);

        $kabagA = $this->karyawanUser('kepala_bagian', ['departemen_id' => $deptA->id]);
        $manager = $this->karyawanUser('manager', ['departemen_id' => $deptA->id]);
        $karyawanBiasa = $this->karyawanUser('karyawan', ['departemen_id' => $deptA->id]);
        $koordinator = $this->karyawanUser('koordinator_shift', ['departemen_id' => $deptA->id]);

        $kA = Karyawan::factory()->create(['departemen_id' => $deptA->id, 'nama' => 'Pegawai Dept A']);
        $kB = Karyawan::factory()->create(['departemen_id' => $deptB->id, 'nama' => 'Pegawai Dept B']);

        Absensi::factory()->create(['karyawan_id' => $kA->id, 'tanggal' => '2026-12-02']);
        Absensi::factory()->create(['karyawan_id' => $kB->id, 'tanggal' => '2026-12-02']);

        // Karyawan biasa & Koordinator Shift ditolak 403
        $this->actingAs($karyawanBiasa)->get(route('absensi.index'))->assertForbidden();
        $this->actingAs($koordinator)->get(route('absensi.index'))->assertForbidden();

        // Manager bisa melihat kedua departemen, tetapi ditolak import
        $this->actingAs($manager)
            ->get(route('absensi.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('absensi/index')
                ->where('bisaKelola', false)
                ->has('absensis.data', 2)
            );
        $this->actingAs($manager)->post(route('absensi.sinkronkan'))->assertForbidden();

        // Kepala Bagian Dept A hanya melihat Dept A walau mencoba bypass query ?departemen_id=deptB
        $this->actingAs($kabagA)
            ->get(route('absensi.index', ['departemen_id' => $deptB->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('departemenTerkunciId', $deptA->id)
                ->has('absensis.data', 1)
                ->where('absensis.data.0.karyawan_id', $kA->id)
            );
        $this->actingAs($kabagA)->post(route('absensi.sinkronkan'))->assertForbidden();
    }

    public function test_hapus_batch_import_pemetaan_template_export_dan_prefill_input_cuti(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = Karyawan::factory()->create();

        $batch = ImportAbsensi::factory()->create(['diimpor_oleh_id' => $hrd->id]);
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $batch->id,
            'tanggal' => '2026-12-03',
        ]);
        $pemetaan = PemetaanAbsensiKaryawan::query()->create([
            'karyawan_id' => $karyawan->id,
            'pin_mesin' => '55',
            'nama_di_mesin' => 'ALIAS',
            'nama_normalisasi' => 'alias',
        ]);

        // Export Excel & semua contoh template 4 merek
        $this->actingAs($hrd)->get(route('absensi.export.excel'))->assertOk();
        foreach ([MerekMesinAbsensi::Zkteco, MerekMesinAbsensi::Fingerspot, MerekMesinAbsensi::Solution, MerekMesinAbsensi::Hikvision] as $merek) {
            $this->actingAs($hrd)->get(route('absensi.template', $merek->value))->assertOk();
        }

        // Prefill tanggal pada form Input Cuti Karyawan
        $this->actingAs($hrd)
            ->get(route('cuti.input-karyawan.create', ['karyawan_id' => $karyawan->id, 'tanggal' => '2026-12-03']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('karyawanId', $karyawan->id)
                ->where('tanggalAwal', '2026-12-03')
            );

        // Hapus batch & pemetaan
        $this->actingAs($hrd)->delete(route('absensi.import.destroy', $batch))->assertRedirect();
        $this->assertDatabaseMissing('import_absensis', ['id' => $batch->id]);
        $this->assertDatabaseCount('absensis', 0);

        $this->actingAs($hrd)->delete(route('absensi.pemetaan.destroy', $pemetaan))->assertRedirect();
        $this->assertDatabaseMissing('pemetaan_absensi_karyawans', ['id' => $pemetaan->id]);
    }

    public function test_admin_dan_hrd_dapat_edit_dan_hapus_hasil_rekap_absensi(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $admin = $this->karyawanUser('admin');
        $manager = $this->karyawanUser('manager');
        $karyawan = Karyawan::factory()->create();
        $shift = Shift::factory()->create([
            'nama_shift' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:30',
        ]);

        $absensi = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-03',
            'jam_masuk' => '2026-12-03 07:20:00',
            'jam_pulang' => null,
            'shift_id' => $shift->id,
            'status' => StatusAbsensi::ScanTidakLengkap,
        ]);

        // Manager tidak boleh mengedit atau menghapus
        $this->actingAs($manager)->patch(route('absensi.update', $absensi), [
            'status' => StatusAbsensi::Hadir->value,
        ])->assertForbidden();
        $this->actingAs($manager)->delete(route('absensi.destroy', $absensi))->assertForbidden();

        // HRD edit dengan hitung_otomatis = true -> otomatis hitung terlambat 15 menit & durasi kerja
        $this->actingAs($hrd)->patch(route('absensi.update', $absensi), [
            'jam_masuk' => '07:15',
            'jam_pulang' => '15:30',
            'shift_id' => $shift->id,
            'status' => StatusAbsensi::Hadir->value,
            'hitung_otomatis' => true,
            'keterangan' => 'Koreksi jam pulang oleh HRD',
        ])->assertRedirect();

        $absensi->refresh();
        $this->assertSame(StatusAbsensi::Terlambat, $absensi->status);
        $this->assertSame(15, $absensi->menit_terlambat);
        $this->assertSame(495, $absensi->durasi_kerja_menit);
        $this->assertSame('Koreksi jam pulang oleh HRD', $absensi->keterangan);

        // Admin edit manual override status ke Hadir (menit telat 0)
        $this->actingAs($admin)->patch(route('absensi.update', $absensi), [
            'jam_masuk' => '07:15',
            'jam_pulang' => '15:30',
            'shift_id' => $shift->id,
            'status' => StatusAbsensi::Hadir->value,
            'menit_terlambat' => 0,
            'menit_pulang_cepat' => 0,
            'hitung_otomatis' => false,
            'keterangan' => 'Dispensasi macet',
        ])->assertRedirect();

        $absensi->refresh();
        $this->assertSame(StatusAbsensi::Hadir, $absensi->status);
        $this->assertSame(0, $absensi->menit_terlambat);

        // Admin menghapus 1 baris absensi
        $this->actingAs($admin)->delete(route('absensi.destroy', $absensi))->assertRedirect();
        $this->assertDatabaseMissing('absensis', ['id' => $absensi->id]);
    }

    public function test_mode_periode_21_20_dan_bulanan_menghasilkan_matriks_yang_sesuai(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = Karyawan::factory()->create(['nama' => 'Budi Periode']);

        // Di luar periode 21 Nov – 20 Des
        Absensi::factory()->create(['karyawan_id' => $karyawan->id, 'tanggal' => '2026-11-20']);
        Absensi::factory()->create(['karyawan_id' => $karyawan->id, 'tanggal' => '2026-12-21']);
        // Di dalam periode 21 Nov – 20 Des
        Absensi::factory()->create(['karyawan_id' => $karyawan->id, 'tanggal' => '2026-11-25']);
        Absensi::factory()->create(['karyawan_id' => $karyawan->id, 'tanggal' => '2026-12-15']);

        $this->actingAs($hrd)
            ->get(route('absensi.index', [
                'mode_periode' => 'periode_21_20',
                'periode_bulan' => 12,
                'periode_tahun' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.mode_periode', 'periode_21_20')
                ->where('filters.dari', '2026-11-21')
                ->where('filters.sampai', '2026-12-20')
                ->has('daftarTanggal', 30)
                ->where('daftarTanggal.0.tanggal', '2026-11-21')
                ->where('daftarTanggal.29.tanggal', '2026-12-20')
                ->where('summary.total', 2)
                ->has('matriksAbsensi', 1)
            );
    }

    public function test_matriks_absensi_diurutkan_berdasarkan_npk_terkecil_hingga_terbesar(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $k100 = Karyawan::factory()->create(['nip' => 'K-100', 'nama' => 'Aaaa Pertama Secara Nama']);
        $k3 = Karyawan::factory()->create(['nip' => 'K-3', 'nama' => 'Zzzz Terakhir Secara Nama']);
        $k10 = Karyawan::factory()->create(['nip' => 'K-10', 'nama' => 'Mmmm Tengah Secara Nama']);

        foreach ([$k100, $k3, $k10] as $k) {
            Absensi::factory()->create(['karyawan_id' => $k->id, 'tanggal' => '2026-12-05']);
        }

        $this->actingAs($hrd)
            ->get(route('absensi.index', [
                'mode_periode' => 'bulanan',
                'periode_bulan' => 12,
                'periode_tahun' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('matriksAbsensi', 3)
                ->where('matriksAbsensi.0.nip', 'K-3')
                ->where('matriksAbsensi.1.nip', 'K-10')
                ->where('matriksAbsensi.2.nip', 'K-100')
            );
    }

    public function test_rekap_dan_filter_insentif_telat_15_menit_dan_pulang_cepat_4_jam(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = Karyawan::factory()->create(['nip' => 'K-12', 'nama' => 'Andi Insentif']);

        // 1) Telat 14 menit → masuk kategori < 15m
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-01',
            'status' => StatusAbsensi::Terlambat,
            'menit_terlambat' => 14,
            'menit_pulang_cepat' => 0,
        ]);

        // 2) Telat tepat 15 menit → masuk kategori ≥ 15m
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-02',
            'status' => StatusAbsensi::Terlambat,
            'menit_terlambat' => 15,
            'menit_pulang_cepat' => 0,
        ]);

        // 3) Pulang cepat 3 jam 59 menit (239 menit) → masuk kategori < 4 jam
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-03',
            'status' => StatusAbsensi::PulangCepat,
            'menit_terlambat' => 0,
            'menit_pulang_cepat' => 239,
        ]);

        // 4) Pulang cepat tepat 4 jam (240 menit) + telat 10 menit → masuk ≥ 4 jam dan < 15m
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-04',
            'status' => StatusAbsensi::TerlambatPulangCepat,
            'menit_terlambat' => 10,
            'menit_pulang_cepat' => 240,
        ]);

        // Cek summary global + rekap per karyawan
        $this->actingAs($hrd)
            ->get(route('absensi.index', [
                'mode_periode' => 'bulanan',
                'periode_bulan' => 12,
                'periode_tahun' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.terlambat_lt_15', 2)
                ->where('summary.terlambat_gte_15', 1)
                ->where('summary.pulang_cepat_lt_4_jam', 1)
                ->where('summary.pulang_cepat_gte_4_jam', 1)
                ->where('matriksAbsensi.0.terlambat_lt_15', 2)
                ->where('matriksAbsensi.0.terlambat_gte_15', 1)
                ->where('matriksAbsensi.0.total_menit_terlambat', 39)
                ->where('matriksAbsensi.0.pulang_cepat_lt_4_jam', 1)
                ->where('matriksAbsensi.0.pulang_cepat_gte_4_jam', 1)
                ->where('matriksAbsensi.0.total_menit_pulang_cepat', 479)
            );

        // Cek filter cepat kategori_insentif untuk masing-masing batas
        $ekspektasi = [
            'terlambat_lt_15' => 2,
            'terlambat_gte_15' => 1,
            'pulang_cepat_lt_4_jam' => 1,
            'pulang_cepat_gte_4_jam' => 1,
        ];

        foreach ($ekspektasi as $kategori => $jumlah) {
            $this->actingAs($hrd)
                ->get(route('absensi.index', [
                    'mode_periode' => 'bulanan',
                    'periode_bulan' => 12,
                    'periode_tahun' => 2026,
                    'kategori_insentif' => $kategori,
                ]))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('filters.kategori_insentif', $kategori)
                    ->where('absensis.total', $jumlah)
                );
        }
    }

    public function test_export_excel_absensi_memuat_sheet_rekap_insentif_dan_detail_harian(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = Karyawan::factory()->create(['nip' => 'K-20', 'nama' => 'Siti Export']);

        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-05',
            'status' => StatusAbsensi::TerlambatPulangCepat,
            'menit_terlambat' => 15,
            'menit_pulang_cepat' => 240,
        ]);

        $response = $this->actingAs($hrd)->get(route('absensi.export.excel', [
            'mode_periode' => 'periode_21_20',
            'periode_bulan' => 12,
            'periode_tahun' => 2026,
        ]));

        $response->assertOk();
        $file = $response->baseResponse->getFile();
        $spreadsheet = IOFactory::load($file->getPathname());

        $this->assertSame(['Rekap Insentif', 'Detail Harian'], $spreadsheet->getSheetNames());

        $rekapSheet = $spreadsheet->getSheetByName('Rekap Insentif');
        $this->assertNotNull($rekapSheet);
        $this->assertSame('Telat < 15 mnt', $rekapSheet->getCell('F1')->getValue());
        $this->assertSame('Telat ≥ 15 mnt', $rekapSheet->getCell('G1')->getValue());
        $this->assertSame('Plg Cepat < 4 jam', $rekapSheet->getCell('I1')->getValue());
        $this->assertSame('Plg Cepat ≥ 4 jam', $rekapSheet->getCell('J1')->getValue());
        $this->assertSame('Sakit (SD)', $rekapSheet->getCell('N1')->getValue());
        $this->assertSame('Sakit (ST)', $rekapSheet->getCell('O1')->getValue());
        $this->assertSame('Blank (Hari Kerja)', $rekapSheet->getCell('R1')->getValue());
        $this->assertSame('Poin Insentif', $rekapSheet->getCell('S1')->getValue());
        $this->assertSame('Insentif (Rp)', $rekapSheet->getCell('T1')->getValue());
        $this->assertEquals(0, $rekapSheet->getCell('F2')->getValue());
        $this->assertEquals(1, $rekapSheet->getCell('G2')->getValue());
        $this->assertEquals(0, $rekapSheet->getCell('I2')->getValue());
        $this->assertEquals(1, $rekapSheet->getCell('J2')->getValue());
        $this->assertEquals(2, $rekapSheet->getCell('S2')->getValue());
        $this->assertEquals(0, $rekapSheet->getCell('T2')->getValue());

        $detailSheet = $spreadsheet->getSheetByName('Detail Harian');
        $this->assertNotNull($detailSheet);
        $this->assertSame('Kategori Insentif', $detailSheet->getCell('K1')->getValue());
        $this->assertSame('Telat ≥ 15 mnt · Plg Cepat ≥ 4 jam', $detailSheet->getCell('K2')->getValue());

        $spreadsheet->disconnectWorksheets();

        // Pada mode Per Bulan (bukan 21–20), nominal insentif dinonaktifkan agar tidak keliru
        $this->actingAs($hrd)
            ->get(route('absensi.index', [
                'mode_periode' => 'bulanan',
                'periode_bulan' => 12,
                'periode_tahun' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('insentifBerlaku', false)
                ->where('matriksAbsensi.0.insentif_nominal', null)
                ->where('matriksAbsensi.0.insentif_status', null)
            );

        $responseBulanan = $this->actingAs($hrd)->get(route('absensi.export.excel', [
            'mode_periode' => 'bulanan',
            'periode_bulan' => 12,
            'periode_tahun' => 2026,
        ]));
        $responseBulanan->assertOk();
        $wbBulanan = IOFactory::load($responseBulanan->baseResponse->getFile()->getPathname());
        $rekapBulanan = $wbBulanan->getSheetByName('Rekap Insentif');
        $this->assertNotNull($rekapBulanan);
        $this->assertSame('-', $rekapBulanan->getCell('T2')->getValue());
        $wbBulanan->disconnectWorksheets();
    }

    public function test_input_absensi_manual_sakit_bisa_tanpa_jadwal_shift_dan_aman_saat_sinkron(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = Karyawan::factory()->create(['nip' => 'K-30', 'nama' => 'Budi Sakit']);

        // Input Sakit dengan Surat Dokter tanpa shift_id maupun jam masuk/pulang
        $this->actingAs($hrd)
            ->post(route('absensi.store'), [
                'karyawan_id' => $karyawan->id,
                'tanggal' => '2026-12-06',
                'shift_id' => null,
                'jam_masuk' => null,
                'jam_pulang' => null,
                'status' => StatusAbsensi::SakitDenganSurat->value,
                'keterangan' => 'Surat dokter RS Harapan (istirahat 1 hari)',
            ])
            ->assertRedirect();

        // Input Sakit tanpa Surat Dokter tanpa shift_id
        $this->actingAs($hrd)
            ->post(route('absensi.store'), [
                'karyawan_id' => $karyawan->id,
                'tanggal' => '2026-12-07',
                'shift_id' => null,
                'jam_masuk' => null,
                'jam_pulang' => null,
                'status' => StatusAbsensi::SakitTanpaSurat->value,
                'keterangan' => 'Demam tanpa surat dokter',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('absensis', [
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-06',
            'shift_id' => null,
            'status' => StatusAbsensi::SakitDenganSurat->value,
            'keterangan' => 'Surat dokter RS Harapan (istirahat 1 hari)',
        ]);
        $this->assertDatabaseHas('absensis', [
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-07',
            'shift_id' => null,
            'status' => StatusAbsensi::SakitTanpaSurat->value,
            'keterangan' => 'Demam tanpa surat dokter',
        ]);

        // Sinkronkan Cuti/Shift TIDAK boleh menimpa status Sakit manual menjadi Alpha
        $this->actingAs($hrd)
            ->post(route('absensi.sinkronkan'), [
                'dari' => '2026-12-01',
                'sampai' => '2026-12-31',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('absensis', [
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-06',
            'status' => StatusAbsensi::SakitDenganSurat->value,
        ]);
        $this->assertDatabaseHas('absensis', [
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-07',
            'status' => StatusAbsensi::SakitTanpaSurat->value,
        ]);
    }

    public function test_perhitungan_insentif_150000_semua_skenario_ketentuan_perusahaan(): void
    {
        // 1. Bersih tanpa pelanggaran -> Rp 150.000 (100%)
        $r = Absensi::hitungInsentif(0, 0, 0, 0, 0, 0, 0);
        $this->assertSame(150000, $r['nominal']);
        $this->assertSame('penuh', $r['status']);

        // 2. Telat 1x < 15m -> ditoleransi, tetap Rp 150.000 (100%)
        $r = Absensi::hitungInsentif(1, 0, 0, 0, 0, 0, 0);
        $this->assertSame(150000, $r['nominal']);
        $this->assertSame(1, $r['poin']);
        $this->assertSame('penuh', $r['status']);

        // 3. Telat 2x < 15m -> potong setengah Rp 75.000 (50%)
        $r = Absensi::hitungInsentif(2, 0, 0, 0, 0, 0, 0);
        $this->assertSame(75000, $r['nominal']);
        $this->assertSame(2, $r['poin']);
        $this->assertSame('setengah', $r['status']);

        // 4. Telat 3x < 15m -> gugur Rp 0
        $r = Absensi::hitungInsentif(3, 0, 0, 0, 0, 0, 0);
        $this->assertSame(0, $r['nominal']);
        $this->assertSame(3, $r['poin']);
        $this->assertSame('gugur', $r['status']);

        // 5. Telat 1x >= 15m -> setara 2x telat < 15m -> potong setengah Rp 75.000
        $r = Absensi::hitungInsentif(0, 1, 0, 0, 0, 0, 0);
        $this->assertSame(75000, $r['nominal']);
        $this->assertSame(2, $r['poin']);
        $this->assertSame('setengah', $r['status']);

        // 6. Telat 1x >= 15m + 1x < 15m -> 3 poin -> gugur Rp 0
        $r = Absensi::hitungInsentif(1, 1, 0, 0, 0, 0, 0);
        $this->assertSame(0, $r['nominal']);
        $this->assertSame(3, $r['poin']);
        $this->assertSame('gugur', $r['status']);

        // 7. Pulang cepat 1x < 4 jam -> setara 2x telat < 15m -> potong setengah Rp 75.000
        $r = Absensi::hitungInsentif(0, 0, 1, 0, 0, 0, 0);
        $this->assertSame(75000, $r['nominal']);
        $this->assertSame(2, $r['poin']);
        $this->assertSame('setengah', $r['status']);

        // 8. Pulang cepat 1x < 4 jam + 1x telat < 15m -> 3 poin -> gugur Rp 0
        $r = Absensi::hitungInsentif(1, 0, 1, 0, 0, 0, 0);
        $this->assertSame(0, $r['nominal']);
        $this->assertSame(3, $r['poin']);
        $this->assertSame('gugur', $r['status']);

        // 9. Pulang cepat >= 4 jam -> gugur langsung Rp 0
        $r = Absensi::hitungInsentif(0, 0, 0, 1, 0, 0, 0);
        $this->assertSame(0, $r['nominal']);
        $this->assertSame('gugur', $r['status']);

        // 10. Sakit dengan Surat Dokter -> gugur langsung Rp 0
        $r = Absensi::hitungInsentif(0, 0, 0, 0, 1, 0, 0);
        $this->assertSame(0, $r['nominal']);
        $this->assertSame('gugur', $r['status']);

        // 11. Sakit tanpa Surat Dokter -> gugur langsung Rp 0
        $r = Absensi::hitungInsentif(0, 0, 0, 0, 0, 1, 0);
        $this->assertSame(0, $r['nominal']);
        $this->assertSame('gugur', $r['status']);

        // 12. Alpha -> gugur langsung Rp 0
        $r = Absensi::hitungInsentif(0, 0, 0, 0, 0, 0, 1);
        $this->assertSame(0, $r['nominal']);
        $this->assertSame('gugur', $r['status']);

        // 13. Blank space pada hari kerja (bukan hari libur) -> gugur langsung Rp 0
        $r = Absensi::hitungInsentif(0, 0, 0, 0, 0, 0, 0, 1);
        $this->assertSame(0, $r['nominal']);
        $this->assertSame('gugur', $r['status']);
        $this->assertStringContainsString('Blank 1 hari kerja', $r['alasan']);
    }

    public function test_blank_space_bukan_hari_libur_menggugurkan_insentif_sedangkan_hari_libur_tidak(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $kPenuh = Karyawan::factory()->create(['nip' => 'K-40', 'nama' => 'Hadir Penuh']);
        $kBlank = Karyawan::factory()->create(['nip' => 'K-41', 'nama' => 'Ada Blank']);

        // Periode 21 Okt – 20 Nov 2026 (sudah selesai), tetapkan 1 Hari Libur di hari kerja (2026-11-10 Selasa)
        HariLibur::factory()->create([
            'tanggal' => '2026-11-10',
            'keterangan' => 'Hari Pahlawan (Libur)',
        ]);

        // Isi semua hari kerja (Senin–Jumat di luar 2026-11-10) untuk K-40 (kosong di Sabtu/Minggu & 10 Nov saja!)
        // Untuk K-41, kosongkan 1 hari kerja (2026-11-11 Rabu) sebagai blank space.
        $cursor = Carbon::parse('2026-10-21');
        $akhir = Carbon::parse('2026-11-20');
        while ($cursor->lessThanOrEqualTo($akhir)) {
            $tgl = $cursor->toDateString();
            if (! $cursor->isWeekend() && $tgl !== '2026-11-10') {
                Absensi::factory()->create([
                    'karyawan_id' => $kPenuh->id,
                    'tanggal' => $tgl,
                    'status' => StatusAbsensi::Hadir,
                    'menit_terlambat' => 0,
                    'menit_pulang_cepat' => 0,
                ]);

                if ($tgl !== '2026-11-11') {
                    Absensi::factory()->create([
                        'karyawan_id' => $kBlank->id,
                        'tanggal' => $tgl,
                        'status' => StatusAbsensi::Hadir,
                        'menit_terlambat' => 0,
                        'menit_pulang_cepat' => 0,
                    ]);
                }
            }
            $cursor = $cursor->addDay();
        }

        $this->actingAs($hrd)
            ->get(route('absensi.index', [
                'mode_periode' => 'periode_21_20',
                'periode_bulan' => 11,
                'periode_tahun' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('insentifBerlaku', true)
                ->where('matriksAbsensi.0.nip', 'K-40')
                ->where('matriksAbsensi.0.hari_kosong', 0)
                ->where('matriksAbsensi.0.insentif_nominal', 150000)
                ->where('matriksAbsensi.0.insentif_status', 'penuh')
                ->where('matriksAbsensi.1.nip', 'K-41')
                ->where('matriksAbsensi.1.hari_kosong', 1)
                ->where('matriksAbsensi.1.insentif_nominal', 0)
                ->where('matriksAbsensi.1.insentif_status', 'gugur')
            );
    }

    public function test_import_lintas_periode_21_20_melengkapi_shift_malam_tanpa_menimpa_jam_masuk(): void
    {
        $hrd = $this->karyawanUser('hrd');
        Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $karyawan = Karyawan::factory()->create(['nip' => 'K-00210', 'nama' => 'Supri Shift 3', 'pin_absensi' => '210']);

        $jadwal20 = JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->id,
            'shift_id' => $shiftMalam->id,
            'tanggal' => '2026-11-20',
        ]);
        JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->id,
            'shift_id' => $shiftMalam->id,
            'tanggal' => '2026-11-21',
        ]);

        // Dari import periode sebelumnya (berakhir 20 Nov 23:59), 20 Nov baru tercatat jam masuk malam
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-11-20',
            'jam_masuk' => '2026-11-20 22:55:00',
            'jam_pulang' => null,
            'durasi_kerja_menit' => null,
            'log_scan' => ['2026-11-20 22:55:00'],
            'jadwal_shift_id' => $jadwal20->id,
            'shift_id' => $shiftMalam->id,
            'status' => StatusAbsensi::ScanTidakLengkap,
        ]);

        // File periode baru (mulai 21 Nov) membawa scan pulang 21 Nov 07:35 (milik 20 Nov) + sesi 21 Nov
        $file = $this->buatUploadXlsx([
            ['PIN', 'Nama', 'Tanggal', 'Jam'],
            ['210', 'Supri Shift 3', '21/11/2026', '07:35:00'],
            ['210', 'Supri Shift 3', '21/11/2026', '22:50:00'],
            ['210', 'Supri Shift 3', '22/11/2026', '07:35:00'],
        ], 'fingerspot-nov-des.xlsx');

        $pratinjau = $this->actingAs($hrd)->postJson(route('absensi.import.pratinjau'), [
            'file' => $file,
        ])->assertOk();

        $this->actingAs($hrd)->post(route('absensi.import.simpan'), [
            'token' => $pratinjau->json('token'),
            'sertakan_alpha_dan_cuti' => false,
        ])->assertRedirect(route('absensi.index'));

        // 20 Nov terlengkapi menjadi Hadir (jam_masuk lama TIDAK hilang!)
        $row20 = Absensi::query()->where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-11-20')->firstOrFail();
        $this->assertSame('2026-11-20 22:55:00', $row20->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-21 07:35:00', $row20->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame(520, $row20->durasi_kerja_menit);
        $this->assertSame(StatusAbsensi::Hadir, $row20->status);

        // 21 Nov lengkap Hadir
        $row21 = Absensi::query()->where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-11-21')->firstOrFail();
        $this->assertSame('2026-11-21 22:50:00', $row21->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-22 07:35:00', $row21->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame(StatusAbsensi::Hadir, $row21->status);
    }

    public function test_edit_manual_hitung_otomatis_mendukung_geser_jam_shift_malam_telat_dan_shift_2_ot(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = Karyawan::factory()->create();
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        // 1. Geser jam Shift 1: masuk 05:30, pulang 14:30 -> Hadir (0 pulang cepat) + catatan geser jam
        $this->actingAs($hrd)->post(route('absensi.store'), [
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-07',
            'jam_masuk' => '05:30',
            'jam_pulang' => '14:30',
            'shift_id' => $shiftPagi->id,
            'status' => StatusAbsensi::Hadir->value,
            'hitung_otomatis' => true,
        ])->assertRedirect();

        $rPagi = Absensi::query()->where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-12-07')->firstOrFail();
        $this->assertSame(StatusAbsensi::Hadir, $rPagi->status);
        $this->assertSame(0, $rPagi->menit_pulang_cepat);
        $this->assertStringContainsString('Geser jam', (string) $rPagi->keterangan);

        // 2. Shift 3 masuk telat lewat tengah malam 00:15 -> pulang 07:35 (+1) -> Terlambat 75m
        $this->actingAs($hrd)->post(route('absensi.store'), [
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-08',
            'jam_masuk' => '00:15',
            'jam_pulang' => '07:35',
            'shift_id' => $shiftMalam->id,
            'status' => StatusAbsensi::Hadir->value,
            'hitung_otomatis' => true,
        ])->assertRedirect();

        $rMalam = Absensi::query()->where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-12-08')->firstOrFail();
        $this->assertSame('2026-12-09 00:15:00', $rMalam->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-09 07:35:00', $rMalam->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame(StatusAbsensi::Terlambat, $rMalam->status);
        $this->assertSame(75, $rMalam->menit_terlambat);
        $this->assertSame(440, $rMalam->durasi_kerja_menit);

        // 3. Shift 2 lembur pulang lewat tengah malam 14:55 -> 01:30 (+1) -> Hadir 635m
        $this->actingAs($hrd)->post(route('absensi.store'), [
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-09',
            'jam_masuk' => '14:55',
            'jam_pulang' => '01:30',
            'shift_id' => $shiftSiang->id,
            'status' => StatusAbsensi::Hadir->value,
            'hitung_otomatis' => true,
        ])->assertRedirect();

        $rSiang = Absensi::query()->where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-12-09')->firstOrFail();
        $this->assertSame('2026-12-09 14:55:00', $rSiang->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10 01:30:00', $rSiang->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame(StatusAbsensi::Hadir, $rSiang->status);
        $this->assertSame(635, $rSiang->durasi_kerja_menit);
    }

    public function test_import_dua_file_beda_bulan_november_lalu_desember_otomatis_menyatukan_shift_3(): void
    {
        $hrd = $this->karyawanUser('hrd');
        Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $karyawan = Karyawan::factory()->create(['nip' => 'K-00215', 'nama' => 'Eko Shift 3', 'pin_absensi' => '215']);

        // 1. Import file November (berakhir 30 Nov 18:47 tanpa JadwalShift)
        $fileNov = $this->buatUploadXlsx([
            ['PIN', 'Nama', 'Tanggal', 'Jam'],
            ['215', 'Eko Shift 3', '30/11/2026', '18:47:00'],
        ], 'absensi-november.xlsx');

        $prevNov = $this->actingAs($hrd)->postJson(route('absensi.import.pratinjau'), ['file' => $fileNov])->assertOk();
        $this->actingAs($hrd)->post(route('absensi.import.simpan'), [
            'token' => $prevNov->json('token'),
            'sertakan_alpha_dan_cuti' => false,
        ])->assertRedirect(route('absensi.index'));

        // 2. Import file Desember (dimulai 01 Des 07:01 s.d. 05 Des 07:32)
        $fileDes = $this->buatUploadXlsx([
            ['PIN', 'Nama', 'Tanggal', 'Jam'],
            ['215', 'Eko Shift 3', '01/12/2026', '07:01:00'],
            ['215', 'Eko Shift 3', '01/12/2026', '22:36:00'],
            ['215', 'Eko Shift 3', '02/12/2026', '07:42:00'],
            ['215', 'Eko Shift 3', '02/12/2026', '18:56:00'],
            ['215', 'Eko Shift 3', '03/12/2026', '07:08:00'],
            ['215', 'Eko Shift 3', '03/12/2026', '20:55:00'],
            ['215', 'Eko Shift 3', '04/12/2026', '07:21:00'],
            ['215', 'Eko Shift 3', '04/12/2026', '22:45:00'],
            ['215', 'Eko Shift 3', '05/12/2026', '07:32:00'],
        ], 'absensi-desember.xlsx');

        $prevDes = $this->actingAs($hrd)->postJson(route('absensi.import.pratinjau'), ['file' => $fileDes])->assertOk();
        $this->actingAs($hrd)->post(route('absensi.import.simpan'), [
            'token' => $prevDes->json('token'),
            'sertakan_alpha_dan_cuti' => false,
        ])->assertRedirect(route('absensi.index'));

        $rows = Absensi::query()
            ->where('karyawan_id', $karyawan->id)
            ->orderBy('tanggal')
            ->get()
            ->keyBy(fn (Absensi $a): string => $a->tanggal->toDateString());

        $this->assertCount(5, $rows);
        $this->assertFalse($rows->has('2026-12-05'));

        // 30 Nov otomatis tergabung 18:47 -> 01 Des 07:01 (+1) Hadir Shift Malam!
        $this->assertSame('2026-11-30 18:47:00', $rows['2026-11-30']->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-01 07:01:00', $rows['2026-11-30']->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame($shiftMalam->id, $rows['2026-11-30']->shift_id);
        $this->assertSame(StatusAbsensi::Hadir, $rows['2026-11-30']->status);

        // 04 Des lengkap 22:45 -> 05 Des 07:32 (+1) Hadir
        $this->assertSame('2026-12-04 22:45:00', $rows['2026-12-04']->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-05 07:32:00', $rows['2026-12-04']->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame(StatusAbsensi::Hadir, $rows['2026-12-04']->status);
    }

    public function test_aksi_puzzle_1_klik_dan_proteksi_kunci_manual_saat_sinkron_dan_import_ulang(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $manager = $this->karyawanUser('manager');
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $karyawan = Karyawan::factory()->create(['nip' => 'K-00220', 'nama' => 'Taufik Puzzle', 'pin_absensi' => '220']);
        $batch = ImportAbsensi::factory()->create(['diimpor_oleh_id' => $hrd->id]);

        // 1. Tukar Masuk <-> Pulang (23:36 di atas -> pindah ke bawah & terkunci manual)
        $rowTukar = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $batch->id,
            'tanggal' => '2026-12-01',
            'jam_masuk' => '2026-12-01 23:36:00',
            'jam_pulang' => null,
            'log_scan' => ['2026-12-01 23:36:00'],
            'status' => StatusAbsensi::ScanTidakLengkap,
        ]);

        // Manager tidak boleh menjalankan aksi puzzle
        $this->actingAs($manager)
            ->post(route('absensi.aksi-puzzle', $rowTukar), ['aksi' => 'tukar_masuk_pulang'])
            ->assertForbidden();

        $this->actingAs($hrd)
            ->post(route('absensi.aksi-puzzle', $rowTukar), ['aksi' => 'tukar_masuk_pulang'])
            ->assertRedirect();

        $rowTukar->refresh();
        $this->assertNull($rowTukar->jam_masuk);
        $this->assertSame('2026-12-01 23:36:00', $rowTukar->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame($shiftSiang->id, $rowTukar->shift_id);
        $this->assertTrue($rowTukar->terkunci_manual);

        // 2. Pisahkan pasangan lintas hari (+1) ke 2 hari (Kam 17:35 -> Jum 07:58 menjadi Kam —/17:35 & Jum 07:58/—)
        $rowPisah = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $batch->id,
            'tanggal' => '2026-12-03',
            'jam_masuk' => '2026-12-03 17:35:00',
            'jam_pulang' => '2026-12-04 07:58:00',
            'log_scan' => ['2026-12-03 17:35:00', '2026-12-04 07:58:00'],
            'status' => StatusAbsensi::Hadir,
        ]);

        $this->actingAs($hrd)
            ->post(route('absensi.aksi-puzzle', $rowPisah), ['aksi' => 'pisah_ke_dua_hari'])
            ->assertRedirect();

        $rowPisah->refresh();
        $this->assertNull($rowPisah->jam_masuk);
        $this->assertSame('2026-12-03 17:35:00', $rowPisah->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame(StatusAbsensi::ScanTidakLengkap, $rowPisah->status);
        $this->assertTrue($rowPisah->terkunci_manual);

        $rowBesok = Absensi::query()->where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-12-04')->firstOrFail();
        $this->assertSame('2026-12-04 07:58:00', $rowBesok->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertNull($rowBesok->jam_pulang);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap, $rowBesok->status);
        $this->assertTrue($rowBesok->terkunci_manual);

        // 3. Geser ke Pulang Kemarin (H-1): 07 Des 22:50 (SK) + 08 Des 07:35 (SK) -> 07 Des 22:50 -> 07:35 (+1) Hadir, 08 Des terhapus
        $rowMalam = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $batch->id,
            'tanggal' => '2026-12-07',
            'jam_masuk' => '2026-12-07 22:50:00',
            'jam_pulang' => null,
            'log_scan' => ['2026-12-07 22:50:00'],
            'status' => StatusAbsensi::ScanTidakLengkap,
        ]);
        $rowPagiNyasar = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $batch->id,
            'tanggal' => '2026-12-08',
            'jam_masuk' => '2026-12-08 07:35:00',
            'jam_pulang' => null,
            'log_scan' => ['2026-12-08 07:35:00'],
            'status' => StatusAbsensi::ScanTidakLengkap,
        ]);

        $this->actingAs($hrd)
            ->post(route('absensi.aksi-puzzle', $rowPagiNyasar), ['aksi' => 'geser_ke_pulang_kemarin'])
            ->assertRedirect();

        $rowMalam->refresh();
        $this->assertSame('2026-12-07 22:50:00', $rowMalam->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-08 07:35:00', $rowMalam->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame($shiftMalam->id, $rowMalam->shift_id);
        $this->assertSame(StatusAbsensi::Hadir, $rowMalam->status);
        $this->assertTrue($rowMalam->terkunci_manual);
        $this->assertDatabaseMissing('absensis', ['id' => $rowPagiNyasar->id]);

        // 4. Gabung dengan Scan Besok (H+1): 10 Des 14:55 (SK) + 11 Des 01:30 (SK) -> 10 Des 14:55 -> 01:30 (+1) Hadir
        $rowSiangOt = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $batch->id,
            'tanggal' => '2026-12-10',
            'jam_masuk' => '2026-12-10 14:55:00',
            'jam_pulang' => null,
            'log_scan' => ['2026-12-10 14:55:00'],
            'status' => StatusAbsensi::ScanTidakLengkap,
        ]);
        $rowLewatMalam = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $batch->id,
            'tanggal' => '2026-12-11',
            'jam_masuk' => '2026-12-11 01:30:00',
            'jam_pulang' => null,
            'log_scan' => ['2026-12-11 01:30:00'],
            'status' => StatusAbsensi::ScanTidakLengkap,
        ]);

        $this->actingAs($hrd)
            ->post(route('absensi.aksi-puzzle', $rowSiangOt), ['aksi' => 'gabung_dengan_besok'])
            ->assertRedirect();

        $rowSiangOt->refresh();
        $this->assertSame('2026-12-10 14:55:00', $rowSiangOt->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-11 01:30:00', $rowSiangOt->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame(StatusAbsensi::Hadir, $rowSiangOt->status);
        $this->assertTrue($rowSiangOt->terkunci_manual);
        $this->assertDatabaseMissing('absensis', ['id' => $rowLewatMalam->id]);

        // 5. Proteksi kunci manual: Sinkronkan Ulang & Import Ulang TIDAK boleh menimpa baris terkunci_manual!
        $this->actingAs($hrd)->post(route('absensi.sinkronkan'), [
            'dari' => '2026-12-01',
            'sampai' => '2026-12-15',
        ])->assertRedirect();

        $rowTukar->refresh();
        $this->assertNull($rowTukar->jam_masuk);
        $this->assertSame('2026-12-01 23:36:00', $rowTukar->jam_pulang?->format('Y-m-d H:i:s'));

        $fileUlang = $this->buatUploadXlsx([
            ['PIN', 'Nama', 'Tanggal', 'Jam'],
            ['220', 'Taufik Puzzle', '01/12/2026', '07:00:00'],
            ['220', 'Taufik Puzzle', '01/12/2026', '15:30:00'],
        ], 'reimport-terkunci.xlsx');

        $prev = $this->actingAs($hrd)->postJson(route('absensi.import.pratinjau'), ['file' => $fileUlang])->assertOk();
        $this->actingAs($hrd)->post(route('absensi.import.simpan'), [
            'token' => $prev->json('token'),
            'sertakan_alpha_dan_cuti' => false,
        ])->assertRedirect(route('absensi.index'));

        // Baris 01 Des yang terkunci_manual tetap aman (tidak tertimpa 07:00-15:30)!
        $rowTukar->refresh();
        $this->assertNull($rowTukar->jam_masuk);
        $this->assertSame('2026-12-01 23:36:00', $rowTukar->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame($shiftPagi->id > 0, true);
    }

    public function test_pindah_keping_puzzle_antar_kolom_tanggal_slot_kosong_dan_tukar_slot_terisi(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $manager = $this->karyawanUser('manager');
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $karyawan = Karyawan::factory()->create(['nip' => 'K-00225', 'nama' => 'Rudi Keping', 'pin_absensi' => '225']);
        $batch = ImportAbsensi::factory()->create(['diimpor_oleh_id' => $hrd->id]);

        // 1. Pindah keping lintas kolom: 08 Des 07:35 (masuk) -> 07 Des (pulang) melengkapi Shift Malam (+1)
        $rowMalam = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $batch->id,
            'tanggal' => '2026-12-07',
            'jam_masuk' => '2026-12-07 22:50:00',
            'jam_pulang' => null,
            'log_scan' => ['2026-12-07 22:50:00'],
            'status' => StatusAbsensi::ScanTidakLengkap,
        ]);
        $rowPagiNyasar = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $batch->id,
            'tanggal' => '2026-12-08',
            'jam_masuk' => '2026-12-08 07:35:00',
            'jam_pulang' => null,
            'log_scan' => ['2026-12-08 07:35:00'],
            'status' => StatusAbsensi::ScanTidakLengkap,
        ]);

        // Manager tidak boleh memindahkan keping puzzle
        $this->actingAs($manager)
            ->post(route('absensi.pindah-keping'), [
                'sumber_id' => $rowPagiNyasar->id,
                'sumber_slot' => 'masuk',
                'target_tanggal' => '2026-12-07',
                'target_slot' => 'pulang',
            ])
            ->assertForbidden();

        $this->actingAs($hrd)
            ->post(route('absensi.pindah-keping'), [
                'sumber_id' => $rowPagiNyasar->id,
                'sumber_slot' => 'masuk',
                'target_tanggal' => '2026-12-07',
                'target_slot' => 'pulang',
            ])
            ->assertRedirect();

        $rowMalam->refresh();
        $this->assertSame('2026-12-07 22:50:00', $rowMalam->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-08 07:35:00', $rowMalam->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame($shiftMalam->id, $rowMalam->shift_id);
        $this->assertSame(StatusAbsensi::Hadir, $rowMalam->status);
        $this->assertTrue($rowMalam->terkunci_manual);
        $this->assertDatabaseMissing('absensis', ['id' => $rowPagiNyasar->id]);

        // 2. Pindah keping di tanggal yang sama (masuk -> pulang)
        $rowSama = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $batch->id,
            'tanggal' => '2026-12-01',
            'jam_masuk' => '2026-12-01 23:36:00',
            'jam_pulang' => null,
            'log_scan' => ['2026-12-01 23:36:00'],
            'status' => StatusAbsensi::ScanTidakLengkap,
        ]);

        $this->actingAs($hrd)
            ->post(route('absensi.pindah-keping'), [
                'sumber_id' => $rowSama->id,
                'sumber_slot' => 'masuk',
                'target_tanggal' => '2026-12-01',
                'target_slot' => 'pulang',
            ])
            ->assertRedirect();

        $rowSama->refresh();
        $this->assertNull($rowSama->jam_masuk);
        $this->assertSame('2026-12-01 23:36:00', $rowSama->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertSame($shiftSiang->id, $rowSama->shift_id);
        $this->assertTrue($rowSama->terkunci_manual);

        // 3. Pindah keping ke kolom tanggal yang benar-benar KOSONG (01 Des pulang -> 05 Des pulang)
        $this->actingAs($hrd)
            ->post(route('absensi.pindah-keping'), [
                'sumber_id' => $rowSama->id,
                'sumber_slot' => 'pulang',
                'target_tanggal' => '2026-12-05',
                'target_slot' => 'pulang',
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('absensis', ['id' => $rowSama->id]);
        $rowBaruKosong = Absensi::query()
            ->where('karyawan_id', $karyawan->id)
            ->whereDate('tanggal', '2026-12-05')
            ->firstOrFail();
        $this->assertNull($rowBaruKosong->jam_masuk);
        $this->assertSame('2026-12-05 23:36:00', $rowBaruKosong->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertTrue($rowBaruKosong->terkunci_manual);

        // 4. Tukar keping ketika slot tujuan SUDAH TERISI (tanpa kehilangan data)
        $rowA = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $batch->id,
            'tanggal' => '2026-12-10',
            'jam_masuk' => '2026-12-10 06:55:00',
            'jam_pulang' => '2026-12-10 15:35:00',
            'log_scan' => ['2026-12-10 06:55:00', '2026-12-10 15:35:00'],
            'status' => StatusAbsensi::Hadir,
        ]);
        $rowB = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $batch->id,
            'tanggal' => '2026-12-11',
            'jam_masuk' => '2026-12-11 14:55:00',
            'jam_pulang' => '2026-12-11 23:35:00',
            'log_scan' => ['2026-12-11 14:55:00', '2026-12-11 23:35:00'],
            'status' => StatusAbsensi::Hadir,
        ]);

        $this->actingAs($hrd)
            ->post(route('absensi.pindah-keping'), [
                'sumber_id' => $rowA->id,
                'sumber_slot' => 'masuk',
                'target_tanggal' => '2026-12-11',
                'target_slot' => 'masuk',
            ])
            ->assertRedirect();

        $rowA->refresh();
        $rowB->refresh();
        $this->assertSame('2026-12-10 14:55:00', $rowA->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10 15:35:00', $rowA->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertTrue($rowA->terkunci_manual);

        $this->assertSame('2026-12-11 06:55:00', $rowB->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-11 23:35:00', $rowB->jam_pulang?->format('Y-m-d H:i:s'));
        $this->assertTrue($rowB->terkunci_manual);

        // 5. Pisah pasangan lintas hari (+1) dengan memindah slot pulang ke kolom besok (slot masuk)
        $rowLintas = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'import_absensi_id' => $batch->id,
            'tanggal' => '2026-12-14',
            'jam_masuk' => '2026-12-14 17:35:00',
            'jam_pulang' => '2026-12-15 07:58:00',
            'log_scan' => ['2026-12-14 17:35:00', '2026-12-15 07:58:00'],
            'status' => StatusAbsensi::Hadir,
        ]);

        $this->actingAs($hrd)
            ->post(route('absensi.pindah-keping'), [
                'sumber_id' => $rowLintas->id,
                'sumber_slot' => 'pulang',
                'target_tanggal' => '2026-12-15',
                'target_slot' => 'masuk',
            ])
            ->assertRedirect();

        $rowLintas->refresh();
        $this->assertSame('2026-12-14 17:35:00', $rowLintas->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertNull($rowLintas->jam_pulang);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap, $rowLintas->status);

        $rowBesokBaru = Absensi::query()
            ->where('karyawan_id', $karyawan->id)
            ->whereDate('tanggal', '2026-12-15')
            ->firstOrFail();
        $this->assertSame('2026-12-15 07:58:00', $rowBesokBaru->jam_masuk?->format('Y-m-d H:i:s'));
        $this->assertNull($rowBesokBaru->jam_pulang);
        $this->assertSame(StatusAbsensi::ScanTidakLengkap, $rowBesokBaru->status);
        $this->assertSame($shiftPagi->id > 0, true);
    }

    public function test_sinkronkan_cuti_baru_disetujui_tanpa_baris_absensi_dan_filter_potensi_ot(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $shiftPagi = Shift::factory()->create([
            'nama_shift' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:30',
        ]);
        $jenisCuti = JenisCuti::factory()->create(['nama_jenis' => 'Cuti Tahunan']);
        $karyawan = Karyawan::factory()->create(['nip' => 'K-00310', 'nama' => 'Dina Cuti OT']);

        // Karyawan hanya punya scan pada 01 Des (pulang OT +2j 05m) & 02 Des (normal); tgl 03 Des kosong total (cuti)
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-01',
            'shift_id' => $shiftPagi->id,
            'jam_masuk' => '2026-12-01 06:55:00',
            'jam_pulang' => '2026-12-01 17:35:00',
            'durasi_kerja_menit' => 640,
            'status' => StatusAbsensi::Hadir,
        ]);
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-02',
            'shift_id' => $shiftPagi->id,
            'jam_masuk' => '2026-12-02 06:55:00',
            'jam_pulang' => '2026-12-02 15:35:00',
            'durasi_kerja_menit' => 520,
            'status' => StatusAbsensi::Hadir,
        ]);

        // Pengajuan cuti baru disetujui pada 03 Des (tanpa baris absensi & tanpa JadwalShift pada 03 Des)
        $cuti = PengajuanCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => '2026-12-03',
            'tanggal_selesai' => '2026-12-03',
            'status' => StatusPengajuan::Disetujui,
        ]);

        // Observer otomatis menciptakan baris Cuti pada 03 Des!
        $this->assertDatabaseHas('absensis', [
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-03',
            'status' => StatusAbsensi::Cuti->value,
            'pengajuan_cuti_id' => $cuti->id,
        ]);

        // Hapus lalu uji tombol Sinkronkan Cuti/Shift juga menciptakan kembali baris Cuti yang hilang
        Absensi::query()->where('karyawan_id', $karyawan->id)->whereDate('tanggal', '2026-12-03')->delete();
        $this->actingAs($hrd)->post(route('absensi.sinkronkan'), [
            'dari' => '2026-12-01',
            'sampai' => '2026-12-31',
        ])->assertRedirect();

        $this->assertDatabaseHas('absensis', [
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-03',
            'status' => StatusAbsensi::Cuti->value,
            'pengajuan_cuti_id' => $cuti->id,
        ]);

        // Halaman absensi memuat info potensi_ot & quick filter ?potensi_ot=1 hanya menampilkan 01 Des
        $this->actingAs($hrd)
            ->get(route('absensi.index', [
                'mode_periode' => 'bulanan',
                'periode_bulan' => 12,
                'periode_tahun' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.cuti', 1)
                ->where('summary.potensi_ot', 1)
                ->where('matriksAbsensi.0.potensi_ot', 1)
                ->where('matriksAbsensi.0.sel.2026-12-01.potensi_ot', true)
                ->where('matriksAbsensi.0.sel.2026-12-02.potensi_ot', false)
                ->where('matriksAbsensi.0.sel.2026-12-03.status', StatusAbsensi::Cuti->value)
            );

        $this->actingAs($hrd)
            ->get(route('absensi.index', [
                'mode_periode' => 'bulanan',
                'periode_bulan' => 12,
                'periode_tahun' => 2026,
                'potensi_ot' => 1,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.potensi_ot', true)
                ->has('absensis.data', 1)
                ->where('absensis.data.0.tanggal', '2026-12-01')
                ->where('absensis.data.0.potensi_ot', true)
            );
    }

    public function test_copy_paste_sel_hanya_mengisi_sel_kosong_dan_mempertahankan_lintas_hari(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $manager = $this->karyawanUser('manager');
        $shiftMalam = Shift::factory()->create([
            'nama_shift' => 'Malam',
            'jam_mulai' => '23:00',
            'jam_selesai' => '07:30',
        ]);

        $k1 = Karyawan::factory()->create(['nip' => 'K-00401', 'nama' => 'Andi Sumber']);
        $k2 = Karyawan::factory()->create(['nip' => 'K-00402', 'nama' => 'Beni Tujuan']);

        // Sumber: Shift Malam lintas hari (+1) pada 01 Des
        $sumber = Absensi::factory()->create([
            'karyawan_id' => $k1->id,
            'tanggal' => '2026-12-01',
            'shift_id' => $shiftMalam->id,
            'jam_masuk' => '2026-12-01 22:55:00',
            'jam_pulang' => '2026-12-02 07:35:00',
            'durasi_kerja_menit' => 520,
            'status' => StatusAbsensi::Hadir,
            'keterangan' => 'Shift malam normal',
        ]);

        // Target yang SUDAH TERISI pada 02 Des (tidak boleh tertimpa!)
        $terisi = Absensi::factory()->create([
            'karyawan_id' => $k1->id,
            'tanggal' => '2026-12-02',
            'jam_masuk' => null,
            'jam_pulang' => null,
            'status' => StatusAbsensi::SakitDenganSurat,
            'keterangan' => 'Surat dokter asli',
        ]);

        // Manager dilarang menempel sel
        $this->actingAs($manager)
            ->post(route('absensi.tempel-sel'), [
                'items' => [
                    ['sumber_id' => $sumber->id, 'karyawan_id' => $k1->id, 'tanggal' => '2026-12-03'],
                ],
            ])
            ->assertForbidden();

        // HRD paste ke: 02 Des (sudah terisi -> dilewati), 03 Des k1 (kosong -> diisi), 03 Des k2 (kosong -> diisi)
        $this->actingAs($hrd)
            ->post(route('absensi.tempel-sel'), [
                'items' => [
                    ['sumber_id' => $sumber->id, 'karyawan_id' => $k1->id, 'tanggal' => '2026-12-02'],
                    ['sumber_id' => $sumber->id, 'karyawan_id' => $k1->id, 'tanggal' => '2026-12-03'],
                    ['sumber_id' => $sumber->id, 'karyawan_id' => $k2->id, 'tanggal' => '2026-12-03'],
                ],
            ])
            ->assertRedirect();

        // Baris 02 Des yang sudah terisi TIDAK berubah
        $terisi->refresh();
        $this->assertSame(StatusAbsensi::SakitDenganSurat, $terisi->status);
        $this->assertSame('Surat dokter asli', $terisi->keterangan);

        // Baris 03 Des k1 & k2 terisi dengan tanggal disesuaikan & lintas hari (+1 -> 04 Des 07:35) + terkunci manual
        foreach ([$k1, $k2] as $kTarget) {
            $hasil = Absensi::query()
                ->where('karyawan_id', $kTarget->id)
                ->whereDate('tanggal', '2026-12-03')
                ->firstOrFail();

            $this->assertSame('2026-12-03 22:55:00', $hasil->jam_masuk?->format('Y-m-d H:i:s'));
            $this->assertSame('2026-12-04 07:35:00', $hasil->jam_pulang?->format('Y-m-d H:i:s'));
            $this->assertSame($shiftMalam->id, $hasil->shift_id);
            $this->assertSame(StatusAbsensi::Hadir, $hasil->status);
            $this->assertSame('Shift malam normal', $hasil->keterangan);
            $this->assertTrue($hasil->terkunci_manual);
        }
    }

    public function test_cuti_disetujui_pada_tanggal_masa_depan_otomatis_tampil_di_absensi_tanpa_memicu_blank(): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 09:00:00'));

        $hrd = $this->karyawanUser('hrd');
        $jenisCuti = JenisCuti::factory()->create(['nama_jenis' => 'Cuti Tahunan']);
        $kCuti = Karyawan::factory()->create(['nip' => 'K-00501', 'nama' => 'Rina Cuti Akhir Bulan']);
        $kHadir = Karyawan::factory()->create(['nip' => 'K-00502', 'nama' => 'Tono Hadir Normal']);

        // Cuti disetujui untuk tanggal masa depan (28–29 Des) saat tabel absensis masih kosong
        $cutiDisetujui = PengajuanCuti::factory()->create([
            'karyawan_id' => $kCuti->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => '2026-12-28',
            'tanggal_selesai' => '2026-12-29',
            'status' => StatusPengajuan::Disetujui,
        ]);

        // Cuti pending pada 30 Des tidak boleh otomatis dibuat sebagai Cuti
        PengajuanCuti::factory()->create([
            'karyawan_id' => $kCuti->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => '2026-12-30',
            'tanggal_selesai' => '2026-12-30',
            'status' => StatusPengajuan::Pending,
        ]);

        // Karyawan hadir punya scan pada seluruh hari kerja 21–22 Des saja (contoh periode 21 Des – 20 Jan)
        foreach (['2026-12-21', '2026-12-22'] as $tgl) {
            Absensi::factory()->create([
                'karyawan_id' => $kHadir->id,
                'tanggal' => $tgl,
                'jam_masuk' => "{$tgl} 07:00:00",
                'jam_pulang' => "{$tgl} 15:30:00",
                'durasi_kerja_menit' => 510,
                'status' => StatusAbsensi::Hadir,
            ]);
        }

        // Buka halaman Absensi Periode 21 Des – 20 Jan (tanpa klik Sinkronkan manual)
        $this->actingAs($hrd)
            ->get(route('absensi.index', [
                'mode_periode' => 'periode_21_20',
                'periode_bulan' => 1,
                'periode_tahun' => 2027,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.cuti', 2)
                ->where('matriksAbsensi.0.karyawan_id', $kCuti->id)
                ->where('matriksAbsensi.0.sel.2026-12-28.status', StatusAbsensi::Cuti->value)
                ->where('matriksAbsensi.0.sel.2026-12-28.pengajuan_cuti_id', $cutiDisetujui->id)
                ->where('matriksAbsensi.0.sel.2026-12-29.status', StatusAbsensi::Cuti->value)
                ->missing('matriksAbsensi.0.sel.2026-12-30')
                // Kehadiran Tono sampai hari ini (22 Des) tetap 0 hari_kosong (tgl 23–29 masa depan TIDAK dianggap Blank!)
                ->where('matriksAbsensi.1.karyawan_id', $kHadir->id)
                ->where('matriksAbsensi.1.hari_kosong', 0)
            );
    }

    public function test_mode_kustom_lebih_dari_45_hari_tetap_menampilkan_kolom_tanggal_matriks(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = Karyawan::factory()->create(['nip' => 'K-00601', 'nama' => 'Sari Kustom']);

        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-11-05',
            'status' => StatusAbsensi::Hadir,
        ]);
        Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-20',
            'status' => StatusAbsensi::Hadir,
        ]);

        // Rentang kustom 61 hari (01 Nov – 31 Des 2026) harus tetap memuat seluruh 61 kolom tanggal di Matriks
        $this->actingAs($hrd)
            ->get(route('absensi.index', [
                'mode_periode' => 'custom',
                'dari' => '2026-11-01',
                'sampai' => '2026-12-31',
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.mode_periode', 'custom')
                ->has('daftarTanggal', 61)
                ->where('daftarTanggal.0.tanggal', '2026-11-01')
                ->where('daftarTanggal.60.tanggal', '2026-12-31')
                ->where('matriksAbsensi.0.sel.2026-11-05.status', StatusAbsensi::Hadir->value)
                ->where('matriksAbsensi.0.sel.2026-12-20.status', StatusAbsensi::Hadir->value)
            );

        // Jika tanggal terbalik (dari > sampai), backend otomatis menukar agar tetap tampil valid
        $this->actingAs($hrd)
            ->get(route('absensi.index', [
                'mode_periode' => 'custom',
                'dari' => '2026-12-20',
                'sampai' => '2026-11-05',
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.dari', '2026-11-05')
                ->where('filters.sampai', '2026-12-20')
                ->has('daftarTanggal', 46)
            );
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function buatUploadXlsx(array $rows, string $filename): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1');

        $tmp = sys_get_temp_dir().'/upload_'.uniqid('', true).'.xlsx';
        (new Xlsx($spreadsheet))->save($tmp);
        $spreadsheet->disconnectWorksheets();

        return new UploadedFile(
            $tmp,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }
}
