<?php

namespace App\Services;

use App\Models\HariLibur;
use App\Models\JadwalShift;
use App\Models\Shift;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Perhitungan Tarif Upah Lembur (TUL) berdasarkan PP Nomor 35 Tahun 2021
 * (peraturan pelaksana UU Cipta Kerja) untuk sistem waktu kerja 5 hari kerja
 * dan 40 jam seminggu:
 *
 * - Hari kerja biasa (Pasal 31 ayat 1):
 *   - Jam ke-1: 1,5x TUL
 *   - Jam ke-2 dst.: 2x TUL
 * - Hari istirahat mingguan (Sabtu/Minggu) atau hari libur resmi (Pasal 31 ayat 3):
 *   - Jam ke-1 s/d ke-8: 2x TUL
 *   - Jam ke-9: 3x TUL
 *   - Jam ke-10 s/d ke-12: 4x TUL
 * - Batas waktu lembur hari kerja (Pasal 26 ayat 1): maks. 4 jam/hari dan 18 jam/minggu.
 * - Hak makan & minuman >= 1.400 kkal (Pasal 29 ayat 1 huruf c): lembur >= 4 jam.
 */
class LemburService
{
    public const BATAS_HARIAN_HARI_KERJA = 4.0;

    public const BATAS_MINGGUAN_HARI_KERJA = 18.0;

    public const BATAS_HAK_MAKAN = 4.0;

    public const ISTIRAHAT_SEBELUM_LEMBUR_MENIT = 15;

    /**
     * Ambil daftar string tanggal "Y-m-d" hari libur terdaftar pada rentang tanggal.
     *
     * @return list<string>
     */
    public function tanggalLiburDalamRentang(Carbon|string $mulai, Carbon|string $selesai): array
    {
        $mulaiStr = $mulai instanceof Carbon ? $mulai->toDateString() : Carbon::parse($mulai)->toDateString();
        $selesaiStr = $selesai instanceof Carbon ? $selesai->toDateString() : Carbon::parse($selesai)->toDateString();

        return array_values(
            HariLibur::query()
                ->whereBetween('tanggal', [$mulaiStr, $selesaiStr])
                ->pluck('tanggal')
                ->map(fn ($tanggal): string => Carbon::parse($tanggal)->toDateString())
                ->unique()
                ->all(),
        );
    }

    /**
     * Cek apakah tanggal termasuk hari istirahat mingguan (Sabtu/Minggu) atau
     * hari libur resmi/perusahaan yang terdaftar di master HariLibur.
     *
     * @param  list<string>|null  $tanggalLiburTerdaftar
     */
    public function isHariLibur(Carbon|string $tanggal, ?array $tanggalLiburTerdaftar = null): bool
    {
        $carbon = $tanggal instanceof Carbon ? $tanggal : Carbon::parse($tanggal);

        if ($carbon->isWeekend()) {
            return true;
        }

        $dateStr = $carbon->toDateString();

        if ($tanggalLiburTerdaftar !== null) {
            return in_array($dateStr, $tanggalLiburTerdaftar, true);
        }

        return HariLibur::query()->whereDate('tanggal', $dateStr)->exists();
    }

