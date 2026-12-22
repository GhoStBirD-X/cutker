<?php

namespace App\Http\Controllers\Absensi;

use App\Enums\MerekMesinAbsensi;
use App\Enums\StatusAbsensi;
use App\Exports\AbsensiExport;
use App\Http\Controllers\Concerns\HasPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Absensi\AksiPuzzleAbsensiRequest;
use App\Http\Requests\Absensi\PindahKepingAbsensiRequest;
use App\Http\Requests\Absensi\SinkronkanAbsensiRequest;
use App\Http\Requests\Absensi\StoreAbsensiRequest;
use App\Http\Requests\Absensi\TempelSelAbsensiRequest;
use App\Http\Requests\Absensi\UpdateAbsensiRequest;
use App\Models\Absensi;
use App\Models\Departemen;
use App\Models\HariLibur;
use App\Models\ImportAbsensi;
use App\Models\JadwalShift;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\PemetaanAbsensiKaryawan;
use App\Models\Shift;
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
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AbsensiController extends Controller
{
    use HasPerPage;

    public function index(Request $request, AbsensiRekonsiliasiService $rekonsiliasi): Response
    {
        /** @var User $user */
        $user = $request->user();
        $bisaKelola = $user->hasAnyRole(['hrd', 'admin']);
        $departemenTerkunciId = $this->departemenTerkunciUntuk($user);
        $filters = $this->filters($request, $departemenTerkunciId);

        if ($filters['dari'] !== null && $filters['sampai'] !== null) {
            $rekonsiliasi->sinkronkanCutiDisetujuiPadaRentang(
                Carbon::parse($filters['dari']),
                Carbon::parse($filters['sampai']),
                $filters['departemen_id'],
            );
        }

        $potensiOtMap = $this->hitungPotensiOtBaseQuery($filters, $rekonsiliasi);
        $potensiOtIds = array_keys(array_filter($potensiOtMap, fn (array $info): bool => $info['potensi_ot']));

        $absensis = $this->filteredQuery($filters, $potensiOtIds)
            ->with([
                'karyawan.departemen:id,nama_departemen',
                'shift:id,nama_shift,jam_mulai,jam_selesai,jam_selesai_jumat',
                'pengajuanCuti:id,jenis_cuti_id,status,tanggal_mulai,tanggal_selesai,cuti_massal_id',
                'pengajuanCuti.jenisCuti:id,nama_jenis',
            ])
            ->orderByDesc('tanggal')
            ->orderByRaw('LENGTH((SELECT nip FROM karyawans WHERE karyawans.id = absensis.karyawan_id))')
            ->orderBy(Karyawan::query()->select('nip')->whereColumn('karyawans.id', 'absensis.karyawan_id'))
            ->paginate($this->resolvePerPage($request, 25))
            ->withQueryString();

        $absensis->getCollection()->each(function (Absensi $row) use ($potensiOtMap): void {
            $ot = $potensiOtMap[$row->id] ?? [
                'potensi_ot' => false,
                'menit_potensi_ot' => 0,
                'tipe_potensi_ot' => null,
                'keterangan_ot' => null,
                'jam_lembur_terjadwal' => 0.0,
            ];
            $row->setAttribute('potensi_ot', $ot['potensi_ot']);
            $row->setAttribute('menit_potensi_ot', $ot['menit_potensi_ot']);
            $row->setAttribute('tipe_potensi_ot', $ot['tipe_potensi_ot']);
            $row->setAttribute('keterangan_ot', $ot['keterangan_ot']);
            $row->setAttribute('jam_lembur_terjadwal', $ot['jam_lembur_terjadwal']);
        });

        $departemens = Departemen::query()
            ->when($departemenTerkunciId, fn (Builder $q) => $q->whereKey($departemenTerkunciId))
            ->orderBy('nama_departemen')
            ->get(['id', 'nama_departemen', 'kode']);

        $karyawans = Karyawan::query()
            ->when($departemenTerkunciId, fn (Builder $q) => $q->where('departemen_id', $departemenTerkunciId))
            ->get(['id', 'nip', 'pin_absensi', 'nama', 'departemen_id'])
            ->sort(fn (Karyawan $a, Karyawan $b): int => strnatcasecmp($a->nip, $b->nip))
            ->values();

        $shifts = Shift::query()
            ->orderBy('jam_mulai')
            ->get(['id', 'nama_shift', 'jam_mulai', 'jam_selesai', 'jam_selesai_jumat']);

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

        [$daftarTanggal, $matriksAbsensi] = $this->bangunMatriksPeriode($filters, $potensiOtMap, $potensiOtIds);

        $insentifBerlaku = $filters['mode_periode'] === 'periode_21_20';

        return Inertia::render('absensi/index', [
            'absensis' => $absensis,
            'summary' => $this->ringkasanStatus($filters, count($potensiOtIds)),
            'daftarTanggal' => $daftarTanggal,
            'matriksAbsensi' => $matriksAbsensi,
            'insentifBerlaku' => $insentifBerlaku,
            'riwayatImport' => $riwayatImport,
            'pemetaanTersimpan' => $pemetaanTersimpan,
            'departemens' => $departemens,
            'karyawans' => $karyawans,
            'shifts' => $shifts,
            'filters' => $filters,
            'opsiMerek' => MerekMesinAbsensi::opsi(),
            'opsiStatus' => StatusAbsensi::opsi(),
            'bisaKelola' => $bisaKelola,
            'departemenTerkunciId' => $departemenTerkunciId,
        ]);
    }

    public function store(StoreAbsensiRequest $request, AbsensiRekonsiliasiService $rekonsiliasi): RedirectResponse
    {
        $data = $request->validated();
        $karyawan = Karyawan::query()->findOrFail((int) $data['karyawan_id']);
        $tanggalStr = Carbon::parse((string) $data['tanggal'])->toDateString();

        $payload = $this->bangunPayloadManual($tanggalStr, $data, $rekonsiliasi);

        Absensi::query()->updateOrCreate(
            [
                'karyawan_id' => $karyawan->id,
                'tanggal' => $tanggalStr,
            ],
            array_merge($payload, [
                'pin_mesin' => $karyawan->pin_absensi,
                'nama_di_mesin' => $karyawan->nama,
                'merek_mesin' => MerekMesinAbsensi::Lainnya,
            ]),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Data absensi manual berhasil disimpan.',
        ]);

        return back();
    }

    public function update(UpdateAbsensiRequest $request, Absensi $absensi, AbsensiRekonsiliasiService $rekonsiliasi): RedirectResponse
    {
        $data = $request->validated();
        $tanggalStr = $absensi->tanggal->toDateString();

        $absensi->update($this->bangunPayloadManual($tanggalStr, $data, $rekonsiliasi));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Data absensi berhasil diperbarui.',
        ]);

        return back();
    }

    public function aksiPuzzle(
        AksiPuzzleAbsensiRequest $request,
        Absensi $absensi,
        AbsensiRekonsiliasiService $rekonsiliasi,
    ): RedirectResponse {
        try {
            $pesan = $rekonsiliasi->jalankanAksiPuzzle(
                $absensi,
                (string) $request->validated('aksi'),
            );
        } catch (RuntimeException $e) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $e->getMessage(),
            ]);

            return back();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $pesan,
        ]);

        return back();
    }

    public function pindahKeping(
        PindahKepingAbsensiRequest $request,
        AbsensiRekonsiliasiService $rekonsiliasi,
    ): RedirectResponse {
        $data = $request->validated();
        $sumber = Absensi::query()->findOrFail((int) $data['sumber_id']);

        try {
            $pesan = $rekonsiliasi->pindahkanKepingScan(
                $sumber,
                (string) $data['sumber_slot'],
                Carbon::parse((string) $data['target_tanggal'])->toDateString(),
                (string) $data['target_slot'],
            );
        } catch (RuntimeException $e) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $e->getMessage(),
            ]);

            return back();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $pesan,
        ]);

        return back();
    }

    public function tempelSel(
        TempelSelAbsensiRequest $request,
        AbsensiRekonsiliasiService $rekonsiliasi,
    ): RedirectResponse {
        /** @var list<array{sumber_id: int, karyawan_id: int, tanggal: string}> $items */
        $items = $request->validated('items');
        $hasil = $rekonsiliasi->tempelSelKosong($items);

        if ($hasil['disimpan'] === 0) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Tidak ada sel kosong yang diisi (semua sel tujuan sudah terisi).',
            ]);

            return back();
        }

        $pesan = $hasil['dilewati'] > 0
            ? "{$hasil['disimpan']} sel kosong berhasil diisi dari salinan & dikunci ({$hasil['dilewati']} sel sudah terisi dilewati)."
            : "{$hasil['disimpan']} sel kosong berhasil diisi dari salinan & dikunci.";

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $pesan,
        ]);

        return back();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function bangunPayloadManual(string $tanggalStr, array $data, AbsensiRekonsiliasiService $rekonsiliasi): array
    {
        $shiftId = isset($data['shift_id']) && $data['shift_id'] !== '' ? (int) $data['shift_id'] : null;
        $shift = $shiftId !== null ? Shift::query()->find($shiftId) : null;

        $waktu = $rekonsiliasi->normalisasiWaktuManual(
            $tanggalStr,
            isset($data['jam_masuk']) && $data['jam_masuk'] !== '' ? (string) $data['jam_masuk'] : null,
            isset($data['jam_pulang']) && $data['jam_pulang'] !== '' ? (string) $data['jam_pulang'] : null,
            $shift,
        );
        $jamMasuk = $waktu['jam_masuk'];
        $jamPulang = $waktu['jam_pulang'];

        $durasiMenit = ($jamMasuk !== null && $jamPulang !== null && $jamPulang->greaterThanOrEqualTo($jamMasuk))
            ? (int) $jamMasuk->diffInMinutes($jamPulang)
            : null;

        $status = StatusAbsensi::from((string) $data['status']);
        $menitTerlambat = (int) ($data['menit_terlambat'] ?? 0);
        $menitPulangCepat = (int) ($data['menit_pulang_cepat'] ?? 0);
        $keterangan = isset($data['keterangan']) && trim((string) $data['keterangan']) !== ''
            ? trim((string) $data['keterangan'])
            : null;

        if ((bool) ($data['hitung_otomatis'] ?? false) && ($jamMasuk !== null || $jamPulang !== null)) {
            $evaluasi = $rekonsiliasi->evaluasiWaktuTerhadapShift(
                $tanggalStr,
                $jamMasuk,
                $jamPulang,
                $shift,
            );
            $durasiMenit = $evaluasi['durasi_kerja_menit'];
            $status = $evaluasi['status'];
            $menitTerlambat = $evaluasi['menit_terlambat'];
            $menitPulangCepat = $evaluasi['menit_pulang_cepat'];

            if ($keterangan === null && $evaluasi['catatan_geser_jam'] !== null) {
                $keterangan = $evaluasi['catatan_geser_jam'];
            }
        }

        return [
            'jam_masuk' => $jamMasuk,
            'jam_pulang' => $jamPulang,
            'durasi_kerja_menit' => $durasiMenit,
            'shift_id' => $shiftId,
            'status' => $status,
            'menit_terlambat' => $menitTerlambat,
            'menit_pulang_cepat' => $menitPulangCepat,
            'konflik_cuti' => (bool) ($data['konflik_cuti'] ?? false),
            'terkunci_manual' => array_key_exists('terkunci_manual', $data) ? (bool) $data['terkunci_manual'] : true,
            'keterangan' => $keterangan,
        ];
    }

    public function destroy(Absensi $absensi): RedirectResponse
    {
        $absensi->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Baris data absensi berhasil dihapus.',
        ]);

        return back();
    }

    public function exportExcel(Request $request, AbsensiRekonsiliasiService $rekonsiliasi): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $this->filters($request, $this->departemenTerkunciUntuk($user));

        if ($filters['dari'] !== null && $filters['sampai'] !== null) {
            $rekonsiliasi->sinkronkanCutiDisetujuiPadaRentang(
                Carbon::parse($filters['dari']),
                Carbon::parse($filters['sampai']),
                $filters['departemen_id'],
            );
        }

        $potensiOtMap = $this->hitungPotensiOtBaseQuery($filters, $rekonsiliasi);
        $potensiOtIds = array_keys(array_filter($potensiOtMap, fn (array $info): bool => $info['potensi_ot']));

        $query = $this->filteredQuery($filters, $potensiOtIds)
            ->with(['karyawan.departemen', 'shift'])
            ->orderByDesc('tanggal')
            ->orderByRaw('LENGTH((SELECT nip FROM karyawans WHERE karyawans.id = absensis.karyawan_id))')
            ->orderBy(Karyawan::query()->select('nip')->whereColumn('karyawans.id', 'absensis.karyawan_id'));

        [, $rekapKaryawan] = $this->bangunMatriksPeriode($filters, $potensiOtMap, $potensiOtIds);
        $insentifBerlaku = $filters['mode_periode'] === 'periode_21_20';

        $nama = 'absensi-karyawan-'.now()->format('Y-m-d').'.xlsx';

        return Excel::download(new AbsensiExport($query, $rekapKaryawan, $insentifBerlaku, $potensiOtMap), $nama);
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
                ? "{$jumlah} baris absensi berhasil disinkronkan & dinalar ulang lintas sumber (Cuti, Jadwal Shift, Hari Libur, & riwayat scan)."
                : 'Semua baris absensi pada periode ini sudah sinkron dengan data Cuti, Jadwal Shift, & riwayat scan terbaru.',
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
     * Menghitung rentang tanggal dari mode periode:
     * - `bulanan`: tanggal 1 s.d. akhir bulan terpilih
     * - `periode_21_20`: buka periode tgl 21 bulan sebelumnya s.d. tutup periode tgl 20 bulan terpilih
     * - `custom`: memakai parameter `dari` dan `sampai` secara bebas
     *
     * @return array{
     *     search: string,
     *     departemen_id: int|null,
     *     karyawan_id: int|null,
     *     status: string|null,
     *     merek_mesin: string|null,
     *     konflik_cuti: bool,
     *     potensi_ot: bool,
     *     kategori_insentif: string|null,
     *     mode_periode: string,
     *     periode_bulan: int,
     *     periode_tahun: int,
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

        $kategoriInsentif = $request->string('kategori_insentif')->toString() ?: null;
        if (! in_array($kategoriInsentif, [
            'terlambat_lt_15',
            'terlambat_gte_15',
            'pulang_cepat_lt_4_jam',
            'pulang_cepat_gte_4_jam',
        ], true)) {
            $kategoriInsentif = null;
        }

        $modeInput = $request->string('mode_periode')->toString();
        $adaDariSampaiEksplisit = $request->filled('dari') || $request->filled('sampai');

        if (in_array($modeInput, ['bulanan', 'periode_21_20', 'custom'], true)) {
            $modePeriode = $modeInput;
        } elseif ($adaDariSampaiEksplisit) {
            $modePeriode = 'custom';
        } else {
            $modePeriode = 'bulanan';
        }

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
            if ($dari !== null && $sampai !== null && $dari > $sampai) {
                [$dari, $sampai] = [$sampai, $dari];
            }
        }

        return [
            'search' => trim((string) $request->string('search')),
            'departemen_id' => $departemenTerkunciId ?? ($request->integer('departemen_id') ?: null),
            'karyawan_id' => $request->integer('karyawan_id') ?: null,
            'status' => $status,
            'merek_mesin' => $merek,
            'konflik_cuti' => $request->boolean('konflik_cuti'),
            'potensi_ot' => $request->boolean('potensi_ot'),
            'kategori_insentif' => $kategoriInsentif,
            'mode_periode' => $modePeriode,
            'periode_bulan' => $periodeBulan,
            'periode_tahun' => $periodeTahun,
            'dari' => $dari,
            'sampai' => $sampai,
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
     *     kategori_insentif: string|null,
     *     mode_periode: string,
     *     periode_bulan: int,
     *     periode_tahun: int,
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
     * Menghitung informasi potensi OT untuk seluruh baris absensi pada baseQuery
     * secara batch (tanpa N+1 query).
     *
     * @param  array<string, mixed>  $filters
     * @return array<int, array{
     *     potensi_ot: bool,
     *     menit_potensi_ot: int,
     *     tipe_potensi_ot: string|null,
     *     keterangan_ot: string|null,
     *     jam_lembur_terjadwal: float
     * }>
     */
    private function hitungPotensiOtBaseQuery(array $filters, AbsensiRekonsiliasiService $rekonsiliasi): array
    {
        $rows = $this->baseQuery($filters)
            ->with('shift:id,nama_shift,jam_mulai,jam_selesai,jam_selesai_jumat')
            ->get([
                'id',
                'karyawan_id',
                'tanggal',
                'jam_masuk',
                'jam_pulang',
                'durasi_kerja_menit',
                'shift_id',
                'status',
                'menit_terlambat',
                'menit_pulang_cepat',
            ]);

        if ($rows->isEmpty()) {
            return [];
        }

        $karyawanIds = $rows->pluck('karyawan_id')->unique()->values()->all();
        $minTanggal = (string) $rows->min(fn (Absensi $a): string => $a->tanggal->toDateString());
        $maxTanggal = (string) $rows->max(fn (Absensi $a): string => $a->tanggal->toDateString());

        $liburSet = HariLibur::query()
            ->whereDate('tanggal', '>=', $minTanggal)
            ->whereDate('tanggal', '<=', $maxTanggal)
            ->pluck('tanggal')
            ->map(fn (mixed $t): string => Carbon::parse((string) $t)->toDateString())
            ->flip();

        $lemburJamMap = [];
        Lembur::query()
            ->whereIn('karyawan_id', $karyawanIds)
            ->whereBetween('tanggal', [$minTanggal, $maxTanggal])
            ->get(['karyawan_id', 'tanggal', 'jam_lembur'])
            ->each(function (Lembur $l) use (&$lemburJamMap): void {
                $kunci = $l->karyawan_id.'|'.$l->tanggal->toDateString();
                $lemburJamMap[$kunci] = ($lemburJamMap[$kunci] ?? 0.0) + (float) $l->jam_lembur;
            });

        JadwalShift::query()
            ->whereIn('karyawan_id', $karyawanIds)
            ->whereBetween('tanggal', [$minTanggal, $maxTanggal])
            ->whereNotNull('jam_lembur')
            ->where('jam_lembur', '>', 0)
            ->get(['karyawan_id', 'tanggal', 'jam_lembur'])
            ->each(function (JadwalShift $j) use (&$lemburJamMap): void {
                if ($j->karyawan_id === null) {
                    return;
                }
                $kunci = $j->karyawan_id.'|'.$j->tanggal->toDateString();
                $lemburJamMap[$kunci] = ($lemburJamMap[$kunci] ?? 0.0) + (float) $j->jam_lembur;
            });

        $hasil = [];
        foreach ($rows as $row) {
            /** @var Absensi $row */
            $tgl = $row->tanggal->toDateString();
            $kunci = $row->karyawan_id.'|'.$tgl;
            $hasil[$row->id] = $rekonsiliasi->deteksiPotensiOt(
                $row,
                $row->shift,
                $row->tanggal->isWeekend(),
                $liburSet->has($tgl),
                $lemburJamMap[$kunci] ?? 0.0,
            );
        }

        return $hasil;
    }

    /**
     * @param  array{
     *     search: string,
     *     departemen_id: int|null,
     *     karyawan_id: int|null,
     *     status: string|null,
     *     merek_mesin: string|null,
     *     konflik_cuti: bool,
     *     potensi_ot: bool,
     *     kategori_insentif: string|null,
     *     mode_periode: string,
     *     periode_bulan: int,
     *     periode_tahun: int,
     *     dari: string|null,
     *     sampai: string|null
     * }  $filters
     * @param  list<int>  $potensiOtIds
     * @return Builder<Absensi>
     */
    private function filteredQuery(array $filters, array $potensiOtIds = []): Builder
    {
        $batasTelat = Absensi::BATAS_TELAT_RINGAN_MENIT;
        $batasPulangCepat = Absensi::BATAS_PULANG_CEPAT_RINGAN_MENIT;

        return $this->baseQuery($filters)
            ->when($filters['status'] !== null, fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($filters['konflik_cuti'], fn (Builder $q) => $q->where('konflik_cuti', true))
            ->when($filters['potensi_ot'], fn (Builder $q) => $q->whereIn('id', $potensiOtIds !== [] ? $potensiOtIds : [0]))
            ->when($filters['kategori_insentif'] === 'terlambat_lt_15', fn (Builder $q) => $q->where('menit_terlambat', '>', 0)->where('menit_terlambat', '<', $batasTelat))
            ->when($filters['kategori_insentif'] === 'terlambat_gte_15', fn (Builder $q) => $q->where('menit_terlambat', '>=', $batasTelat))
            ->when($filters['kategori_insentif'] === 'pulang_cepat_lt_4_jam', fn (Builder $q) => $q->where('menit_pulang_cepat', '>', 0)->where('menit_pulang_cepat', '<', $batasPulangCepat))
            ->when($filters['kategori_insentif'] === 'pulang_cepat_gte_4_jam', fn (Builder $q) => $q->where('menit_pulang_cepat', '>=', $batasPulangCepat));
    }

    /**
     * @param  array{
     *     search: string,
     *     departemen_id: int|null,
     *     karyawan_id: int|null,
     *     status: string|null,
     *     merek_mesin: string|null,
     *     konflik_cuti: bool,
     *     kategori_insentif: string|null,
     *     mode_periode: string,
     *     periode_bulan: int,
     *     periode_tahun: int,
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
     *     sakit_dengan_surat: int,
     *     sakit_tanpa_surat: int,
     *     libur: int,
     *     alpha: int,
     *     konflik_cuti: int,
     *     potensi_ot: int,
     *     terlambat_lt_15: int,
     *     terlambat_gte_15: int,
     *     pulang_cepat_lt_4_jam: int,
     *     pulang_cepat_gte_4_jam: int
     * }
     */
    private function ringkasanStatus(array $filters, int $jumlahPotensiOt = 0): array
    {
        $base = $this->baseQuery($filters);
        $batasTelat = Absensi::BATAS_TELAT_RINGAN_MENIT;
        $batasPulangCepat = Absensi::BATAS_PULANG_CEPAT_RINGAN_MENIT;

        $counts = (clone $base)
            ->selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');

        $konflik = (clone $base)->where('konflik_cuti', true)->count();

        $insentif = (clone $base)
            ->selectRaw(
                'SUM(CASE WHEN menit_terlambat > 0 AND menit_terlambat < ? THEN 1 ELSE 0 END) as terlambat_lt_15, '.
                'SUM(CASE WHEN menit_terlambat >= ? THEN 1 ELSE 0 END) as terlambat_gte_15, '.
                'SUM(CASE WHEN menit_pulang_cepat > 0 AND menit_pulang_cepat < ? THEN 1 ELSE 0 END) as pulang_cepat_lt_4_jam, '.
                'SUM(CASE WHEN menit_pulang_cepat >= ? THEN 1 ELSE 0 END) as pulang_cepat_gte_4_jam',
                [$batasTelat, $batasTelat, $batasPulangCepat, $batasPulangCepat],
            )
            ->first();

        return [
            'total' => (int) $counts->sum(),
            'hadir' => (int) ($counts[StatusAbsensi::Hadir->value] ?? 0),
            'terlambat' => (int) ($counts[StatusAbsensi::Terlambat->value] ?? 0),
            'pulang_cepat' => (int) ($counts[StatusAbsensi::PulangCepat->value] ?? 0),
            'terlambat_pulang_cepat' => (int) ($counts[StatusAbsensi::TerlambatPulangCepat->value] ?? 0),
            'scan_tidak_lengkap' => (int) ($counts[StatusAbsensi::ScanTidakLengkap->value] ?? 0),
            'cuti' => (int) ($counts[StatusAbsensi::Cuti->value] ?? 0),
            'sakit_dengan_surat' => (int) ($counts[StatusAbsensi::SakitDenganSurat->value] ?? 0),
            'sakit_tanpa_surat' => (int) ($counts[StatusAbsensi::SakitTanpaSurat->value] ?? 0),
            'libur' => (int) ($counts[StatusAbsensi::Libur->value] ?? 0),
            'alpha' => (int) ($counts[StatusAbsensi::Alpha->value] ?? 0),
            'konflik_cuti' => $konflik,
            'potensi_ot' => $jumlahPotensiOt,
            'terlambat_lt_15' => (int) ($insentif?->getAttribute('terlambat_lt_15') ?? 0),
            'terlambat_gte_15' => (int) ($insentif?->getAttribute('terlambat_gte_15') ?? 0),
            'pulang_cepat_lt_4_jam' => (int) ($insentif?->getAttribute('pulang_cepat_lt_4_jam') ?? 0),
            'pulang_cepat_gte_4_jam' => (int) ($insentif?->getAttribute('pulang_cepat_gte_4_jam') ?? 0),
        ];
    }

    /**
     * Membangun daftar kolom tanggal + matriks monitoring (1 baris = 1 karyawan,
     * 1 kolom = 1 tanggal dalam periode) beserta angka rekap per karyawan.
     *
     * @param  array{
     *     search: string,
     *     departemen_id: int|null,
     *     karyawan_id: int|null,
     *     status: string|null,
     *     merek_mesin: string|null,
     *     konflik_cuti: bool,
     *     kategori_insentif: string|null,
     *     mode_periode: string,
     *     periode_bulan: int,
     *     periode_tahun: int,
     *     dari: string|null,
     *     sampai: string|null
     * }  $filters
     * @return array{
     *     0: list<array{tanggal: string, angka: string, hari: string, bulan_singkat: string, is_weekend: bool, is_libur: bool}>,
     *     1: list<array<string, mixed>>
     * }
     */
    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, array{potensi_ot: bool, menit_potensi_ot: int, tipe_potensi_ot: string|null, keterangan_ot: string|null, jam_lembur_terjadwal: float}>  $potensiOtMap
     * @param  list<int>  $potensiOtIds
     * @return array{
     *     0: list<array{tanggal: string, angka: string, hari: string, bulan_singkat: string, is_weekend: bool, is_libur: bool}>,
     *     1: list<array<string, mixed>>
     * }
     */
    private function bangunMatriksPeriode(array $filters, array $potensiOtMap = [], array $potensiOtIds = []): array
    {
        $rows = $this->filteredQuery($filters, $potensiOtIds)
            ->with([
                'karyawan.departemen:id,nama_departemen',
                'shift:id,nama_shift,jam_mulai,jam_selesai,jam_selesai_jumat',
                'pengajuanCuti:id,jenis_cuti_id,status',
                'pengajuanCuti.jenisCuti:id,nama_jenis',
            ])
            ->orderBy('tanggal')
            ->get();

        $dariStr = $filters['dari'];
        $sampaiStr = $filters['sampai'];

        if ($dariStr === null && $rows->isNotEmpty()) {
            /** @var Absensi $first */
            $first = $rows->first();
            $dariStr = $first->tanggal->toDateString();
        }
        if ($sampaiStr === null && $rows->isNotEmpty()) {
            /** @var Absensi $last */
            $last = $rows->last();
            $sampaiStr = $last->tanggal->toDateString();
        }

        $daftarTanggal = [];
        if ($dariStr !== null && $sampaiStr !== null) {
            $awal = Carbon::parse($dariStr);
            $akhir = Carbon::parse($sampaiStr);
            if ($awal->lessThanOrEqualTo($akhir) && $awal->diffInDays($akhir) <= 366) {
                $liburSet = HariLibur::query()
                    ->whereDate('tanggal', '>=', $dariStr)
                    ->whereDate('tanggal', '<=', $sampaiStr)
                    ->pluck('tanggal')
                    ->map(fn (mixed $t): string => Carbon::parse((string) $t)->toDateString())
                    ->flip();

                $namaHari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
                $namaBulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

                $cursor = $awal->copy();
                while ($cursor->lessThanOrEqualTo($akhir)) {
                    $tgl = $cursor->toDateString();
                    $daftarTanggal[] = [
                        'tanggal' => $tgl,
                        'angka' => $cursor->format('d'),
                        'hari' => $namaHari[$cursor->dayOfWeek],
                        'bulan_singkat' => $namaBulan[$cursor->month],
                        'is_weekend' => $cursor->isWeekend(),
                        'is_libur' => $liburSet->has($tgl),
                    ];
                    $cursor = $cursor->addDay();
                }
            }
        }

        $insentifBerlaku = $filters['mode_periode'] === 'periode_21_20';

        // Daftar tanggal hari kerja (bukan Sabtu/Minggu & bukan HariLibur) yang sudah
        // berjalan pada periode ini — dipakai mendeteksi blank space (hari kerja kosong).
        // Hanya pakai tanggal maksimum dari baris yang punya scan agar cuti pada tanggal
        // masa depan (mis. tgl 28–29) tidak memicu status Blank bagi karyawan lain!
        $hariIniStr = today()->toDateString();
        $barisDenganScan = $rows->filter(fn (Absensi $a): bool => $a->jam_masuk !== null || $a->jam_pulang !== null);
        $tanggalTerakhirData = $barisDenganScan->isNotEmpty()
            ? (string) $barisDenganScan->max(fn (Absensi $a): string => $a->tanggal->toDateString())
            : '';
        $batasCekKosong = $sampaiStr !== null && $sampaiStr <= $hariIniStr
            ? $sampaiStr
            : max($hariIniStr, $tanggalTerakhirData);

        $hariKerjaWajib = array_values(array_map(
            fn (array $col): string => $col['tanggal'],
            array_filter(
                $daftarTanggal,
                fn (array $col): bool => ! $col['is_weekend'] && ! $col['is_libur'] && $col['tanggal'] <= $batasCekKosong,
            ),
        ));

        // Jika filter status/konflik/insentif/OT aktif, cek keberadaan catatan harian dari
        // baseQuery (tanpa filter status) agar hari kerja yang Hadir tidak dianggap blank.
        $adaFilterParsial = $filters['status'] !== null || $filters['konflik_cuti'] || $filters['potensi_ot'] || $filters['kategori_insentif'] !== null;
        $tanggalTerisiPerKaryawan = [];
        if ($adaFilterParsial && $rows->isNotEmpty()) {
            $this->baseQuery($filters)
                ->whereIn('karyawan_id', $rows->pluck('karyawan_id')->unique()->all())
                ->get(['karyawan_id', 'tanggal'])
                ->each(function (Absensi $a) use (&$tanggalTerisiPerKaryawan): void {
                    $tanggalTerisiPerKaryawan[$a->karyawan_id][$a->tanggal->toDateString()] = true;
                });
        }

        $matriks = array_values($rows
            ->groupBy('karyawan_id')
            ->map(function (Collection $grup) use ($insentifBerlaku, $hariKerjaWajib, $adaFilterParsial, $tanggalTerisiPerKaryawan, $potensiOtMap): ?array {
                /** @var Absensi|null $pertama */
                $pertama = $grup->first();
                if (! $pertama || ! $pertama->karyawan) {
                    return null;
                }

                $k = $pertama->karyawan;
                $sel = [];
                $jumlahPotensiOt = 0;
                $totalMenitPotensiOt = 0;

                foreach ($grup as $a) {
                    /** @var Absensi $a */
                    $tglRow = $a->tanggal->toDateString();
                    $infoOt = $potensiOtMap[$a->id] ?? [
                        'potensi_ot' => false,
                        'menit_potensi_ot' => 0,
                        'tipe_potensi_ot' => null,
                        'keterangan_ot' => null,
                        'jam_lembur_terjadwal' => 0.0,
                    ];
                    if ($infoOt['potensi_ot']) {
                        $jumlahPotensiOt++;
                        $totalMenitPotensiOt += (int) $infoOt['menit_potensi_ot'];
                    }

                    $sel[$tglRow] = [
                        'id' => $a->id,
                        'karyawan_id' => $a->karyawan_id,
                        'tanggal' => $tglRow,
                        'pin_mesin' => $a->pin_mesin,
                        'nama_di_mesin' => $a->nama_di_mesin,
                        'merek_mesin' => $a->merek_mesin->value,
                        'jam_masuk' => $a->jam_masuk?->format('H:i'),
                        'jam_pulang' => $a->jam_pulang?->format('H:i'),
                        'lintas_hari' => $a->jam_pulang !== null && $a->jam_pulang->toDateString() > $tglRow,
                        'log_scan' => $a->log_scan ?? [],
                        'durasi_kerja_menit' => $a->durasi_kerja_menit,
                        'shift_id' => $a->shift_id,
                        'shift_nama' => $a->shift?->nama_shift,
                        'status' => $a->status->value,
                        'menit_terlambat' => $a->menit_terlambat,
                        'menit_pulang_cepat' => $a->menit_pulang_cepat,
                        'konflik_cuti' => $a->konflik_cuti,
                        'terkunci_manual' => (bool) $a->terkunci_manual,
                        'keterangan' => $a->keterangan,
                        'pengajuan_cuti_id' => $a->pengajuan_cuti_id,
                        'jenis_cuti_nama' => $a->pengajuanCuti?->jenisCuti?->nama_jenis,
                        'potensi_ot' => $infoOt['potensi_ot'],
                        'menit_potensi_ot' => $infoOt['menit_potensi_ot'],
                        'tipe_potensi_ot' => $infoOt['tipe_potensi_ot'],
                        'keterangan_ot' => $infoOt['keterangan_ot'],
                        'jam_lembur_terjadwal' => $infoOt['jam_lembur_terjadwal'],
                    ];
                }

                $terlambatLt15 = $grup->filter(
                    fn (Absensi $a): bool => $a->menit_terlambat > 0 && $a->menit_terlambat < Absensi::BATAS_TELAT_RINGAN_MENIT,
                )->count();
                $terlambatGte15 = $grup->filter(
                    fn (Absensi $a): bool => $a->menit_terlambat >= Absensi::BATAS_TELAT_RINGAN_MENIT,
                )->count();
                $pulangCepatLt4Jam = $grup->filter(
                    fn (Absensi $a): bool => $a->menit_pulang_cepat > 0 && $a->menit_pulang_cepat < Absensi::BATAS_PULANG_CEPAT_RINGAN_MENIT,
                )->count();
                $pulangCepatGte4Jam = $grup->filter(
                    fn (Absensi $a): bool => $a->menit_pulang_cepat >= Absensi::BATAS_PULANG_CEPAT_RINGAN_MENIT,
                )->count();
                $sakitDenganSurat = $grup->where('status', StatusAbsensi::SakitDenganSurat)->count();
                $sakitTanpaSurat = $grup->where('status', StatusAbsensi::SakitTanpaSurat)->count();
                $alpha = $grup->where('status', StatusAbsensi::Alpha)->count();

                $tanggalTerisi = $adaFilterParsial
                    ? ($tanggalTerisiPerKaryawan[$k->id] ?? [])
                    : $sel;
                $hariKosong = 0;
                foreach ($hariKerjaWajib as $tglKerja) {
                    if (! isset($tanggalTerisi[$tglKerja])) {
                        $hariKosong++;
                    }
                }

                $insentif = Absensi::hitungInsentif(
                    $terlambatLt15,
                    $terlambatGte15,
                    $pulangCepatLt4Jam,
                    $pulangCepatGte4Jam,
                    $sakitDenganSurat,
                    $sakitTanpaSurat,
                    $alpha,
                    $hariKosong,
                );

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
                    'terlambat_lt_15' => $terlambatLt15,
                    'terlambat_gte_15' => $terlambatGte15,
                    'pulang_cepat' => $grup->whereIn('status', [
                        StatusAbsensi::PulangCepat,
                        StatusAbsensi::TerlambatPulangCepat,
                    ])->count(),
                    'pulang_cepat_lt_4_jam' => $pulangCepatLt4Jam,
                    'pulang_cepat_gte_4_jam' => $pulangCepatGte4Jam,
                    'scan_tidak_lengkap' => $grup->where('status', StatusAbsensi::ScanTidakLengkap)->count(),
                    'cuti' => $grup->where('status', StatusAbsensi::Cuti)->count(),
                    'sakit_dengan_surat' => $sakitDenganSurat,
                    'sakit_tanpa_surat' => $sakitTanpaSurat,
                    'libur' => $grup->where('status', StatusAbsensi::Libur)->count(),
                    'alpha' => $alpha,
                    'hari_kosong' => $hariKosong,
                    'konflik_cuti' => $grup->where('konflik_cuti', true)->count(),
                    'potensi_ot' => $jumlahPotensiOt,
                    'total_menit_potensi_ot' => $totalMenitPotensiOt,
                    'total_menit_terlambat' => (int) $grup->sum('menit_terlambat'),
                    'total_menit_pulang_cepat' => (int) $grup->sum('menit_pulang_cepat'),
                    'total_menit_kerja' => (int) $grup->sum('durasi_kerja_menit'),
                    'poin_insentif' => $insentif['poin'],
                    'insentif_persen' => $insentifBerlaku ? $insentif['persen'] : null,
                    'insentif_nominal' => $insentifBerlaku ? $insentif['nominal'] : null,
                    'insentif_status' => $insentifBerlaku ? $insentif['status'] : null,
                    'insentif_alasan' => $insentifBerlaku
                        ? $insentif['alasan']
                        : 'Hanya dihitung pada mode Buka–Tutup Periode (21–20)',
                    'sel' => $sel,
                ];
            })
            ->filter()
            ->sort(fn (array $a, array $b): int => strnatcasecmp((string) $a['nip'], (string) $b['nip']))
            ->all());

        return [$daftarTanggal, $matriks];
    }
}
