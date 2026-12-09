<?php

namespace App\Http\Controllers\Laporan;

use App\Enums\StatusApproval;
use App\Enums\StatusPengajuan;
use App\Exports\PengajuanCutiExport;
use App\Http\Controllers\Concerns\HasPerPage;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\Departemen;
use App\Models\JadwalShift;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\PengajuanCuti;
use App\Services\ApprovalService;
use App\Services\LemburService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LaporanCutiController extends Controller
{
    use HasPerPage;

    public function __construct(public LemburService $lemburService) {}

    public function index(Request $request): Response
    {
        $pengajuans = $this->filteredQuery($request)
            ->latest('tanggal_pengajuan')
            ->paginate($this->resolvePerPage($request, 15))
            ->withQueryString();

        return Inertia::render('laporan/index', [
            'pengajuans' => $pengajuans,
            'cutiSummary' => $this->cutiSummary($request),
            'lemburSummary' => $this->lemburSummary($request),
            'departemens' => Departemen::all(),
            'karyawans' => Karyawan::query()->orderBy('nama')->get(['id', 'nama']),
            'jenisCutis' => JenisCuti::query()->orderBy('nama_jenis')->get(['id', 'nama_jenis']),
            'filters' => $this->filters($request),
        ]);
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        $nama = 'laporan-cuti-'.now()->format('Y-m-d').'.xlsx';

        return Excel::download(new PengajuanCutiExport($this->filteredQuery($request)), $nama);
    }

    public function exportPdf(Request $request): HttpResponse
    {
        $pengajuans = $this->filteredQuery($request)->latest('tanggal_pengajuan')->get();

        $pdf = Pdf::loadView('laporan.cuti-pdf', [
            'pengajuans' => $pengajuans,
            'filters' => $this->filters($request),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('laporan-cuti-'.now()->format('Y-m-d').'.pdf');
    }

    /**
     * Cakupan filter dasar (departemen, karyawan, jenis cuti, rentang tanggal)
     * tanpa filter status/tahap approval agar ringkasan antrean per status dan
     * level tetap konsisten saat berpindah tab/filter cepat.
     *
     * @return Builder<PengajuanCuti>
     */
    protected function baseQuery(Request $request): Builder
    {
        $filters = $this->filters($request);

        return PengajuanCuti::query()
            ->when($filters['departemen_id'], fn ($query) => $query->whereHas('karyawan', fn ($q) => $q->where('departemen_id', $filters['departemen_id'])))
            ->when($filters['karyawan_id'], fn ($query) => $query->where('karyawan_id', $filters['karyawan_id']))
            ->when($filters['jenis_cuti_id'], fn ($query) => $query->where('jenis_cuti_id', $filters['jenis_cuti_id']))
            ->when($filters['dari'], fn ($query) => $query->whereDate('tanggal_mulai', '>=', $filters['dari']))
            ->when($filters['sampai'], fn ($query) => $query->whereDate('tanggal_selesai', '<=', $filters['sampai']));
    }

    /**
     * @return Builder<PengajuanCuti>
     */
    protected function filteredQuery(Request $request): Builder
    {
        $filters = $this->filters($request);

        return $this->baseQuery($request)
            ->with([
                'karyawan.departemen',
                'jenisCuti',
                'alasanCuti',
                'approvals' => fn ($query) => $query->orderBy('level')->with('approver:id,nama'),
            ])
            ->when(
                $filters['status'] === 'non_pending',
                fn ($query) => $query->where('status', '!=', StatusPengajuan::Pending),
            )
            ->when(
                $filters['status'] !== null && $filters['status'] !== 'non_pending',
                fn ($query) => $query->where('status', $filters['status']),
            )
            ->when(
                $filters['approval_level'],
                fn ($query) => $query
                    ->where('status', StatusPengajuan::Pending)
                    ->whereHas('approvals', fn ($q) => $q
                        ->where('status', StatusApproval::Pending)
                        ->where('level', $filters['approval_level'])
                    ),
            );
    }

    /**
     * Ringkasan status pengajuan & jumlah yang sedang menunggu di setiap tahap
     * approval agar HRD/Admin/Manager bisa langsung melihat siapa yang perlu
     * mengecek website.
     *
     * @return array{
     *     total: int,
     *     pending: int,
     *     non_pending: int,
     *     disetujui: int,
     *     ditolak: int,
     *     pending_per_level: array{1: int, 2: int, 3: int}
     * }
     */
    protected function cutiSummary(Request $request): array
    {
        $base = $this->baseQuery($request);

        $statusCounts = (clone $base)
            ->selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');

        $total = (int) $statusCounts->sum();
        $pending = (int) ($statusCounts[StatusPengajuan::Pending->value] ?? 0);
        $disetujui = (int) ($statusCounts[StatusPengajuan::Disetujui->value] ?? 0);
        $ditolak = (int) ($statusCounts[StatusPengajuan::Ditolak->value] ?? 0);

        $pendingIds = (clone $base)
            ->where('status', StatusPengajuan::Pending)
            ->select('id');

        $levelCounts = Approval::query()
            ->whereIn('pengajuan_cuti_id', $pendingIds)
            ->where('status', StatusApproval::Pending)
            ->selectRaw('level, COUNT(DISTINCT pengajuan_cuti_id) as jumlah')
            ->groupBy('level')
            ->pluck('jumlah', 'level');

        return [
            'total' => $total,
            'pending' => $pending,
            'non_pending' => $total - $pending,
            'disetujui' => $disetujui,
            'ditolak' => $ditolak,
            'pending_per_level' => [
                ApprovalService::LEVEL_KEPALA_BAGIAN => (int) ($levelCounts[ApprovalService::LEVEL_KEPALA_BAGIAN] ?? 0),
                ApprovalService::LEVEL_HRD => (int) ($levelCounts[ApprovalService::LEVEL_HRD] ?? 0),
                ApprovalService::LEVEL_MANAGER => (int) ($levelCounts[ApprovalService::LEVEL_MANAGER] ?? 0),
            ],
        ];
    }

    /**
     * Total jam lembur dan poin TUL (PP 35/2021) per karyawan pada periode &
     * departemen yang sama dengan filter laporan cuti.
     *
     * @return Collection<int, array{
     *     karyawan_id: int,
     *     nama: string,
     *     departemen: string,
     *     total_jam_lembur: float,
     *     total_poin_tul: float,
     *     jam_hari_kerja: float,
     *     poin_tul_hari_kerja: float,
     *     jam_hari_libur: float,
     *     poin_tul_hari_libur: float,
     *     jumlah_hari_lembur: int,
     *     jumlah_berhak_makan: int,
     *     melebihi_batas_harian: bool,
     *     melebihi_batas_mingguan: bool
     * }>
     */
    protected function lemburSummary(Request $request): Collection
    {
        $filters = $this->filters($request);

        $jadwals = JadwalShift::query()
            ->with('karyawan.departemen')
            ->whereNotNull('karyawan_id')
            ->whereNotNull('jam_lembur')
            ->where('jam_lembur', '>', 0)
            ->when($filters['departemen_id'], fn ($query) => $query->whereHas('karyawan', fn ($q) => $q->where('departemen_id', $filters['departemen_id'])))
            ->when($filters['karyawan_id'], fn ($query) => $query->where('karyawan_id', $filters['karyawan_id']))
            ->when($filters['dari'], fn ($query) => $query->whereDate('tanggal', '>=', $filters['dari']))
            ->when($filters['sampai'], fn ($query) => $query->whereDate('tanggal', '<=', $filters['sampai']))
            ->get();

        $lemburs = Lembur::query()
            ->with('karyawan.departemen')
            ->when($filters['departemen_id'], fn ($query) => $query->whereHas('karyawan', fn ($q) => $q->where('departemen_id', $filters['departemen_id'])))
            ->when($filters['karyawan_id'], fn ($query) => $query->where('karyawan_id', $filters['karyawan_id']))
            ->when($filters['dari'], fn ($query) => $query->whereDate('tanggal', '>=', $filters['dari']))
            ->when($filters['sampai'], fn ($query) => $query->whereDate('tanggal', '<=', $filters['sampai']))
            ->get();

        if ($jadwals->isEmpty() && $lemburs->isEmpty()) {
            return collect();
        }

        $semuaTanggal = $jadwals->pluck('tanggal')->merge($lemburs->pluck('tanggal'));
        $tanggalLibur = $this->lemburService->tanggalLiburDalamRentang(
            $semuaTanggal->min(),
            $semuaTanggal->max(),
        );

        $jadwalsByKaryawan = $jadwals->groupBy('karyawan_id');
        $lembursByKaryawan = $lemburs->groupBy('karyawan_id');

        $karyawanIds = $jadwalsByKaryawan->keys()
            ->merge($lembursByKaryawan->keys())
            ->unique();

        return $karyawanIds
            ->map(function ($karyawanId) use ($jadwalsByKaryawan, $lembursByKaryawan, $tanggalLibur): ?array {
                $jadwalKaryawan = $jadwalsByKaryawan->get($karyawanId, collect());
                $lemburKaryawan = $lembursByKaryawan->get($karyawanId, collect());
                $pertama = $lemburKaryawan->first() ?? $jadwalKaryawan->first();

                if (! $pertama) {
                    return null;
                }

                $karyawan = $pertama->karyawan;

                $ringkasan = $this->lemburService->ringkasKaryawanHarian(
                    $karyawan,
                    $jadwalKaryawan,
                    $lemburKaryawan,
                    $tanggalLibur,
                );

                return $ringkasan['total_jam_lembur'] > 0.0 ? $ringkasan : null;
            })
            ->filter()
            ->sortBy('nama')
            ->values();
    }

    /**
     * @return array{
     *     departemen_id: int|null,
     *     karyawan_id: int|null,
     *     jenis_cuti_id: int|null,
     *     status: string|null,
     *     approval_level: int|null,
     *     dari: string|null,
     *     sampai: string|null
     * }
     */
    protected function filters(Request $request): array
    {
        $status = $request->string('status')->toString() ?: null;
        $validStatuses = array_merge(
            array_map(fn (StatusPengajuan $case): string => $case->value, StatusPengajuan::cases()),
            ['non_pending'],
        );

        if ($status !== null && ! in_array($status, $validStatuses, true)) {
            $status = null;
        }

        $approvalLevel = $request->integer('approval_level') ?: null;
        $validLevels = [
            ApprovalService::LEVEL_KEPALA_BAGIAN,
            ApprovalService::LEVEL_HRD,
            ApprovalService::LEVEL_MANAGER,
        ];

        if ($approvalLevel !== null && ! in_array($approvalLevel, $validLevels, true)) {
            $approvalLevel = null;
        }

        return [
            'departemen_id' => $request->integer('departemen_id') ?: null,
            'karyawan_id' => $request->integer('karyawan_id') ?: null,
            'jenis_cuti_id' => $request->integer('jenis_cuti_id') ?: null,
            'status' => $status,
            'approval_level' => $approvalLevel,
            'dari' => $request->string('dari')->toString() ?: null,
            'sampai' => $request->string('sampai')->toString() ?: null,
        ];
    }
}