    /**
     * Hitung poin TUL (faktor pengali kumulatif) dan rincian per lapisan sesuai
     * PP No. 35 Tahun 2021 Pasal 31 untuk pola 5 hari kerja / 40 jam seminggu.
     *
     * @return array{
     *     jenis_hari: 'hari_kerja'|'libur',
     *     jam_lembur: float,
     *     poin_tul: float,
     *     rincian: list<array{tahap: string, jam: float, pengali: float, poin: float}>,
     *     melebihi_batas_harian: bool,
     *     berhak_makan: bool
     * }
     */
    public function hitungTul(float $jamLembur, bool $isHariLibur): array
    {
        $jam = max(0.0, round($jamLembur, 2));
        $rincian = [];
        $totalPoin = 0.0;

        if ($jam > 0.0) {
            if ($isHariLibur) {
                // PP 35/2021 Pasal 31 ayat (3) — sistem 5 hari kerja:
                // Jam 1-8: 2x, Jam 9: 3x, Jam 10-12: 4x
                $jamPertama = min($jam, 8.0);
                if ($jamPertama > 0.0) {
                    $poin = round($jamPertama * 2.0, 4);
                    $rincian[] = [
                        'tahap' => 'Jam ke-1 s/d ke-8',
                        'jam' => round($jamPertama, 2),
                        'pengali' => 2.0,
                        'poin' => $poin,
                    ];
                    $totalPoin += $poin;
                }

                $jamSembilan = max(0.0, min($jam - 8.0, 1.0));
                if ($jamSembilan > 0.0) {
                    $poin = round($jamSembilan * 3.0, 4);
                    $rincian[] = [
                        'tahap' => 'Jam ke-9',
                        'jam' => round($jamSembilan, 2),
                        'pengali' => 3.0,
                        'poin' => $poin,
                    ];
                    $totalPoin += $poin;
                }

                $jamSepuluhPlus = max(0.0, $jam - 9.0);
                if ($jamSepuluhPlus > 0.0) {
                    $poin = round($jamSepuluhPlus * 4.0, 4);
                    $rincian[] = [
                        'tahap' => 'Jam ke-10 s/d ke-12',
                        'jam' => round($jamSepuluhPlus, 2),
                        'pengali' => 4.0,
                        'poin' => $poin,
                    ];
                    $totalPoin += $poin;
                }
            } else {
                // PP 35/2021 Pasal 31 ayat (1) — hari kerja biasa:
                // Jam 1: 1,5x, Jam 2 dst.: 2x
                $jamPertama = min($jam, 1.0);
                if ($jamPertama > 0.0) {
                    $poin = round($jamPertama * 1.5, 4);
                    $rincian[] = [
                        'tahap' => 'Jam ke-1',
                        'jam' => round($jamPertama, 2),
                        'pengali' => 1.5,
                        'poin' => $poin,
                    ];
                    $totalPoin += $poin;
                }

                $jamBerikutnya = max(0.0, $jam - 1.0);
                if ($jamBerikutnya > 0.0) {
                    $poin = round($jamBerikutnya * 2.0, 4);
                    $rincian[] = [
                        'tahap' => 'Jam ke-2 dst.',
                        'jam' => round($jamBerikutnya, 2),
                        'pengali' => 2.0,
                        'poin' => $poin,
                    ];
                    $totalPoin += $poin;
                }
            }
        }

        return [
            'jenis_hari' => $isHariLibur ? 'libur' : 'hari_kerja',
            'jam_lembur' => $jam,
            'poin_tul' => round($totalPoin, 4),
            'rincian' => $rincian,
            'melebihi_batas_harian' => ! $isHariLibur && $jam > self::BATAS_HARIAN_HARI_KERJA,
            'berhak_makan' => $jam >= self::BATAS_HAK_MAKAN,
        ];
    }

