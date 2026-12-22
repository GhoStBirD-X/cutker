<?php

namespace App\Services\Absensi;

use App\Models\JadwalShift;
use App\Models\Shift;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Mesin penalaran sesi kerja berbasis Dynamic Programming untuk sistem 3 shift
 * (Pagi, Siang, Malam lintas hari).
 *
 * Mengelompokkan deretan scan kronologis seorang karyawan menjadi sesi kerja
 * optimal per tanggal kerja (`tanggal_kerja`), memperhitungkan:
 * - Shift Malam (Shift 3) lintas hari (masuk malam / masuk telat 00:xx -> pulang pagi H+1)
 * - Lembur Shift 2 (Siang) pulang lewat tengah malam (00:01 – 05:00 H+1)
 * - Izin masuk awal & pulang awal (geser jam, mis. 05:xx -> 14:30)
 * - Double shift / lembur panjang (hingga 18 jam) dan scan istirahat di tengah shift
 * - Double human error (2× scan berdekatan di zona Masuk atau zona Pulang)
 * - Kontinuitas shift antar-hari agar scan tunggal pulang pagi Shift Malam tidak
 *   keliru dianggap sebagai Shift Pagi lupa scan pulang, maupun memicu efek domino.
 */
class PenalarSesiAbsensi
{
    /** Ambang minimum selisih dua scan (menit) agar tidak dianggap double-tap jari. */
    public const DOUBLE_TAP_MENIT = 5;

    /** Ambang rentang minimum (menit) agar 2 scan dianggap pasangan Masuk + Pulang. */
    public const MIN_RENTANG_KERJA_MENIT = 90;

    /** Ambang rentang maksimum (menit) scan ganda di sisi yang sama terhadap titik tengah shift. */
    public const MAX_RENTANG_ZONA_SAMA_MENIT = 150;

    /** Durasi maksimum 1 sesi kerja (18 jam — mengakomodasi double shift / lembur panjang). */
    private const MAX_DURASI_SESI_MENIT = 1080;

    /** Batas kedatangan paling awal sebelum jam mulai shift (6 jam, mis. OT awal Shift 3 mulai 17:00; dilindungi penalti khusus bagi karyawan Shift Pagi). */
    private const MAX_EARLY_IN_MENIT = 360;

    /** Batas kepulangan paling akhir setelah jam selesai shift (9,5 jam — OT panjang / double shift). */
    private const MAX_LATE_OUT_MENIT = 570;

    /** Ambang minimum masuk lebih awal (menit) untuk kompensasi geser jam kerja. */
    public const MIN_MASUK_AWAL_GESER_MENIT = 45;

    /** Batas maksimum pulang lebih awal (menit) yang masih dapat dikompensasi geser jam kerja. */
    public const MAX_PULANG_AWAL_GESER_MENIT = 180;

    private const SINGLE_PUNCH_BASE_COST = 500.0;

    private const SAME_SHIFT_CONTINUITY_BONUS = -60.0;

    private const DATE_COLLISION_PENALTY = 900.0;

    private const SCHEDULE_MATCH_BONUS = -85.0;

    private const LEMBUR_MATCH_BONUS = -65.0;

