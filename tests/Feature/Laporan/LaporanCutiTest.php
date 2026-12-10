<?php

namespace Tests\Feature\Laporan;

use App\Enums\StatusApproval;
use App\Enums\StatusPengajuan;
use App\Models\AlasanCuti;
use App\Models\Approval;
use App\Models\Departemen;
use App\Models\HariLibur;
use App\Models\Jabatan;
use App\Models\JadwalShift;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\PengajuanCuti;
use App\Models\Shift;
use App\Services\ApprovalService;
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

    public function test_status_filter_supports_pending_non_pending_and_specific_status(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = Karyawan::factory()->create([
            'departemen_id' => $hrd->karyawan->departemen_id,
            'jabatan_id' => $hrd->karyawan->jabatan_id,
        ]);
        $jenisCuti = JenisCuti::factory()->create();

        $pending = PengajuanCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'status' => StatusPengajuan::Pending,
        ]);
        $disetujui = PengajuanCuti::factory()->disetujui()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
        ]);
        $ditolak = PengajuanCuti::factory()->ditolak()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
        ]);

        // Filter hanya pending
        $this->actingAs($hrd)
            ->get(route('laporan.index', ['status' => 'pending']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('pengajuans.data', 1)
                ->where('pengajuans.data.0.id', $pending->id)
                ->where('cutiSummary.total', 3)
                ->where('cutiSummary.pending', 1)
                ->where('cutiSummary.non_pending', 2)
                ->where('cutiSummary.disetujui', 1)
                ->where('cutiSummary.ditolak', 1)
            );

        // Filter tidak pending (sudah diproses)
        $this->actingAs($hrd)
            ->get(route('laporan.index', ['status' => 'non_pending']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('pengajuans.data', 2)
                ->where('pengajuans.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$disetujui->id, $ditolak->id])->sort()->values()->all())
            );

        // Filter status spesifik disetujui
        $this->actingAs($hrd)
            ->get(route('laporan.index', ['status' => 'disetujui']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('pengajuans.data', 1)
                ->where('pengajuans.data.0.id', $disetujui->id)
            );
    }

    public function test_approval_level_filter_and_summary_show_current_pending_stage(): void
    {
        $departemen = Departemen::factory()->create();
        $jabatan = Jabatan::factory()->create();
        $jenisCuti = JenisCuti::factory()->create();

        $hrd = $this->karyawanUser('hrd', ['departemen_id' => $departemen->id, 'jabatan_id' => $jabatan->id]);
        $kabag = $this->karyawanUser('kepala_bagian', [
            'nama' => 'Pak Budi Kabag',
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ])->karyawan;
        $manager = $this->karyawanUser('manager', ['departemen_id' => $departemen->id, 'jabatan_id' => $jabatan->id])->karyawan;
        $karyawan = Karyawan::factory()->create(['departemen_id' => $departemen->id, 'jabatan_id' => $jabatan->id]);

        $menungguKabag = PengajuanCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'status' => StatusPengajuan::Pending,
        ]);
        Approval::factory()->create([
            'pengajuan_cuti_id' => $menungguKabag->id,
            'approver_id' => $kabag->id,
            'level' => ApprovalService::LEVEL_KEPALA_BAGIAN,
            'status' => StatusApproval::Pending,
        ]);

        $menungguHrd = PengajuanCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'status' => StatusPengajuan::Pending,
        ]);
        Approval::factory()->create([
            'pengajuan_cuti_id' => $menungguHrd->id,
            'approver_id' => $kabag->id,
            'level' => ApprovalService::LEVEL_KEPALA_BAGIAN,
            'status' => StatusApproval::Disetujui,
            'tanggal_approval' => now(),
        ]);
        Approval::factory()->create([
            'pengajuan_cuti_id' => $menungguHrd->id,
            'approver_id' => $hrd->karyawan->id,
            'level' => ApprovalService::LEVEL_HRD,
            'status' => StatusApproval::Pending,
        ]);

        $menungguManager = PengajuanCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'status' => StatusPengajuan::Pending,
        ]);
        Approval::factory()->create([
            'pengajuan_cuti_id' => $menungguManager->id,
            'approver_id' => $kabag->id,
            'level' => ApprovalService::LEVEL_KEPALA_BAGIAN,
            'status' => StatusApproval::Disetujui,
            'tanggal_approval' => now(),
        ]);
        Approval::factory()->create([
            'pengajuan_cuti_id' => $menungguManager->id,
            'approver_id' => $hrd->karyawan->id,
            'level' => ApprovalService::LEVEL_HRD,
            'status' => StatusApproval::Disetujui,
            'tanggal_approval' => now(),
        ]);
        Approval::factory()->create([
            'pengajuan_cuti_id' => $menungguManager->id,
            'approver_id' => $manager->id,
            'level' => ApprovalService::LEVEL_MANAGER,
            'status' => StatusApproval::Pending,
        ]);

        // Filter menunggu Kepala Bagian + verifikasi eager-loaded approvals & ringkasan per level
        $this->actingAs($hrd)
            ->get(route('laporan.index', ['approval_level' => ApprovalService::LEVEL_KEPALA_BAGIAN]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('pengajuans.data', 1)
                ->where('pengajuans.data.0.id', $menungguKabag->id)
                ->where('pengajuans.data.0.approvals.0.level', ApprovalService::LEVEL_KEPALA_BAGIAN)
                ->where('pengajuans.data.0.approvals.0.status', StatusApproval::Pending->value)
                ->where('pengajuans.data.0.approvals.0.approver.nama', 'Pak Budi Kabag')
                ->where('cutiSummary.pending_per_level.1', 1)
                ->where('cutiSummary.pending_per_level.2', 1)
                ->where('cutiSummary.pending_per_level.3', 1)
            );

        // Filter menunggu HRD
        $this->actingAs($hrd)
            ->get(route('laporan.index', ['approval_level' => ApprovalService::LEVEL_HRD]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('pengajuans.data', 1)
                ->where('pengajuans.data.0.id', $menungguHrd->id)
                ->has('pengajuans.data.0.approvals', 2)
            );

        // Filter menunggu Manager
        $this->actingAs($hrd)
            ->get(route('laporan.index', ['approval_level' => ApprovalService::LEVEL_MANAGER]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('pengajuans.data', 1)
                ->where('pengajuans.data.0.id', $menungguManager->id)
                ->has('pengajuans.data.0.approvals', 3)
            );
    }

    public function test_exports_include_tahap_approval_and_respect_status_filter(): void
    {
        $departemen = Departemen::factory()->create();
        $jabatan = Jabatan::factory()->create();
        $jenisCuti = JenisCuti::factory()->create();

        $hrd = $this->karyawanUser('hrd', ['departemen_id' => $departemen->id, 'jabatan_id' => $jabatan->id]);
        $kabag = $this->karyawanUser('kepala_bagian', [
            'nama' => 'Ibu Sari Kabag',
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ])->karyawan;
        $karyawan = Karyawan::factory()->create(['departemen_id' => $departemen->id, 'jabatan_id' => $jabatan->id]);

        $pending = PengajuanCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'status' => StatusPengajuan::Pending,
        ]);
        Approval::factory()->create([
            'pengajuan_cuti_id' => $pending->id,
            'approver_id' => $kabag->id,
            'level' => ApprovalService::LEVEL_KEPALA_BAGIAN,
            'status' => StatusApproval::Pending,
        ]);

        PengajuanCuti::factory()->disetujui()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
        ]);

        $response = $this->actingAs($hrd)->get(route('laporan.export.excel', [
            'status' => 'pending',
            'approval_level' => ApprovalService::LEVEL_KEPALA_BAGIAN,
        ]));

        $response->assertOk();
        $sheet = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();

        $this->assertSame('Tahap Approval', $sheet->getCell('M1')->getValue());
        $this->assertSame('Menunggu Kepala Bagian (Ibu Sari Kabag)', $sheet->getCell('M2')->getValue());
        $this->assertSame(2, $sheet->getHighestRow());

        $view = $this->view('laporan.cuti-pdf', [
            'pengajuans' => PengajuanCuti::query()
                ->whereKey($pending->id)
                ->with(['karyawan.departemen', 'jenisCuti', 'alasanCuti', 'approvals.approver'])
                ->get(),
            'filters' => [
                'status' => 'pending',
                'approval_level' => ApprovalService::LEVEL_KEPALA_BAGIAN,
            ],
        ]);

        $view->assertSee('Tahap Approval');
        $view->assertSee('Menunggu Kepala Bagian (Ibu Sari Kabag)');
    }

    public function test_laporan_tul_mendukung_mode_periode_21_20_dan_rincian_harian(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = Karyawan::factory()->create(['nama' => 'Budi Lembur']);
        $shift = Shift::factory()->create();

        // Dalam periode 21 Nov – 20 Des 2026 (hari kerja: 2 jam = 3.5 TUL)
        Lembur::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-11-25',
            'shift_id' => $shift->id,
            'jam_lembur' => 2,
        ]);
        // Di luar periode
        Lembur::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-22',
            'shift_id' => $shift->id,
            'jam_lembur' => 4,
        ]);

        $this->actingAs($hrd)
            ->get(route('laporan.index', [
                'mode_periode' => 'periode_21_20',
                'periode_bulan' => 12,
                'periode_tahun' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.mode_periode', 'periode_21_20')
                ->where('filters.dari', '2026-11-21')
                ->where('filters.sampai', '2026-12-20')
                ->has('daftarTanggalTul', 30)
                ->has('lemburSummary', 1)
                ->where('lemburSummary.0.total_poin_tul', 3.5)
                ->where('lemburSummary.0.harian.2026-11-25.tul', 3.5)
            );
    }
}
