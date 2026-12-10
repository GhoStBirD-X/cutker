<?php

namespace App\Services;

use App\Models\HariLibur;
use App\Models\JadwalShift;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\Shift;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Perhitungan Tarif Upah Lembur (TUL) berdasarkan PP Nomor 35 Tahun 2021
 * (peraturan pelaksana UU Cipta Kerja) dan ketentuan pabrik:
 *
 * - Hari kerja biasa (Pasal 31 ayat 1):
 *   - Jam ke-1: 1,5x TUL
 *   - Jam ke-2 dst.: 2x TUL
 *   - Dihitung kumulatif per karyawan per hari (meski OT di lebih dari satu Pos Kerja).
 * - Hari istirahat mingguan (Sabtu/Minggu) atau hari libur resmi / tanggal merah:
 *   - Dihitung dari penugasan OT terpisah (`lemburs`) dengan tarif hari libur:
 *   - Jam ke-1 s/d ke-7: 2x TUL (7 x 2 = 14)
 *   - Jam ke-8: 3x TUL (1 x 3 = 3 -> total 8 jam = 17 TUL)
 *   - Jam ke-9 dst.: 4x TUL
 * - Jeda istirahat sebelum lembur: 15 menit setelah jam selesai shift efektif
 *   (khusus hari Jum'at Shift 1 selesai 16:30 karena Jum'atan -> lembur mulai 16:45).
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
     * Normalisasi durasi jam lembur efektif (>= 0, dibulatkan 4 desimal agar
     * konversi TUL maupun menit tetap akurat).
     * OT hanya dihitung dari penugasan OT terpisah (tidak otomatis dari shift
     * reguler pada hari Sabtu, Minggu, atau Tanggal Merah).
     */
    public function jamLemburEfektif(float $jamLembur): float
    {
        return max(0.0, round($jamLembur, 4));
    }

    /**
     * Konversi poin TUL ke durasi jam lembur (kebalikan dari `hitungTul`).
     * Jika karyawan sudah memiliki OT lain pada hari yang sama (`$jamSebelumnya > 0`),
     * `$poinTul` dihitung sebagai tambahan TUL di atas akumulasi hari tersebut.
     */
    public function tulKeJam(float $poinTul, bool $isHariLibur, float $jamSebelumnya = 0.0): float
    {
        $tulTambahan = max(0.0, $poinTul);

        if ($tulTambahan <= 0.0) {
            return 0.0;
        }

        $jamAwal = max(0.0, round($jamSebelumnya, 4));
        $tulAwal = $jamAwal > 0.0 ? $this->hitungTul($jamAwal, $isHariLibur)['poin_tul'] : 0.0;
        $totalTul = $tulAwal + $tulTambahan;

        if ($isHariLibur) {
            if ($totalTul <= 14.0) {
                $totalJam = $totalTul / 2.0;
            } elseif ($totalTul <= 17.0) {
                $totalJam = 7.0 + ($totalTul - 14.0) / 3.0;
            } else {
                $totalJam = 8.0 + ($totalTul - 17.0) / 4.0;
            }
        } else {
            if ($totalTul <= 1.5) {
                $totalJam = $totalTul / 1.5;
            } else {
                $totalJam = 1.0 + ($totalTul - 1.5) / 2.0;
            }
        }

        return max(0.0, round($totalJam - $jamAwal, 4));
    }

    /**
     * Hitung poin TUL (faktor pengali kumulatif) dan rincian per lapisan:
     * - Hari kerja biasa: Jam ke-1 = 1,5x, Jam ke-2 dst. = 2x
     * - Sabtu/Minggu/Tanggal Merah: Jam ke-1 s/d ke-7 = 2x, Jam ke-8 = 3x (8 jam = 17 TUL), Jam ke-9 dst. = 4x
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
        $jam = max(0.0, round($jamLembur, 4));
        $rincian = [];
        $totalPoin = 0.0;

        if ($jam > 0.0) {
            if ($isHariLibur) {
                $jamPertama = min($jam, 7.0);
                if ($jamPertama > 0.0) {
                    $poin = round($jamPertama * 2.0, 3);
                    $rincian[] = [
                        'tahap' => 'Jam ke-1 s/d ke-7',
                        'jam' => round($jamPertama, 4),
                        'pengali' => 2.0,
                        'poin' => $poin,
                    ];
                    $totalPoin += $poin;
                }

                $jamDelapan = max(0.0, min($jam - 7.0, 1.0));
                if ($jamDelapan > 0.0) {
                    $poin = round($jamDelapan * 3.0, 3);
                    $rincian[] = [
                        'tahap' => 'Jam ke-8',
                        'jam' => round($jamDelapan, 4),
                        'pengali' => 3.0,
                        'poin' => $poin,
                    ];
                    $totalPoin += $poin;
                }

                $jamSembilanPlus = max(0.0, $jam - 8.0);
                if ($jamSembilanPlus > 0.0) {
                    $poin = round($jamSembilanPlus * 4.0, 3);
                    $rincian[] = [
                        'tahap' => 'Jam ke-9 dst.',
                        'jam' => round($jamSembilanPlus, 4),
                        'pengali' => 4.0,
                        'poin' => $poin,
                    ];
                    $totalPoin += $poin;
                }
            } else {
                $jamPertama = min($jam, 1.0);
                if ($jamPertama > 0.0) {
                    $poin = round($jamPertama * 1.5, 3);
                    $rincian[] = [
                        'tahap' => 'Jam ke-1',
                        'jam' => round($jamPertama, 4),
                        'pengali' => 1.5,
                        'poin' => $poin,
                    ];
                    $totalPoin += $poin;
                }

                $jamBerikutnya = max(0.0, $jam - 1.0);
                if ($jamBerikutnya > 0.0) {
                    $poin = round($jamBerikutnya * 2.0, 3);
                    $rincian[] = [
                        'tahap' => 'Jam ke-2 dst.',
                        'jam' => round($jamBerikutnya, 4),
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
            'poin_tul' => round($totalPoin, 3),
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
     * Total jam OT karyawan pada satu tanggal tertentu dari entri lemburs
     * (dan sisa kolom legacy jadwal_shifts bila masih ada).
     */
    public function totalJamPadaTanggal(
        int $karyawanId,
        Carbon|string $tanggal,
        ?int $kecualikanLemburId = null,
    ): float {
        $dateStr = $tanggal instanceof Carbon ? $tanggal->toDateString() : Carbon::parse($tanggal)->toDateString();

        $dariLemburs = (float) Lembur::query()
            ->where('karyawan_id', $karyawanId)
            ->whereDate('tanggal', $dateStr)
            ->when($kecualikanLemburId !== null, fn ($query) => $query->whereKeyNot($kecualikanLemburId))
            ->sum('jam_lembur');

        $dariLegacy = (float) JadwalShift::query()
            ->where('karyawan_id', $karyawanId)
            ->whereDate('tanggal', $dateStr)
            ->whereNotNull('jam_lembur')
            ->where('jam_lembur', '>', 0)
            ->sum('jam_lembur');

        return round($dariLemburs + $dariLegacy, 4);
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
        ?int $kecualikanLemburId = null,
        ?array $tanggalLiburTerdaftar = null,
    ): float {
        $carbon = $tanggal instanceof Carbon ? $tanggal->copy() : Carbon::parse($tanggal);
        $awalMinggu = $carbon->copy()->startOfWeek(Carbon::MONDAY);
        $akhirMinggu = $carbon->copy()->endOfWeek(Carbon::SUNDAY);

        $libur = $tanggalLiburTerdaftar ?? $this->tanggalLiburDalamRentang($awalMinggu, $akhirMinggu);

        $lemburs = Lembur::query()
            ->where('karyawan_id', $karyawanId)
            ->whereBetween('tanggal', [$awalMinggu->toDateString(), $akhirMinggu->toDateString()])
            ->when($kecualikanLemburId !== null, fn ($query) => $query->whereKeyNot($kecualikanLemburId))
            ->get(['id', 'tanggal', 'jam_lembur']);

        $jadwalsLegacy = JadwalShift::query()
            ->where('karyawan_id', $karyawanId)
            ->whereBetween('tanggal', [$awalMinggu->toDateString(), $akhirMinggu->toDateString()])
            ->whereNotNull('jam_lembur')
            ->where('jam_lembur', '>', 0)
            ->get(['id', 'tanggal', 'jam_lembur']);

        $total = 0.0;

        foreach ($lemburs as $lembur) {
            if (! $this->isHariLibur($lembur->tanggal, $libur)) {
                $total += (float) $lembur->jam_lembur;
            }
        }

        foreach ($jadwalsLegacy as $jadwal) {
            if (! $this->isHariLibur($jadwal->tanggal, $libur)) {
                $total += (float) $jadwal->jam_lembur;
            }
        }

        return round($total, 4);
    }

    /**
     * Susun daftar peringatan lembut (soft warning) sesuai PP 35/2021 apabila
     * akumulasi durasi lembur hari kerja melebihi batas 4 jam/hari atau 18 jam/minggu.
     *
     * @return list<string>
     */
    public function evaluasiPeringatanBatas(
        int $karyawanId,
        Carbon|string $tanggal,
        float $jamLembur,
        ?int $kecualikanLemburId = null,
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

        $totalHari = round(
            $this->totalJamPadaTanggal($karyawanId, $carbon, $kecualikanLemburId) + $jamLembur,
            2,
        );

        if ($totalHari > self::BATAS_HARIAN_HARI_KERJA) {
            $peringatan[] = "total lembur hari ini ({$totalHari} jam) melebihi batas harian hari kerja PP 35/2021 (maks. 4 jam/hari)";
        }

        $totalMinggu = round(
            $this->totalJamHariKerjaMingguIni($karyawanId, $carbon, $kecualikanLemburId, $libur) + $jamLembur,
            2,
        );

        if ($totalMinggu > self::BATAS_MINGGUAN_HARI_KERJA) {
            $peringatan[] = "total lembur hari kerja minggu ini ({$totalMinggu} jam) melebihi batas PP 35/2021 (maks. 18 jam/minggu)";
        }

        return $peringatan;
    }

    /**
     * Ringkas akumulasi lembur + poin TUL kumulatif harian seorang karyawan
     * dari gabungan jadwal shift reguler (termasuk otomatis 17 TUL hari libur)
     * dan entri OT terpisah (`lemburs`) pada periode laporan.
     *
     * @param  Collection<int, JadwalShift>  $jadwals
     * @param  Collection<int, Lembur>  $lemburs
     * @param  list<string>  $tanggalLiburTerdaftar
     * @return array{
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
     * }
     */
    public function ringkasKaryawanHarian(
        Karyawan $karyawan,
        Collection $jadwals,
        Collection $lemburs,
        array $tanggalLiburTerdaftar,
    ): array {
        $jadwalsByDate = $jadwals->groupBy(fn (JadwalShift $j): string => $j->tanggal->toDateString());
        $lembursByDate = $lemburs->groupBy(fn (Lembur $l): string => $l->tanggal->toDateString());

        $semuaTanggal = $jadwalsByDate->keys()
            ->merge($lembursByDate->keys())
            ->unique()
            ->sort()
            ->values();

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
        /** @var array<string, array{jam: float, tul: float, is_libur: bool}> $harian */
        $harian = [];

        foreach ($semuaTanggal as $dateStr) {
            $isLibur = $this->isHariLibur($dateStr, $tanggalLiburTerdaftar);
            $jadwalHari = $jadwalsByDate->get($dateStr);
            $lemburHari = $lembursByDate->get($dateStr);

            $jamEntri = (float) ($lemburHari?->sum('jam_lembur') ?? 0);
            $jamLegacy = (float) ($jadwalHari?->sum('jam_lembur') ?? 0);
            $jamEfektif = $this->jamLemburEfektif($jamEntri + $jamLegacy);

            if ($jamEfektif <= 0.0) {
                continue;
            }

            $jumlahHariLembur++;
            $hasil = $this->hitungTul($jamEfektif, $isLibur);

            $harian[$dateStr] = [
                'jam' => $hasil['jam_lembur'],
                'tul' => $hasil['poin_tul'],
                'is_libur' => $isLibur,
            ];

            $totalJam += $hasil['jam_lembur'];
            $totalPoin += $hasil['poin_tul'];

            if ($isLibur) {
                $jamHariLibur += $hasil['jam_lembur'];
                $poinHariLibur += $hasil['poin_tul'];
            } else {
                $jamHariKerja += $hasil['jam_lembur'];
                $poinHariKerja += $hasil['poin_tul'];

                $kunciMinggu = Carbon::parse($dateStr)->startOfWeek(Carbon::MONDAY)->toDateString();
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
            'nip' => $karyawan->nip,
            'nama' => $karyawan->nama,
            'departemen' => $karyawan->departemen->nama_departemen,
            'total_jam_lembur' => round($totalJam, 2),
            'total_poin_tul' => round($totalPoin, 3),
            'jam_hari_kerja' => round($jamHariKerja, 2),
            'poin_tul_hari_kerja' => round($poinHariKerja, 3),
            'jam_hari_libur' => round($jamHariLibur, 2),
            'poin_tul_hari_libur' => round($poinHariLibur, 3),
            'jumlah_hari_lembur' => $jumlahHariLembur,
            'jumlah_berhak_makan' => $jumlahBerhakMakan,
            'melebihi_batas_harian' => $melebihiBatasHarian,
            'melebihi_batas_mingguan' => $melebihiBatasMingguan,
            'harian' => $harian,
        ];
    }
}