    /**
     * @param  list<array{
     *     waktu: Carbon,
     *     status_io: string|null,
     *     pin: string|null,
     *     nama: string|null,
     *     sumber: string
     * }>  $rawScans
     * @param  array<string, JadwalShift>  $jadwalPerTanggal
     * @param  array<string, Shift>  $lemburPerTanggal
     * @param  Collection<int, Shift>  $katalogShift
     * @return array<string, array{
     *     pin_mesin: string|null,
     *     nama_di_mesin: string|null,
     *     sumber_cocok: string,
     *     jam_masuk: Carbon|null,
     *     jam_pulang: Carbon|null,
     *     log_scan: list<string>,
     *     catatan_agregasi: string|null,
     *     shift_terdeteksi: Shift|null
     * }>
     */
    public function susunSesiHarian(
        array $rawScans,
        array $jadwalPerTanggal,
        array $lemburPerTanggal,
        Collection $katalogShift,
        ?string $periodeMulaiGlobal = null,
    ): array {
        if ($rawScans === []) {
            return [];
        }

        // 1. Urutkan kronologis & deduplikasi double-tap (< 5 menit) sambil menyimpan log mentah
        usort($rawScans, fn (array $a, array $b): int => $a['waktu']->getTimestamp() <=> $b['waktu']->getTimestamp());

        $scanBersih = [];
        $logPerScan = [];
        foreach ($rawScans as $scan) {
            $ts = $scan['waktu']->getTimestamp();
            if ($scanBersih !== []) {
                $indeksTerakhir = array_key_last($scanBersih);
                if (abs($ts - $scanBersih[$indeksTerakhir]['ts']) < self::DOUBLE_TAP_MENIT * 60) {
                    $logPerScan[$indeksTerakhir][] = $scan['waktu']->format('Y-m-d H:i:s');

                    continue;
                }
            }

            $scanBersih[] = [
                'waktu' => $scan['waktu'],
                'ts' => $ts,
                'tanggal' => $scan['waktu']->toDateString(),
                'jam' => (int) $scan['waktu']->hour,
                'status_io' => $scan['status_io'],
                'pin' => $scan['pin'],
                'nama' => $scan['nama'],
                'sumber' => $scan['sumber'],
            ];
            $logPerScan[array_key_last($scanBersih)] = [$scan['waktu']->format('Y-m-d H:i:s')];
        }

        $n = count($scanBersih);
        $tanggalPertamaKaryawan = $scanBersih[0]['tanggal'];

        // Cek apakah status_io pada batch karyawan ini benar-benar informatif (ada 'in' DAN 'out')
        // karena banyak mesin finger default menulis semua scan sebagai 'in' (Check-In).
        $adaIn = false;
        $adaOut = false;
        foreach ($scanBersih as $s) {
            if ($s['status_io'] === 'in') {
                $adaIn = true;
            } elseif ($s['status_io'] === 'out') {
                $adaOut = true;
            }
        }
        $statusIoInformatif = $adaIn && $adaOut;

        // 2. Bangun katalog definisi shift (shift DB + fallback virtual untuk slot waktu yang kosong)
        $daftarShift = $this->bangunDaftarShift($katalogShift, $jadwalPerTanggal, $lemburPerTanggal);

        // 3. Dynamic Programming: segmentasi optimal P[0..n-1] menjadi sesi kerja harian
        // State di indeks $i adalah peta [stateKey => ['cost' => float, 'prev_i' => int, 'prev_state' => ?string, 'sesi' => ?array]]
        /** @var array<int, array<string, array{cost: float, prev_i: int, prev_state: ?string, sesi: ?array<string, mixed>}>> $dp */
        $dp = [];
        $dp[0]['__START__'] = [
            'cost' => 0.0,
            'prev_i' => -1,
            'prev_state' => null,
            'sesi' => null,
        ];

        for ($i = 0; $i < $n; $i++) {
            if (! isset($dp[$i]) || $dp[$i] === []) {
                continue;
            }

            $tsMulai = $scanBersih[$i]['ts'];

            for ($j = $i; $j < $n; $j++) {
                $durasiMenit = intdiv($scanBersih[$j]['ts'] - $tsMulai, 60);
                if ($durasiMenit > self::MAX_DURASI_SESI_MENIT) {
                    break;
                }

                $kandidatSesi = $this->bangunKandidatSesi(
                    $scanBersih,
                    $i,
                    $j,
                    $durasiMenit,
                    $daftarShift,
                    $jadwalPerTanggal,
                    $lemburPerTanggal,
                    $statusIoInformatif,
                );

                if ($kandidatSesi === []) {
                    continue;
                }

                $nextIdx = $j + 1;

                foreach ($dp[$i] as $prevStateKey => $prevNode) {
                    $prevSesi = $prevNode['sesi'];

                    foreach ($kandidatSesi as $sesi) {
                        $biayaTransisi = $this->hitungBiayaTransisi($prevSesi, $sesi);
                        if ($biayaTransisi === null) {
                            continue;
                        }

                        $totalBiaya = $prevNode['cost'] + $sesi['cost'] + $biayaTransisi;
                        $stateKey = $sesi['tanggal'].'|'.$sesi['shift_key'];

                        if (! isset($dp[$nextIdx][$stateKey]) || $totalBiaya < $dp[$nextIdx][$stateKey]['cost']) {
                            $dp[$nextIdx][$stateKey] = [
                                'cost' => $totalBiaya,
                                'prev_i' => $i,
                                'prev_state' => $prevStateKey,
                                'sesi' => $sesi,
                            ];
                        }
                    }
                }
            }
        }

        // 4. Backtrack jalur biaya minimum dari indeks $n
        if (! isset($dp[$n]) || $dp[$n] === []) {
            return [];
        }

        $bestStateKey = null;
        $bestCost = INF;
        foreach ($dp[$n] as $stateKey => $node) {
            if ($node['cost'] < $bestCost) {
                $bestCost = $node['cost'];
                $bestStateKey = $stateKey;
            }
        }

        $sesiTerpilih = [];
        $curIdx = $n;
        $curKey = $bestStateKey;
        while ($curIdx > 0 && $curKey !== null) {
            $node = $dp[$curIdx][$curKey];
            if ($node['sesi'] !== null) {
                $sesiTerpilih[] = $node['sesi'];
            }
            $curIdx = $node['prev_i'];
            $curKey = $node['prev_state'];
        }
        $sesiTerpilih = array_reverse($sesiTerpilih);

        // 5. Konversi sesi terpilih menjadi hasil harian, menangani sisa scan pagi awal periode
        return $this->susunHasilHarian(
            $sesiTerpilih,
            $scanBersih,
            $logPerScan,
            $jadwalPerTanggal,
            $lemburPerTanggal,
            $tanggalPertamaKaryawan,
            $periodeMulaiGlobal,
        );
    }

