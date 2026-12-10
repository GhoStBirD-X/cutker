<?php

namespace Tests\Feature\Absensi;

use App\Enums\MerekMesinAbsensi;
use App\Enums\StatusAbsensi;
use App\Enums\StatusPengajuan;
use App\Models\Absensi;
use App\Models\Departemen;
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