    /**
     * Hitung rentang waktu pelaksanaan lembur dimulai setelah jeda istirahat
     * 15 menit dari jam selesai shift efektif pada tanggal tersebut
     * (memperhitungkan jam_selesai_jumat, mis. Shift 1 Jumat sampai 16:30
     * karena Jum'atan, istirahat 16:30-16:45, lalu lembur mulai 16:45).
     *
     * @return array{
     *     istirahat_mulai: string,
     *     istirahat_selesai: string,
     *     istirahat_menit: int,
     *     jam_mulai_lembur: string,
     *     jam_selesai_lembur: string,
     *     lewat_hari: bool
     * }
     */
    public function hitungRentangLembur(Shift $shift, Carbon|string $tanggal, float $jamLembur): array
    {
        $jamSelesaiShiftStr = $shift->jamSelesaiPada($tanggal);
        [$jamAwal, $menitAwal] = array_map('intval', explode(':', $jamSelesaiShiftStr));

        $selesaiShiftMenit = $jamAwal * 60 + $menitAwal;
        $mulaiLemburMenitTotal = $selesaiShiftMenit + self::ISTIRAHAT_SEBELUM_LEMBUR_MENIT;
        $mulaiLemburMenit = $mulaiLemburMenitTotal % 1440;
        $durasiMenit = (int) round(max(0.0, $jamLembur) * 60);
        $selesaiMenitTotal = $mulaiLemburMenitTotal + $durasiMenit;
        $lewatHari = $selesaiMenitTotal >= 1440;
        $selesaiMenit = $selesaiMenitTotal % 1440;

        $jamMulaiStr = sprintf('%02d:%02d', intdiv($mulaiLemburMenit, 60), $mulaiLemburMenit % 60);
        $jamAkhirStr = sprintf('%02d:%02d', intdiv($selesaiMenit, 60), $selesaiMenit % 60);

        return [
            'istirahat_mulai' => $jamSelesaiShiftStr,
            'istirahat_selesai' => $jamMulaiStr,
            'istirahat_menit' => self::ISTIRAHAT_SEBELUM_LEMBUR_MENIT,
            'jam_mulai_lembur' => $jamMulaiStr,
            'jam_selesai_lembur' => $jamAkhirStr,
            'lewat_hari' => $lewatHari,
        ];
    }

    /**
     * Total jam lembur hari kerja biasa milik karyawan pada minggu yang sama
     * (Senin–Minggu), hanya menghitung hari kerja (tidak termasuk Sabtu, Minggu,
     * atau hari libur resmi sesuai Pasal 26 ayat 1 PP 35/2021).
     *
     * @param  list<string>|null  $tanggalLiburTerdaftar
     */
    public function totalJamHariKerjaMingguIni(
        int $karyawanId,
        Carbon|string $tanggal,
        ?int $kecualikanJadwalId = null,
        ?array $tanggalLiburTerdaftar = null,
    ): float {
        $carbon = $tanggal instanceof Carbon ? $tanggal->copy() : Carbon::parse($tanggal);
        $awalMinggu = $carbon->copy()->startOfWeek(Carbon::MONDAY);
        $akhirMinggu = $carbon->copy()->endOfWeek(Carbon::SUNDAY);

        $libur = $tanggalLiburTerdaftar ?? $this->tanggalLiburDalamRentang($awalMinggu, $akhirMinggu);

        $jadwals = JadwalShift::query()
            ->where('karyawan_id', $karyawanId)
            ->whereBetween('tanggal', [$awalMinggu->toDateString(), $akhirMinggu->toDateString()])
            ->whereNotNull('jam_lembur')
            ->where('jam_lembur', '>', 0)
            ->when($kecualikanJadwalId !== null, fn ($query) => $query->whereKeyNot($kecualikanJadwalId))
            ->get(['id', 'tanggal', 'jam_lembur']);

        $total = 0.0;

        foreach ($jadwals as $jadwal) {
            if (! $this->isHariLibur($jadwal->tanggal, $libur)) {
                $total += (float) $jadwal->jam_lembur;
            }
        }

        return round($total, 2);
    }

    /**
     * Susun daftar peringatan lembut (soft warning) sesuai PP 35/2021 apabila
     * durasi lembur hari kerja melebihi batas 4 jam/hari atau 18 jam/minggu.
     *
     * @return list<string>
     */
    public function evaluasiPeringatanBatas(
        int $karyawanId,
        Carbon|string $tanggal,
        float $jamLembur,
        ?int $kecualikanJadwalId = null,
    ): array {
        if ($jamLembur <= 0.0) {
            return [];
        }

        $carbon = $tanggal instanceof Carbon ? $tanggal->copy() : Carbon::parse($tanggal);
        $awalMinggu = $carbon->copy()->startOfWeek(Carbon::MONDAY);
        $akhirMinggu = $carbon->copy()->endOfWeek(Carbon::SUNDAY);
        $libur = $this->tanggalLiburDalamRentang($awalMinggu, $akhirMinggu);

        if ($this->isHariLibur($carbon, $libur)) {
            return [];
        }

        $peringatan = [];

        if ($jamLembur > self::BATAS_HARIAN_HARI_KERJA) {
            $peringatan[] = 'melebihi batas harian hari kerja PP 35/2021 (maks. 4 jam/hari)';
        }

        $totalMinggu = round(
            $this->totalJamHariKerjaMingguIni($karyawanId, $carbon, $kecualikanJadwalId, $libur) + $jamLembur,
            2,
        );

        if ($totalMinggu > self::BATAS_MINGGUAN_HARI_KERJA) {
            $peringatan[] = "total lembur hari kerja minggu ini ({$totalMinggu} jam) melebihi batas PP 35/2021 (maks. 18 jam/minggu)";
        }

        return $peringatan;
    }