    /**
     * Cek apakah shift melintasi tengah malam (jam_selesai < jam_mulai).
     */
    public function adalahShiftLintasHari(Shift $shift): bool
    {
        return $shift->jam_selesai->format('H:i') < $shift->jam_mulai->format('H:i');
    }

    /**
     * Rentang waktu shift efektif pada tanggal kerja tertentu (termasuk jam_selesai_jumat
     * dan +1 hari bila lintas hari).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function rentangWaktuShift(string $tanggal, Shift $shift): array
    {
        $mulaiShift = Carbon::parse($tanggal.' '.$shift->jam_mulai->format('H:i:s'));
        $selesaiShift = Carbon::parse($tanggal.' '.$shift->jamSelesaiPada($tanggal).':00');

        if ($this->adalahShiftLintasHari($shift)) {
            $selesaiShift = $selesaiShift->addDay();
        }

        return [$mulaiShift, $selesaiShift];
    }

    /**
     * Membangun daftar shift acuan untuk DP: seluruh Shift dari database ditambah
     * shift virtual sementara bila ada slot waktu 3-shift yang belum terdaftar di DB
     * (mis. pada skenario unit test parsial tanpa seeder shift lengkap).
     *
     * @param  Collection<int, Shift>  $katalogShift
     * @param  array<string, JadwalShift>  $jadwalPerTanggal
     * @param  array<string, Shift>  $lemburPerTanggal
     * @return list<array{
     *     key: string,
     *     shift: Shift|null,
     *     jam_mulai: string,
     *     jam_selesai: string,
     *     jam_selesai_jumat: string|null,
     *     lintas_hari: bool
     * }>
     */
    private function bangunDaftarShift(
        Collection $katalogShift,
        array $jadwalPerTanggal,
        array $lemburPerTanggal,
    ): array {
        $shiftsById = [];
        foreach ($katalogShift as $s) {
            $shiftsById[$s->id] = $s;
        }
        foreach ($jadwalPerTanggal as $j) {
            if ($j->shift !== null) {
                $shiftsById[$j->shift->id] = $j->shift;
            }
        }
        foreach ($lemburPerTanggal as $s) {
            $shiftsById[$s->id] = $s;
        }

        $daftar = [];
        $adaPagi = false;
        $adaSiang = false;
        $adaMalam = false;

        foreach ($shiftsById as $s) {
            $mulai = $s->jam_mulai->format('H:i');
            $selesai = $s->jam_selesai->format('H:i');
            $lintasHari = $selesai < $mulai;

            $daftar[] = [
                'key' => 'id:'.$s->id,
                'shift' => $s,
                'jam_mulai' => $mulai,
                'jam_selesai' => $selesai,
                'jam_selesai_jumat' => $s->jam_selesai_jumat?->format('H:i'),
                'lintas_hari' => $lintasHari,
            ];

            if ($lintasHari || $mulai >= '20:00') {
                $adaMalam = true;
            } elseif ($mulai >= '12:00') {
                $adaSiang = true;
            } else {
                $adaPagi = true;
            }
        }

        if (! $adaPagi) {
            $daftar[] = [
                'key' => 'virtual:pagi',
                'shift' => null,
                'jam_mulai' => '07:00',
                'jam_selesai' => '15:30',
                'jam_selesai_jumat' => '16:30',
                'lintas_hari' => false,
            ];
        }
        if (! $adaSiang) {
            $daftar[] = [
                'key' => 'virtual:siang',
                'shift' => null,
                'jam_mulai' => '15:00',
                'jam_selesai' => '23:30',
                'jam_selesai_jumat' => null,
                'lintas_hari' => false,
            ];
        }
        if (! $adaMalam) {
            $daftar[] = [
                'key' => 'virtual:malam',
                'shift' => null,
                'jam_mulai' => '23:00',
                'jam_selesai' => '07:30',
                'jam_selesai_jumat' => null,
                'lintas_hari' => true,
            ];
        }

        return $daftar;
    }

