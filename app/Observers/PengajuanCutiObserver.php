<?php

namespace App\Observers;

use App\Models\Absensi;
use App\Models\PengajuanCuti;
use App\Services\Absensi\AbsensiRekonsiliasiService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PengajuanCutiObserver
{
    public function __construct(
        protected AbsensiRekonsiliasiService $rekonsiliasiService,
    ) {}

    /**
     * Sinkronkan otomatis baris absensi yang sudah terimpor ketika pengajuan
     * cuti baru dibuat atau berubah status/tanggal (mis. Disetujui, Dibatalkan,
     * Ditolak, dicatat via Input Cuti HRD, atau Cuti Massal).
     */
    public function saved(PengajuanCuti $pengajuan): void
    {
        if (! $pengajuan->wasRecentlyCreated && ! $pengajuan->wasChanged(['status', 'tanggal_mulai', 'tanggal_selesai'])) {
            return;
        }

        $karyawanId = $pengajuan->karyawan_id;
        $tanggalMulai = $pengajuan->tanggal_mulai->copy();
        $tanggalSelesai = $pengajuan->tanggal_selesai->copy();

        $mulaiLama = $pengajuan->getOriginal('tanggal_mulai');
        $selesaiLama = $pengajuan->getOriginal('tanggal_selesai');

        if ($mulaiLama !== null) {
            $carbonMulaiLama = Carbon::parse($mulaiLama);
            if ($carbonMulaiLama->lessThan($tanggalMulai)) {
                $tanggalMulai = $carbonMulaiLama;
            }
        }

        if ($selesaiLama !== null) {
            $carbonSelesaiLama = Carbon::parse($selesaiLama);
            if ($carbonSelesaiLama->greaterThan($tanggalSelesai)) {
                $tanggalSelesai = $carbonSelesaiLama;
            }
        }

        DB::afterCommit(function () use ($karyawanId, $tanggalMulai, $tanggalSelesai): void {
            $adaAbsensi = Absensi::query()
                ->where('karyawan_id', $karyawanId)
                ->whereBetween('tanggal', [$tanggalMulai->toDateString(), $tanggalSelesai->toDateString()])
                ->exists();

            if (! $adaAbsensi) {
                return;
            }

            $this->rekonsiliasiService->sinkronkanUntukKaryawanPadaRentang(
                $karyawanId,
                $tanggalMulai,
                $tanggalSelesai,
            );
        });
    }
}
