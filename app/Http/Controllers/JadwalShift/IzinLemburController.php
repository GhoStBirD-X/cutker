<?php

namespace App\Http\Controllers\JadwalShift;

use App\Enums\StatusIzinLembur;
use App\Enums\StatusKaryawan;
use App\Http\Controllers\Controller;
use App\Http\Requests\JadwalShift\ApproveIzinLemburRequest;
use App\Http\Requests\JadwalShift\StoreIzinLemburRequest;
use App\Models\IzinLembur;
use App\Models\JadwalShift;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\User;
use App\Notifications\IzinLemburDiajukan;
use App\Notifications\IzinLemburDiproses;
use App\Services\LemburService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class IzinLemburController extends Controller
{
    public function __construct(public LemburService $lemburService) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $karyawan = $user->karyawan;
        $bisaApprove = $user->hasRole(['hrd', 'admin', 'koordinator_shift']);

        $jadwalLemburSaya = collect();
        $lemburSaya = collect();
        $izinSaya = collect();

        if ($karyawan) {
            $jadwalSudahDiajukan = IzinLembur::query()
                ->where('karyawan_id', $karyawan->id)
                ->whereNotNull('jadwal_shift_id')
                ->whereIn('status', [StatusIzinLembur::Pending, StatusIzinLembur::Disetujui])
                ->pluck('jadwal_shift_id');

            $lemburSudahDiajukan = IzinLembur::query()
                ->where('karyawan_id', $karyawan->id)
                ->whereNotNull('lembur_id')
                ->whereIn('status', [StatusIzinLembur::Pending, StatusIzinLembur::Disetujui])
                ->pluck('lembur_id');

            $lemburSaya = Lembur::query()
                ->with(['shift', 'posKerja'])
                ->where('karyawan_id', $karyawan->id)
                ->whereNotIn('id', $lemburSudahDiajukan)
                ->orderBy('tanggal')
                ->orderBy('id')
                ->get();

            $semuaJadwalSaya = JadwalShift::query()
                ->with(['shift', 'posKerja'])
                ->where('karyawan_id', $karyawan->id)
                ->whereNotIn('id', $jadwalSudahDiajukan)
                ->orderBy('tanggal')
                ->get();

            $liburSaya = $semuaJadwalSaya->isNotEmpty()
                ? $this->lemburService->tanggalLiburDalamRentang(
                    $semuaJadwalSaya->min('tanggal'),
                    $semuaJadwalSaya->max('tanggal'),
                )
                : [];

            $jadwalLemburSaya = $semuaJadwalSaya
                ->filter(function (JadwalShift $jadwal) use ($liburSaya): bool {
                    $isLibur = $this->lemburService->isHariLibur($jadwal->tanggal, $liburSaya);

                    return $this->lemburService->jamLemburEfektif((float) ($jadwal->jam_lembur ?? 0), $isLibur) > 0.0;
                })
                ->values();

            $izinSaya = IzinLembur::query()
                ->with(['shift', 'posKerja', 'penggantiUsulan', 'pengganti', 'diprosesOleh'])
                ->where('karyawan_id', $karyawan->id)
                ->latest('id')
                ->get();
        }

        $daftarApproval = $bisaApprove
            ? IzinLembur::query()
                ->with(['karyawan.departemen', 'shift', 'posKerja', 'penggantiUsulan', 'pengganti', 'diprosesOleh'])
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->latest('id')
                ->get()
            : collect();

        $karyawans = Karyawan::query()
            ->where('status', StatusKaryawan::Aktif)
            ->orderBy('nama')
            ->orderBy('nip')
            ->get(['id', 'nip', 'nama', 'simbol', 'departemen_id']);

        $semuaTanggal = $jadwalLemburSaya->pluck('tanggal')
            ->merge($lemburSaya->pluck('tanggal'))
            ->merge($izinSaya->pluck('tanggal'))
            ->merge($daftarApproval->pluck('tanggal'))
            ->filter();

        $hariLiburDates = $semuaTanggal->isNotEmpty()
            ? $this->lemburService->tanggalLiburDalamRentang($semuaTanggal->min(), $semuaTanggal->max())
            : [];

        return Inertia::render('jadwal-shift/izin-lembur', [
            'lemburSaya' => $lemburSaya,
            'jadwalLemburSaya' => $jadwalLemburSaya,
            'izinSaya' => $izinSaya,
            'daftarApproval' => $daftarApproval,
            'karyawans' => $karyawans,
            'bisaApprove' => $bisaApprove,
            'hariLiburDates' => $hariLiburDates,
            'prefillLemburId' => $request->integer('lembur_id') ?: null,
            'prefillJadwalShiftId' => $request->integer('jadwal_shift_id') ?: null,
        ]);
    }

    public function store(StoreIzinLemburRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $karyawan = $request->user()->karyawan;

        if (! empty($data['lembur_id'])) {
            $lembur = Lembur::query()->whereKey((int) $data['lembur_id'])->firstOrFail();

            $izin = IzinLembur::query()->create([
                'jadwal_shift_id' => null,
                'lembur_id' => $lembur->id,
                'karyawan_id' => $karyawan->id,
                'tanggal' => $lembur->tanggal->toDateString(),
                'shift_id' => $lembur->shift_id,
                'pos_kerja_id' => $lembur->pos_kerja_id,
                'jam_lembur' => $lembur->jam_lembur,
                'catatan_lembur' => $lembur->catatan,
                'alasan' => $data['alasan'],
                'pengganti_usulan_id' => $data['pengganti_usulan_id'] ?? null,
                'status' => StatusIzinLembur::Pending,
            ]);
        } else {
            $jadwal = JadwalShift::query()->whereKey((int) $data['jadwal_shift_id'])->firstOrFail();

            $isLibur = $this->lemburService->isHariLibur($jadwal->tanggal);
            $jamLemburEfektif = $this->lemburService->jamLemburEfektif((float) ($jadwal->jam_lembur ?? 0), $isLibur);

            $izin = IzinLembur::query()->create([
                'jadwal_shift_id' => $jadwal->id,
                'lembur_id' => null,
                'karyawan_id' => $karyawan->id,
                'tanggal' => $jadwal->tanggal->toDateString(),
                'shift_id' => $jadwal->shift_id,
                'pos_kerja_id' => $jadwal->pos_kerja_id,
                'jam_lembur' => $jamLemburEfektif,
                'catatan_lembur' => $jadwal->catatan_lembur,
                'alasan' => $data['alasan'],
                'pengganti_usulan_id' => $data['pengganti_usulan_id'] ?? null,
                'status' => StatusIzinLembur::Pending,
            ]);
        }

        $izin->load('karyawan');

        $penerima = User::role(['koordinator_shift', 'hrd', 'admin'])
            ->get()
            ->reject(fn (User $u) => $u->karyawan_id === $karyawan->id);

        Notification::send($penerima, new IzinLemburDiajukan($izin));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Pengajuan izin tidak masuk lembur berhasil dikirim.',
        ]);

        return back();
    }

    public function approve(ApproveIzinLemburRequest $request, IzinLembur $izinLembur): RedirectResponse
    {
        $data = $request->validated();
        $approver = $request->user()->karyawan;

        $berhasil = DB::transaction(function () use ($izinLembur, $data, $approver): bool {
            $izin = IzinLembur::query()->whereKey($izinLembur->id)->lockForUpdate()->firstOrFail();

            if ($izin->status !== StatusIzinLembur::Pending) {
                return false;
            }

            $izin->update([
                'status' => StatusIzinLembur::Disetujui,
                'pengganti_id' => $data['pengganti_id'],
                'diproses_oleh_id' => $approver?->id,
                'diproses_pada' => now(),
                'catatan_approval' => $data['catatan_approval'] ?? null,
            ]);

            $izin->load(['karyawan', 'pengganti', 'jadwalShift', 'lembur']);

            $tanggal = $izin->tanggal->toDateString();
            $catatanPengganti = "Pengganti lembur {$izin->karyawan->nama}";

            // Jika berasal dari entri OT terpisah (`lemburs`), pindahkan langsung ke pengganti
            // tanpa menyentuh jadwal shift reguler milik pengaju.
            if ($izin->lembur) {
                $catatanBaru = collect([$izin->lembur->catatan, $catatanPengganti])
                    ->filter()
                    ->implode(' · ');

                $izin->lembur->update([
                    'karyawan_id' => $data['pengganti_id'],
                    'catatan' => Str::limit($catatanBaru, 255, ''),
                ]);

                return true;
            }

            $isLibur = $this->lemburService->isHariLibur($izin->tanggal);

            $jadwalPengganti = JadwalShift::query()
                ->where('karyawan_id', $data['pengganti_id'])
                ->whereDate('tanggal', $tanggal)
                ->lockForUpdate()
                ->first();

            if ($isLibur) {
                $jamTambahan = max(0.0, round((float) $izin->jam_lembur - LemburService::JAM_SHIFT_HARI_LIBUR, 2));
                $jamTambahanNilai = $jamTambahan > 0.0 ? $jamTambahan : null;

                if ($izin->jadwalShift && ! $jadwalPengganti) {
                    // Pada hari libur/akhir pekan, seluruh shift adalah lembur: pindahkan jadwal shift ke pengganti
                    $catatanBaru = collect([$izin->catatan_lembur, $catatanPengganti])
                        ->filter()
                        ->implode(' · ');

                    $izin->jadwalShift->update([
                        'karyawan_id' => $data['pengganti_id'],
                        'jam_lembur' => $jamTambahanNilai,
                        'catatan_lembur' => Str::limit($catatanBaru, 255, ''),
                    ]);
                } else {
                    if ($izin->jadwalShift) {
                        $izin->jadwalShift->update([
                            'jam_lembur' => null,
                            'catatan_lembur' => null,
                        ]);
                    }

                    if ($jadwalPengganti && $jamTambahanNilai !== null) {
                        $totalJam = min(12.0, (float) ($jadwalPengganti->jam_lembur ?? 0) + $jamTambahanNilai);
                        $catatanGabung = collect([$jadwalPengganti->catatan_lembur, $catatanPengganti])
                            ->filter()
                            ->implode(' · ');

                        $jadwalPengganti->update([
                            'jam_lembur' => $totalJam,
                            'catatan_lembur' => Str::limit($catatanGabung, 255, ''),
                        ]);
                    }
                }

                return true;
            }

            // Batalkan perintah lembur pada jadwal pengaju (shift reguler hari kerja tetap berjalan)
            if ($izin->jadwalShift) {
                $izin->jadwalShift->update([
                    'jam_lembur' => null,
                    'catatan_lembur' => null,
                ]);
            }

            if ($jadwalPengganti) {
                $totalJam = min(12.0, (float) ($jadwalPengganti->jam_lembur ?? 0) + (float) $izin->jam_lembur);
                $catatanGabung = collect([$jadwalPengganti->catatan_lembur, $catatanPengganti])
                    ->filter()
                    ->implode(' · ');

                $jadwalPengganti->update([
                    'jam_lembur' => $totalJam,
                    'catatan_lembur' => Str::limit($catatanGabung, 255, ''),
                ]);
            } else {
                $catatanBaru = collect([$izin->catatan_lembur, $catatanPengganti])
                    ->filter()
                    ->implode(' · ');

                JadwalShift::query()->create([
                    'karyawan_id' => $data['pengganti_id'],
                    'shift_id' => $izin->shift_id,
                    'pos_kerja_id' => $izin->pos_kerja_id,
                    'tanggal' => $tanggal,
                    'jam_lembur' => $izin->jam_lembur,
                    'catatan_lembur' => Str::limit($catatanBaru, 255, ''),
                ]);
            }

            return true;
        });

        if (! $berhasil) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Pengajuan izin lembur ini sudah diproses sebelumnya.',
            ]);

            return back();
        }

        $izinLembur->refresh()->load(['karyawan.user', 'pengganti.user']);
        $izinLembur->karyawan?->user?->notify(new IzinLemburDiproses($izinLembur));
        $izinLembur->pengganti?->user?->notify(new IzinLemburDiproses($izinLembur, untukPengganti: true));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Izin tidak masuk lembur disetujui dan lembur dipindahkan ke pengganti.',
        ]);

        return back();
    }

    public function reject(Request $request, IzinLembur $izinLembur): RedirectResponse
    {
        $data = $request->validate([
            'catatan_approval' => ['nullable', 'string', 'max:255'],
        ]);

        $approver = $request->user()->karyawan;

        $berhasil = DB::transaction(function () use ($izinLembur, $data, $approver): bool {
            $izin = IzinLembur::query()->whereKey($izinLembur->id)->lockForUpdate()->firstOrFail();

            if ($izin->status !== StatusIzinLembur::Pending) {
                return false;
            }

            $izin->update([
                'status' => StatusIzinLembur::Ditolak,
                'diproses_oleh_id' => $approver?->id,
                'diproses_pada' => now(),
                'catatan_approval' => $data['catatan_approval'] ?? null,
            ]);

            return true;
        });

        if (! $berhasil) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Pengajuan izin lembur ini sudah diproses sebelumnya.',
            ]);

            return back();
        }

        $izinLembur->refresh()->load('karyawan.user');
        $izinLembur->karyawan?->user?->notify(new IzinLemburDiproses($izinLembur));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Pengajuan izin tidak masuk lembur ditolak.',
        ]);

        return back();
    }
}