    /**
     * Menghasilkan daftar kandidat sesi `(tanggal_kerja, shift, tipe, cost)` untuk irisan scan $P[i..j]$.
     *
     * @param  list<array{waktu: Carbon, ts: int, tanggal: string, jam: int, status_io: ?string, pin: ?string, nama: ?string, sumber: string}>  $scanBersih
     * @param  list<array{key: string, shift: ?Shift, jam_mulai: string, jam_selesai: string, jam_selesai_jumat: ?string, lintas_hari: bool}>  $daftarShift
     * @param  array<string, JadwalShift>  $jadwalPerTanggal
     * @param  array<string, Shift>  $lemburPerTanggal
     * @return list<array{
     *     i: int,
     *     j: int,
     *     tanggal: string,
     *     shift_key: string,
     *     shift: Shift|null,
     *     shift_def: array{key: string, shift: ?Shift, jam_mulai: string, jam_selesai: string, jam_selesai_jumat: ?string, lintas_hari: bool},
     *     tipe: 'lengkap'|'tunggal_in'|'tunggal_out',
     *     ganda_zona_sama: bool,
     *     early_in_menit: int,
     *     sesuai_jadwal_atau_lembur: bool,
     *     cost: float,
     *     mulai_shift_ts: int,
     *     selesai_shift_ts: int
     * }>
     */
    private function bangunKandidatSesi(
        array $scanBersih,
        int $i,
        int $j,
        int $durasiMenit,
        array $daftarShift,
        array $jadwalPerTanggal,
        array $lemburPerTanggal,
        bool $statusIoInformatif,
    ): array {
        $pertama = $scanBersih[$i];
        $terakhir = $scanBersih[$j];

        // Tanggal kandidat: selalu tanggal scan pertama; dan tanggal kemarin bila scan pertama < 13:00
        // (mengakomodasi pulang pagi Shift 3 hingga 12:59, masuk telat Shift 3 00:xx, atau pulang OT Shift 2 00:xx–05:xx).
        $kandidatTanggal = [$pertama['tanggal']];
        if ($pertama['jam'] < 13) {
            $kandidatTanggal[] = $pertama['waktu']->copy()->subDay()->toDateString();
        }

        $kandidat = [];

        foreach ($kandidatTanggal as $tgl) {
            $jadwal = $jadwalPerTanggal[$tgl] ?? null;
            $lembur = $lemburPerTanggal[$tgl] ?? null;

            foreach ($daftarShift as $shiftDef) {
                [$mulaiShiftTs, $selesaiShiftTs] = $this->rentangTsShiftDef($tgl, $shiftDef);
                $durasiShiftMenit = intdiv($selesaiShiftTs - $mulaiShiftTs, 60);
                $titikTengahTs = intdiv($mulaiShiftTs + $selesaiShiftTs, 2);

                $bonusKonteks = 0.0;
                $sesuaiJadwalAtauLembur = false;
                if ($jadwal !== null && $jadwal->shift_id !== null && $shiftDef['shift'] !== null && $shiftDef['shift']->id === $jadwal->shift_id) {
                    $bonusKonteks = self::SCHEDULE_MATCH_BONUS;
                    $sesuaiJadwalAtauLembur = true;
                } elseif ($lembur !== null && $shiftDef['shift'] !== null && $shiftDef['shift']->id === $lembur->id) {
                    $bonusKonteks = self::LEMBUR_MATCH_BONUS;
                    $sesuaiJadwalAtauLembur = true;
                }

                // Tentukan apakah irisan P[i..j] termasuk pasangan lengkap atau scan satu sisi (tunggal / ganda zona sama)
                $adalahGandaZonaSama = false;
                $adalahLengkap = false;

                if ($i === $j) {
                    $adalahLengkap = false;
                } elseif ($durasiMenit < self::MIN_RENTANG_KERJA_MENIT) {
                    $adalahGandaZonaSama = true;
                } elseif (
                    $durasiMenit < self::MAX_RENTANG_ZONA_SAMA_MENIT
                    && ($terakhir['ts'] <= $titikTengahTs || $pertama['ts'] >= $titikTengahTs)
                ) {
                    $adalahGandaZonaSama = true;
                } else {
                    $adalahLengkap = true;
                }

                if ($adalahLengkap) {
                    $biaya = $this->hitungBiayaSesiLengkap(
                        $pertama['ts'],
                        $terakhir['ts'],
                        $durasiMenit,
                        $mulaiShiftTs,
                        $selesaiShiftTs,
                        $durasiShiftMenit,
                        $j - $i - 1,
                        $pertama['status_io'],
                        $terakhir['status_io'],
                        $statusIoInformatif,
                    );

                    if ($biaya !== null) {
                        $kandidat[] = [
                            'i' => $i,
                            'j' => $j,
                            'tanggal' => $tgl,
                            'shift_key' => $shiftDef['key'],
                            'shift' => $shiftDef['shift'],
                            'shift_def' => $shiftDef,
                            'tipe' => 'lengkap',
                            'ganda_zona_sama' => false,
                            'early_in_menit' => max(0, intdiv($mulaiShiftTs - $pertama['ts'], 60)),
                            'sesuai_jadwal_atau_lembur' => $sesuaiJadwalAtauLembur,
                            'cost' => $biaya + $bonusKonteks,
                            'mulai_shift_ts' => $mulaiShiftTs,
                            'selesai_shift_ts' => $selesaiShiftTs,
                        ];
                    }
                } else {
                    // Evaluasi sebagai scan satu sisi: 'in' (lupa pulang) atau 'out' (lupa masuk)
                    foreach (['in', 'out'] as $peran) {
                        $anchorTs = $peran === 'in' ? $pertama['ts'] : $terakhir['ts'];
                        $anchorIo = $peran === 'in' ? $pertama['status_io'] : $terakhir['status_io'];

                        $biaya = $this->hitungBiayaSesiSatuSisi(
                            $anchorTs,
                            $peran,
                            $mulaiShiftTs,
                            $selesaiShiftTs,
                            $j - $i,
                            $anchorIo,
                            $statusIoInformatif,
                        );

                        if ($biaya !== null) {
                            $kandidat[] = [
                                'i' => $i,
                                'j' => $j,
                                'tanggal' => $tgl,
                                'shift_key' => $shiftDef['key'],
                                'shift' => $shiftDef['shift'],
                                'shift_def' => $shiftDef,
                                'tipe' => $peran === 'in' ? 'tunggal_in' : 'tunggal_out',
                                'ganda_zona_sama' => $adalahGandaZonaSama,
                                'early_in_menit' => 0,
                                'sesuai_jadwal_atau_lembur' => $sesuaiJadwalAtauLembur,
                                'cost' => $biaya + $bonusKonteks,
                                'mulai_shift_ts' => $mulaiShiftTs,
                                'selesai_shift_ts' => $selesaiShiftTs,
                            ];
                        }
                    }
                }
            }
        }

        // Jaring pengaman untuk 1 scan tunggal: selalu sediakan fallback bila semua shift kustom di luar jangkauan
        if ($kandidat === [] && $i === $j) {
            $shiftPertama = $daftarShift[0];
            [$mulaiTs, $selesaiTs] = $this->rentangTsShiftDef($pertama['tanggal'], $shiftPertama);
            $peran = ($pertama['jam'] >= 13 && $pertama['jam'] < 20) ? 'out' : 'in';

            $kandidat[] = [
                'i' => $i,
                'j' => $j,
                'tanggal' => $pertama['tanggal'],
                'shift_key' => $shiftPertama['key'],
                'shift' => null,
                'shift_def' => $shiftPertama,
                'tipe' => $peran === 'in' ? 'tunggal_in' : 'tunggal_out',
                'ganda_zona_sama' => false,
                'early_in_menit' => 0,
                'sesuai_jadwal_atau_lembur' => false,
                'cost' => 1200.0,
                'mulai_shift_ts' => $mulaiTs,
                'selesai_shift_ts' => $selesaiTs,
            ];
        }

        return $kandidat;
    }

