<?php

namespace Tests\Feature\Laporan;

use App\Models\AlasanCuti;
use App\Models\HariLibur;
use App\Models\JadwalShift;
use App\Models\JenisCuti;
use App\Models\Lembur;
use App\Models\PengajuanCuti;
use App\Models\Shift;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\InteractsWithKaryawan;
use Tests\TestCase;

class LaporanCutiTest extends TestCase
{
    use InteractsWithKaryawan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_lembur_summary_sums_jam_lembur_per_karyawan_within_filtered_period(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();

        // 2030-01-05 = Sabtu shift reguler tanpa entri OT -> TIDAK otomatis terhitung lembur
        JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => '2030-01-05',
            'jam_lembur' => null,
        ]);
        // 2030-01-06 = Minggu dengan penugasan OT terpisah 8 jam -> 17 TUL
        Lembur::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => '2030-01-06',
            'jam_lembur' => 8,
        ]);
        // 2030-01-10 = Kamis (hari kerja: 1 x 1.5 + 0.5 x 2 = 2.5 TUL)
        JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => '2030-01-10',
            'jam_lembur' => 1.5,
        ]);
        // Di luar rentang filter, tidak boleh ikut terjumlah.
        JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => '2030-02-01',
            'jam_lembur' => 5,
        ]);
        // Hari kerja tanpa lembur (2030-01-15 = Selasa), tidak boleh terhitung lembur.
        JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => '2030-01-15',
            'jam_lembur' => null,
        ]);

        $response = $this->actingAs($hrd)->get(route('laporan.index', [
            'dari' => '2030-01-01',
            'sampai' => '2030-01-31',
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('lemburSummary.0.karyawan_id', $karyawan->karyawan->id)
            ->where('lemburSummary.0.total_jam_lembur', 9.5)
            ->where('lemburSummary.0.total_poin_tul', 19.5)
            ->where('lemburSummary.0.jam_hari_kerja', 1.5)
            ->where('lemburSummary.0.poin_tul_hari_kerja', 2.5)
            ->where('lemburSummary.0.jam_hari_libur', 8)
            ->where('lemburSummary.0.poin_tul_hari_libur', 17)
            ->where('lemburSummary.0.jumlah_hari_lembur', 2)
            ->has('lemburSummary', 1)
        );
    }

    public function test_lembur_summary_treats_registered_hari_libur_as_holiday_tul_and_flags_pp_35_limits(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();

        // 2030-01-01 = Selasa yang didaftarkan sebagai tanggal merah.
        // Shift reguler tanpa jam_lembur tidak otomatis OT; penugasan OT terpisah 8 jam -> 17 TUL.
        HariLibur::factory()->create([
            'tanggal' => '2030-01-01',
            'keterangan' => 'Tahun Baru',
        ]);

        JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => '2030-01-01',
            'jam_lembur' => null,
        ]);

        Lembur::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => '2030-01-01',
            'jam_lembur' => 8,
        ]);

        // 2030-01-06 = Minggu dengan penugasan OT 10 jam -> 7x2 + 1x3 + 2x4 = 25 TUL
        Lembur::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => '2030-01-06',
            'jam_lembur' => 10,
        ]);

        // Minggu kedua (Senin 2030-01-07 s/d Kamis 2030-01-10): 4 x 5.25 jam = 21 jam (> 4j/hari & > 18j/minggu)
        // Setiap hari 5.25 jam hari kerja = 1*1.5 + 4.25*2 = 10.0 TUL -> 4 hari = 40.0 TUL
        foreach (['2030-01-07', '2030-01-08', '2030-01-09', '2030-01-10'] as $tgl) {
            JadwalShift::factory()->create([
                'karyawan_id' => $karyawan->karyawan->id,
                'shift_id' => $shift->id,
                'tanggal' => $tgl,
                'jam_lembur' => 5.25,
            ]);
        }

        $response = $this->actingAs($hrd)->get(route('laporan.index', [
            'dari' => '2030-01-01',
            'sampai' => '2030-01-31',
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('lemburSummary.0.total_jam_lembur', 39)
            ->where('lemburSummary.0.total_poin_tul', 82)
            ->where('lemburSummary.0.jam_hari_libur', 18)
            ->where('lemburSummary.0.poin_tul_hari_libur', 42)
            ->where('lemburSummary.0.jam_hari_kerja', 21)
            ->where('lemburSummary.0.poin_tul_hari_kerja', 40)
            ->where('lemburSummary.0.jumlah_berhak_makan', 6)
            ->where('lemburSummary.0.melebihi_batas_harian', true)
            ->where('lemburSummary.0.melebihi_batas_mingguan', true)
        );
    }

    public function test_karyawan_id_filters_pengajuan_to_a_single_employee(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawanA = $this->karyawanUser('karyawan')->karyawan;
        $karyawanB = $this->karyawanUser('karyawan')->karyawan;

        $pengajuanA = PengajuanCuti::factory()->create(['karyawan_id' => $karyawanA->id]);
        PengajuanCuti::factory()->create(['karyawan_id' => $karyawanB->id]);

        $response = $this->actingAs($hrd)->get(route('laporan.index', [
            'karyawan_id' => $karyawanA->id,
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('pengajuans.data', 1)
            ->where('pengajuans.data.0.id', $pengajuanA->id)
        );
    }

    public function test_jenis_cuti_id_filters_pengajuan_by_leave_type(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $cutiTahunan = JenisCuti::factory()->create();
        $cutiBesar = JenisCuti::factory()->create();

        $pengajuanTahunan = PengajuanCuti::factory()->create(['jenis_cuti_id' => $cutiTahunan->id]);
        PengajuanCuti::factory()->create(['jenis_cuti_id' => $cutiBesar->id]);

        $response = $this->actingAs($hrd)->get(route('laporan.index', [
            'jenis_cuti_id' => $cutiTahunan->id,
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('pengajuans.data', 1)
            ->where('pengajuans.data.0.id', $pengajuanTahunan->id)
        );
    }

    public function test_pengajuan_rows_include_alasan_sub_alasan_and_alasan_mendadak(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $alasanCuti = AlasanCuti::factory()->create(['nama_alasan' => 'Menikah']);

        PengajuanCuti::factory()->create([
            'jenis_cuti_id' => $alasanCuti->jenis_cuti_id,
            'alasan_cuti_id' => $alasanCuti->id,
            'alasan' => 'Pernikahan sendiri',
            'is_mendadak' => true,
            'alasan_mendadak' => 'Tanggal akad dimajukan keluarga.',
        ]);

        $response = $this->actingAs($hrd)->get(route('laporan.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('pengajuans.data.0.alasan', 'Pernikahan sendiri')
            ->where('pengajuans.data.0.alasan_cuti.nama_alasan', 'Menikah')
            ->where('pengajuans.data.0.is_mendadak', true)
            ->where('pengajuans.data.0.alasan_mendadak', 'Tanggal akad dimajukan keluarga.')
        );
    }

    public function test_karyawan_cannot_access_laporan_page(): void
    {
        $karyawan = $this->karyawanUser('karyawan');

        $response = $this->actingAs($karyawan)->get(route('laporan.index'));

        $response->assertForbidden();
    }

    public function test_export_excel_colors_the_status_column_by_status(): void
    {
        $hrd = $this->karyawanUser('hrd');
        PengajuanCuti::factory()->disetujui()->create();

        $response = $this->actingAs($hrd)->get(route('laporan.export.excel'));

        $response->assertOk();
        $sheet = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();

        $this->assertSame('FF4F46E5', $sheet->getStyle('A1')->getFill()->getStartColor()->getARGB());
        $this->assertSame('FFD1FAE5', $sheet->getStyle('G2')->getFill()->getStartColor()->getARGB());
        $this->assertSame('FF065F46', $sheet->getStyle('G2')->getFont()->getColor()->getARGB());
    }

    public function test_export_excel_includes_alasan_columns(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $alasanCuti = AlasanCuti::factory()->create(['nama_alasan' => 'Menikah']);
        PengajuanCuti::factory()->create([
            'jenis_cuti_id' => $alasanCuti->jenis_cuti_id,
            'alasan_cuti_id' => $alasanCuti->id,
            'alasan' => 'Pernikahan sendiri',
            'is_mendadak' => true,
            'alasan_mendadak' => 'Tanggal akad dimajukan keluarga.',
        ]);

        $response = $this->actingAs($hrd)->get(route('laporan.export.excel'));

        $response->assertOk();
        $sheet = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();

        $this->assertSame(
            ['Sub Alasan', 'Alasan', 'Mendadak', 'Alasan Mendadak'],
            $sheet->rangeToArray('I1:L1')[0],
        );
        $this->assertSame(
            ['Menikah', 'Pernikahan sendiri', 'Ya', 'Tanggal akad dimajukan keluarga.'],
            $sheet->rangeToArray('I2:L2')[0],
        );
    }

    public function test_pdf_view_shows_alasan_sub_alasan_and_alasan_mendadak(): void
    {
        $alasanCuti = AlasanCuti::factory()->create(['nama_alasan' => 'Menikah']);
        PengajuanCuti::factory()->create([
            'jenis_cuti_id' => $alasanCuti->jenis_cuti_id,
            'alasan_cuti_id' => $alasanCuti->id,
            'alasan' => 'Pernikahan sendiri',
            'is_mendadak' => true,
            'alasan_mendadak' => 'Tanggal akad dimajukan keluarga.',
        ]);

        $view = $this->view('laporan.cuti-pdf', [
            'pengajuans' => PengajuanCuti::query()->with(['karyawan.departemen', 'jenisCuti', 'alasanCuti'])->get(),
            'filters' => [],
        ]);

        $view->assertSeeInOrder(['Menikah', 'Pernikahan sendiri', 'Mendadak:', 'Tanggal akad dimajukan keluarga.']);
    }

    public function test_hrd_can_export_laporan_cuti_as_pdf(): void
    {
        $hrd = $this->karyawanUser('hrd');
        PengajuanCuti::factory()->create(['is_mendadak' => true, 'alasan_mendadak' => 'Sakit mendadak.']);

        $response = $this->actingAs($hrd)->get(route('laporan.export.pdf'));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
    }
}
