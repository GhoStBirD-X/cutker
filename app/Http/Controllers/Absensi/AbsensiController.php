<?php

namespace App\Http\Controllers\Absensi;

use App\Enums\MerekMesinAbsensi;
use App\Enums\StatusAbsensi;
use App\Exports\AbsensiExport;
use App\Http\Controllers\Concerns\HasPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Absensi\SinkronkanAbsensiRequest;
use App\Models\Absensi;
use App\Models\Departemen;
use App\Models\ImportAbsensi;
use App\Models\Karyawan;
use App\Models\PemetaanAbsensiKaryawan;
use App\Models\User;
use App\Services\Absensi\AbsensiRekonsiliasiService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AbsensiController extends Controller
{
    use HasPerPage;

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $bisaKelola = $user->hasAnyRole(['hrd', 'admin']);
        $departemenTerkunciId = $this->departemenTerkunciUntuk($user);
        $filters = $this->filters($request, $departemenTerkunciId);

        $absensis = $this->filteredQuery($filters)
            ->with([
                'karyawan.departemen:id,nama_departemen',
                'shift:id,nama_shift,jam_mulai,jam_selesai,jam_selesai_jumat',
                'pengajuanCuti:id,jenis_cuti_id,status,tanggal_mulai,tanggal_selesai,cuti_massal_id',
                'pengajuanCuti.jenisCuti:id,nama_jenis',
            ])
            ->orderByDesc('tanggal')
            ->orderBy('karyawan_id')
            ->paginate($this->resolvePerPage($request, 20))
            ->withQueryString();

        $departemens = Departemen::query()
            ->when($departemenTerkunciId, fn (Builder $q) => $q->whereKey($departemenTerkunciId))
            ->orderBy('nama_departemen')
            ->get(['id', 'nama_departemen', 'kode']);

        $karyawans = Karyawan::query()
            ->when($departemenTerkunciId, fn (Builder $q) => $q->where('departemen_id', $departemenTerkunciId))
            ->orderBy('nama')
            ->get(['id', 'nip', 'pin_absensi', 'nama', 'departemen_id']);

        $riwayatImport = ImportAbsensi::query()
            ->with('diimporOleh:id,name')
            ->latest()
            ->limit(25)
            ->get();

        $pemetaanTersimpan = $bisaKelola
            ? PemetaanAbsensiKaryawan::query()
                ->with(['karyawan:id,nip,nama', 'dibuatOleh:id,name'])
                ->latest()
                ->limit(100)
                ->get()
            : collect();

        return Inertia::render('absensi/index', [
            'absensis' => $absensis,
            'summary' => $this->ringkasanStatus($filters),
            'rekapKaryawan' => $this->rekapPerKaryawan($filters),
            'riwayatImport' => $riwayatImport,
            'pemetaanTersimpan' => $pemetaanTersimpan,
            'departemens' => $departemens,
            'karyawans' => $karyawans,
            'filters' => $filters,
            'opsiMerek' => MerekMesinAbsensi::opsi(),
            'opsiStatus' => StatusAbsensi::opsi(),
            'bisaKelola' => $bisaKelola,
            'departemenTerkunciId' => $departemenTerkunciId,
        ]);
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $this->filters($request, $this->departemenTerkunciUntuk($user));

        $query = $this->filteredQuery($filters)
            ->with(['karyawan.departemen', 'shift'])
            ->orderByDesc('tanggal')
            ->orderBy('karyawan_id');

        $nama = 'absensi-karyawan-'.now()->format('Y-m-d').'.xlsx';

        return Excel::download(new AbsensiExport($query), $nama);
    }

    public function sinkronkan(SinkronkanAbsensiRequest $request, AbsensiRekonsiliasiService $rekonsiliasi): RedirectResponse
    {
        $dari = $request->filled('dari')
            ? Carbon::parse($request->string('dari')->toString())
            : today()->startOfMonth();
        $sampai = $request->filled('sampai')
            ? Carbon::parse($request->string('sampai')->toString())
            : today()->endOfMonth();
        $departemenId = $request->integer('departemen_id') ?: null;

        $jumlah = $rekonsiliasi->sinkronkanRentang($dari, $sampai, $departemenId);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $jumlah > 0
                ? "{$jumlah} baris absensi berhasil disinkronkan ulang dengan data Cuti, Jadwal Shift, dan Hari Libur."
                : 'Semua baris absensi pada periode ini sudah sinkron dengan data Cuti & Jadwal Shift terbaru.',
        ]);

        return back();
    }

    /**
     * Kepala Bagian yang tidak merangkap HRD/Admin/Manager hanya boleh melihat
     * absensi karyawan di departemennya sendiri.
     */
    private function departemenTerkunciUntuk(User $user): ?int
    {
        if ($user->hasAnyRole(['hrd', 'admin', 'manager'])) {
            return null;
        }

        return $user->karyawan->departemen_id ?? -1;
    }

    /**
     * @return array{
     *     search: string,
     *     departemen_id: int|null,
     *     karyawan_id: int|null,
     *     status: string|null,
     *     merek_mesin: string|null,
     *     konflik_cuti: bool,
     *     dari: string|null,
     *     sampai: string|null
     * }
     */
    private function filters(Request $request, ?int $departemenTerkunciId): array
    {
        $status = $request->string('status')->toString() ?: null;
        if ($status !== null && StatusAbsensi::tryFrom($status) === null) {
            $status = null;
        }

        $merek = $request->string('merek_mesin')->toString() ?: null;
        if ($merek !== null && MerekMesinAbsensi::tryFrom($merek) === null) {
            $merek = null;
        }

        return [
            'search' => trim((string) $request->string('search')),
            'departemen_id' => $departemenTerkunciId ?? ($request->integer('departemen_id') ?: null),
            'karyawan_id' => $request->integer('karyawan_id') ?: null,
            'status' => $status,
            'merek_mesin' => $merek,
            'konflik_cuti' => $request->boolean('konflik_cuti'),
            'dari' => $request->string('dari')->toString() ?: null,
            'sampai' => $request->string('sampai')->toString() ?: null,
        ];
    }

    /**
     * Cakupan filter dasar (tanpa status & konflik_cuti) agar angka pada kartu
     * ringkasan tetap stabil saat pengguna klik filter cepat status.
     *
     * @param  array{
     *     search: string,
     *     departemen_id: int|null,
     *     karyawan_id: int|null,
     *     status: string|null,
     *     merek_mesin: string|null,
     *     konflik_cuti: bool,
     *     dari: string|null,
     *     sampai: string|null
     * }  $filters
     * @return Builder<Absensi>
     */
    private function baseQuery(array $filters): Builder
    {
        return Absensi::query()
            ->when($filters['departemen_id'] !== null, fn (Builder $q) => $q->whereHas('karyawan', fn (Builder $k) => $k->where('departemen_id', $filters['departemen_id'])))
            ->when($filters['karyawan_id'] !== null, fn (Builder $q) => $q->where('karyawan_id', $filters['karyawan_id']))
            ->when($filters['merek_mesin'] !== null, fn (Builder $q) => $q->where('merek_mesin', $filters['merek_mesin']))
            ->when($filters['dari'] !== null, fn (Builder $q) => $q->whereDate('tanggal', '>=', $filters['dari']))
            ->when($filters['sampai'] !== null, fn (Builder $q) => $q->whereDate('tanggal', '<=', $filters['sampai']))
            ->when($filters['search'] !== '', function (Builder $q) use ($filters): void {
                $s = $filters['search'];
                $q->where(function (Builder $sub) use ($s): void {
                    $sub->where('pin_mesin', 'like', "%{$s}%")
                        ->orWhere('nama_di_mesin', 'like', "%{$s}%")
                        ->orWhereHas('karyawan', fn (Builder $k) => $k->where('nama', 'like', "%{$s}%")->orWhere('nip', 'like', "%{$s}%")->orWhere('pin_absensi', 'like', "%{$s}%"));
                });
            });
    }

    /**
     * @param  array{
     *     search: string,
     *     departemen_id: int|null,
     *     karyawan_id: int|null,
     *     status: string|null,
     *     merek_mesin: string|null,
     *     konflik_cuti: bool,
     *     dari: string|null,
     *     sampai: string|null
     * }  $filters
     * @return Builder<Absensi>
     */
    private function filteredQuery(array $filters): Builder
    {
        return $this->baseQuery($filters)
            ->when($filters['status'] !== null, fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($filters['konflik_cuti'], fn (Builder $q) => $q->where('konflik_cuti', true));
    }

    /**
     * @param  array{
     *     search: string,
     *     departemen_id: int|null,
     *     karyawan_id: int|null,
     *     status: string|null,
     *     merek_mesin: string|null,
     *     konflik_cuti: bool,
     *     dari: string|null,
     *     sampai: string|null
     * }  $filters
     * @return array{
     *     total: int,
     *     hadir: int,
     *     terlambat: int,
     *     pulang_cepat: int,
     *     terlambat_pulang_cepat: int,
     *     scan_tidak_lengkap: int,
     *     cuti: int,
     *     libur: int,
     *     alpha: int,
     *     konflik_cuti: int
     * }
     */
    private function ringkasanStatus(array $filters): array
    {
        $base = $this->baseQuery($filters);

        $counts = (clone $base)
            ->selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');

        $konflik = (clone $base)->where('konflik_cuti', true)->count();

        return [
            'total' => (int) $counts->sum(),
            'hadir' => (int) ($counts[StatusAbsensi::Hadir->value] ?? 0),
            'terlambat' => (int) ($counts[StatusAbsensi::Terlambat->value] ?? 0),
            'pulang_cepat' => (int) ($counts[StatusAbsensi::PulangCepat->value] ?? 0),
            'terlambat_pulang_cepat' => (int) ($counts[StatusAbsensi::TerlambatPulangCepat->value] ?? 0),
            'scan_tidak_lengkap' => (int) ($counts[StatusAbsensi::ScanTidakLengkap->value] ?? 0),
            'cuti' => (int) ($counts[StatusAbsensi::Cuti->value] ?? 0),
            'libur' => (int) ($counts[StatusAbsensi::Libur->value] ?? 0),
            'alpha' => (int) ($counts[StatusAbsensi::Alpha->value] ?? 0),
            'konflik_cuti' => $konflik,
        ];
    }

    /**
     * @param  array{
     *     search: string,
     *     departemen_id: int|null,
     *     karyawan_id: int|null,
     *     status: string|null,
     *     merek_mesin: string|null,
     *     konflik_cuti: bool,
     *     dari: string|null,
     *     sampai: string|null
     * }  $filters
     * @return list<array{
     *     karyawan_id: int,
     *     nip: string,
     *     pin_absensi: string|null,
     *     nama: string,
     *     departemen: string,
     *     total_hari: int,
     *     hadir: int,
     *     terlambat: int,
     *     pulang_cepat: int,
     *     scan_tidak_lengkap: int,
     *     cuti: int,
     *     libur: int,
     *     alpha: int,
     *     konflik_cuti: int,
     *     total_menit_terlambat: int,
     *     total_menit_kerja: int
     * }>
     */
    private function rekapPerKaryawan(array $filters): array
    {
        $rows = $this->baseQuery($filters)
            ->with('karyawan.departemen:id,nama_departemen')
            ->get([
                'karyawan_id',
                'status',
                'konflik_cuti',
                'menit_terlambat',
                'durasi_kerja_menit',
            ]);

        return array_values($rows
            ->groupBy('karyawan_id')
            ->map(function (Collection $grup): ?array {
                /** @var Absensi|null $pertama */
                $pertama = $grup->first();
                if (! $pertama || ! $pertama->karyawan) {
                    return null;
                }

                $k = $pertama->karyawan;

                return [
                    'karyawan_id' => $k->id,
                    'nip' => $k->nip,
                    'pin_absensi' => $k->pin_absensi,
                    'nama' => $k->nama,
                    'departemen' => $k->departemen->nama_departemen ?? '-',
                    'total_hari' => $grup->count(),
                    'hadir' => $grup->whereIn('status', [
                        StatusAbsensi::Hadir,
                        StatusAbsensi::Terlambat,
                        StatusAbsensi::PulangCepat,
                        StatusAbsensi::TerlambatPulangCepat,
                    ])->count(),
                    'terlambat' => $grup->whereIn('status', [
                        StatusAbsensi::Terlambat,
                        StatusAbsensi::TerlambatPulangCepat,
                    ])->count(),
                    'pulang_cepat' => $grup->whereIn('status', [
                        StatusAbsensi::PulangCepat,
                        StatusAbsensi::TerlambatPulangCepat,
                    ])->count(),
                    'scan_tidak_lengkap' => $grup->where('status', StatusAbsensi::ScanTidakLengkap)->count(),
                    'cuti' => $grup->where('status', StatusAbsensi::Cuti)->count(),
                    'libur' => $grup->where('status', StatusAbsensi::Libur)->count(),
                    'alpha' => $grup->where('status', StatusAbsensi::Alpha)->count(),
                    'konflik_cuti' => $grup->where('konflik_cuti', true)->count(),
                    'total_menit_terlambat' => (int) $grup->sum('menit_terlambat'),
                    'total_menit_kerja' => (int) $grup->sum('durasi_kerja_menit'),
                ];
            })
            ->filter()
            ->sortBy('nama')
            ->all());
    }
}