    /**
     * Menghitung biaya kecocokan sesi lengkap (Masuk + Pulang) terhadap rentang shift.
     * Mengembalikan `null` jika secara fisik tidak masuk akal untuk shift tersebut.
     */
    private function hitungBiayaSesiLengkap(
        int $inTs,
        int $outTs,
        int $durasiMenit,
        int $mulaiShiftTs,
        int $selesaiShiftTs,
        int $durasiShiftMenit,
        int $jumlahScanTengah,
        ?string $inIo,
        ?string $outIo,
        bool $statusIoInformatif,
    ): ?float {
        $earlyIn = max(0, intdiv($mulaiShiftTs - $inTs, 60));
        $lateIn = max(0, intdiv($inTs - $mulaiShiftTs, 60));
        $earlyOut = max(0, intdiv($selesaiShiftTs - $outTs, 60));
        $lateOut = max(0, intdiv($outTs - $selesaiShiftTs, 60));

        // Batas kelayakan fisik
        if ($earlyIn > self::MAX_EARLY_IN_MENIT) {
            return null;
        }
        if ($inTs > $selesaiShiftTs - 3600) {
            return null;
        }
        if ($outTs < $mulaiShiftTs + 3600) {
            return null;
        }
        if ($lateOut > self::MAX_LATE_OUT_MENIT) {
            return null;
        }
        // Double shift / OT ekstrem (> 5 jam setelah jam selesai) hanya masuk akal bila
        // karyawan benar-benar memulai shift pertama di dekat jam mulai (bukan terlambat > 90 mnt
        // lalu pulang keesokan paginya — yang sebenarnya 2 hari lupa absen berurutan).
        if ($lateOut > 300 && $lateIn > 90) {
            return null;
        }

        // Biaya masuk awal (0-45m sangat normal, 45-300m izin masuk cepat / OT awal Shift 3, >300m OT awal ekstra s.d. 6 jam)
        $biayaEarlyIn = 0.20 * min($earlyIn, 45)
            + 0.30 * min(max(0, $earlyIn - 45), 255)
            + 0.60 * max(0, $earlyIn - 300);

        // Biaya terlambat
        $biayaLateIn = $lateIn <= 180
            ? (float) $lateIn
            : 180.0 + 1.50 * ($lateIn - 180);

        // Biaya pulang cepat (ringan jika memenuhi pola geser jam: masuk awal >= 45m & durasi terpenuhi)
        $adalahGeserJam = $earlyIn >= self::MIN_MASUK_AWAL_GESER_MENIT
            && $earlyOut > 0
            && $earlyOut <= self::MAX_PULANG_AWAL_GESER_MENIT
            && $durasiMenit >= ($durasiShiftMenit - 30);

        if ($adalahGeserJam) {
            $biayaEarlyOut = 0.25 * $earlyOut;
        } elseif ($earlyOut <= 240) {
            $biayaEarlyOut = (float) $earlyOut;
        } else {
            $biayaEarlyOut = 240.0 + 1.40 * ($earlyOut - 240);
        }

        // Biaya pulang lembur (0-5 jam sangat wajar — termasuk OT Shift 2 lewat 00:00 hingga 04:30)
        $biayaLateOut = 0.22 * min($lateOut, 300)
            + 1.45 * max(0, $lateOut - 300);

        $biaya = $biayaEarlyIn + $biayaLateIn + $biayaEarlyOut + $biayaLateOut
            + (12.0 * max(0, $jumlahScanTengah));

        if ($statusIoInformatif) {
            if ($inIo === 'in') {
                $biaya -= 25.0;
            } elseif ($inIo === 'out') {
                $biaya += 25.0;
            }

            if ($outIo === 'out') {
                $biaya -= 25.0;
            } elseif ($outIo === 'in') {
                $biaya += 25.0;
            }
        }

        return $biaya;
    }

