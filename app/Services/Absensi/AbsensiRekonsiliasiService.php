<?php

namespace App\Services\Absensi;

use App\Enums\MerekMesinAbsensi;
use App\Enums\StatusAbsensi;
use App\Enums\StatusKaryawan;
use App\Enums\StatusPengajuan;
use App\Models\Absensi;
use App\Models\HariLibur;
use App\Models\JadwalShift;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\PengajuanCuti;
use App\Models\Shift;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class AbsensiRekonsiliasiService
{
    /**
     * Ambang minimum selisih dua scan (dalam menit) agar tidak dianggap double-tap jari.
     */
    private const DOUBLE_TAP_MENIT = 5;

    /**
     * Ambang rentang minimum (menit) antara scan pertama & terakhir agar
     * dianggap pasangan Masuk + Pulang (bukan scan ganda berdekatan + lupa
     * absen pulang/masuk).
     */
    private const MIN_RENTANG_KERJA_MENIT = 90;

    /**
     * Ambang rentang maksimum (menit) untuk scan ganda yang seluruhnya berada
     * di sisi yang sama terhadap titik tengah shift (zona Masuk / zona Pulang).
     */
    private const MAX_RENTANG_ZONA_SAMA_MENIT = 150;

    /**
     * Mengagregasi baris cocok (Log Scan / Rekap Harian) menjadi rekaman harian
     * per (karyawan_id, tanggal), lalu melakukan cross-check read-only dengan
     * JadwalShift, PengajuanCuti, dan HariLibur.
     *
     * @param  list<array{record: array<string, mixed>, karyawan: Karyawan, sumber_cocok: string}>  $matchedRecords
     * @return array{
     *     periode_mulai: string|null,
     *     periode_selesai: string|null,
     *     rows: list<array{
     *         karyawan_id: int,
     *         karyawan_nip: string,
     *         karyawan_nama: string,
     *         departemen_nama: string|null,
     *         sumber_cocok: string,
     *         tanggal: string,
     *         pin_mesin: string|null,
     *         nama_di_mesin: string|null,
     *         merek_mesin: string,
     *         jam_masuk: string|null,
     *         jam_pulang: string|null,
     *         durasi_kerja_menit: int|null,
     *         log_scan: list<string>,
     *         jadwal_shift_id: int|null,
     *         shift_id: int|null,
     *         shift_nama: string|null,
     *         pengajuan_cuti_id: int|null,
     *         jenis_cuti_nama: string|null,
     *         konflik_cuti: bool,
     *         status: string,
     *         menit_terlambat: int,
     *         menit_pulang_cepat: int,
     *         keterangan: string|null
     *     }>
     * }
     */
    public function rekonsiliasi(
        array $matchedRecords,
        MerekMesinAbsensi $merekMesin,
        int $toleransiTerlambatMenit = 0,
        bool $sertakanAlphaDanCuti = true,
    ): array {
        if ($matchedRecords === []) {
            return [
                'periode_mulai' => null,
                'periode_selesai' => null,
                'rows' => [],
            ];
        }

        // Tentukan rentang tanggal seluruh baris cocok
        $semuaTanggal = array_map(fn (array $m): string => (string) $m['record']['tanggal'], $matchedRecords);
        $periodeMulai = min($semuaTanggal);
        $periodeSelesai = max($semuaTanggal);

        $karyawanIds = array_values(array_unique(array_map(fn (array $m): int => $m['karyawan']->id, $matchedRecords)));

        // Muat JadwalShift (termasuk 1 hari sebelum periode untuk konteks Shift Malam lintas hari)
        $awalQuery = Carbon::parse($periodeMulai)->subDay()->toDateString();
        $akhirQuery = Carbon::parse($periodeSelesai)->addDay()->toDateString();

        $jadwalQuery = JadwalShift::query()
            ->with(['shift', 'karyawan.departemen'])
            ->whereNotNull('karyawan_id')
            ->whereBetween('tanggal', [$awalQuery, $akhirQuery]);

        if (! $sertakanAlphaDanCuti) {
            $jadwalQuery->whereIn('karyawan_id', $karyawanIds);
        } else {
            $jadwalQuery->whereHas('karyawan', fn ($q) => $q->where('status', StatusKaryawan::Aktif)->orWhereIn('id', $karyawanIds));
        }

        /** @var Collection<int, JadwalShift> $semuaJadwal */
        $semuaJadwal = $jadwalQuery->get();

        // Peta jadwal: [karyawan_id][Y-m-d] => JadwalShift
        $jadwalMap = [];
        $semuaKaryawanTerlibat = [];
        foreach ($matchedRecords as $m) {
            $semuaKaryawanTerlibat[$m['karyawan']->id] = $m['karyawan'];
        }
        foreach ($semuaJadwal as $j) {
            if ($j->karyawan_id === null) {
                continue;
            }
            $jadwalMap[$j->karyawan_id][$j->tanggal->toDateString()] = $j;
            if ($j->karyawan !== null && ! isset($semuaKaryawanTerlibat[$j->karyawan_id])) {
                $semuaKaryawanTerlibat[$j->karyawan_id] = $j->karyawan;
            }
        }

        $semuaKaryawanIds = array_keys($semuaKaryawanTerlibat);

        // Muat penugasan Lembur (OT) lintas hari agar lembur Shift Malam di hari
        // libur/Minggu (tanpa JadwalShift) tetap dikenali sebagai shift lintas hari.
        $lemburLintasHariMap = [];
        Lembur::query()
            ->with('shift')
            ->whereIn('karyawan_id', $karyawanIds)
            ->whereBetween('tanggal', [$awalQuery, $akhirQuery])
            ->get()
            ->each(function (Lembur $lembur) use (&$lemburLintasHariMap): void {
                if ($lembur->shift !== null && $this->adalahShiftLintasHari($lembur->shift)) {
                    $lemburLintasHariMap[$lembur->karyawan_id][$lembur->tanggal->toDateString()] = $lembur->shift;
                }
            });

        // Kelompokkan record per karyawan untuk agregasi log scan / rekap harian
        $recordsPerKaryawan = [];
        foreach ($matchedRecords as $item) {
            $recordsPerKaryawan[$item['karyawan']->id][] = $item;
        }

        // Agregasi harian per [karyawan_id][tanggal]
        $harian = [];
        foreach ($recordsPerKaryawan as $karyawanId => $items) {
            $harian[$karyawanId] = $this->agregasiUntukKaryawan(
                $items,
                $jadwalMap[$karyawanId] ?? [],
                $lemburLintasHariMap[$karyawanId] ?? [],
            );
        }

        // Tambahkan slot kosong (tanpa scan) untuk karyawan aktif yang terjadwal shift dalam periode
        if ($sertakanAlphaDanCuti) {
            foreach ($semuaJadwal as $jadwal) {
                $kid = $jadwal->karyawan_id;
                $tgl = $jadwal->tanggal->toDateString();
                if ($kid === null || $tgl < $periodeMulai || $tgl > $periodeSelesai) {
                    continue;
                }
                if (! isset($harian[$kid][$tgl])) {
                    $harian[$kid][$tgl] = [
                        'pin_mesin' => $jadwal->karyawan?->pin_absensi,
                        'nama_di_mesin' => null,
                        'sumber_cocok' => 'jadwal_shift',
                        'jam_masuk' => null,
                        'jam_pulang' => null,
                        'log_scan' => [],
                        'catatan_agregasi' => null,
                    ];
                }
            }
        }

        // Muat PengajuanCuti (Disetujui, Pending, Ditolak, Dibatalkan) & HariLibur dalam 2 batch query
        [$cutiMap, $liburMap] = $this->muatKonteksCutiDanLibur($semuaKaryawanIds, $periodeMulai, $periodeSelesai);

        // Evaluasi status tiap (karyawan_id, tanggal)
        $rows = [];
        foreach ($harian as $karyawanId => $perTanggal) {
            $karyawan = $semuaKaryawanTerlibat[$karyawanId] ?? null;
            if (! $karyawan) {
                continue;
            }

            foreach ($perTanggal as $tgl => $data) {
                $jadwal = $jadwalMap[$karyawanId][$tgl] ?? null;
                $cuti = $this->pilihCutiRelevan($cutiMap[$karyawanId][$tgl] ?? []);
                $libur = $liburMap[$tgl] ?? null;

                $evaluasi = $this->evaluasiStatusHarian(
                    $tgl,
                    $data['jam_masuk'],
                    $data['jam_pulang'],
                    $jadwal,
                    $cuti,
                    $libur,
                    $toleransiTerlambatMenit,
                    $data['catatan_agregasi'],
                );

                $rows[] = [
                    'karyawan_id' => $karyawan->id,
                    'karyawan_nip' => $karyawan->nip,
                    'karyawan_nama' => $karyawan->nama,
                    'departemen_nama' => $karyawan->departemen?->nama_departemen,
                    'sumber_cocok' => $data['sumber_cocok'],
                    'tanggal' => $tgl,
                    'pin_mesin' => $data['pin_mesin'],
                    'nama_di_mesin' => $data['nama_di_mesin'],
                    'merek_mesin' => $merekMesin->value,
                    'jam_masuk' => $data['jam_masuk']?->format('Y-m-d H:i:s'),
                    'jam_pulang' => $data['jam_pulang']?->format('Y-m-d H:i:s'),
                    'durasi_kerja_menit' => $evaluasi['durasi_kerja_menit'],
                    'log_scan' => $data['log_scan'],
                    'jadwal_shift_id' => $jadwal?->id,
                    'shift_id' => $jadwal?->shift_id,
                    'shift_nama' => $jadwal?->shift?->nama_shift,
                    'pengajuan_cuti_id' => $evaluasi['pengajuan_cuti_id'],
                    'jenis_cuti_nama' => $evaluasi['jenis_cuti_nama'],
                    'konflik_cuti' => $evaluasi['konflik_cuti'],
                    'status' => $evaluasi['status']->value,
                    'menit_terlambat' => $evaluasi['menit_terlambat'],
                    'menit_pulang_cepat' => $evaluasi['menit_pulang_cepat'],
                    'keterangan' => $evaluasi['keterangan'],
                ];
            }
        }

        usort($rows, fn (array $a, array $b): int => [$b['tanggal'], 0] <=> [$a['tanggal'], 0] ?: strnatcasecmp($a['karyawan_nip'], $b['karyawan_nip']));

        return [
            'periode_mulai' => $periodeMulai,
            'periode_selesai' => $periodeSelesai,
            'rows' => $rows,
        ];
    }

    /**
     * Sinkronkan ulang baris `absensis` milik 1 karyawan pada rentang tanggal
     * tertentu (dipanggil otomatis dari PengajuanCutiObserver ketika status cuti
     * berubah menjadi Disetujui/Dibatalkan/Ditolak).
     */
    public function sinkronkanUntukKaryawanPadaRentang(int $karyawanId, CarbonInterface $mulai, CarbonInterface $selesai): int
    {
        $absensis = Absensi::query()
            ->with('importAbsensi:id,toleransi_terlambat_menit')
            ->where('karyawan_id', $karyawanId)
            ->whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
            ->get();

        if ($absensis->isEmpty()) {
            return 0;
        }

        return $this->sinkronkanKoleksiAbsensi($absensis, [$karyawanId], $mulai->toDateString(), $selesai->toDateString());
    }

    /**
     * Sinkronkan ulang seluruh baris `absensis` dalam rentang tanggal (tombol
     * "Sinkronkan Ulang Cuti & Shift" di halaman Absensi).
     */
    public function sinkronkanRentang(CarbonInterface $mulai, CarbonInterface $selesai, ?int $departemenId = null): int
    {
        $absensis = Absensi::query()
            ->with('importAbsensi:id,toleransi_terlambat_menit')
            ->whereBetween('tanggal', [$mulai->toDateString(), $selesai->toDateString()])
            ->when($departemenId, fn ($q) => $q->whereHas('karyawan', fn ($k) => $k->where('departemen_id', $departemenId)))
            ->get();

        if ($absensis->isEmpty()) {
            return 0;
        }

        /** @var list<int> $karyawanIds */
        $karyawanIds = array_values(array_map('intval', $absensis->pluck('karyawan_id')->unique()->all()));

        return $this->sinkronkanKoleksiAbsensi($absensis, $karyawanIds, $mulai->toDateString(), $selesai->toDateString());
    }

    /**
     * @param  Collection<int, Absensi>  $absensis
     * @param  list<int>  $karyawanIds
     */
    private function sinkronkanKoleksiAbsensi(Collection $absensis, array $karyawanIds, string $mulai, string $selesai): int
    {
        $jadwalMap = [];
        JadwalShift::query()
            ->with('shift')
            ->whereIn('karyawan_id', $karyawanIds)
            ->whereBetween('tanggal', [$mulai, $selesai])
            ->get()
            ->each(function (JadwalShift $j) use (&$jadwalMap): void {
                if ($j->karyawan_id !== null) {
                    $jadwalMap[$j->karyawan_id][$j->tanggal->toDateString()] = $j;
                }
            });

        [$cutiMap, $liburMap] = $this->muatKonteksCutiDanLibur($karyawanIds, $mulai, $selesai);

        $diperbarui = 0;

        foreach ($absensis as $absensi) {
            $tgl = $absensi->tanggal->toDateString();
            $jadwal = $jadwalMap[$absensi->karyawan_id][$tgl] ?? null;
            $cuti = $this->pilihCutiRelevan($cutiMap[$absensi->karyawan_id][$tgl] ?? []);
            $libur = $liburMap[$tgl] ?? null;
            $toleransi = $absensi->importAbsensi->toleransi_terlambat_menit ?? 0;

            // Pertahankan status manual Sakit (dengan/tanpa surat dokter) jika tidak ada
            // scan mesin maupun pengajuan cuti disetujui pada tanggal tersebut.
            $adalahSakitManual = $absensi->jam_masuk === null
                && $absensi->jam_pulang === null
                && in_array($absensi->status, [
                    StatusAbsensi::SakitDenganSurat,
                    StatusAbsensi::SakitTanpaSurat,
                ], true)
                && ($cuti === null || $cuti->status !== StatusPengajuan::Disetujui);

            if ($adalahSakitManual) {
                continue;
            }

            $evaluasi = $this->evaluasiStatusHarian(
                $tgl,
                $absensi->jam_masuk,
                $absensi->jam_pulang,
                $jadwal,
                $cuti,
                $libur,
                $toleransi,
            );

            $absensi->fill([
                'durasi_kerja_menit' => $evaluasi['durasi_kerja_menit'],
                'jadwal_shift_id' => $jadwal?->id,
                'shift_id' => $jadwal?->shift_id,
                'pengajuan_cuti_id' => $evaluasi['pengajuan_cuti_id'],
                'konflik_cuti' => $evaluasi['konflik_cuti'],
                'status' => $evaluasi['status'],
                'menit_terlambat' => $evaluasi['menit_terlambat'],
                'menit_pulang_cepat' => $evaluasi['menit_pulang_cepat'],
                'keterangan' => $evaluasi['keterangan'],
            ]);

            if ($absensi->isDirty()) {
                $absensi->save();
                $diperbarui++;
            }
        }

        return $diperbarui;
    }

    /**
     * Agregasi record milik 1 karyawan menjadi peta per tanggal (Y-m-d),
     * dengan dukungan Shift Malam lintas hari (jam_selesai < jam_mulai).
     *
     * @param  list<array{record: array<string, mixed>, karyawan: Karyawan, sumber_cocok: string}>  $items
     * @param  array<string, JadwalShift>  $jadwalPerTanggal
     * @param  array<string, Shift>  $lemburLintasHariPerTanggal
     * @return array<string, array{
     *     pin_mesin: string|null,
     *     nama_di_mesin: string|null,
     *     sumber_cocok: string,
     *     jam_masuk: Carbon|null,
     *     jam_pulang: Carbon|null,
     *     log_scan: list<string>,
     *     catatan_agregasi: string|null
     * }>
     */
    private function agregasiUntukKaryawan(
        array $items,
        array $jadwalPerTanggal,
        array $lemburLintasHariPerTanggal = [],
    ): array {
        $hasil = [];
        $rawScans = [];

        foreach ($items as $item) {
            $rec = $item['record'];
            $sumber = $item['sumber_cocok'];
            $pin = isset($rec['pin']) ? (string) $rec['pin'] : null;
            $nama = isset($rec['nama']) ? (string) $rec['nama'] : null;

            if ($rec['tipe'] === 'rekap_harian') {
                $tgl = (string) $rec['tanggal'];
                $masuk = isset($rec['jam_masuk']) ? Carbon::parse((string) $rec['jam_masuk']) : null;
                $pulang = isset($rec['jam_pulang']) ? Carbon::parse((string) $rec['jam_pulang']) : null;
                /** @var list<string> $scans */
                $scans = array_values(array_map('strval', (array) ($rec['semua_scan'] ?? [])));

                if (isset($hasil[$tgl])) {
                    // Gabungkan jika ada 2 baris rekap harian untuk tanggal yang sama
                    $masuk = $this->terawal($hasil[$tgl]['jam_masuk'], $masuk);
                    $pulang = $this->terakhir($hasil[$tgl]['jam_pulang'], $pulang);
                    $scans = array_values(array_unique(array_merge($hasil[$tgl]['log_scan'], $scans)));
                    sort($scans);
                }

                $catatanAgregasi = null;
                if ($masuk !== null && $pulang !== null) {
                    $cekGanda = $this->cekScanGandaZonaSama(
                        $tgl,
                        $masuk,
                        $pulang,
                        $scans,
                        $jadwalPerTanggal[$tgl] ?? null,
                    );
                    if ($cekGanda !== null) {
                        $masuk = $cekGanda['jam_masuk'];
                        $pulang = $cekGanda['jam_pulang'];
                        $catatanAgregasi = $cekGanda['catatan'];
                    }
                }

                $hasil[$tgl] = [
                    'pin_mesin' => $pin ?? ($hasil[$tgl]['pin_mesin'] ?? null),
                    'nama_di_mesin' => $nama ?? ($hasil[$tgl]['nama_di_mesin'] ?? null),
                    'sumber_cocok' => $sumber,
                    'jam_masuk' => $masuk,
                    'jam_pulang' => $pulang,
                    'log_scan' => $scans,
                    'catatan_agregasi' => $catatanAgregasi,
                ];
            } else {
                $rawScans[] = [
                    'waktu' => Carbon::parse((string) $rec['waktu_scan']),
                    'status_io' => isset($rec['status_io']) ? (string) $rec['status_io'] : null,
                    'pin' => $pin,
                    'nama' => $nama,
                    'sumber' => $sumber,
                ];
            }
        }

        if ($rawScans === []) {
            return $hasil;
        }

        // Urutkan kronologis; simpan semua scan mentah untuk audit log_scan
        usort($rawScans, fn (array $a, array $b): int => $a['waktu']->getTimestamp() <=> $b['waktu']->getTimestamp());

        // Deduplikasi double-tap (< 5 menit) namun simpan timestamp mentah yang dibuang
        $scanBersih = [];
        $semuaLogPerScan = [];
        foreach ($rawScans as $scan) {
            if ($scanBersih !== []) {
                $indeksTerakhir = array_key_last($scanBersih);
                $sebelumnya = $scanBersih[$indeksTerakhir];
                if (abs($scan['waktu']->diffInMinutes($sebelumnya['waktu'])) < self::DOUBLE_TAP_MENIT) {
                    $semuaLogPerScan[$indeksTerakhir][] = $scan['waktu']->format('Y-m-d H:i:s');

                    continue;
                }
            }
            $scanBersih[] = $scan;
            $semuaLogPerScan[array_key_last($scanBersih)] = [$scan['waktu']->format('Y-m-d H:i:s')];
        }

        // Indeks scan per tanggal kalender (untuk heuristik shift malam tanpa jadwal)
        $scanKalender = [];
        foreach ($scanBersih as $s) {
            $scanKalender[$s['waktu']->toDateString()][] = $s['waktu'];
        }

        // Tetapkan tiap scan ke tanggal kerja (memperhitungkan Shift 3 / Shift Malam lintas hari!)
        $grupTanggal = [];
        $logMentahTanggal = [];
        $pulangLintasHariPadaTanggal = [];

        foreach ($scanBersih as $idx => $scan) {
            $waktu = $scan['waktu'];
            $tglScan = $waktu->toDateString();
            $tglKemarin = $waktu->copy()->subDay()->toDateString();
            $tglTarget = $tglScan;

            $jadwalKemarin = $jadwalPerTanggal[$tglKemarin] ?? null;
            $jadwalHariIni = $jadwalPerTanggal[$tglScan] ?? null;

            $shiftLintasHariKemarin = null;
            if ($jadwalKemarin !== null && $jadwalKemarin->shift !== null && $this->adalahShiftLintasHari($jadwalKemarin->shift)) {
                $shiftLintasHariKemarin = $jadwalKemarin->shift;
            } elseif (isset($lemburLintasHariPerTanggal[$tglKemarin])) {
                $shiftLintasHariKemarin = $lemburLintasHariPerTanggal[$tglKemarin];
            }

            $hariIniShiftPagi = $jadwalHariIni !== null
                && $jadwalHariIni->shift !== null
                && ! $this->adalahShiftLintasHari($jadwalHariIni->shift)
                && $jadwalHariIni->shift->jam_mulai->format('H:i') < '12:00';

            if ($shiftLintasHariKemarin !== null) {
                $batasPulang = Carbon::parse($tglScan.' '.$shiftLintasHariKemarin->jamSelesaiPada($tglKemarin))->addHours(4);
                $sudahAdaMasukKemarin = isset($grupTanggal[$tglKemarin]);

                // Tarik scan pagi H+1 (atau masuk telat lewat tengah malam 00:xx) ke Shift Malam / Lembur Malam kemarin
                if ($waktu->lessThanOrEqualTo($batasPulang) && ($sudahAdaMasukKemarin || $scan['status_io'] === 'out' || ! $hariIniShiftPagi)) {
                    $tglTarget = $tglKemarin;
                    $pulangLintasHariPadaTanggal[$tglScan] = true;
                }
            } elseif ($jadwalKemarin === null && $waktu->hour < 11 && isset($grupTanggal[$tglKemarin])) {
                // Heuristik Shift Malam / Lembur Malam tanpa JadwalShift pada hari kemarin
                // (mis. lembur hari Minggu masuk 22:30 lalu Senin terjadwal Shift 3 / Shift Siang / tanpa jadwal):
                // Berlaku bila kemarin memiliki scan masuk malam yang masih terbuka (belum berpasangan).
                $grupKemarin = $grupTanggal[$tglKemarin];
                $pertamaKemarin = $grupKemarin[0]['waktu'];
                $terakhirKemarin = $grupKemarin[array_key_last($grupKemarin)]['waktu'];
                $rentangKemarinMenit = (int) $pertamaKemarin->diffInMinutes($terakhirKemarin);
                $kemarinMasihTerbuka = $rentangKemarinMenit < self::MIN_RENTANG_KERJA_MENIT;
                $jarakMenit = (int) $terakhirKemarin->diffInMinutes($waktu);

                if ($kemarinMasihTerbuka && $jarakMenit >= 240 && $jarakMenit <= 900) {
                    $adaPulangSiangSore = collect($scanKalender[$tglScan] ?? [])->contains(
                        fn (Carbon $w): bool => $w->hour >= 13 && $w->hour < 18,
                    );

                    if ($pertamaKemarin->hour >= 20 && (! $hariIniShiftPagi || ! $adaPulangSiangSore)) {
                        // Scan masuk malam >= 20:00 (mis. 22:30 lembur Minggu) punya prioritas
                        // mengklaim scan pulang pagi H+1 (mis. 07:48 Senin), meskipun H+1
                        // terjadwal Shift 3 (masuk 22:43) atau ada scan masuk sore lagi (18:24).
                        $tglTarget = $tglKemarin;
                        $pulangLintasHariPadaTanggal[$tglScan] = true;
                    } elseif ($pertamaKemarin->hour >= 18 && ! $hariIniShiftPagi && ! $adaPulangSiangSore) {
                        // Scan masuk awal 18:00–19:59 (mis. 18:24): tarik pulang pagi H+1 bila H+1
                        // bukan shift pagi dan tidak ada pulang siang/sore (13:00–17:59).
                        $tglTarget = $tglKemarin;
                        $pulangLintasHariPadaTanggal[$tglScan] = true;
                    }
                }
            }

            $grupTanggal[$tglTarget][] = $scan;
            foreach ($semuaLogPerScan[$idx] ?? [] as $ts) {
                $logMentahTanggal[$tglTarget][] = $ts;
            }
        }

        foreach ($grupTanggal as $tgl => $list) {
            $pertama = $list[0];
            $semuaLog = array_values(array_unique($logMentahTanggal[$tgl] ?? array_map(fn (array $s): string => $s['waktu']->format('Y-m-d H:i:s'), $list)));
            sort($semuaLog);

            $jadwal = $jadwalPerTanggal[$tgl] ?? null;
            $catatanAgregasi = null;

            // Pelindung Shift Malam: bila di awal periode/setelah lembur yang lupa scan masuk
            // terdapat scan pagi nyasar (mis. 07:48 pulang malam sebelumnya) bercampur dengan
            // scan malam asli (mis. 22:43 & 07:53 H+1), abaikan scan pagi yang > 6 jam sebelum
            // jam mulai Shift Malam agar jam masuk tetap 22:43 (log mentah tetap tersimpan).
            $listAktif = $list;
            if (count($list) >= 2 && $jadwal !== null && $jadwal->shift !== null && $this->adalahShiftLintasHari($jadwal->shift)) {
                $batasAwalMasuk = Carbon::parse($tgl.' '.$jadwal->shift->jam_mulai->format('H:i:s'))->subHours(6);
                $scanSesiIni = array_values(array_filter(
                    $list,
                    fn (array $s): bool => $s['waktu']->greaterThanOrEqualTo($batasAwalMasuk),
                ));

                if ($scanSesiIni !== [] && count($scanSesiIni) < count($list)) {
                    $listAktif = $scanSesiIni;
                }
            }

            $pertamaAktif = $listAktif[0];
            $terakhirAktif = $listAktif[array_key_last($listAktif)];
            $shiftKonteks = ($jadwal !== null ? $jadwal->shift : null) ?? ($lemburLintasHariPerTanggal[$tgl] ?? null);

            if (count($listAktif) === 1) {
                $baruPulangShiftMalam = isset($pulangLintasHariPadaTanggal[$tgl]) || count($listAktif) < count($list);
                $peran = $this->tentukanPeranScanTunggal($tgl, $pertamaAktif['waktu'], $pertamaAktif['status_io'], $shiftKonteks, $baruPulangShiftMalam);
                if ($peran === 'out') {
                    $jamMasuk = null;
                    $jamPulang = $pertamaAktif['waktu'];
                } else {
                    $jamMasuk = $pertamaAktif['waktu'];
                    $jamPulang = null;
                }
            } else {
                $jamMasuk = $pertamaAktif['waktu'];
                $jamPulang = $terakhirAktif['waktu'];

                $cekGanda = $this->cekScanGandaZonaSama($tgl, $jamMasuk, $jamPulang, $semuaLog, $jadwal);
                if ($cekGanda !== null) {
                    $jamMasuk = $cekGanda['jam_masuk'];
                    $jamPulang = $cekGanda['jam_pulang'];
                    $catatanAgregasi = $cekGanda['catatan'];
                }
            }

            $hasil[$tgl] = [
                'pin_mesin' => $pertama['pin'],
                'nama_di_mesin' => $pertama['nama'],
                'sumber_cocok' => $pertama['sumber'],
                'jam_masuk' => $jamMasuk,
                'jam_pulang' => $jamPulang,
                'log_scan' => $semuaLog,
                'catatan_agregasi' => $catatanAgregasi,
            ];
        }

        return $hasil;
    }

    /**
     * Menentukan apakah scan tunggal tanpa pasangan lebih cocok sebagai 'in'
     * (Masuk) atau 'out' (Pulang) berdasarkan status IO, kedekatan ke jam shift,
     * atau jam tengah hari bila tanpa jadwal shift.
     */
    private function tentukanPeranScanTunggal(
        string $tanggal,
        Carbon $waktu,
        ?string $statusIo,
        ?Shift $shift,
        bool $baruPulangShiftMalam = false,
    ): string {
        if ($statusIo === 'in' || $statusIo === 'out') {
            return $statusIo;
        }

        if ($shift !== null) {
            [$mulaiShift, $selesaiShift] = $this->rentangWaktuShift($tanggal, $shift);
            $jarakKeMasuk = abs($waktu->diffInMinutes($mulaiShift));
            $jarakKePulang = abs($waktu->diffInMinutes($selesaiShift));

            return $jarakKePulang < $jarakKeMasuk ? 'out' : 'in';
        }

        // Jika pagi hari ini baru saja pulang Shift Malam (mis. 07:42), maka scan sore/malam
        // berikutnya pada hari yang sama (mis. 18:24) adalah jam MASUK shift berikutnya!
        if ($baruPulangShiftMalam && $waktu->hour >= 15) {
            return 'in';
        }

        // Tanpa jadwal shift: jam 13:00–19:59 cenderung scan pulang shift pagi
        return ($waktu->hour >= 13 && $waktu->hour < 20) ? 'out' : 'in';
    }

    /**
     * Deteksi *double human error* (2x finger masuk + lupa absen pulang, atau
     * 2x finger pulang + lupa absen masuk):
     * - Rentang scan pertama..terakhir < 90 menit (selalu dianggap scan ganda), ATAU
     * - Jika ada JadwalShift: rentang < 150 menit DAN semua scan di sisi yang
     *   sama terhadap titik tengah shift (sama-sama zona Masuk atau zona Pulang).
     *
     * @param  list<string>  $semuaLog
     * @return array{jam_masuk: Carbon|null, jam_pulang: Carbon|null, catatan: string}|null
     */
    private function cekScanGandaZonaSama(
        string $tanggal,
        Carbon $pertama,
        Carbon $terakhir,
        array $semuaLog,
        ?JadwalShift $jadwal,
    ): ?array {
        $rentangMenit = (int) $pertama->diffInMinutes($terakhir);
        $adalahGanda = $rentangMenit < self::MIN_RENTANG_KERJA_MENIT;
        $zona = null;

        if ($jadwal !== null && $jadwal->shift !== null) {
            [$mulaiShift, $selesaiShift] = $this->rentangWaktuShift($tanggal, $jadwal->shift);
            $setengahMenit = intdiv((int) $mulaiShift->diffInMinutes($selesaiShift), 2);
            $titikTengah = $mulaiShift->copy()->addMinutes($setengahMenit);

            if ($terakhir->lessThanOrEqualTo($titikTengah)) {
                $zona = 'in';
                if ($rentangMenit < self::MAX_RENTANG_ZONA_SAMA_MENIT) {
                    $adalahGanda = true;
                }
            } elseif ($pertama->greaterThanOrEqualTo($titikTengah)) {
                $zona = 'out';
                if ($rentangMenit < self::MAX_RENTANG_ZONA_SAMA_MENIT) {
                    $adalahGanda = true;
                }
            }
        }

        if (! $adalahGanda) {
            return null;
        }

        $zona ??= $this->tentukanPeranScanTunggal($tanggal, $pertama, null, $jadwal?->shift);
        $jamRingkas = array_map(fn (string $ts): string => Carbon::parse($ts)->format('H:i'), $semuaLog);
        $labelJam = implode(', ', $jamRingkas);
        $jumlahScan = max(2, count($jamRingkas));

        if ($zona === 'out') {
            return [
                'jam_masuk' => null,
                'jam_pulang' => $terakhir,
                'catatan' => "Terdeteksi {$jumlahScan}× scan pulang berdekatan ({$labelJam}) — diduga lupa absen masuk",
            ];
        }

        return [
            'jam_masuk' => $pertama,
            'jam_pulang' => null,
            'catatan' => "Terdeteksi {$jumlahScan}× scan masuk berdekatan ({$labelJam}) — diduga lupa absen pulang",
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function rentangWaktuShift(string $tanggal, Shift $shift): array
    {
        $mulaiShift = Carbon::parse($tanggal.' '.$shift->jam_mulai->format('H:i:s'));
        $selesaiShift = Carbon::parse($tanggal.' '.$shift->jamSelesaiPada($tanggal).':00');

        if ($this->adalahShiftLintasHari($shift)) {
            $selesaiShift = $selesaiShift->addDay();
        }

        return [$mulaiShift, $selesaiShift];
    }

    /**
     * Evaluasi status akhir 1 hari berdasarkan scan, jadwal shift, cuti, dan hari libur.
     *
     * @return array{
     *     durasi_kerja_menit: int|null,
     *     pengajuan_cuti_id: int|null,
     *     jenis_cuti_nama: string|null,
     *     konflik_cuti: bool,
     *     status: StatusAbsensi,
     *     menit_terlambat: int,
     *     menit_pulang_cepat: int,
     *     keterangan: string|null
     * }
     */
    private function evaluasiStatusHarian(
        string $tanggal,
        ?CarbonInterface $jamMasuk,
        ?CarbonInterface $jamPulang,
        ?JadwalShift $jadwal,
        ?PengajuanCuti $cuti,
        ?HariLibur $libur,
        int $toleransiTerlambatMenit,
        ?string $catatanAgregasi = null,
    ): array {
        $adaScan = $jamMasuk !== null || $jamPulang !== null;
        $durasiMenit = ($jamMasuk !== null && $jamPulang !== null && $jamPulang->greaterThanOrEqualTo($jamMasuk))
            ? (int) $jamMasuk->diffInMinutes($jamPulang)
            : null;

        // KASUS A: Tidak ada scan sama sekali
        if (! $adaScan) {
            if ($cuti !== null && $cuti->status === StatusPengajuan::Disetujui) {
                $labelJenis = $cuti->cuti_massal_id !== null
                    ? 'Cuti Massal ('.($cuti->jenisCuti->nama_jenis ?? 'Cuti').')'
                    : ($cuti->jenisCuti->nama_jenis ?? 'Cuti Disetujui');

                return [
                    'durasi_kerja_menit' => null,
                    'pengajuan_cuti_id' => $cuti->id,
                    'jenis_cuti_nama' => $cuti->jenisCuti?->nama_jenis,
                    'konflik_cuti' => false,
                    'status' => StatusAbsensi::Cuti,
                    'menit_terlambat' => 0,
                    'menit_pulang_cepat' => 0,
                    'keterangan' => $labelJenis,
                ];
            }

            if ($cuti !== null && $cuti->status === StatusPengajuan::Pending) {
                return [
                    'durasi_kerja_menit' => null,
                    'pengajuan_cuti_id' => $cuti->id,
                    'jenis_cuti_nama' => $cuti->jenisCuti?->nama_jenis,
                    'konflik_cuti' => false,
                    'status' => StatusAbsensi::Alpha,
                    'menit_terlambat' => 0,
                    'menit_pulang_cepat' => 0,
                    'keterangan' => 'Ada pengajuan cuti masih menunggu persetujuan',
                ];
            }

            if ($libur !== null && $jadwal === null) {
                return [
                    'durasi_kerja_menit' => null,
                    'pengajuan_cuti_id' => null,
                    'jenis_cuti_nama' => null,
                    'konflik_cuti' => false,
                    'status' => StatusAbsensi::Libur,
                    'menit_terlambat' => 0,
                    'menit_pulang_cepat' => 0,
                    'keterangan' => $libur->keterangan,
                ];
            }

            $catatan = null;
            if ($cuti !== null && $cuti->status === StatusPengajuan::Ditolak) {
                $catatan = 'Pengajuan cuti pada tanggal ini berstatus ditolak';
            } elseif ($cuti !== null && $cuti->status === StatusPengajuan::Dibatalkan) {
                $catatan = 'Pengajuan cuti pada tanggal ini dibatalkan';
            }

            return [
                'durasi_kerja_menit' => null,
                'pengajuan_cuti_id' => null,
                'jenis_cuti_nama' => null,
                'konflik_cuti' => false,
                'status' => StatusAbsensi::Alpha,
                'menit_terlambat' => 0,
                'menit_pulang_cepat' => 0,
                'keterangan' => $catatan,
            ];
        }

        // KASUS B: Ada scan (masuk dan/atau pulang)
        $menitTerlambat = 0;
        $menitPulangCepat = 0;
        $keteranganBagian = [];
        $konflikCuti = false;
        $pengajuanCutiId = null;
        $jenisCutiNama = null;

        if ($cuti !== null && $cuti->status === StatusPengajuan::Disetujui) {
            $konflikCuti = true;
            $pengajuanCutiId = $cuti->id;
            $jenisCutiNama = $cuti->jenisCuti?->nama_jenis;
            $keteranganBagian[] = 'Konflik: Tercatat scan pada tanggal cuti disetujui ('.($jenisCutiNama ?? 'Cuti').')';
        } elseif ($cuti !== null && $cuti->status === StatusPengajuan::Pending) {
            $pengajuanCutiId = $cuti->id;
            $jenisCutiNama = $cuti->jenisCuti?->nama_jenis;
            $keteranganBagian[] = 'Tercatat hadir padahal ada pengajuan cuti menunggu persetujuan';
        }

        if ($libur !== null) {
            $keteranganBagian[] = 'Hadir di hari libur: '.$libur->keterangan;
        }

        if ($jadwal !== null && $jadwal->shift !== null) {
            $shift = $jadwal->shift;
            $mulaiShift = Carbon::parse($tanggal.' '.$shift->jam_mulai->format('H:i:s'));
            $selesaiShiftStr = $shift->jamSelesaiPada($tanggal);
            $selesaiShift = Carbon::parse($tanggal.' '.$selesaiShiftStr.':00');

            if ($this->adalahShiftLintasHari($shift)) {
                $selesaiShift = $selesaiShift->addDay();
            }

            if ($jamMasuk !== null && $jamMasuk->greaterThan($mulaiShift)) {
                $selisih = (int) $mulaiShift->diffInMinutes($jamMasuk);
                if ($selisih > $toleransiTerlambatMenit) {
                    $menitTerlambat = $selisih;
                }
            }

            if ($jamPulang !== null && $jamPulang->lessThan($selesaiShift)) {
                $menitPulangCepat = (int) $jamPulang->diffInMinutes($selesaiShift);
            }
        }

        if ($jamMasuk === null || $jamPulang === null) {
            $status = StatusAbsensi::ScanTidakLengkap;
            if ($catatanAgregasi !== null) {
                $keteranganBagian[] = $catatanAgregasi;
            } elseif ($jamMasuk === null) {
                $keteranganBagian[] = 'Tidak ada scan masuk';
            } else {
                $keteranganBagian[] = 'Tidak ada scan pulang';
            }
        } elseif ($menitTerlambat > 0 && $menitPulangCepat > 0) {
            $status = StatusAbsensi::TerlambatPulangCepat;
        } elseif ($menitTerlambat > 0) {
            $status = StatusAbsensi::Terlambat;
        } elseif ($menitPulangCepat > 0) {
            $status = StatusAbsensi::PulangCepat;
        } else {
            $status = StatusAbsensi::Hadir;
        }

        return [
            'durasi_kerja_menit' => $durasiMenit,
            'pengajuan_cuti_id' => $pengajuanCutiId,
            'jenis_cuti_nama' => $jenisCutiNama,
            'konflik_cuti' => $konflikCuti,
            'status' => $status,
            'menit_terlambat' => $menitTerlambat,
            'menit_pulang_cepat' => $menitPulangCepat,
            'keterangan' => $keteranganBagian !== [] ? implode(' · ', $keteranganBagian) : null,
        ];
    }

    /**
     * @param  list<int>  $karyawanIds
     * @return array{0: array<int, array<string, list<PengajuanCuti>>>, 1: array<string, HariLibur>}
     */
    private function muatKonteksCutiDanLibur(array $karyawanIds, string $mulai, string $selesai): array
    {
        $cutiMap = [];
        if ($karyawanIds !== []) {
            $pengajuans = PengajuanCuti::query()
                ->with('jenisCuti:id,nama_jenis')
                ->whereIn('karyawan_id', $karyawanIds)
                ->whereIn('status', [
                    StatusPengajuan::Disetujui,
                    StatusPengajuan::Pending,
                    StatusPengajuan::Ditolak,
                    StatusPengajuan::Dibatalkan,
                ])
                ->whereDate('tanggal_mulai', '<=', $selesai)
                ->whereDate('tanggal_selesai', '>=', $mulai)
                ->get();

            $batasMulai = Carbon::parse($mulai);
            $batasSelesai = Carbon::parse($selesai);

            foreach ($pengajuans as $p) {
                $cursor = $p->tanggal_mulai->greaterThan($batasMulai) ? $p->tanggal_mulai->copy() : $batasMulai->copy();
                $akhir = $p->tanggal_selesai->lessThan($batasSelesai) ? $p->tanggal_selesai->copy() : $batasSelesai->copy();

                while ($cursor->lessThanOrEqualTo($akhir)) {
                    $cutiMap[$p->karyawan_id][$cursor->toDateString()][] = $p;
                    $cursor = $cursor->addDay();
                }
            }
        }

        $liburMap = [];
        HariLibur::query()
            ->whereBetween('tanggal', [$mulai, $selesai])
            ->get()
            ->each(function (HariLibur $h) use (&$liburMap): void {
                $liburMap[Carbon::parse($h->tanggal)->toDateString()] = $h;
            });

        return [$cutiMap, $liburMap];
    }

    /**
     * Prioritas cuti bila pada tanggal yang sama pernah ada lebih dari 1 pengajuan:
     * Disetujui > Pending > Ditolak > Dibatalkan.
     *
     * @param  list<PengajuanCuti>  $daftar
     */
    private function pilihCutiRelevan(array $daftar): ?PengajuanCuti
    {
        if ($daftar === []) {
            return null;
        }

        $prioritas = [
            StatusPengajuan::Disetujui->value => 1,
            StatusPengajuan::Pending->value => 2,
            StatusPengajuan::Ditolak->value => 3,
            StatusPengajuan::Dibatalkan->value => 4,
        ];

        usort($daftar, fn (PengajuanCuti $a, PengajuanCuti $b): int => ($prioritas[$a->status->value] ?? 9) <=> ($prioritas[$b->status->value] ?? 9));

        return $daftar[0];
    }

    private function adalahShiftLintasHari(Shift $shift): bool
    {
        return $shift->jam_selesai->format('H:i') < $shift->jam_mulai->format('H:i');
    }

    private function terawal(?CarbonInterface $a, ?CarbonInterface $b): ?Carbon
    {
        if ($a === null) {
            return $b ? Carbon::instance($b) : null;
        }
        if ($b === null) {
            return Carbon::instance($a);
        }

        return $a->lessThanOrEqualTo($b) ? Carbon::instance($a) : Carbon::instance($b);
    }

    private function terakhir(?CarbonInterface $a, ?CarbonInterface $b): ?Carbon
    {
        if ($a === null) {
            return $b ? Carbon::instance($b) : null;
        }
        if ($b === null) {
            return Carbon::instance($a);
        }

        return $a->greaterThanOrEqualTo($b) ? Carbon::instance($a) : Carbon::instance($b);
    }
}
