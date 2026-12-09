<?php

namespace App\Http\Controllers\JadwalShift;

use App\Enums\StatusIzinLembur;
use App\Enums\StatusKaryawan;
use App\Enums\StatusPengajuan;
use App\Http\Controllers\Controller;
use App\Http\Requests\JadwalShift\StoreJadwalShiftRequest;
use App\Http\Requests\JadwalShift\UpdateJadwalShiftRequest;
use App\Http\Requests\JadwalShift\UpdateLemburRequest;
use App\Http\Requests\JadwalShift\UpdatePosKerjaRequest;
use App\Models\Departemen;
use App\Models\IzinLembur;
use App\Models\JadwalShift;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\PengajuanCuti;
use App\Models\PosKerja;
use App\Models\Shift;
use App\Models\TemplateJadwalShift;
use App\Services\LemburService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class JadwalShiftController extends Controller
{
    public function __construct(public LemburService $lemburService) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $karyawan = $user->karyawan;

        $bulan = (int) ($request->input('bulan') ?? now()->month);
        $tahun = (int) ($request->input('tahun') ?? now()->year);

        $bisaKelola = $user->hasRole(['hrd', 'admin', 'koordinator_shift']);
        $bisaLihatSemua = $user->hasRole(['hrd', 'admin', 'kepala_bagian', 'manager', 'koordinator_shift']);
        $bisaLihatDepartemen = ! $bisaLihatSemua && $karyawan && $user->hasPermissionTo('jadwal-shift.manage');

        $departemenId = match (true) {
            $bisaLihatSemua => $request->integer('departemen_id') ?: null,
            $bisaLihatDepartemen => $karyawan->departemen_id,
            default => null,
        };

        $awal = Carbon::create($tahun, $bulan, 1)->startOfMonth();
        $akhir = $awal->copy()->endOfMonth();

        // Karyawan biasa/atasan tanpa hak kelola hanya boleh melihat jadwalnya
        // sendiri. Jika akun ini bahkan belum terhubung ke data karyawan sama
        // sekali, jangan tampilkan apa pun (bukan malah membocorkan semua
        // jadwal pabrik karena filter di bawah tidak punya id untuk dipakai).
        if (! $bisaLihatSemua && ! $bisaLihatDepartemen && ! $karyawan) {
            $jadwals = collect();
            $lemburs = collect();
        } else {
            $jadwals = JadwalShift::query()
                ->with(['karyawan', 'shift', 'posKerja'])
                ->whereBetween('tanggal', [$awal->toDateString(), $akhir->toDateString()])
                ->when($departemenId, fn ($query) => $query->whereHas('karyawan', fn ($q) => $q->where('departemen_id', $departemenId)))
                ->when(! $bisaLihatSemua && ! $bisaLihatDepartemen, fn ($query) => $query->where('karyawan_id', $karyawan->id))
                ->orderBy('tanggal')
                ->get();

            $lemburs = Lembur::query()
                ->with(['karyawan', 'shift', 'posKerja'])
                ->whereBetween('tanggal', [$awal->toDateString(), $akhir->toDateString()])
                ->when($departemenId, fn ($query) => $query->whereHas('karyawan', fn ($q) => $q->where('departemen_id', $departemenId)))
                ->when(! $bisaLihatSemua && ! $bisaLihatDepartemen, fn ($query) => $query->where('karyawan_id', $karyawan->id))
                ->orderBy('tanggal')
                ->orderBy('id')
                ->get();

            if ($jadwals->isNotEmpty()) {
                $pendingCutis = PengajuanCuti::query()
                    ->whereIn('karyawan_id', $jadwals->pluck('karyawan_id')->unique())
                    ->where('status', StatusPengajuan::Pending)
                    ->whereDate('tanggal_mulai', '<=', $akhir->toDateString())
                    ->whereDate('tanggal_selesai', '>=', $awal->toDateString())
                    ->get(['karyawan_id', 'tanggal_mulai', 'tanggal_selesai']);

                $jadwals->each(function (JadwalShift $jadwal) use ($pendingCutis): void {
                    $tanggal = $jadwal->tanggal->toDateString();
                    $jadwal->setAttribute(
                        'cuti_pending',
                        $pendingCutis->contains(
                            fn (PengajuanCuti $cuti) => $cuti->karyawan_id === $jadwal->karyawan_id
                                && $cuti->tanggal_mulai->toDateString() <= $tanggal
                                && $cuti->tanggal_selesai->toDateString() >= $tanggal,
                        ),
                    );
                });
            }
        }

        // Daftar karyawan untuk formulir "Tambah Jadwal Shift" hanya perlu
        // dikirim ke role yang benar-benar bisa mengelola jadwal (hrd, admin,
        // koordinator_shift). Kepala bagian/manager hanya melihat jadwal,
        // jadi tidak perlu daftar ini.
        $karyawans = match (true) {
            ! $bisaKelola => collect(),
            $bisaLihatSemua => Karyawan::query()
                ->where('status', StatusKaryawan::Aktif)
                ->orderBy('nama')
                ->orderBy('nip')
                ->get(['id', 'nip', 'nama', 'simbol', 'departemen_id']),
            $bisaLihatDepartemen => Karyawan::query()
                ->where('status', StatusKaryawan::Aktif)
                ->where('departemen_id', $karyawan->departemen_id)
                ->orderBy('nama')
                ->orderBy('nip')
                ->get(['id', 'nip', 'nama', 'simbol', 'departemen_id']),
            default => collect(),
        };

        $templates = $bisaKelola
            ? TemplateJadwalShift::query()
                ->withCount([
                    'items' => fn ($query) => $query->whereHas(
                        'karyawan',
                        fn ($q) => $q->where('status', StatusKaryawan::Aktif),
                    ),
                ])
                ->latest('id')
                ->get(['id', 'nama', 'keterangan', 'created_at'])
            : collect();

        $izinLemburPendingCount = $bisaKelola
            ? IzinLembur::query()->where('status', StatusIzinLembur::Pending)->count()
            : 0;

        $hariLiburDates = $this->lemburService->tanggalLiburDalamRentang(
            $awal->copy()->subDays(7),
            $akhir->copy()->addDays(7),
        );

        return Inertia::render('jadwal-shift/calendar', [
            'jadwals' => $jadwals,
            'lemburs' => $lemburs,
            'shifts' => Shift::query()->orderBy('jam_mulai')->get(),
            'posKerjas' => PosKerja::query()->urut()->get(['id', 'nama_pos', 'keterangan', 'urutan']),
            'templates' => $templates,
            'izinLemburPendingCount' => $izinLemburPendingCount,
            'hariLiburDates' => $hariLiburDates,
            'karyawans' => $karyawans,
            'departemens' => Departemen::all(),
            'filters' => ['bulan' => $bulan, 'tahun' => $tahun, 'departemen_id' => $departemenId],
            'departemenTerkunci' => $bisaLihatDepartemen,
        ]);
    }

    /**
     * Menjadwalkan satu shift untuk banyak karyawan sekaligus dalam satu
     * rentang tanggal. Jika karyawan sudah punya jadwal di tanggal tersebut,
     * shift-nya akan ditimpa (bukan duplikat) karena kombinasi
     * karyawan+tanggal bersifat unik.
     */
    public function store(StoreJadwalShiftRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $karyawans = Karyawan::query()->whereIn('id', $data['karyawan_ids'])->get();

        foreach ($karyawans as $karyawan) {
            $this->authorize('create', [JadwalShift::class, $karyawan]);
        }

        $awal = Carbon::parse($data['tanggal_mulai']);
        $akhir = Carbon::parse($data['tanggal_selesai']);

        $attributes = ['shift_id' => $data['shift_id']];

        if (isset($data['pos_kerja_id'])) {
            $attributes['pos_kerja_id'] = $data['pos_kerja_id'];
        }

        DB::transaction(function () use ($karyawans, $attributes, $awal, $akhir) {
            for ($tanggal = $awal->copy(); $tanggal->lte($akhir); $tanggal->addDay()) {
                foreach ($karyawans as $karyawan) {
                    JadwalShift::query()->updateOrCreate(
                        ['karyawan_id' => $karyawan->id, 'tanggal' => $tanggal->toDateString()],
                        $attributes,
                    );
                }
            }
        });

        $jumlahHari = $awal->diffInDays($akhir) + 1;
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Jadwal shift berhasil disimpan untuk {$karyawans->count()} karyawan selama {$jumlahHari} hari.",
        ]);

        // Arahkan ke bulan tempat jadwal baru dibuat dan lepas filter
        // departemen: form ini bisa memilih karyawan lintas departemen,
        // jadi kalau tetap pakai filter bulan/departemen lama, karyawan
        // yang baru diinput bisa jatuh di luar filter dan terlihat seolah
        // tidak tersimpan padahal datanya sudah masuk ke database.
        return redirect()->route('jadwal-shift.index', [
            'bulan' => $awal->month,
            'tahun' => $awal->year,
        ]);
    }

    public function update(UpdateJadwalShiftRequest $request, JadwalShift $jadwalShift): RedirectResponse
    {
        $this->authorize('update', $jadwalShift);

        $data = $request->validated();
        $adaInputLembur = array_key_exists('jam_lembur', $data);
        $jamLembur = $adaInputLembur && isset($data['jam_lembur']) && (float) $data['jam_lembur'] > 0
            ? $data['jam_lembur']
            : null;

        DB::transaction(function () use ($jadwalShift, $data, $adaInputLembur, $jamLembur): void {
            $payload = [
                'shift_id' => $data['shift_id'],
                'pos_kerja_id' => $data['pos_kerja_id'] ?? null,
            ];

            if ($adaInputLembur) {
                $payload['jam_lembur'] = $jamLembur;
                $payload['catatan_lembur'] = $jamLembur !== null ? ($data['catatan_lembur'] ?? null) : null;
            }

            $jadwalShift->update($payload);

            if (array_key_exists('simbol', $data)) {
                $jadwalShift->karyawan->update([
                    'simbol' => $data['simbol'] !== null && trim($data['simbol']) !== '' ? trim($data['simbol']) : null,
                ]);
            }
        });

        $peringatan = $adaInputLembur && $jamLembur !== null
            ? $this->lemburService->evaluasiPeringatanBatas(
                $jadwalShift->karyawan_id,
                $jadwalShift->tanggal,
                0.0,
            )
            : [];

        if ($peringatan === [] && $adaInputLembur && $jamLembur !== null) {
            $peringatan = $this->lemburService->evaluasiPeringatanBatas(
                $jadwalShift->karyawan_id,
                $jadwalShift->tanggal,
                (float) $jamLembur,
            );
        }

        if ($peringatan !== []) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'Jadwal shift disimpan. Peringatan lembur: '.implode('; ', $peringatan).'.',
            ]);
        } else {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Jadwal shift berhasil diperbarui.']);
        }

        return back();
    }

    public function updateLembur(UpdateLemburRequest $request, JadwalShift $jadwalShift): RedirectResponse
    {
        $this->authorize('update', $jadwalShift);

        $data = $request->validated();
        $jamLembur = isset($data['jam_lembur']) && (float) $data['jam_lembur'] > 0
            ? $data['jam_lembur']
            : null;

        // Kosongkan dulu nilai lama supaya evaluasi peringatan tidak menghitung dua kali
        $jadwalShift->update([
            'jam_lembur' => null,
            'catatan_lembur' => null,
        ]);

        $peringatan = $jamLembur !== null
            ? $this->lemburService->evaluasiPeringatanBatas(
                $jadwalShift->karyawan_id,
                $jadwalShift->tanggal,
                (float) $jamLembur,
            )
            : [];

        $jadwalShift->update([
            'jam_lembur' => $jamLembur,
            'catatan_lembur' => $jamLembur !== null ? ($data['catatan_lembur'] ?? null) : null,
        ]);

        if ($peringatan !== []) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'Jam lembur disimpan. Peringatan: '.implode('; ', $peringatan).'.',
            ]);
        } else {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Jam lembur berhasil disimpan.']);
        }

        return back();
    }

    public function updatePosKerja(UpdatePosKerjaRequest $request, JadwalShift $jadwalShift): RedirectResponse
    {
        $this->authorize('update', $jadwalShift);

        $jadwalShift->update([
            'pos_kerja_id' => $request->validated('pos_kerja_id'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pos kerja berhasil diperbarui.']);

        return back();
    }

    public function updatePosKerjaMassal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'jadwal_shift_ids' => ['required', 'array', 'min:1'],
            'jadwal_shift_ids.*' => ['integer', 'exists:jadwal_shifts,id'],
            'pos_kerja_id' => ['nullable', 'integer', 'exists:pos_kerjas,id'],
        ]);

        $jadwals = JadwalShift::query()->whereIn('id', $data['jadwal_shift_ids'])->get();

        foreach ($jadwals as $jadwal) {
            $this->authorize('update', $jadwal);
        }

        $jumlah = $jadwals->count();
        JadwalShift::query()
            ->whereIn('id', $jadwals->pluck('id'))
            ->update(['pos_kerja_id' => $data['pos_kerja_id'] ?? null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Pos kerja berhasil diperbarui untuk {$jumlah} jadwal shift."]);

        return back();
    }

    public function destroy(JadwalShift $jadwalShift): RedirectResponse
    {
        $this->authorize('delete', $jadwalShift);

        $jadwalShift->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Jadwal shift berhasil dihapus.']);

        return back();
    }

    public function destroyMassal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'jadwal_shift_ids' => ['required', 'array', 'min:1'],
            'jadwal_shift_ids.*' => ['integer', 'exists:jadwal_shifts,id'],
        ]);

        $jadwals = JadwalShift::query()->whereIn('id', $data['jadwal_shift_ids'])->get();

        foreach ($jadwals as $jadwal) {
            $this->authorize('delete', $jadwal);
        }

        $jumlah = $jadwals->count();
        JadwalShift::query()->whereIn('id', $jadwals->pluck('id'))->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$jumlah} jadwal shift berhasil dihapus."]);

        return back();
    }
}