    /**
     * Menghitung biaya kecocokan sesi satu sisi (1 scan tunggal atau 2+ scan berdekatan di zona yang sama).
     */
    private function hitungBiayaSesiSatuSisi(
        int $anchorTs,
        string $peran,
        int $mulaiShiftTs,
        int $selesaiShiftTs,
        int $jumlahScanEkstra,
        ?string $statusIo,
        bool $statusIoInformatif,
    ): ?float {
        $targetTs = $peran === 'in' ? $mulaiShiftTs : $selesaiShiftTs;
        $selisihMenit = intdiv($anchorTs - $targetTs, 60);

        if ($peran === 'in') {
            if ($selisihMenit < -self::MAX_EARLY_IN_MENIT || $selisihMenit > 300) {
                return null;
            }

            if ($selisihMenit <= 0) {
                $awal = -$selisihMenit;
                $biayaDekat = 0.20 * min($awal, 45)
                    + 0.45 * min(max(0, $awal - 45), 105)
                    + 0.65 * max(0, $awal - 150);
            } else {
                $biayaDekat = (float) $selisihMenit;
            }
        } else {
            if ($selisihMenit < -300 || $selisihMenit > 420) {
                return null;
            }

            if ($selisihMenit >= 0) {
                $biayaDekat = 0.22 * min($selisihMenit, 300)
                    + 1.20 * max(0, $selisihMenit - 300);
            } else {
                $biayaDekat = (float) (-$selisihMenit);
            }
        }

        $biaya = self::SINGLE_PUNCH_BASE_COST + $biayaDekat + (10.0 * max(0, $jumlahScanEkstra));

        if ($statusIoInformatif && $statusIo !== null) {
            $biaya += ($statusIo === $peran) ? -50.0 : 50.0;
        }

        return $biaya;
    }

    /**
     * Menghitung biaya transisi antar dua sesi kerja berurutan (kontinuitas shift mingguan,
     * proteksi bentrok tanggal kerja, dan batas waktu istirahat antar shift).
     *
     * @param  array<string, mixed>|null  $prevSesi
     * @param  array<string, mixed>  $curSesi
     */
    private function hitungBiayaTransisi(?array $prevSesi, array $curSesi): ?float
    {
        if ($prevSesi === null) {
            return 0.0;
        }

        $prevTgl = (string) $prevSesi['tanggal'];
        $curTgl = (string) $curSesi['tanggal'];

        if ($curTgl < $prevTgl) {
            return null;
        }

        if ($curTgl === $prevTgl) {
            return self::DATE_COLLISION_PENALTY;
        }

        $selisihHari = (int) round((strtotime($curTgl) - strtotime($prevTgl)) / 86400);
        if ($selisihHari > 7) {
            return 0.0;
        }

        // Sabtu (6) dan Ahad/Minggu (7) tidak boleh dijadikan sumber referensi shift
        // karena lembur akhir pekan kerap memakai shift berbeda dari minggu kerjanya;
        // kontinuitas & proteksi referensi shift hanya berlaku pada lingkup Senin–Jum'at.
        $prevAdalahAkhirPekan = $this->adalahAkhirPekan($prevTgl);
        $curAdalahAkhirPekan = $this->adalahAkhirPekan($curTgl);

        if ($prevAdalahAkhirPekan || $curAdalahAkhirPekan) {
            if ($selisihHari === 1) {
                $jedaIstirahatMenit = intdiv((int) $curSesi['mulai_shift_ts'] - (int) $prevSesi['selesai_shift_ts'], 60);
                if ($jedaIstirahatMenit < 240) {
                    return 140.0;
                }
            }

            return 0.0;
        }

        if ($curSesi['shift_key'] === $prevSesi['shift_key']) {
            return $selisihHari <= 4 ? self::SAME_SHIFT_CONTINUITY_BONUS : -35.0;
        }

        if ($selisihHari > 4) {
            return 0.0;
        }

        $biaya = $selisihHari === 1 ? 40.0 : 15.0;

        // Penalti berat jika perpindahan shift berurutan mustahil secara waktu istirahat
        // (mis. Shift Malam berakhir 07:30 H+1 lalu langsung Shift Pagi mulai 07:00 H+1).
        if ($selisihHari === 1) {
            $jedaIstirahatMenit = intdiv((int) $curSesi['mulai_shift_ts'] - (int) $prevSesi['selesai_shift_ts'], 60);
            if ($jedaIstirahatMenit < 240) {
                $biaya += 140.0;
            }
        }

        // Lindungi karyawan Shift Pagi / Office (Senin–Jum'at) dari penggabungan palsu
        // "pulang sore lupa masuk (18:xx) + masuk pagi besoknya lupa pulang (07:xx)"
        // menjadi 1 hari Shift Malam fiktif tanpa jadwal/lembur Shift Malam.
        $prevShiftPagi = empty($prevSesi['shift_def']['lintas_hari'])
            && ((string) ($prevSesi['shift_def']['jam_mulai'] ?? '00:00')) < '12:00';
        $curMalamTanpaJadwalMasukSore = ! empty($curSesi['shift_def']['lintas_hari'])
            && $curSesi['tipe'] === 'lengkap'
            && empty($curSesi['sesuai_jadwal_atau_lembur'])
            && ((int) ($curSesi['early_in_menit'] ?? 0)) >= 150;

        if ($selisihHari <= 2 && $prevShiftPagi && $curMalamTanpaJadwalMasukSore) {
            $biaya += 900.0;
        }

        return $biaya;
    }

