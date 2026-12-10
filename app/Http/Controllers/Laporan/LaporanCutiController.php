<?php

namespace App\Http\Controllers\Laporan;

use App\Enums\StatusApproval;
use App\Enums\StatusPengajuan;
use App\Exports\PengajuanCutiExport;
use App\Http\Controllers\Concerns\HasPerPage;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\Departemen;
use App\Models\HariLibur;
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
use Illuminate\Support\Carbon;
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

        $filters = $this->filters($request);

        return Inertia::render('laporan/index', [
            'pengajuans' => $pengajuans,
            'cutiSummary' => $this->cutiSummary($request),
            'lemburSummary' => $this->lemburSummary($request),
            'daftarTanggalTul' => $this->daftarTanggalPeriode($filters),
            'departemens' => Departemen::all(),
            'karyawans' => Karyawan::query()->orderBy('nama')->get(['id', 'nama']),
            'jenisCutis' => JenisCuti::query()->orderBy('nama_jenis')->get(['id', 'nama_jenis']),
            'filters' => $filters,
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
     *     nip: string,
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
     *     melebihi_batas_mingguan: bool,
     *     harian: array<string, array{jam: float, tul: float, is_libur: bool}>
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
            ->sort(fn (array $a, array $b): int => strnatcasecmp($a['nip'], $b['nip']))
            ->values();
    }

    /**
     * @return array{
     *     departemen_id: int|null,
     *     karyawan_id: int|null,
     *     jenis_cuti_id: int|null,
     *     status: string|null,
     *     approval_level: int|null,
     *     mode_periode: string,
     *     periode_bulan: int,
     *     periode_tahun: int,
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

        $modeInput = $request->string('mode_periode')->toString();
        $modePeriode = in_array($modeInput, ['bulanan', 'periode_21_20', 'custom'], true)
            ? $modeInput
            : 'custom';

        $sekarang = today();
        $defaultBulan = $modePeriode === 'periode_21_20' && $sekarang->day >= 21
            ? $sekarang->copy()->addMonth()->month
            : $sekarang->month;
        $defaultTahun = $modePeriode === 'periode_21_20' && $sekarang->day >= 21
            ? $sekarang->copy()->addMonth()->year
            : $sekarang->year;

        $periodeBulan = $request->integer('periode_bulan', $defaultBulan);
        if ($periodeBulan < 1 || $periodeBulan > 12) {
            $periodeBulan = $defaultBulan;
        }

        $periodeTahun = $request->integer('periode_tahun', $defaultTahun);
        if ($periodeTahun < 2000 || $periodeTahun > 2100) {
            $periodeTahun = $defaultTahun;
        }

        if ($modePeriode === 'bulanan') {
            $awal = Carbon::create($periodeTahun, $periodeBulan, 1);
            $dari = $awal->toDateString();
            $sampai = $awal->copy()->endOfMonth()->toDateString();
        } elseif ($modePeriode === 'periode_21_20') {
            $tutup = Carbon::create($periodeTahun, $periodeBulan, 20);
            $buka = Carbon::create($periodeTahun, $periodeBulan, 1)->subMonth()->setDay(21);
            $dari = $buka->toDateString();
            $sampai = $tutup->toDateString();
        } else {
            $dari = $request->string('dari')->toString() ?: null;
            $sampai = $request->string('sampai')->toString() ?: null;
        }

        return [
            'departemen_id' => $request->integer('departemen_id') ?: null,
            'karyawan_id' => $request->integer('karyawan_id') ?: null,
            'jenis_cuti_id' => $request->integer('jenis_cuti_id') ?: null,
            'status' => $status,
            'approval_level' => $approvalLevel,
            'mode_periode' => $modePeriode,
            'periode_bulan' => $periodeBulan,
            'periode_tahun' => $periodeTahun,
            'dari' => $dari,
            'sampai' => $sampai,
        ];
    }

    /**
     * Daftar kolom tanggal untuk matriks monitoring TUL bila periode
     * (bulanan / 21–20 / rentang <= 45 hari) sedang dipilih.
     *
     * @param  array{dari: string|null, sampai: string|null}  $filters
     * @return list<array{tanggal: string, angka: string, hari: string, bulan_singkat: string, is_weekend: bool, is_libur: bool}>
     */
    protected function daftarTanggalPeriode(array $filters): array
    {
        if ($filters['dari'] === null || $filters['sampai'] === null) {
            return [];
        }

        $awal = Carbon::parse($filters['dari']);
        $akhir = Carbon::parse($filters['sampai']);

        if ($awal->greaterThan($akhir) || $awal->diffInDays($akhir) > 45) {
            return [];
        }

        $liburSet = HariLibur::query()
            ->whereBetween('tanggal', [$filters['dari'], $filters['sampai']])
            ->pluck('tanggal')
            ->map(fn (mixed $t): string => Carbon::parse((string) $t)->toDateString())
            ->flip();

        $namaHari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        $namaBulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        $daftar = [];
        $cursor = $awal->copy();
        while ($cursor->lessThanOrEqualTo($akhir)) {
            $tgl = $cursor->toDateString();
            $daftar[] = [
                'tanggal' => $tgl,
                'angka' => $cursor->format('d'),
                'hari' => $namaHari[$cursor->dayOfWeek],
                'bulan_singkat' => $namaBulan[$cursor->month],
                'is_weekend' => $cursor->isWeekend(),
                'is_libur' => $liburSet->has($tgl),
            ];
            $cursor = $cursor->addDay();
        }

        return $daftar;
    }
}
