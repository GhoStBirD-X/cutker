<?php

namespace App\Http\Controllers;

use App\Enums\StatusApproval;
use App\Enums\StatusIzinLembur;
use App\Enums\StatusKaryawan;
use App\Enums\StatusKompensasiCuti;
use App\Enums\StatusKonfirmasiKontrak;
use App\Enums\StatusPengajuan;
use App\Models\Approval;
use App\Models\IzinLembur;
use App\Models\JadwalShift;
use App\Models\Karyawan;
use App\Models\KompensasiCuti;
use App\Models\KonfirmasiKontrakCuti;
use App\Models\Lembur;
use App\Models\PengajuanCuti;
use App\Models\SaldoCuti;
use App\Services\ApprovalService;
use App\Services\LemburService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(public LemburService $lemburService) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $karyawan = $user->karyawan;

        $data = [];

        if ($karyawan) {
            $data['saldoCuti'] = SaldoCuti::query()
                ->with('jenisCuti')
                ->where('karyawan_id', $karyawan->id)
                ->aktif()
                ->whereHas('jenisCuti', fn ($query) => $query->sesuaiGender($karyawan->jenis_kelamin))
                ->get();

            $data['riwayatCuti'] = PengajuanCuti::query()
                ->with('jenisCuti')
                ->where('karyawan_id', $karyawan->id)
                ->latest('tanggal_pengajuan')
                ->limit(5)
                ->get();

            $data['resumeCuti'] = $karyawan->riwayatSaldoCutis()
                ->with('jenisCuti')
                ->whereHas('jenisCuti', fn ($query) => $query->sesuaiGender($karyawan->jenis_kelamin))
                ->latest('periode_selesai')
                ->limit(5)
                ->get();

            $data['menungguKonfirmasiKontrak'] = KonfirmasiKontrakCuti::query()
                ->where('karyawan_id', $karyawan->id)
                ->where('status', StatusKonfirmasiKontrak::Menunggu)
                ->exists();

            $jadwalMendatangSemua = JadwalShift::query()
                ->with(['shift', 'posKerja'])
                ->where('karyawan_id', $karyawan->id)
                ->whereDate('tanggal', '>=', today()->toDateString())
                ->orderBy('tanggal')
                ->limit(60)
                ->get();

            $lemburMendatang = Lembur::query()
                ->with(['shift', 'posKerja'])
                ->where('karyawan_id', $karyawan->id)
                ->whereDate('tanggal', '>=', today()->toDateString())
                ->orderBy('tanggal')
                ->orderBy('id')
                ->limit(10)
                ->get();

            $semuaTanggal = $jadwalMendatangSemua->pluck('tanggal')
                ->merge($lemburMendatang->pluck('tanggal'))
                ->filter();

            $hariLiburDates = $semuaTanggal->isNotEmpty()
                ? $this->lemburService->tanggalLiburDalamRentang(
                    $semuaTanggal->min(),
                    $semuaTanggal->max(),
                )
                : [];

            $data['jadwalShiftTerdekat'] = $jadwalMendatangSemua->take(5)->values();

            $data['jadwalLemburMendatang'] = $jadwalMendatangSemua
                ->filter(function (JadwalShift $jadwal) use ($hariLiburDates): bool {
                    $isLibur = $this->lemburService->isHariLibur($jadwal->tanggal, $hariLiburDates);

                    return $this->lemburService->jamLemburEfektif((float) ($jadwal->jam_lembur ?? 0), $isLibur) > 0.0;
                })
                ->take(5)
                ->values();

            $data['lemburMendatang'] = $lemburMendatang;
            $data['hariLiburDates'] = $hariLiburDates;
        }

        if ($user->hasAnyRole(['koordinator_shift', 'hrd', 'admin'])) {
            $data['izinLemburPendingCount'] = IzinLembur::query()
                ->where('status', StatusIzinLembur::Pending)
                ->count();
        }

        if ($user->hasAnyRole(['kepala_bagian', 'hrd', 'manager'])) {
            // Level HRD & Manager adalah kolam bersama: dihitung dari SELURUH
            // approval pending di level itu, bukan cuma yang approver_id-nya
            // cocok dengan diri sendiri (lihat ApprovalController::index()
            // & ApprovalPolicy untuk pola yang sama).
            $data['approvalPendingCount'] = Approval::query()
                ->where('status', StatusApproval::Pending)
                ->where(function ($query) use ($user, $karyawan) {
                    $query->where('approver_id', $karyawan?->id);

                    if ($user->hasRole('hrd')) {
                        $query->orWhere('level', ApprovalService::LEVEL_HRD);
                    }

                    if ($user->hasRole('manager')) {
                        $query->orWhere('level', ApprovalService::LEVEL_MANAGER);
                    }
                })
                ->count();
        }

        if ($user->hasAnyRole(['hrd', 'admin'])) {
            $data['ringkasanPabrik'] = [
                'total_karyawan_aktif' => Karyawan::query()->where('status', StatusKaryawan::Aktif)->count(),
                'total_pengajuan_pending' => PengajuanCuti::query()->where('status', StatusPengajuan::Pending)->count(),
                'total_pengajuan_bulan_ini' => PengajuanCuti::query()->whereMonth('tanggal_pengajuan', now()->month)->whereYear('tanggal_pengajuan', now()->year)->count(),
            ];

            $data['konfirmasiKontrakPendingCount'] = KonfirmasiKontrakCuti::query()->where('status', StatusKonfirmasiKontrak::Menunggu)->count();
            $data['kompensasiCutiPendingCount'] = KompensasiCuti::query()->where('status', StatusKompensasiCuti::MenungguDiproses)->count();
        }

        return Inertia::render('dashboard', $data);
    }
}