    private function adalahAkhirPekan(string $tanggal): bool
    {
        return ((int) date('N', (int) strtotime($tanggal))) >= 6;
    }

    /**
     * Mengubah rangkaian sesi terpilih menjadi peta hasil per tanggal kerja, sekaligus
     * menangani sisa scan pagi pra-periode (mis. 07:48 hari pertama file export).
     *
     * @param  list<array<string, mixed>>  $sesiTerpilih
     * @param  list<array{waktu: Carbon, ts: int, tanggal: string, jam: int, status_io: ?string, pin: ?string, nama: ?string, sumber: string}>  $scanBersih
     * @param  array<int, list<string>>  $logPerScan
     * @param  array<string, JadwalShift>  $jadwalPerTanggal
     * @param  array<string, Shift>  $lemburPerTanggal
     * @return array<string, array{
     *     pin_mesin: string|null,
     *     nama_di_mesin: string|null,
     *     sumber_cocok: string,
     *     jam_masuk: Carbon|null,
     *     jam_pulang: Carbon|null,
     *     log_scan: list<string>,
     *     catatan_agregasi: string|null,
     *     shift_terdeteksi: Shift|null
     * }>
     */
    private function susunHasilHarian(
        array $sesiTerpilih,
        array $scanBersih,
        array $logPerScan,
        array $jadwalPerTanggal,
        array $lemburPerTanggal,
        string $tanggalPertamaKaryawan,
        ?string $periodeMulaiGlobal,
    ): array {
        $hasil = [];
        $sisaLogPraPeriode = [];

        // Indeks tanggal yang sudah memiliki sesi lain (untuk deteksi sisa scan pagi awal periode)
        $tanggalDenganSesi = [];
        foreach ($sesiTerpilih as $sesi) {
            $tanggalDenganSesi[(string) $sesi['tanggal']] = true;
        }

        // Cek apakah karyawan ini memiliki konteks Shift Malam / lintas hari pada sesi-sesi lainnya
        $adaSesiMalamLain = false;
        foreach ($sesiTerpilih as $sesi) {
            if ($sesi['tipe'] === 'lengkap' && ! empty($sesi['shift_def']['lintas_hari'])) {
                $adaSesiMalamLain = true;
                break;
            }
        }

        foreach ($sesiTerpilih as $sesi) {
            $i = (int) $sesi['i'];
            $j = (int) $sesi['j'];
            $tgl = (string) $sesi['tanggal'];
            $pertama = $scanBersih[$i];
            $terakhir = $scanBersih[$j];

            $semuaLog = [];
            for ($k = $i; $k <= $j; $k++) {
                foreach ($logPerScan[$k] ?? [$scanBersih[$k]['waktu']->format('Y-m-d H:i:s')] as $ts) {
                    $semuaLog[] = $ts;
                }
            }
            $semuaLog = array_values(array_unique($semuaLog));
            sort($semuaLog);

            // Penanganan sisa scan pagi hari pertama file export (mis. pulang Shift Malam kemarin
            // saat file baru dimulai hari ini, tanpa JadwalShift & tanpa Lembur pada tanggal kemarin):
            // jangan ciptakan baris SK hantu sebelum periode bila hari ini sudah punya sesi sendiri.
            $adalahPraPeriode = $tgl < $tanggalPertamaKaryawan
                && ($periodeMulaiGlobal === null || $tgl < $periodeMulaiGlobal || ! isset($jadwalPerTanggal[$tgl]) && ! isset($lemburPerTanggal[$tgl]));

            if (
                $adalahPraPeriode
                && $sesi['tipe'] === 'tunggal_out'
                && ! isset($jadwalPerTanggal[$tgl])
                && ! isset($lemburPerTanggal[$tgl])
            ) {
                $tglScanAsli = $pertama['tanggal'];
                if (isset($tanggalDenganSesi[$tglScanAsli])) {
                    foreach ($semuaLog as $ts) {
                        $sisaLogPraPeriode[$tglScanAsli][] = $ts;
                    }

                    continue;
                }

                // Jika hari asli TIDAK punya sesi lain dan tidak ada konteks Shift Malam lain pada
                // karyawan ini, jangan tarik scan tunggal ini ke tanggal sebelum periode.
                if (! $adaSesiMalamLain) {
                    $tgl = $tglScanAsli;
                    $sesi['tipe'] = ($pertama['jam'] >= 13 && $pertama['jam'] < 20) ? 'tunggal_out' : 'tunggal_in';
                }
            }

            $jamMasuk = null;
            $jamPulang = null;
            $catatanAgregasi = null;

            if ($sesi['tipe'] === 'lengkap') {
                $jamMasuk = $pertama['waktu'];
                $jamPulang = $terakhir['waktu'];
            } elseif ($sesi['tipe'] === 'tunggal_out') {
                $jamPulang = $terakhir['waktu'];
                if ($sesi['ganda_zona_sama']) {
                    $jamRingkas = array_map(fn (string $ts): string => Carbon::parse($ts)->format('H:i'), $semuaLog);
                    $jumlah = max(2, count($jamRingkas));
                    $catatanAgregasi = "Terdeteksi {$jumlah}× scan pulang berdekatan (".implode(', ', $jamRingkas).') — diduga lupa absen masuk';
                }
            } else {
                $jamMasuk = $pertama['waktu'];
                if ($sesi['ganda_zona_sama']) {
                    $jamRingkas = array_map(fn (string $ts): string => Carbon::parse($ts)->format('H:i'), $semuaLog);
                    $jumlah = max(2, count($jamRingkas));
                    $catatanAgregasi = "Terdeteksi {$jumlah}× scan masuk berdekatan (".implode(', ', $jamRingkas).') — diduga lupa absen pulang';
                }
            }

            /** @var Shift|null $shiftTerdeteksi */
            $shiftTerdeteksi = $sesi['shift'];

            if (isset($hasil[$tgl])) {
                // Kasus sangat jarang (2 sesi jatuh di tanggal kerja yang sama): gabungkan dengan aman
                $logGabung = array_values(array_unique(array_merge($hasil[$tgl]['log_scan'], $semuaLog)));
                sort($logGabung);
                $hasil[$tgl]['log_scan'] = $logGabung;

                $existingLengkap = $hasil[$tgl]['jam_masuk'] !== null && $hasil[$tgl]['jam_pulang'] !== null;
                $baruLengkap = $jamMasuk !== null && $jamPulang !== null;

                if ($baruLengkap && ! $existingLengkap) {
                    $hasil[$tgl]['jam_masuk'] = $jamMasuk;
                    $hasil[$tgl]['jam_pulang'] = $jamPulang;
                    $hasil[$tgl]['catatan_agregasi'] = $catatanAgregasi;
                    $hasil[$tgl]['shift_terdeteksi'] = $shiftTerdeteksi;
                } elseif (! $existingLengkap && ! $baruLengkap) {
                    $hasil[$tgl]['jam_masuk'] ??= $jamMasuk;
                    $hasil[$tgl]['jam_pulang'] ??= $jamPulang;
                }

                continue;
            }

            $hasil[$tgl] = [
                'pin_mesin' => $pertama['pin'],
                'nama_di_mesin' => $pertama['nama'],
                'sumber_cocok' => $pertama['sumber'],
                'jam_masuk' => $jamMasuk,
                'jam_pulang' => $jamPulang,
                'log_scan' => $semuaLog,
                'catatan_agregasi' => $catatanAgregasi,
                'shift_terdeteksi' => $shiftTerdeteksi,
            ];
        }

        // Tempelkan log sisa scan pagi pra-periode ke `log_scan` tanggal aslinya untuk jejak audit
        foreach ($sisaLogPraPeriode as $tgl => $logs) {
            if (! isset($hasil[$tgl])) {
                continue;
            }
            $gabung = array_values(array_unique(array_merge($hasil[$tgl]['log_scan'], $logs)));
            sort($gabung);
            $hasil[$tgl]['log_scan'] = $gabung;
        }

        return $hasil;
    }

    /**
     * @param  array{key: string, shift: ?Shift, jam_mulai: string, jam_selesai: string, jam_selesai_jumat: ?string, lintas_hari: bool}  $shiftDef
     * @return array{0: int, 1: int}
     */
    private function rentangTsShiftDef(string $tanggal, array $shiftDef): array
    {
        $mulaiTs = (int) strtotime($tanggal.' '.$shiftDef['jam_mulai'].':00');
        $adalahJumat = ((int) date('N', $mulaiTs)) === 5;
        $jamSelesai = ($adalahJumat && $shiftDef['jam_selesai_jumat'] !== null)
            ? $shiftDef['jam_selesai_jumat']
            : $shiftDef['jam_selesai'];

        $selesaiTs = (int) strtotime($tanggal.' '.$jamSelesai.':00');
        if ($shiftDef['lintas_hari'] || $selesaiTs <= $mulaiTs) {
            $selesaiTs += 86400;
        }

        return [$mulaiTs, $selesaiTs];
    }
}