    /**
     * Ringkas akumulasi lembur + poin TUL untuk kumpulan JadwalShift milik
     * seorang karyawan (dipakai di Laporan).
     *
     * @param  Collection<int, JadwalShift>  $items
     * @param  list<string>  $tanggalLiburTerdaftar
     * @return array{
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
     * }
     */
    public function ringkasUntukKaryawan(Collection $items, array $tanggalLiburTerdaftar): array
    {
        $karyawan = $items->firstOrFail()->karyawan;

        $totalJam = 0.0;
        $totalPoin = 0.0;
        $jamHariKerja = 0.0;
        $poinHariKerja = 0.0;
        $jamHariLibur = 0.0;
        $poinHariLibur = 0.0;
        $jumlahHariLembur = 0;
        $jumlahBerhakMakan = 0;
        $melebihiBatasHarian = false;
        /** @var array<string, float> $jamKerjaPerMinggu */
        $jamKerjaPerMinggu = [];

        foreach ($items as $jadwal) {
            $jam = (float) ($jadwal->jam_lembur ?? 0);

            if ($jam <= 0.0) {
                continue;
            }

            $jumlahHariLembur++;
            $isLibur = $this->isHariLibur($jadwal->tanggal, $tanggalLiburTerdaftar);
            $hasil = $this->hitungTul($jam, $isLibur);

            $totalJam += $hasil['jam_lembur'];
            $totalPoin += $hasil['poin_tul'];

            if ($isLibur) {
                $jamHariLibur += $hasil['jam_lembur'];
                $poinHariLibur += $hasil['poin_tul'];
            } else {
                $jamHariKerja += $hasil['jam_lembur'];
                $poinHariKerja += $hasil['poin_tul'];

                $kunciMinggu = $jadwal->tanggal->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
                $jamKerjaPerMinggu[$kunciMinggu] = round(($jamKerjaPerMinggu[$kunciMinggu] ?? 0.0) + $hasil['jam_lembur'], 2);
            }

            if ($hasil['berhak_makan']) {
                $jumlahBerhakMakan++;
            }

            if ($hasil['melebihi_batas_harian']) {
                $melebihiBatasHarian = true;
            }
        }

        $melebihiBatasMingguan = collect($jamKerjaPerMinggu)->contains(
            fn (float $totalMinggu): bool => $totalMinggu > self::BATAS_MINGGUAN_HARI_KERJA,
        );

        return [
            'karyawan_id' => $karyawan->id,
            'nama' => $karyawan->nama,
            'departemen' => $karyawan->departemen->nama_departemen,
            'total_jam_lembur' => round($totalJam, 2),
            'total_poin_tul' => round($totalPoin, 4),
            'jam_hari_kerja' => round($jamHariKerja, 2),
            'poin_tul_hari_kerja' => round($poinHariKerja, 4),
            'jam_hari_libur' => round($jamHariLibur, 2),
            'poin_tul_hari_libur' => round($poinHariLibur, 4),
            'jumlah_hari_lembur' => $jumlahHariLembur,
            'jumlah_berhak_makan' => $jumlahBerhakMakan,
            'melebihi_batas_harian' => $melebihiBatasHarian,
            'melebihi_batas_mingguan' => $melebihiBatasMingguan,
        ];
    }
}
