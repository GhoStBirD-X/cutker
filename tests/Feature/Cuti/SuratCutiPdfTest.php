<?php

namespace Tests\Feature\Cuti;

use App\Enums\StatusApproval;
use App\Enums\StatusPengajuan;
use App\Models\Approval;
use App\Models\Departemen;
use App\Models\Jabatan;
use App\Models\JenisCuti;
use App\Models\PengajuanCuti;
use App\Services\ApprovalService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithKaryawan;
use Tests\TestCase;

class SuratCutiPdfTest extends TestCase
{
    use InteractsWithKaryawan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_karyawan_can_view_and_download_surat_cuti_pdf_when_approved(): void
    {
        $departemen = Departemen::factory()->create(['nama_departemen' => 'Produksi']);
        $jabatan = Jabatan::factory()->create(['nama_jabatan' => 'Operator']);
        $karyawan = $this->karyawanUser('karyawan', [
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);
        $kabag = $this->karyawanUser('kepala_bagian', [
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);
        $hrd = $this->karyawanUser('hrd', [
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);
        $manager = $this->karyawanUser('manager', [
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);

        $jenis = JenisCuti::factory()->create(['nama_jenis' => 'Cuti Tahunan']);
        $pengajuan = PengajuanCuti::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'jenis_cuti_id' => $jenis->id,
            'status' => StatusPengajuan::Disetujui,
            'alasan' => 'Acara keluarga',
        ]);

        foreach ([
            [ApprovalService::LEVEL_KEPALA_BAGIAN, $kabag->karyawan->id],
            [ApprovalService::LEVEL_HRD, $hrd->karyawan->id],
            [ApprovalService::LEVEL_MANAGER, $manager->karyawan->id],
        ] as [$level, $approverId]) {
            Approval::factory()->create([
                'pengajuan_cuti_id' => $pengajuan->id,
                'approver_id' => $approverId,
                'level' => $level,
                'status' => StatusApproval::Disetujui,
                'tanggal_approval' => now(),
            ]);
        }

        // Stream inline PDF
        $response = $this->actingAs($karyawan)
            ->get(route('cuti.surat', $pengajuan))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $this->assertStringContainsString('inline;', (string) $response->headers->get('content-disposition'));

        // Download mode
        $download = $this->actingAs($karyawan)
            ->get(route('cuti.surat', ['pengajuan' => $pengajuan, 'download' => 1]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertStringContainsString('attachment;', (string) $download->headers->get('content-disposition'));
    }

    public function test_surat_cuti_cannot_be_printed_before_approved(): void
    {
        $karyawan = $this->karyawanUser('karyawan');
        $jenis = JenisCuti::factory()->create();

        foreach ([
            StatusPengajuan::Pending,
            StatusPengajuan::Ditolak,
            StatusPengajuan::Dibatalkan,
            StatusPengajuan::Ditampung,
        ] as $status) {
            $pengajuan = PengajuanCuti::factory()->create([
                'karyawan_id' => $karyawan->karyawan->id,
                'jenis_cuti_id' => $jenis->id,
                'status' => $status,
            ]);

            $this->actingAs($karyawan)
                ->get(route('cuti.surat', $pengajuan))
                ->assertForbidden();
        }
    }

    public function test_authorization_for_surat_cuti_matches_policy_including_unlinked_admin(): void
    {
        $departemen = Departemen::factory()->create();
        $jabatan = Jabatan::factory()->create();

        $pemilik = $this->karyawanUser('karyawan', [
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);
        $karyawanLain = $this->karyawanUser('karyawan', [
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);
        $kabagSama = $this->karyawanUser('kepala_bagian', [
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);
        $hrd = $this->karyawanUser('hrd', [
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);
        $unlinkedAdmin = $this->unlinkedUser('admin');

        $pengajuan = PengajuanCuti::factory()->create([
            'karyawan_id' => $pemilik->karyawan->id,
            'status' => StatusPengajuan::Disetujui,
        ]);

        $this->actingAs($karyawanLain)
            ->get(route('cuti.surat', $pengajuan))
            ->assertForbidden();

        foreach ([$kabagSama, $hrd, $unlinkedAdmin] as $user) {
            $this->actingAs($user)
                ->get(route('cuti.surat', $pengajuan))
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');
        }
    }

    public function test_surat_cuti_blade_view_includes_system_generated_approval_notice_and_approvers(): void
    {
        $departemen = Departemen::factory()->create(['nama_departemen' => 'Produksi']);
        $jabatan = Jabatan::factory()->create(['nama_jabatan' => 'Operator']);
        $karyawan = $this->karyawanUser('karyawan', [
            'nama' => 'Budi Santoso',
            'nip' => 'K-101',
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);
        $manager = $this->karyawanUser('manager', [
            'nama' => 'Hendra Wijaya',
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);

        $jenis = JenisCuti::factory()->create(['nama_jenis' => 'Cuti Tahunan']);
        $pengajuan = PengajuanCuti::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'jenis_cuti_id' => $jenis->id,
            'status' => StatusPengajuan::Disetujui,
            'alasan' => 'Keperluan pribadi',
        ]);

        Approval::factory()->create([
            'pengajuan_cuti_id' => $pengajuan->id,
            'approver_id' => $manager->karyawan->id,
            'level' => ApprovalService::LEVEL_MANAGER,
            'status' => StatusApproval::Disetujui,
            'tanggal_approval' => now(),
            'catatan' => 'Disetujui sesuai jadwal',
        ]);

        $pengajuan->load(['karyawan.departemen', 'karyawan.jabatan', 'jenisCuti', 'alasanCuti', 'approvals.approver']);

        $html = view('cuti.surat-pdf', [
            'pengajuan' => $pengajuan,
            'saldoAktif' => null,
            'nomorSurat' => 'SIC/2026/12/0001',
            'logoDataUri' => null,
            'dicetakPada' => now(),
        ])->render();

        $this->assertStringContainsString('SURAT IZIN CUTI', $html);
        $this->assertStringContainsString('SIC/2026/12/0001', $html);
        $this->assertStringContainsString('Budi Santoso', $html);
        $this->assertStringContainsString('Hendra Wijaya', $html);
        $this->assertStringContainsString('All approvals are electronically generated and verified by the system', $html);
    }

    public function test_approver_can_view_processed_approvals_in_riwayat_tab(): void
    {
        $departemen = Departemen::factory()->create();
        $jabatan = Jabatan::factory()->create();
        $kabag = $this->karyawanUser('kepala_bagian', [
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);
        $karyawanA = $this->karyawanUser('karyawan', [
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);
        $karyawanB = $this->karyawanUser('karyawan', [
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);

        $pengajuanPending = PengajuanCuti::factory()->create([
            'karyawan_id' => $karyawanA->karyawan->id,
            'status' => StatusPengajuan::Pending,
        ]);
        $pengajuanDisetujui = PengajuanCuti::factory()->create([
            'karyawan_id' => $karyawanB->karyawan->id,
            'status' => StatusPengajuan::Disetujui,
        ]);

        $approvalPending = Approval::factory()->create([
            'pengajuan_cuti_id' => $pengajuanPending->id,
            'approver_id' => $kabag->karyawan->id,
            'level' => ApprovalService::LEVEL_KEPALA_BAGIAN,
            'status' => StatusApproval::Pending,
        ]);
        $approvalRiwayat = Approval::factory()->create([
            'pengajuan_cuti_id' => $pengajuanDisetujui->id,
            'approver_id' => $kabag->karyawan->id,
            'level' => ApprovalService::LEVEL_KEPALA_BAGIAN,
            'status' => StatusApproval::Disetujui,
            'tanggal_approval' => now(),
        ]);

        // Default tab: hanya pending
        $this->actingAs($kabag)
            ->get(route('approval.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.tab', 'pending')
                ->where('counts.pending', 1)
                ->where('counts.riwayat', 1)
                ->has('approvals.data', 1)
                ->where('approvals.data.0.id', $approvalPending->id),
            );

        // Tab riwayat: menampilkan yang sudah diproses
        $this->actingAs($kabag)
            ->get(route('approval.index', ['tab' => 'riwayat']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.tab', 'riwayat')
                ->where('counts.pending', 1)
                ->where('counts.riwayat', 1)
                ->has('approvals.data', 1)
                ->where('approvals.data.0.id', $approvalRiwayat->id),
            );
    }
}
