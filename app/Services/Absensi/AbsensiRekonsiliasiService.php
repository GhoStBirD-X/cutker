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
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AbsensiRekonsiliasiService
{
    /** Ambang minimum kelebihan jam kerja (menit) untuk menandai baris berkemungkinan OT (15m istirahat + 30m lembur). */
    public const BATAS_POTENSI_OT_MENIT = 45;

    /** Durasi kerja minimum (menit) pada hari kerja tanpa shift acuan untuk dianggap berkemungkinan OT (9,5 jam). */
    public const BATAS_DURASI_POTENSI_OT_TANPA_SHIFT_MENIT = 570;

    public function __construct(
        protected ?PenalarSesiAbsensi $penalarSesi = null,
    ) {
        $this->penalarSesi ??= new PenalarSesiAbsensi;
    }

    /**
     * Mengagregasi baris cocok (Log Scan / Rekap Harian / Matriks USB) menjadi
     * rekaman harian per (karyawan_id, tanggal), lalu melakukan cross-check
     * read-only dengan JadwalShift, Lembur, PengajuanCuti, dan HariLibur.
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

        // Muat katalog master shift (Pagi, Siang, Malam, dst.) sekali saja
        /** @var Collection<int, Shift> $katalogShift */
        $katalogShift = Shift::query()->orderBy('jam_mulai')->get();

        // Muat JadwalShift (termasuk H-1 & H+1 untuk konteks Shift Malam / OT Shift 2 lintas hari)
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

        // Muat SELURUH penugasan Lembur (OT) agar OT Shift 1, Shift 2 (lewat 00:00),
        // maupun Shift 3 di hari libur/Minggu memiliki konteks shift yang akurat.
        $lemburMap = [];
        Lembur::query()
            ->with('shift')
            ->whereIn('karyawan_id', $karyawanIds)
            ->whereBetween('tanggal', [$awalQuery, $akhirQuery])
            ->get()
            ->each(function (Lembur $lembur) use (&$lemburMap): void {
                if ($lembur->shift !== null) {
                    $tgl = $lembur->tanggal->toDateString();
                    // Jika ada lebih dari 1 entri OT pada hari yang sama, prioritaskan shift lintas hari / sore-malam
                    if (! isset($lemburMap[$lembur->karyawan_id][$tgl]) || $this->adalahShiftLintasHari($lembur->shift)) {
                        $lemburMap[$lembur->karyawan_id][$tgl] = $lembur->shift;
                    }
                }
            });

        // Kelompokkan record per karyawan untuk penalaran sesi harian
        $recordsPerKaryawan = [];
        foreach ($matchedRecords as $item) {
            $recordsPerKaryawan[$item['karyawan']->id][] = $item;
        }

        // Muat scan batas antar-sumber (H-1 sebelum awal file & H+1 setelah akhir file)
        // dari database agar import terpisah beda bulan/file (mis. file Nov berakhir 30 Nov
        // 18:47 & file Des mulai 01 Des 07:01) otomatis menyatu sebagai satu rangkaian!
        $scanBatasPerKaryawan = $this->muatScanBatasDariDatabase($karyawanIds, $awalQuery, $akhirQuery);

        // Agregasi harian per [karyawan_id][tanggal]
        $harian = [];
        foreach ($recordsPerKaryawan as $karyawanId => $items) {
            $harian[$karyawanId] = $this->agregasiUntukKaryawan(
                $items,
                $jadwalMap[$karyawanId] ?? [],
                $lemburMap[$karyawanId] ?? [],
                $katalogShift,
                $periodeMulai,
                $scanBatasPerKaryawan[$karyawanId] ?? [],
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
                        'shift_terdeteksi' => null,
                    ];
                }
            }
        }

        // Sertakan juga slot cuti disetujui yang mungkin tidak memiliki JadwalShift
        // (ApprovalService::setujuiFinal menghapus JadwalShift saat cuti disetujui,
        // atau karyawan non-shift memang tidak dibuatkan jadwal shift).
        $cutiDisetujuiQuery = PengajuanCuti::query()
            ->with(['karyawan.departemen', 'jenisCuti:id,nama_jenis'])
            ->where('status', StatusPengajuan::Disetujui)
            ->whereDate('tanggal_mulai', '<=', $periodeSelesai)
            ->whereDate('tanggal_selesai', '>=', $periodeMulai);

        if ($sertakanAlphaDanCuti) {
            $cutiDisetujuiQuery->whereHas('karyawan', fn ($q) => $q->where('status', StatusKaryawan::Aktif)->orWhereIn('id', $karyawanIds));
        } else {
            $cutiDisetujuiQuery->whereIn('karyawan_id', $karyawanIds);
        }

        $cutiDisetujuiPeriode = $cutiDisetujuiQuery->get();
        foreach ($cutiDisetujuiPeriode as $cutiAktif) {
            if ($cutiAktif->karyawan !== null && ! isset($semuaKaryawanTerlibat[$cutiAktif->karyawan_id])) {
                $semuaKaryawanTerlibat[$cutiAktif->karyawan_id] = $cutiAktif->karyawan;
            }
        }

        $semuaKaryawanIds = array_keys($semuaKaryawanTerlibat);

        // Muat PengajuanCuti & HariLibur mencakup H-1 agar baris Shift Malam pra-periode juga akurat
        [$cutiMap, $liburMap] = $this->muatKonteksCutiDanLibur($semuaKaryawanIds, $awalQuery, $periodeSelesai);

        $batasAwalPeriode = Carbon::parse($periodeMulai);
        $batasAkhirPeriode = Carbon::parse($periodeSelesai);
        foreach ($cutiDisetujuiPeriode as $cutiAktif) {
            $kid = $cutiAktif->karyawan_id;
            $cursor = $cutiAktif->tanggal_mulai->greaterThan($batasAwalPeriode)
                ? $cutiAktif->tanggal_mulai->copy()
                : $batasAwalPeriode->copy();
            $akhir = $cutiAktif->tanggal_selesai->lessThan($batasAkhirPeriode)
                ? $cutiAktif->tanggal_selesai->copy()
                : $batasAkhirPeriode->copy();

            while ($cursor->lessThanOrEqualTo($akhir)) {
                $tgl = $cursor->toDateString();
                if (
                    ! isset($harian[$kid][$tgl])
                    && ((! $cursor->isWeekend() && ! isset($liburMap[$tgl])) || isset($jadwalMap[$kid][$tgl]))
                ) {
                    $harian[$kid][$tgl] = [
                        'pin_mesin' => $cutiAktif->karyawan?->pin_absensi,
                        'nama_di_mesin' => null,
                        'sumber_cocok' => 'cuti_disetujui',
                        'jam_masuk' => null,
                        'jam_pulang' => null,
                        'log_scan' => [],
                        'catatan_agregasi' => null,
                        'shift_terdeteksi' => null,
                    ];
                }
                $cursor = $cursor->addDay();
            }
        }

        // Evaluasi status tiap (karyawan_id, tanggal)
        $rows = [];
        foreach ($harian as $karyawanId => $perTanggal) {
            $karyawan = $semuaKaryawanTerlibat[$karyawanId] ?? null;
            if (! $karyawan) {
                continue;
            }

            foreach ($perTanggal as $tgl => $data) {
                $jadwal = $jadwalMap[$karyawanId][$tgl] ?? null;
                $lemburShift = $lemburMap[$karyawanId][$tgl] ?? null;
                $cuti = $this->pilihCutiRelevan($cutiMap[$karyawanId][$tgl] ?? []);
                $libur = $liburMap[$tgl] ?? null;

                $shiftResolusi = $this->tentukanShiftEfektif(
                    $tgl,
                    $data['jam_masuk'],
                    $data['jam_pulang'],
                    $jadwal,
                    $lemburShift,
                    $data['shift_terdeteksi'] ?? null,
                    $katalogShift,
                    $libur,
                );

                $evaluasi = $this->evaluasiStatusHarian(
                    $tgl,
                    $data['jam_masuk'],
                    $data['jam_pulang'],
                    $jadwal,
                    $shiftResolusi['shift'],
                    $shiftResolusi['terapkan_penalti'],
                    $cuti,
                    $libur,
                    $toleransiTerlambatMenit,
                    $data['catatan_agregasi'],
                    $shiftResolusi['catatan_shift'],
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
                    'shift_id' => $shiftResolusi['shift']?->id,
                    'shift_nama' => $shiftResolusi['shift']?->nama_shift,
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
     * Normalisasi pasangan input jam manual (`HH:MM`) dari form edit HRD terhadap
     * tanggal kerja & shift acuan (menangani Shift 3 masuk lewat 00:00, Shift 3
     * lupa masuk dengan pulang pagi H+1, maupun OT Shift 2 pulang lewat 00:00).
     *
     * @return array{jam_masuk: Carbon|null, jam_pulang: Carbon|null}
     */
    public function normalisasiWaktuManual(
        string $tanggal,
        ?string $jamMasukStr,
        ?string $jamPulangStr,
        ?Shift $shift,
    ): array {
        $jamMasuk = ($jamMasukStr !== null && trim($jamMasukStr) !== '')
            ? Carbon::parse($tanggal.' '.trim($jamMasukStr))
            : null;
        $jamPulang = ($jamPulangStr !== null && trim($jamPulangStr) !== '')
            ? Carbon::parse($tanggal.' '.trim($jamPulangStr))
            : null;

        if ($shift !== null && $this->adalahShiftLintasHari($shift)) {
            if ($jamMasuk !== null && $jamMasuk->hour < 12) {
                $jamMasuk = $jamMasuk->addDay();
            }
            if ($jamPulang !== null && $jamPulang->hour < 15) {
                $jamPulang = $jamPulang->addDay();
            }
        } elseif ($shift !== null && $jamMasuk === null && $jamPulang !== null && $shift->jam_selesai->format('H:i') >= '20:00' && $jamPulang->hour < 6) {
            // Shift 2 lupa absen masuk, pulang lembur lewat tengah malam (00:00–05:59)
            $jamPulang = $jamPulang->addDay();
        }

        if ($jamMasuk !== null && $jamPulang !== null && $jamPulang->lessThan($jamMasuk)) {
            $jamPulang = $jamPulang->addDay();
        }

        return [
            'jam_masuk' => $jamMasuk,
            'jam_pulang' => $jamPulang,
        ];
    }

    /**
     * Evaluasi status, durasi kerja, terlambat, pulang cepat (termasuk kompensasi
     * geser jam: masuk awal >= 45 mnt & pulang awal <= 180 mnt) untuk input/edit
     * manual maupun penggabungan lintas periode import.
     *
     * @return array{
     *     durasi_kerja_menit: int|null,
     *     status: StatusAbsensi,
     *     menit_terlambat: int,
     *     menit_pulang_cepat: int,
     *     catatan_geser_jam: string|null
     * }
     */
    public function evaluasiWaktuTerhadapShift(
        string $tanggal,
        ?CarbonInterface $jamMasuk,
        ?CarbonInterface $jamPulang,
        ?Shift $shift,
        int $toleransiTerlambatMenit = 0,
    ): array {
        $durasiMenit = ($jamMasuk !== null && $jamPulang !== null && $jamPulang->greaterThanOrEqualTo($jamMasuk))
            ? (int) $jamMasuk->diffInMinutes($jamPulang)
            : null;

        $menitTerlambat = 0;
        $menitPulangCepat = 0;
        $catatanGeserJam = null;

        if ($shift !== null) {
            [$mulaiShift, $selesaiShift] = $this->rentangWaktuShift($tanggal, $shift);

            if ($jamMasuk !== null && $jamMasuk->greaterThan($mulaiShift)) {
                $selisih = (int) $mulaiShift->diffInMinutes($jamMasuk);
                if ($selisih > $toleransiTerlambatMenit) {
                    $menitTerlambat = $selisih;
                }
            }

            if ($jamPulang !== null && $jamPulang->lessThan($selesaiShift)) {
                $menitPulangAwal = (int) $jamPulang->diffInMinutes($selesaiShift);
                $menitMasukAwal = ($jamMasuk !== null && $jamMasuk->lessThan($mulaiShift))
                    ? (int) $jamMasuk->diffInMinutes($mulaiShift)
                    : 0;

                // Kompensasi Geser Jam (Izin Masuk Cepat & Pulang Cepat):
                // Mis. Shift 1 (07:00–15:30) masuk 05:xx (>= 45 mnt lebih awal) & pulang 14:30
                // (<= 180 mnt lebih awal). Kedatangan normal 10–40 mnt lebih awal tidak dikompensasi.
                if (
                    $jamMasuk !== null
                    && $menitMasukAwal >= PenalarSesiAbsensi::MIN_MASUK_AWAL_GESER_MENIT
                    && $menitPulangAwal <= PenalarSesiAbsensi::MAX_PULANG_AWAL_GESER_MENIT
                ) {
                    $kekuranganBersih = max(0, $menitPulangAwal - $menitMasukAwal);
                    $menitPulangCepat = $kekuranganBersih;
                    $labelMasukAwal = $this->formatDurasiRingkas($menitMasukAwal);
                    $labelPulangAwal = $this->formatDurasiRingkas($menitPulangAwal);

                    $catatanGeserJam = $kekuranganBersih === 0
                        ? "Geser jam (masuk awal {$labelMasukAwal}, pulang awal {$labelPulangAwal} — durasi shift terpenuhi)"
                        : "Geser jam (masuk awal {$labelMasukAwal}, pulang awal {$labelPulangAwal} — kurang {$kekuranganBersih} mnt dari durasi shift)";
                } else {
                    $menitPulangCepat = $menitPulangAwal;
                }
            }
        }

        if ($jamMasuk === null || $jamPulang === null) {
            $status = StatusAbsensi::ScanTidakLengkap;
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
            'status' => $status,
            'menit_terlambat' => $menitTerlambat,
            'menit_pulang_cepat' => $menitPulangCepat,
            'catatan_geser_jam' => $catatanGeserJam,
        ];
    }

    /**
     * Menjalankan aksi puzzle 1-klik pada baris absensi milik HRD/Admin secara
     * atomik, menghitung ulang status/shift pada tanggal terkait, dan mengunci
     * hasilnya (`terkunci_manual = true`) agar aman saat Sinkronkan Ulang.
     *
     * @throws RuntimeException
     */
    public function jalankanAksiPuzzle(Absensi $absensi, string $aksi): string
    {
        return DB::transaction(function () use ($absensi, $aksi): string {
            $absensi->loadMissing('importAbsensi:id,toleransi_terlambat_menit');
            $karyawanId = $absensi->karyawan_id;
            $tgl = $absensi->tanggal->toDateString();

            /** @var Collection<int, Shift> $katalogShift */
            $katalogShift = Shift::query()->orderBy('jam_mulai')->get();

            if ($aksi === 'tukar_masuk_pulang') {
                if (($absensi->jam_masuk !== null) === ($absensi->jam_pulang !== null)) {
                    throw new RuntimeException('Aksi tukar Masuk ↔ Pulang hanya berlaku untuk baris dengan 1 sisi scan (Scan Tidak Lengkap).');
                }

                $baruMasuk = $absensi->jam_pulang !== null ? $absensi->jam_pulang->copy() : null;
                $baruPulang = $absensi->jam_masuk !== null ? $absensi->jam_masuk->copy() : null;
                $logs = is_array($absensi->log_scan) ? $absensi->log_scan : [];

                $this->simpanAtauHapusHasilPuzzle(
                    $karyawanId,
                    $tgl,
                    $baruMasuk,
                    $baruPulang,
                    $logs,
                    $absensi,
                    $absensi,
                    false,
                    $katalogShift,
                );

                return 'Posisi jam masuk & pulang berhasil ditukar dan dikunci.';
            }

            if ($aksi === 'geser_ke_pulang_kemarin') {
                $scanDipindah = $absensi->jam_masuk ?? $absensi->jam_pulang;
                if ($scanDipindah === null) {
                    throw new RuntimeException('Tidak ada jam scan pada baris ini untuk dipindahkan ke kemarin.');
                }

                $tglKemarin = Carbon::parse($tgl)->subDay()->toDateString();
                $rowKemarin = Absensi::query()
                    ->with('importAbsensi:id,toleransi_terlambat_menit')
                    ->where('karyawan_id', $karyawanId)
                    ->whereDate('tanggal', $tglKemarin)
                    ->first();

                if ($rowKemarin?->jam_masuk !== null && $scanDipindah->lessThanOrEqualTo($rowKemarin->jam_masuk)) {
                    throw new RuntimeException('Jam scan yang dipindahkan lebih awal daripada jam masuk hari kemarin.');
                }

                $scanStr = $scanDipindah->format('Y-m-d H:i:s');
                $logsKemarin = array_merge(
                    is_array($rowKemarin?->log_scan) ? $rowKemarin->log_scan : [],
                    [$scanStr],
                );

                $this->simpanAtauHapusHasilPuzzle(
                    $karyawanId,
                    $tglKemarin,
                    $rowKemarin?->jam_masuk?->copy(),
                    $scanDipindah->copy(),
                    $logsKemarin,
                    $rowKemarin,
                    $absensi,
                    false,
                    $katalogShift,
                );

                // Perbarui baris hari ini (sisakan scan pulang sebagai jam masuk jika tadinya berpasangan)
                $logsHariIni = array_values(array_filter(
                    is_array($absensi->log_scan) ? $absensi->log_scan : [],
                    fn (string $ts): bool => $ts !== $scanStr,
                ));

                if ($absensi->jam_masuk !== null && $absensi->jam_pulang !== null) {
                    $sisaMasuk = $absensi->jam_pulang->copy();
                    $this->simpanAtauHapusHasilPuzzle(
                        $karyawanId,
                        $tgl,
                        $sisaMasuk,
                        null,
                        $logsHariIni !== [] ? $logsHariIni : [$sisaMasuk->format('Y-m-d H:i:s')],
                        $absensi,
                        $absensi,
                        false,
                        $katalogShift,
                    );
                } else {
                    $this->simpanAtauHapusHasilPuzzle(
                        $karyawanId,
                        $tgl,
                        null,
                        null,
                        [],
                        $absensi,
                        $absensi,
                        true,
                        $katalogShift,
                    );
                }

                return "Scan {$scanDipindah->format('H:i')} berhasil dipindahkan ke jam pulang tanggal {$tglKemarin} dan dikunci.";
            }

            if ($aksi === 'pisah_ke_dua_hari') {
                if (
                    $absensi->jam_masuk === null
                    || $absensi->jam_pulang === null
                    || $absensi->jam_pulang->toDateString() <= $tgl
                ) {
                    throw new RuntimeException('Aksi pisah ke 2 hari hanya berlaku untuk pasangan lintas hari (+1).');
                }

                $scanHariIni = $absensi->jam_masuk->copy();
                $scanBesok = $absensi->jam_pulang->copy();
                $tglBesok = $scanBesok->toDateString();

                $logsSemua = is_array($absensi->log_scan) ? $absensi->log_scan : [];
                $logsHariIni = array_values(array_filter($logsSemua, fn (string $ts): bool => substr($ts, 0, 10) <= $tgl));
                if ($logsHariIni === []) {
                    $logsHariIni = [$scanHariIni->format('Y-m-d H:i:s')];
                }
                $logsBesokDariSini = array_values(array_filter($logsSemua, fn (string $ts): bool => substr($ts, 0, 10) > $tgl));
                if ($logsBesokDariSini === []) {
                    $logsBesokDariSini = [$scanBesok->format('Y-m-d H:i:s')];
                }

                // Pada hari H: jika jam >= 12:00 (mis. 17:35), tempatkan di jam_pulang; jika < 12:00 di jam_masuk
                $hariIniMasuk = $scanHariIni->hour < 12 ? $scanHariIni : null;
                $hariIniPulang = $scanHariIni->hour < 12 ? null : $scanHariIni;

                $this->simpanAtauHapusHasilPuzzle(
                    $karyawanId,
                    $tgl,
                    $hariIniMasuk,
                    $hariIniPulang,
                    $logsHariIni,
                    $absensi,
                    $absensi,
                    false,
                    $katalogShift,
                );

                $rowBesok = Absensi::query()
                    ->with('importAbsensi:id,toleransi_terlambat_menit')
                    ->where('karyawan_id', $karyawanId)
                    ->whereDate('tanggal', $tglBesok)
                    ->first();

                $besokPulang = ($rowBesok?->jam_pulang !== null && $rowBesok->jam_pulang->greaterThan($scanBesok))
                    ? $rowBesok->jam_pulang->copy()
                    : null;
                $logsBesok = array_merge(
                    is_array($rowBesok?->log_scan) ? $rowBesok->log_scan : [],
                    $logsBesokDariSini,
                );

                $this->simpanAtauHapusHasilPuzzle(
                    $karyawanId,
                    $tglBesok,
                    $scanBesok,
                    $besokPulang,
                    $logsBesok,
                    $rowBesok,
                    $absensi,
                    false,
                    $katalogShift,
                );

                return "Pasangan lintas hari berhasil dipisahkan ke tanggal {$tgl} dan {$tglBesok}, lalu dikunci.";
            }

            if ($aksi === 'gabung_dengan_besok') {
                $masukHariIni = $absensi->jam_masuk ?? $absensi->jam_pulang;
                if ($masukHariIni === null) {
                    throw new RuntimeException('Tidak ada jam scan pada baris ini untuk digabungkan dengan hari berikutnya.');
                }

                $tglBesok = Carbon::parse($tgl)->addDay()->toDateString();
                $rowBesok = Absensi::query()
                    ->with('importAbsensi:id,toleransi_terlambat_menit')
                    ->where('karyawan_id', $karyawanId)
                    ->whereDate('tanggal', $tglBesok)
                    ->first();

                $scanBesok = $rowBesok?->jam_masuk ?? $rowBesok?->jam_pulang;
                if ($rowBesok === null || $scanBesok === null) {
                    throw new RuntimeException("Tidak ditemukan scan pada tanggal {$tglBesok} untuk digabungkan.");
                }

                if ($scanBesok->lessThanOrEqualTo($masukHariIni) || (int) $masukHariIni->diffInMinutes($scanBesok) > 1080) {
                    throw new RuntimeException('Rentang waktu antara scan hari ini dan besok tidak valid (maksimal 18 jam).');
                }

                $scanBesokStr = $scanBesok->format('Y-m-d H:i:s');
                $logsHariIni = array_merge(
                    is_array($absensi->log_scan) ? $absensi->log_scan : [$masukHariIni->format('Y-m-d H:i:s')],
                    [$scanBesokStr],
                );

                $this->simpanAtauHapusHasilPuzzle(
                    $karyawanId,
                    $tgl,
                    $masukHariIni->copy(),
                    $scanBesok->copy(),
                    $logsHariIni,
                    $absensi,
                    $absensi,
                    false,
                    $katalogShift,
                );

                $logsSisaBesok = array_values(array_filter(
                    is_array($rowBesok->log_scan) ? $rowBesok->log_scan : [],
                    fn (string $ts): bool => $ts !== $scanBesokStr,
                ));

                if ($rowBesok->jam_masuk !== null && $rowBesok->jam_pulang !== null) {
                    $sisaBesokMasuk = $rowBesok->jam_pulang->copy();
                    $this->simpanAtauHapusHasilPuzzle(
                        $karyawanId,
                        $tglBesok,
                        $sisaBesokMasuk,
                        null,
                        $logsSisaBesok !== [] ? $logsSisaBesok : [$sisaBesokMasuk->format('Y-m-d H:i:s')],
                        $rowBesok,
                        $rowBesok,
                        false,
                        $katalogShift,
                    );
                } else {
                    $this->simpanAtauHapusHasilPuzzle(
                        $karyawanId,
                        $tglBesok,
                        null,
                        null,
                        [],
                        $rowBesok,
                        $rowBesok,
                        true,
                        $katalogShift,
                    );
                }

                return "Scan {$masukHariIni->format('H:i')} berhasil digabungkan dengan {$scanBesok->format('H:i')} (+1) dan dikunci.";
            }

            throw new RuntimeException('Aksi puzzle tidak dikenali.');
        });
    }

    /**
     * Memindahkan (atau menukar jika slot tujuan sudah terisi) satu kepingan jam
     * (`masuk` atau `pulang`) dari satu baris absensi ke slot `masuk`/`pulang` pada
     * tanggal mana saja milik karyawan yang sama secara atomik, menghitung ulang
     * status & shift pada kedua tanggal, serta mengunci hasilnya (`terkunci_manual = true`).
     *
     * @throws RuntimeException
     */
    public function pindahkanKepingScan(
        Absensi $sumber,
        string $sumberSlot,
        string $targetTanggal,
        string $targetSlot,
    ): string {
        return DB::transaction(function () use ($sumber, $sumberSlot, $targetTanggal, $targetSlot): string {
            $sumber->loadMissing('importAbsensi:id,toleransi_terlambat_menit');
            $karyawanId = $sumber->karyawan_id;
            $sumberTanggal = $sumber->tanggal->toDateString();

            if ($sumberTanggal === $targetTanggal && $sumberSlot === $targetSlot) {
                return 'Posisi kepingan jam tidak berubah.';
            }

            $scanDipindah = $sumberSlot === 'masuk' ? $sumber->jam_masuk : $sumber->jam_pulang;
            if ($scanDipindah === null) {
                throw new RuntimeException('Slot asal tidak memiliki jam scan untuk dipindahkan.');
            }

            /** @var Collection<int, Shift> $katalogShift */
            $katalogShift = Shift::query()->orderBy('jam_mulai')->get();

            // KASUS 1: Pindah/tukar slot di dalam tanggal yang sama (Masuk <-> Pulang)
            if ($sumberTanggal === $targetTanggal) {
                $scanLain = $sumberSlot === 'masuk' ? $sumber->jam_pulang : $sumber->jam_masuk;
                $baruMasuk = $targetSlot === 'masuk'
                    ? $this->sesuaikanTanggalKeping($scanDipindah, $targetTanggal, 'masuk', $scanLain)
                    : ($scanLain !== null ? $this->sesuaikanTanggalKeping($scanLain, $targetTanggal, 'masuk', null) : null);
                $baruPulang = $targetSlot === 'pulang'
                    ? $this->sesuaikanTanggalKeping($scanDipindah, $targetTanggal, 'pulang', $baruMasuk)
                    : ($scanLain !== null ? $this->sesuaikanTanggalKeping($scanLain, $targetTanggal, 'pulang', $baruMasuk) : null);

                $logs = array_values(array_filter(array_merge(
                    is_array($sumber->log_scan) ? $sumber->log_scan : [],
                    array_filter([$baruMasuk?->format('Y-m-d H:i:s'), $baruPulang?->format('Y-m-d H:i:s')]),
                )));

                $this->simpanAtauHapusHasilPuzzle(
                    $karyawanId,
                    $sumberTanggal,
                    $baruMasuk,
                    $baruPulang,
                    $logs,
                    $sumber,
                    $sumber,
                    false,
                    $katalogShift,
                );

                $labelSlot = $targetSlot === 'masuk' ? 'Masuk (atas)' : 'Pulang (bawah)';

                return "Jam {$scanDipindah->format('H:i')} dipindahkan ke slot {$labelSlot} tanggal {$targetTanggal} & dikunci.";
            }

            // KASUS 2: Pindah (atau tukar) ke kolom tanggal berbeda milik karyawan yang sama
            $target = Absensi::query()
                ->with('importAbsensi:id,toleransi_terlambat_menit')
                ->where('karyawan_id', $karyawanId)
                ->whereDate('tanggal', $targetTanggal)
                ->first();

            $scanTerganti = $target !== null
                ? ($targetSlot === 'masuk' ? $target->jam_masuk : $target->jam_pulang)
                : null;

            $sumberStrAsli = $scanDipindah->format('Y-m-d H:i:s');
            $tergantiStrAsli = $scanTerganti?->format('Y-m-d H:i:s');

            // Susun slot baru pada baris TARGET
            $targetMasukLain = $targetSlot === 'pulang' ? $target?->jam_masuk : null;
            $targetPulangLain = $targetSlot === 'masuk' ? $target?->jam_pulang : null;

            if ($targetSlot === 'masuk') {
                $targetMasukBaru = $this->sesuaikanTanggalKeping($scanDipindah, $targetTanggal, 'masuk', $targetPulangLain);
                $targetPulangBaru = $targetPulangLain !== null
                    ? $this->sesuaikanTanggalKeping($targetPulangLain, $targetTanggal, 'pulang', $targetMasukBaru)
                    : null;
            } else {
                $targetMasukBaru = $targetMasukLain?->copy();
                $targetPulangBaru = $this->sesuaikanTanggalKeping($scanDipindah, $targetTanggal, 'pulang', $targetMasukBaru);
            }

            $logsTarget = array_values(array_filter(
                is_array($target?->log_scan) ? $target->log_scan : [],
                fn (string $ts): bool => $ts !== $tergantiStrAsli,
            ));
            $logsTarget[] = ($targetSlot === 'masuk' ? $targetMasukBaru : $targetPulangBaru)?->format('Y-m-d H:i:s') ?? $sumberStrAsli;

            // Susun slot baru pada baris SUMBER (jika target tadinya terisi, tukar ke slot sumber agar data tidak hilang)
            $sumberLain = $sumberSlot === 'masuk' ? $sumber->jam_pulang : $sumber->jam_masuk;
            if ($sumberSlot === 'masuk') {
                $sumberMasukBaru = $scanTerganti !== null
                    ? $this->sesuaikanTanggalKeping($scanTerganti, $sumberTanggal, 'masuk', $sumberLain)
                    : null;
                $sumberPulangBaru = $sumberLain !== null
                    ? $this->sesuaikanTanggalKeping($sumberLain, $sumberTanggal, 'pulang', $sumberMasukBaru)
                    : null;
            } else {
                $sumberMasukBaru = $sumberLain?->copy();
                $sumberPulangBaru = $scanTerganti !== null
                    ? $this->sesuaikanTanggalKeping($scanTerganti, $sumberTanggal, 'pulang', $sumberMasukBaru)
                    : null;
            }

            $logsSumber = array_values(array_filter(
                is_array($sumber->log_scan) ? $sumber->log_scan : [],
                fn (string $ts): bool => $ts !== $sumberStrAsli,
            ));
            if ($scanTerganti !== null) {
                $tsMasukSumber = ($sumberSlot === 'masuk' ? $sumberMasukBaru : $sumberPulangBaru)?->format('Y-m-d H:i:s');
                if ($tsMasukSumber !== null) {
                    $logsSumber[] = $tsMasukSumber;
                }
            }

            $this->simpanAtauHapusHasilPuzzle(
                $karyawanId,
                $targetTanggal,
                $targetMasukBaru,
                $targetPulangBaru,
                $logsTarget,
                $target,
                $sumber,
                false,
                $katalogShift,
            );

            $this->simpanAtauHapusHasilPuzzle(
                $karyawanId,
                $sumberTanggal,
                $sumberMasukBaru,
                $sumberPulangBaru,
                $logsSumber,
                $sumber,
                $sumber,
                $scanTerganti === null,
                $katalogShift,
            );

            $labelTarget = $targetSlot === 'masuk' ? 'Masuk' : 'Pulang';

            return $scanTerganti !== null
                ? "Jam {$scanDipindah->format('H:i')} ({$sumberTanggal}) ditukar dengan {$scanTerganti->format('H:i')} ({$targetTanggal} · {$labelTarget}) & dikunci."
                : "Jam {$scanDipindah->format('H:i')} dipindahkan ke {$labelTarget} tanggal {$targetTanggal} & dikunci.";
        });
    }

    /**
     * Menyesuaikan tanggal kalender sebuah kepingan jam ketika dipasang ke slot
     * `masuk` atau `pulang` pada `$targetTanggal` (menjaga +1 lintas hari bila
     * jam pulang lebih awal dari jam masuk, atau memang berasal dari pagi H+1).
     */
    private function sesuaikanTanggalKeping(
        CarbonInterface $kepingAsli,
        string $targetTanggal,
        string $targetSlot,
        ?CarbonInterface $pasanganLawan,
    ): Carbon {
        $jamStr = $kepingAsli->format('H:i:s');
        $kandidat = Carbon::parse($targetTanggal.' '.$jamStr);
        $tglBesokTarget = Carbon::parse($targetTanggal)->addDay()->toDateString();

        if ($targetSlot === 'pulang') {
            if ($pasanganLawan !== null && $kandidat->lessThanOrEqualTo($pasanganLawan)) {
                return $kandidat->addDay();
            }

            // Jika memang berasal dari pagi H+1 (mis. 07:35 atau 01:30 pada besoknya)
            if ($kepingAsli->toDateString() === $tglBesokTarget && $kepingAsli->hour < 13) {
                return $kandidat->addDay();
            }

            return $kandidat;
        }

        // Slot 'masuk': pertahankan H+1 bila memang telat lewat tengah malam (00:00–04:59) milik shift malam
        if ($kepingAsli->toDateString() === $tglBesokTarget && $kepingAsli->hour < 5) {
            return $kandidat->addDay();
        }

        return $kandidat;
    }

    /**
     * @param  list<string>  $logScan
     * @param  Collection<int, Shift>  $katalogShift
     */
    private function simpanAtauHapusHasilPuzzle(
        int $karyawanId,
        string $tanggal,
        ?CarbonInterface $jamMasuk,
        ?CarbonInterface $jamPulang,
        array $logScan,
        ?Absensi $targetRow,
        Absensi $templateMeta,
        bool $hapusJikaKosong,
        Collection $katalogShift,
    ): void {
        $logsBersih = array_values(array_unique(array_filter(array_map('strval', $logScan), fn (string $v): bool => trim($v) !== '')));
        sort($logsBersih);

        $jadwal = JadwalShift::query()
            ->with('shift')
            ->where('karyawan_id', $karyawanId)
            ->whereDate('tanggal', $tanggal)
            ->first();

        $lemburShift = Lembur::query()
            ->with('shift')
            ->where('karyawan_id', $karyawanId)
            ->whereDate('tanggal', $tanggal)
            ->get()
            ->pluck('shift')
            ->filter()
            ->first();

        [$cutiMap, $liburMap] = $this->muatKonteksCutiDanLibur([$karyawanId], $tanggal, $tanggal);
        $cuti = $this->pilihCutiRelevan($cutiMap[$karyawanId][$tanggal] ?? []);
        $libur = $liburMap[$tanggal] ?? null;

        if ($jamMasuk === null && $jamPulang === null) {
            $punyaCutiAktif = $cuti !== null && in_array($cuti->status, [StatusPengajuan::Disetujui, StatusPengajuan::Pending], true);
            if ($hapusJikaKosong && $jadwal === null && ! $punyaCutiAktif) {
                $targetRow?->delete();

                return;
            }
        }

        $shiftResolusi = $this->tentukanShiftEfektif(
            $tanggal,
            $jamMasuk,
            $jamPulang,
            $jadwal,
            $lemburShift,
            null,
            $katalogShift,
            $libur,
        );

        $toleransi = $targetRow?->importAbsensi?->toleransi_terlambat_menit
            ?? $templateMeta->importAbsensi?->toleransi_terlambat_menit
            ?? 0;

        $evaluasi = $this->evaluasiStatusHarian(
            $tanggal,
            $jamMasuk,
            $jamPulang,
            $jadwal,
            $shiftResolusi['shift'],
            $shiftResolusi['terapkan_penalti'],
            $cuti,
            $libur,
            $toleransi,
            null,
            $shiftResolusi['catatan_shift'],
        );

        $atribut = [
            'jam_masuk' => $jamMasuk,
            'jam_pulang' => $jamPulang,
            'durasi_kerja_menit' => $evaluasi['durasi_kerja_menit'],
            'log_scan' => $logsBersih,
            'jadwal_shift_id' => $jadwal?->id,
            'shift_id' => $shiftResolusi['shift']?->id,
            'pengajuan_cuti_id' => $evaluasi['pengajuan_cuti_id'],
            'konflik_cuti' => $evaluasi['konflik_cuti'],
            'terkunci_manual' => true,
            'status' => $evaluasi['status'],
            'menit_terlambat' => $evaluasi['menit_terlambat'],
            'menit_pulang_cepat' => $evaluasi['menit_pulang_cepat'],
            'keterangan' => $evaluasi['keterangan'],
        ];

        if ($targetRow !== null) {
            $targetRow->update($atribut);
        } else {
            Absensi::query()->create(array_merge($atribut, [
                'karyawan_id' => $karyawanId,
                'import_absensi_id' => $templateMeta->import_absensi_id,
                'tanggal' => $tanggal,
                'pin_mesin' => $templateMeta->pin_mesin,
                'nama_di_mesin' => $templateMeta->nama_di_mesin,
                'merek_mesin' => $templateMeta->merek_mesin,
            ]));
        }
    }

    /**
     * Sinkronkan ulang baris `absensis` milik 1 karyawan pada rentang tanggal
     * tertentu (dipanggil otomatis dari PengajuanCutiObserver ketika status cuti
     * berubah menjadi Disetujui/Dibatalkan/Ditolak), termasuk membuat baris Cuti
     * baru bila karyawan belum memiliki baris absensi pada tanggal cutinya.
     */
    public function sinkronkanUntukKaryawanPadaRentang(int $karyawanId, CarbonInterface $mulai, CarbonInterface $selesai): int
    {
        $absensis = Absensi::query()
            ->with('importAbsensi:id,toleransi_terlambat_menit')
            ->where('karyawan_id', $karyawanId)
            ->whereDate('tanggal', '>=', $mulai->toDateString())
            ->whereDate('tanggal', '<=', $selesai->toDateString())
            ->get();

        return $this->sinkronkanKoleksiAbsensi($absensis, [$karyawanId], $mulai->toDateString(), $selesai->toDateString(), false, true);
    }

    /**
     * Sinkronkan secara ringan seluruh pengajuan cuti berstatus Disetujui pada
     * rentang tanggal tampilan (termasuk tanggal yang belum sampai, mis. tgl 28–29)
     * agar langsung tampil di tabel & matriks Absensi tanpa harus menunggu import
     * scan mencapai tanggal tersebut atau klik Sinkronkan manual.
     */
    public function sinkronkanCutiDisetujuiPadaRentang(
        CarbonInterface $mulai,
        CarbonInterface $selesai,
        ?int $departemenId = null,
    ): int {
        $mulaiStr = $mulai->toDateString();
        $selesaiStr = $selesai->toDateString();

        $karyawanIdsDariCuti = PengajuanCuti::query()
            ->where('status', StatusPengajuan::Disetujui)
            ->whereDate('tanggal_mulai', '<=', $selesaiStr)
            ->whereDate('tanggal_selesai', '>=', $mulaiStr)
            ->when($departemenId, fn ($q) => $q->whereHas('karyawan', fn ($k) => $k->where('departemen_id', $departemenId)))
            ->pluck('karyawan_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($karyawanIdsDariCuti === []) {
            return 0;
        }

        $jadwalMap = [];
        JadwalShift::query()
            ->whereIn('karyawan_id', $karyawanIdsDariCuti)
            ->whereDate('tanggal', '>=', $mulaiStr)
            ->whereDate('tanggal', '<=', $selesaiStr)
            ->get(['id', 'karyawan_id', 'shift_id', 'tanggal'])
            ->each(function (JadwalShift $j) use (&$jadwalMap): void {
                if ($j->karyawan_id !== null) {
                    $jadwalMap[$j->karyawan_id][$j->tanggal->toDateString()] = $j;
                }
            });

        [$cutiMap, $liburMap] = $this->muatKonteksCutiDanLibur($karyawanIdsDariCuti, $mulaiStr, $selesaiStr);

        return $this->buatBarisCutiDisetujuiYangBelumAda(
            $karyawanIdsDariCuti,
            $mulaiStr,
            $selesaiStr,
            $jadwalMap,
            $cutiMap,
            $liburMap,
        );
    }

    /**
     * Sinkronkan ulang seluruh baris `absensis` dalam rentang tanggal (tombol
     * "Sinkronkan Ulang Cuti & Shift" di halaman Absensi), termasuk menalar
     * ulang seluruh `log_scan` lintas sumber/bulan sebagai satu rangkaian utuh
     * serta menambahkan baris Cuti untuk pengajuan cuti disetujui yang belum ada
     * di tabel absensi (mis. karena JadwalShift dihapus saat approval final).
     */
    public function sinkronkanRentang(CarbonInterface $mulai, CarbonInterface $selesai, ?int $departemenId = null): int
    {
        $mulaiStr = $mulai->toDateString();
        $selesaiStr = $selesai->toDateString();

        $absensis = Absensi::query()
            ->with('importAbsensi:id,toleransi_terlambat_menit')
            ->whereDate('tanggal', '>=', $mulaiStr)
            ->whereDate('tanggal', '<=', $selesaiStr)
            ->when($departemenId, fn ($q) => $q->whereHas('karyawan', fn ($k) => $k->where('departemen_id', $departemenId)))
            ->get();

        $karyawanIdsDariAbsensi = $absensis->pluck('karyawan_id')->map(fn (mixed $id): int => (int) $id)->unique()->all();

        $karyawanIdsDariCuti = PengajuanCuti::query()
            ->where('status', StatusPengajuan::Disetujui)
            ->whereDate('tanggal_mulai', '<=', $selesaiStr)
            ->whereDate('tanggal_selesai', '>=', $mulaiStr)
            ->when($departemenId, fn ($q) => $q->whereHas('karyawan', fn ($k) => $k->where('departemen_id', $departemenId)))
            ->pluck('karyawan_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->all();

        /** @var list<int> $karyawanIds */
        $karyawanIds = array_values(array_unique(array_merge($karyawanIdsDariAbsensi, $karyawanIdsDariCuti)));

        if ($karyawanIds === []) {
            return 0;
        }

        return $this->sinkronkanKoleksiAbsensi($absensis, $karyawanIds, $mulaiStr, $selesaiStr, true, true);
    }

    /**
     * @param  Collection<int, Absensi>  $absensis
     * @param  list<int>  $karyawanIds
     */
    private function sinkronkanKoleksiAbsensi(
        Collection $absensis,
        array $karyawanIds,
        string $mulai,
        string $selesai,
        bool $nalarUlangLintasSumber = false,
        bool $buatBarisCutiKosong = false,
    ): int {
        /** @var Collection<int, Shift> $katalogShift */
        $katalogShift = Shift::query()->orderBy('jam_mulai')->get();

        $mulaiQuery = Carbon::parse($mulai)->subDays(2)->toDateString();
        $selesaiQuery = Carbon::parse($selesai)->addDays(2)->toDateString();

        $jadwalMap = [];
        JadwalShift::query()
            ->with('shift')
            ->whereIn('karyawan_id', $karyawanIds)
            ->whereBetween('tanggal', [$mulaiQuery, $selesaiQuery])
            ->get()
            ->each(function (JadwalShift $j) use (&$jadwalMap): void {
                if ($j->karyawan_id !== null) {
                    $jadwalMap[$j->karyawan_id][$j->tanggal->toDateString()] = $j;
                }
            });

        $lemburMap = [];
        Lembur::query()
            ->with('shift')
            ->whereIn('karyawan_id', $karyawanIds)
            ->whereBetween('tanggal', [$mulaiQuery, $selesaiQuery])
            ->get()
            ->each(function (Lembur $l) use (&$lemburMap): void {
                if ($l->shift !== null) {
                    $tgl = $l->tanggal->toDateString();
                    if (! isset($lemburMap[$l->karyawan_id][$tgl]) || $this->adalahShiftLintasHari($l->shift)) {
                        $lemburMap[$l->karyawan_id][$tgl] = $l->shift;
                    }
                }
            });

        [$cutiMap, $liburMap] = $this->muatKonteksCutiDanLibur($karyawanIds, $mulaiQuery, $selesaiQuery);

        $diperbarui = 0;
        $kunciSudahDiprosesLintasSumber = [];

        // Fase 1 (khusus Sinkronkan Ulang rentang): gabungkan seluruh log_scan mentah
        // lintas file/bulan milik setiap karyawan & nalar ulang sebagai satu rangkaian utuh!
        if ($nalarUlangLintasSumber) {
            [$diperbaruiFase1, $kunciSudahDiprosesLintasSumber] = $this->nalarUlangLintasSumberUntukRentang(
                $karyawanIds,
                $mulai,
                $selesai,
                $katalogShift,
                $jadwalMap,
                $lemburMap,
                $cutiMap,
                $liburMap,
            );
            $diperbarui += $diperbaruiFase1;
        }

        // Muat sesi lengkap di hari kerja sekitar (±4 hari, hanya Senin–Jum'at — Sabtu &
        // Ahad tidak dijadikan referensi shift karena OT akhir pekan sering beda shift).
        $mulaiKonteks = Carbon::parse($mulai)->subDays(4)->toDateString();
        $selesaiKonteks = Carbon::parse($selesai)->addDays(4)->toDateString();
        $shiftSekitarMap = [];
        Absensi::query()
            ->with('shift')
            ->whereIn('karyawan_id', $karyawanIds)
            ->whereDate('tanggal', '>=', $mulaiKonteks)
            ->whereDate('tanggal', '<=', $selesaiKonteks)
            ->whereNotNull('jam_masuk')
            ->whereNotNull('jam_pulang')
            ->get(['id', 'karyawan_id', 'tanggal', 'jam_masuk', 'jam_pulang', 'shift_id'])
            ->each(function (Absensi $a) use (&$shiftSekitarMap, $katalogShift): void {
                if ($a->tanggal->isWeekend()) {
                    return;
                }
                $tglRow = $a->tanggal->toDateString();
                $shiftCocok = $this->cariShiftPalingCocok($tglRow, $a->jam_masuk, $a->jam_pulang, $katalogShift)
                    ?? $a->shift;
                if ($shiftCocok !== null) {
                    $shiftSekitarMap[$a->karyawan_id][$tglRow] = $shiftCocok;
                }
            });

        foreach ($absensis as $absensi) {
            $tgl = $absensi->tanggal->toDateString();
            if (isset($kunciSudahDiprosesLintasSumber[$absensi->karyawan_id.'|'.$tgl])) {
                continue;
            }
            if ($absensi->terkunci_manual) {
                continue;
            }
            $jadwal = $jadwalMap[$absensi->karyawan_id][$tgl] ?? null;
            $lemburShift = $lemburMap[$absensi->karyawan_id][$tgl] ?? null;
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

            // Jika baris Cuti dibuat otomatis oleh sinkronisasi (bukan dari import mesin &
            // tanpa jadwal shift) lalu pengajuan cutinya dibatalkan/ditolak, hapus barisnya
            // agar tidak meninggalkan Alpha palsu.
            if (
                $absensi->import_absensi_id === null
                && $absensi->jam_masuk === null
                && $absensi->jam_pulang === null
                && $absensi->status === StatusAbsensi::Cuti
                && $jadwal === null
                && ($cuti === null || $cuti->status !== StatusPengajuan::Disetujui)
            ) {
                $absensi->delete();
                $diperbarui++;

                continue;
            }

            $jamMasuk = $absensi->jam_masuk;
            $jamPulang = $absensi->jam_pulang;
            $shiftDariKonteksSekitar = null;

            // Re-orientasi scan tunggal (hanya Masuk ATAU hanya Pulang) berdasarkan pola
            // hari sebelum & sesudahnya + jadwal shift (mis. 23:36 di tengah minggu Shift 2
            // otomatis dipindahkan ke jam_pulang / posisi bawah).
            if (($jamMasuk !== null) xor ($jamPulang !== null)) {
                $reorientasi = $this->reorientasiScanTunggalDariKonteks(
                    $tgl,
                    $jamMasuk,
                    $jamPulang,
                    is_array($absensi->log_scan) ? $absensi->log_scan : [],
                    $jadwal,
                    $lemburShift,
                    $shiftSekitarMap[$absensi->karyawan_id] ?? [],
                    $katalogShift,
                );
                $jamMasuk = $reorientasi['jam_masuk'];
                $jamPulang = $reorientasi['jam_pulang'];
                $shiftDariKonteksSekitar = $reorientasi['shift'];
            }

            $shiftResolusi = $this->tentukanShiftEfektif(
                $tgl,
                $jamMasuk,
                $jamPulang,
                $jadwal,
                $lemburShift,
                $shiftDariKonteksSekitar,
                $katalogShift,
                $libur,
            );

            $evaluasi = $this->evaluasiStatusHarian(
                $tgl,
                $jamMasuk,
                $jamPulang,
                $jadwal,
                $shiftResolusi['shift'],
                $shiftResolusi['terapkan_penalti'],
                $cuti,
                $libur,
                $toleransi,
                null,
                $shiftResolusi['catatan_shift'],
            );

            $absensi->fill([
                'jam_masuk' => $jamMasuk,
                'jam_pulang' => $jamPulang,
                'durasi_kerja_menit' => $evaluasi['durasi_kerja_menit'],
                'jadwal_shift_id' => $jadwal?->id,
                'shift_id' => $shiftResolusi['shift']?->id,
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

        if ($buatBarisCutiKosong && $karyawanIds !== []) {
            $diperbarui += $this->buatBarisCutiDisetujuiYangBelumAda(
                $karyawanIds,
                $mulai,
                $selesai,
                $jadwalMap,
                $cutiMap,
                $liburMap,
            );
        }

        return $diperbarui;
    }

    /**
     * Membuat baris `absensis` berstatus `Cuti` untuk setiap tanggal hari kerja pada
     * pengajuan cuti berstatus Disetujui yang belum memiliki baris absensi (misalnya
     * karena karyawan tidak melakukan scan dan JadwalShift dihapus saat approval final).
     *
     * @param  list<int>  $karyawanIds
     * @param  array<int, array<string, JadwalShift>>  $jadwalMap
     * @param  array<int, array<string, list<PengajuanCuti>>>  $cutiMap
     * @param  array<string, HariLibur>  $liburMap
     */
    private function buatBarisCutiDisetujuiYangBelumAda(
        array $karyawanIds,
        string $mulai,
        string $selesai,
        array $jadwalMap,
        array $cutiMap,
        array $liburMap,
    ): int {
        $sudahAda = [];
        Absensi::query()
            ->whereIn('karyawan_id', $karyawanIds)
            ->whereDate('tanggal', '>=', $mulai)
            ->whereDate('tanggal', '<=', $selesai)
            ->get(['karyawan_id', 'tanggal'])
            ->each(function (Absensi $a) use (&$sudahAda): void {
                $sudahAda[$a->karyawan_id.'|'.$a->tanggal->toDateString()] = true;
            });

        $karyawanMap = Karyawan::query()
            ->whereIn('id', $karyawanIds)
            ->get(['id', 'pin_absensi', 'nama'])
            ->keyBy('id');

        $dibuat = 0;

        foreach ($cutiMap as $karyawanId => $perTanggal) {
            /** @var Karyawan|null $karyawan */
            $karyawan = $karyawanMap->get($karyawanId);
            if ($karyawan === null) {
                continue;
            }

            foreach ($perTanggal as $tgl => $daftarCuti) {
                if ($tgl < $mulai || $tgl > $selesai) {
                    continue;
                }

                $kunci = $karyawanId.'|'.$tgl;
                if (isset($sudahAda[$kunci])) {
                    continue;
                }

                $cuti = $this->pilihCutiRelevan($daftarCuti);
                if ($cuti === null || $cuti->status !== StatusPengajuan::Disetujui) {
                    continue;
                }

                $jadwal = $jadwalMap[$karyawanId][$tgl] ?? null;
                $carbonTgl = Carbon::parse($tgl);

                // Ikuti perhitungan hari kerja HariLiburService: akhir pekan & hari libur
                // tidak dihitung cuti kecuali karyawan memang memiliki jadwal shift.
                if (($carbonTgl->isWeekend() || isset($liburMap[$tgl])) && $jadwal === null) {
                    continue;
                }

                $labelJenis = $cuti->cuti_massal_id !== null
                    ? 'Cuti Massal ('.($cuti->jenisCuti->nama_jenis ?? 'Cuti').')'
                    : ($cuti->jenisCuti->nama_jenis ?? 'Cuti Disetujui');

                Absensi::query()->create([
                    'karyawan_id' => $karyawanId,
                    'import_absensi_id' => null,
                    'tanggal' => $tgl,
                    'pin_mesin' => $karyawan->pin_absensi,
                    'nama_di_mesin' => $karyawan->nama,
                    'merek_mesin' => MerekMesinAbsensi::Lainnya,
                    'jam_masuk' => null,
                    'jam_pulang' => null,
                    'durasi_kerja_menit' => null,
                    'log_scan' => [],
                    'jadwal_shift_id' => $jadwal?->id,
                    'shift_id' => $jadwal?->shift_id,
                    'pengajuan_cuti_id' => $cuti->id,
                    'konflik_cuti' => false,
                    'terkunci_manual' => false,
                    'status' => StatusAbsensi::Cuti,
                    'menit_terlambat' => 0,
                    'menit_pulang_cepat' => 0,
                    'keterangan' => $labelJenis,
                ]);

                $sudahAda[$kunci] = true;
                $dibuat++;
            }
        }

        return $dibuat;
    }

    /**
     * Mendeteksi apakah satu baris absensi berkemungkinan merupakan lembur (OT),
     * baik dari kehadiran pada akhir pekan / hari libur, pulang lebih lama dari
     * jadwal shift (>= 45 mnt), masuk jauh lebih awal dengan kelebihan durasi
     * (bukan geser jam), durasi kerja panjang tanpa shift, maupun adanya
     * penugasan lembur terjadwal pada sistem.
     *
     * @return array{
     *     potensi_ot: bool,
     *     menit_potensi_ot: int,
     *     tipe_potensi_ot: 'akhir_pekan'|'hari_libur'|'pulang_lebih'|'masuk_awal'|'masuk_dan_pulang'|'durasi_panjang'|'terjadwal'|null,
     *     keterangan_ot: string|null,
     *     jam_lembur_terjadwal: float
     * }
     */
    public function deteksiPotensiOt(
        Absensi $absensi,
        ?Shift $shift,
        bool $isWeekend,
        bool $isLibur,
        float $jamLemburTerjadwal = 0.0,
    ): array {
        $jamTerjadwal = max(0.0, round($jamLemburTerjadwal, 2));
        $adaScan = $absensi->jam_masuk !== null || $absensi->jam_pulang !== null;

        if (! $adaScan) {
            return [
                'potensi_ot' => false,
                'menit_potensi_ot' => 0,
                'tipe_potensi_ot' => null,
                'keterangan_ot' => null,
                'jam_lembur_terjadwal' => $jamTerjadwal,
            ];
        }

        $tgl = $absensi->tanggal->toDateString();
        $durasiKerja = $absensi->durasi_kerja_menit;
        $labelTerjadwal = $jamTerjadwal > 0.0
            ? 'OT terjadwal '.rtrim(rtrim(number_format($jamTerjadwal, 2, '.', ''), '0'), '.').' jam'
            : 'Belum ada data lembur di sistem';

        // 1. Hadir pada hari libur atau akhir pekan (Sabtu / Minggu)
        if ($isLibur || $isWeekend) {
            $tipe = $isLibur ? 'hari_libur' : 'akhir_pekan';
            $prefix = $isLibur ? 'Hadir di hari libur' : 'Hadir di akhir pekan';
            $menitEstimasi = $durasiKerja ?? 0;
            $ketDurasi = $durasiKerja !== null ? ' ('.$this->formatDurasiRingkas($durasiKerja).')' : '';

            return [
                'potensi_ot' => true,
                'menit_potensi_ot' => $menitEstimasi,
                'tipe_potensi_ot' => $tipe,
                'keterangan_ot' => "{$prefix}{$ketDurasi} · {$labelTerjadwal}",
                'jam_lembur_terjadwal' => $jamTerjadwal,
            ];
        }

        // 2. Hari kerja biasa dengan shift acuan
        if ($shift !== null) {
            [$mulaiShift, $selesaiShift] = $this->rentangWaktuShift($tgl, $shift);
            $durasiShift = (int) $mulaiShift->diffInMinutes($selesaiShift);

            $masukAwal = ($absensi->jam_masuk !== null && $absensi->jam_masuk->lessThan($mulaiShift))
                ? (int) $absensi->jam_masuk->diffInMinutes($mulaiShift)
                : 0;
            $pulangLebih = ($absensi->jam_pulang !== null && $absensi->jam_pulang->greaterThan($selesaiShift))
                ? (int) $selesaiShift->diffInMinutes($absensi->jam_pulang)
                : 0;
            $kelebihanDurasi = $durasiKerja !== null ? max(0, $durasiKerja - $durasiShift) : null;

            $indikasiPulangLebih = $pulangLebih >= self::BATAS_POTENSI_OT_MENIT
                && ($kelebihanDurasi === null || $kelebihanDurasi >= self::BATAS_POTENSI_OT_MENIT || $absensi->menit_terlambat < 30);
            // Untuk masuk awal, pastikan bukan sekadar Geser Jam (masuk awal & pulang awal dengan durasi normal)
            $indikasiMasukAwal = $masukAwal >= self::BATAS_POTENSI_OT_MENIT
                && ($kelebihanDurasi === null || $kelebihanDurasi >= self::BATAS_POTENSI_OT_MENIT);

            if ($indikasiPulangLebih && $indikasiMasukAwal) {
                $menitEstimasi = $kelebihanDurasi ?? ($masukAwal + $pulangLebih);

                return [
                    'potensi_ot' => true,
                    'menit_potensi_ot' => $menitEstimasi,
                    'tipe_potensi_ot' => 'masuk_dan_pulang',
                    'keterangan_ot' => 'Masuk awal +'.$this->formatDurasiRingkas($masukAwal).' & pulang +'.$this->formatDurasiRingkas($pulangLebih).' dari jadwal shift · '.$labelTerjadwal,
                    'jam_lembur_terjadwal' => $jamTerjadwal,
                ];
            }

            if ($indikasiPulangLebih) {
                return [
                    'potensi_ot' => true,
                    'menit_potensi_ot' => $pulangLebih,
                    'tipe_potensi_ot' => 'pulang_lebih',
                    'keterangan_ot' => 'Pulang +'.$this->formatDurasiRingkas($pulangLebih).' dari jadwal shift · '.$labelTerjadwal,
                    'jam_lembur_terjadwal' => $jamTerjadwal,
                ];
            }

            if ($indikasiMasukAwal) {
                $menitEstimasi = $kelebihanDurasi !== null ? min($masukAwal, $kelebihanDurasi) : $masukAwal;

                return [
                    'potensi_ot' => true,
                    'menit_potensi_ot' => $menitEstimasi,
                    'tipe_potensi_ot' => 'masuk_awal',
                    'keterangan_ot' => 'Masuk awal +'.$this->formatDurasiRingkas($masukAwal).' sebelum jadwal shift · '.$labelTerjadwal,
                    'jam_lembur_terjadwal' => $jamTerjadwal,
                ];
            }
        } elseif ($durasiKerja !== null && $durasiKerja >= self::BATAS_DURASI_POTENSI_OT_TANPA_SHIFT_MENIT) {
            // 3. Hari kerja biasa tanpa shift acuan namun durasi kerja >= 9,5 jam
            $kelebihan = max(0, $durasiKerja - 510);

            return [
                'potensi_ot' => true,
                'menit_potensi_ot' => $kelebihan,
                'tipe_potensi_ot' => 'durasi_panjang',
                'keterangan_ot' => 'Durasi kerja '.$this->formatDurasiRingkas($durasiKerja).' (+'.$this->formatDurasiRingkas($kelebihan).' di atas 8j 30m) · '.$labelTerjadwal,
                'jam_lembur_terjadwal' => $jamTerjadwal,
            ];
        }

        // 4. Sudah ada penugasan lembur resmi di sistem meski scan tidak melebihi ambang 45 mnt
        if ($jamTerjadwal > 0.0) {
            return [
                'potensi_ot' => true,
                'menit_potensi_ot' => (int) round($jamTerjadwal * 60),
                'tipe_potensi_ot' => 'terjadwal',
                'keterangan_ot' => $labelTerjadwal,
                'jam_lembur_terjadwal' => $jamTerjadwal,
            ];
        }

        return [
            'potensi_ot' => false,
            'menit_potensi_ot' => 0,
            'tipe_potensi_ot' => null,
            'keterangan_ot' => null,
            'jam_lembur_terjadwal' => 0.0,
        ];
    }

    /**
     * Menyalin data dari sel absensi sumber ke daftar sel target yang BELUM TERISI.
     * Sel target yang sudah memiliki rekaman absensi dilewati (tidak pernah ditimpa).
     * Sel hasil tempel otomatis dikunci (`terkunci_manual = true`).
     *
     * @param  list<array{sumber_id: int, karyawan_id: int, tanggal: string}>  $items
     * @return array{disimpan: int, dilewati: int}
     */
    public function tempelSelKosong(array $items): array
    {
        if ($items === []) {
            return ['disimpan' => 0, 'dilewati' => 0];
        }

        return DB::transaction(function () use ($items): array {
            $sumberIds = array_values(array_unique(array_map(fn (array $i): int => (int) $i['sumber_id'], $items)));
            $karyawanIds = array_values(array_unique(array_map(fn (array $i): int => (int) $i['karyawan_id'], $items)));
            $tanggals = array_values(array_unique(array_map(fn (array $i): string => Carbon::parse($i['tanggal'])->toDateString(), $items)));

            $sumberMap = Absensi::query()
                ->whereIn('id', $sumberIds)
                ->get()
                ->keyBy('id');

            $karyawanMap = Karyawan::query()
                ->whereIn('id', $karyawanIds)
                ->get(['id', 'pin_absensi', 'nama'])
                ->keyBy('id');

            $sudahAda = [];
            Absensi::query()
                ->whereIn('karyawan_id', $karyawanIds)
                ->whereIn('tanggal', $tanggals)
                ->get(['karyawan_id', 'tanggal'])
                ->each(function (Absensi $a) use (&$sudahAda): void {
                    $sudahAda[$a->karyawan_id.'|'.$a->tanggal->toDateString()] = true;
                });

            $jadwalMap = [];
            JadwalShift::query()
                ->whereIn('karyawan_id', $karyawanIds)
                ->whereIn('tanggal', $tanggals)
                ->get(['id', 'karyawan_id', 'tanggal'])
                ->each(function (JadwalShift $j) use (&$jadwalMap): void {
                    if ($j->karyawan_id !== null) {
                        $jadwalMap[$j->karyawan_id.'|'.$j->tanggal->toDateString()] = $j->id;
                    }
                });

            [$cutiMap] = $this->muatKonteksCutiDanLibur($karyawanIds, min($tanggals), max($tanggals));

            $disimpan = 0;
            $dilewati = 0;

            foreach ($items as $item) {
                $sumber = $sumberMap->get((int) $item['sumber_id']);
                $karyawan = $karyawanMap->get((int) $item['karyawan_id']);
                $tglTarget = Carbon::parse($item['tanggal'])->toDateString();
                $kunciTarget = ((int) $item['karyawan_id']).'|'.$tglTarget;

                if ($sumber === null || $karyawan === null || isset($sudahAda[$kunciTarget])) {
                    $dilewati++;

                    continue;
                }

                $tglSumberAwal = $sumber->tanggal->copy()->startOfDay();
                $jamMasukBaru = null;
                if ($sumber->jam_masuk !== null) {
                    $offsetMasukHari = (int) $tglSumberAwal->diffInDays($sumber->jam_masuk->copy()->startOfDay(), false);
                    $jamMasukBaru = Carbon::parse($tglTarget.' '.$sumber->jam_masuk->format('H:i:s'))->addDays($offsetMasukHari);
                }

                $jamPulangBaru = null;
                if ($sumber->jam_pulang !== null) {
                    $offsetPulangHari = (int) $tglSumberAwal->diffInDays($sumber->jam_pulang->copy()->startOfDay(), false);
                    $jamPulangBaru = Carbon::parse($tglTarget.' '.$sumber->jam_pulang->format('H:i:s'))->addDays($offsetPulangHari);
                }

                $logScanBaru = array_values(array_filter([
                    $jamMasukBaru?->format('Y-m-d H:i:s'),
                    $jamPulangBaru?->format('Y-m-d H:i:s'),
                ]));

                $adaScan = $jamMasukBaru !== null || $jamPulangBaru !== null;
                $cutiTarget = $this->pilihCutiRelevan($cutiMap[$karyawan->id][$tglTarget] ?? []);
                $cutiDisetujuiTarget = ($cutiTarget !== null && $cutiTarget->status === StatusPengajuan::Disetujui)
                    ? $cutiTarget
                    : null;

                Absensi::query()->create([
                    'karyawan_id' => $karyawan->id,
                    'import_absensi_id' => null,
                    'tanggal' => $tglTarget,
                    'pin_mesin' => $karyawan->pin_absensi,
                    'nama_di_mesin' => $karyawan->nama,
                    'merek_mesin' => MerekMesinAbsensi::Lainnya,
                    'jam_masuk' => $jamMasukBaru,
                    'jam_pulang' => $jamPulangBaru,
                    'durasi_kerja_menit' => $sumber->durasi_kerja_menit,
                    'log_scan' => $logScanBaru,
                    'jadwal_shift_id' => $jadwalMap[$kunciTarget] ?? null,
                    'shift_id' => $sumber->shift_id,
                    'pengajuan_cuti_id' => $cutiDisetujuiTarget?->id,
                    'konflik_cuti' => $adaScan && $cutiDisetujuiTarget !== null,
                    'terkunci_manual' => true,
                    'status' => $sumber->status,
                    'menit_terlambat' => $sumber->menit_terlambat,
                    'menit_pulang_cepat' => $sumber->menit_pulang_cepat,
                    'keterangan' => $sumber->keterangan,
                ]);

                $sudahAda[$kunciTarget] = true;
                $disimpan++;
            }

            return ['disimpan' => $disimpan, 'dilewati' => $dilewati];
        });
    }

    /**
     * Menentukan apakah scan tunggal pada 1 baris `absensis` seharusnya berada di
     * `jam_masuk` atau `jam_pulang` dengan menalar pola shift hari sebelum & sesudahnya
     * serta jadwal/lembur pada tanggal tersebut.
     *
     * @param  list<string>  $logScan
     * @param  array<string, Shift>  $shiftSekitarPerTanggal
     * @param  Collection<int, Shift>  $katalogShift
     * @return array{jam_masuk: CarbonInterface|null, jam_pulang: CarbonInterface|null, shift: Shift|null}
     */
    private function reorientasiScanTunggalDariKonteks(
        string $tanggal,
        ?CarbonInterface $jamMasuk,
        ?CarbonInterface $jamPulang,
        array $logScan,
        ?JadwalShift $jadwal,
        ?Shift $lemburShift,
        array $shiftSekitarPerTanggal,
        Collection $katalogShift,
    ): array {
        $waktuTunggal = $jamMasuk ?? $jamPulang;
        if ($waktuTunggal === null || $katalogShift->isEmpty()) {
            return [
                'jam_masuk' => $jamMasuk,
                'jam_pulang' => $jamPulang,
                'shift' => null,
            ];
        }

        // Hitung shift dominan pada hari kerja sekitar (±4 hari, khusus Senin–Jum'at)
        $skorSekitar = [];
        $tglTs = (int) strtotime($tanggal);
        foreach ($shiftSekitarPerTanggal as $tglLain => $shiftLain) {
            if ($tglLain === $tanggal || ((int) date('N', (int) strtotime($tglLain))) >= 6) {
                continue;
            }
            $jarakHari = abs((int) round(((int) strtotime($tglLain) - $tglTs) / 86400));
            if ($jarakHari >= 1 && $jarakHari <= 4) {
                $bobot = 5 - $jarakHari;
                $skorSekitar[$shiftLain->id] = ($skorSekitar[$shiftLain->id] ?? 0) + $bobot;
            }
        }

        $shiftDominanId = null;
        if ($skorSekitar !== []) {
            arsort($skorSekitar);
            $shiftDominanId = (int) array_key_first($skorSekitar);
        }

        $terbaikShift = null;
        $terbaikPeran = null;
        $biayaTerbaik = INF;

        foreach ($katalogShift as $shift) {
            [$mulaiShift, $selesaiShift] = $this->rentangWaktuShift($tanggal, $shift);
            $mulaiTs = $mulaiShift->getTimestamp();
            $selesaiTs = $selesaiShift->getTimestamp();
            $waktuTs = $waktuTunggal->getTimestamp();

            $bonusKonteks = 0.0;
            if ($jadwal !== null && $jadwal->shift_id === $shift->id) {
                $bonusKonteks -= 85.0;
            } elseif ($lemburShift !== null && $lemburShift->id === $shift->id) {
                $bonusKonteks -= 65.0;
            }
            if ($shiftDominanId !== null && $shiftDominanId === $shift->id) {
                $bonusKonteks -= 115.0;
            }

            foreach (['in', 'out'] as $peran) {
                $targetTs = $peran === 'in' ? $mulaiTs : $selesaiTs;
                $selisih = intdiv($waktuTs - $targetTs, 60);

                if ($peran === 'in') {
                    if ($selisih < -360 || $selisih > 300) {
                        continue;
                    }
                    $biayaDekat = $selisih <= 0
                        ? (0.20 * min(-$selisih, 45) + 0.45 * min(max(0, -$selisih - 45), 105) + 0.65 * max(0, -$selisih - 150))
                        : (float) $selisih;
                } else {
                    if ($selisih < -300 || $selisih > 420) {
                        continue;
                    }
                    $biayaDekat = $selisih >= 0
                        ? (0.22 * min($selisih, 300) + 1.20 * max(0, $selisih - 300))
                        : (float) (-$selisih);
                }

                $total = $biayaDekat + $bonusKonteks;
                if ($total < $biayaTerbaik) {
                    $biayaTerbaik = $total;
                    $terbaikShift = $shift;
                    $terbaikPeran = $peran;
                }
            }
        }

        if ($terbaikPeran === null) {
            return [
                'jam_masuk' => $jamMasuk,
                'jam_pulang' => $jamPulang,
                'shift' => null,
            ];
        }

        // Ambil timestamp paling awal (untuk Masuk) / paling akhir (untuk Pulang) dari log_scan
        // hanya bila semua log berdekatan dengan scan aktif (<= 150 mnt, kasus double-scan zona sama)
        $timestampsValid = array_values(array_filter(
            $logScan,
            fn (string $ts): bool => trim($ts) !== '' && abs(Carbon::parse($ts)->diffInMinutes($waktuTunggal)) <= PenalarSesiAbsensi::MAX_RENTANG_ZONA_SAMA_MENIT,
        ));
        sort($timestampsValid);

        if ($terbaikPeran === 'out') {
            $waktuPulang = $jamPulang ?? ($timestampsValid !== [] ? Carbon::parse($timestampsValid[array_key_last($timestampsValid)]) : $waktuTunggal);

            return [
                'jam_masuk' => null,
                'jam_pulang' => $waktuPulang,
                'shift' => $terbaikShift,
            ];
        }

        $waktuMasuk = $jamMasuk ?? ($timestampsValid !== [] ? Carbon::parse($timestampsValid[0]) : $waktuTunggal);

        return [
            'jam_masuk' => $waktuMasuk,
            'jam_pulang' => null,
            'shift' => $terbaikShift,
        ];
    }

    /**
     * Memuat scan batas (H-1 sebelum awal file & H+1 setelah akhir file) yang sudah
     * tersimpan di database agar import terpisah beda bulan/sumber (mis. file Nov
     * berakhir 30 Nov 18:47 dan file Des dimulai 01 Des 07:01) otomatis menyatu!
     *
     * @param  list<int>  $karyawanIds
     * @return array<int, list<array{waktu: Carbon, status_io: null, pin: string|null, nama: string|null, sumber: string}>>
     */
    private function muatScanBatasDariDatabase(array $karyawanIds, string $tglSebelum, string $tglSesudah): array
    {
        if ($karyawanIds === []) {
            return [];
        }

        $scanBatas = [];

        Absensi::query()
            ->whereIn('karyawan_id', $karyawanIds)
            ->whereIn('tanggal', [$tglSebelum, $tglSesudah])
            ->where('terkunci_manual', false)
            ->get(['karyawan_id', 'tanggal', 'pin_mesin', 'nama_di_mesin', 'jam_masuk', 'jam_pulang', 'log_scan'])
            ->each(function (Absensi $a) use (&$scanBatas, $tglSebelum, $tglSesudah): void {
                $tgl = $a->tanggal->toDateString();
                $logs = is_array($a->log_scan) ? array_values(array_filter(array_map('strval', $a->log_scan))) : [];
                if ($logs === []) {
                    if ($a->jam_masuk !== null) {
                        $logs[] = $a->jam_masuk->format('Y-m-d H:i:s');
                    }
                    if ($a->jam_pulang !== null) {
                        $logs[] = $a->jam_pulang->format('Y-m-d H:i:s');
                    }
                }
                if ($logs === []) {
                    return;
                }

                $kandidatLogs = [];
                $tidakLengkap = ($a->jam_masuk === null) !== ($a->jam_pulang === null);

                if ($tgl === $tglSebelum) {
                    $pulangLintasHari = $a->jam_pulang !== null && $a->jam_pulang->toDateString() > $tglSebelum;
                    if ($tidakLengkap || $pulangLintasHari) {
                        $kandidatLogs = $logs;
                    }
                } elseif ($tgl === $tglSesudah) {
                    if ($tidakLengkap) {
                        $kandidatLogs = $logs;
                    } else {
                        // Untuk urutan upload terbalik (upload Nov setelah Des): ambil sisa scan pagi
                        // (< 13:00) pada tanggal sesudah yang belum dipakai sebagai jam_masuk/jam_pulang
                        foreach ($logs as $ts) {
                            $dt = Carbon::parse($ts);
                            if (
                                $dt->toDateString() === $tglSesudah
                                && $dt->hour < 13
                                && ($a->jam_masuk === null || $dt->lessThan($a->jam_masuk))
                            ) {
                                $kandidatLogs[] = $ts;
                            }
                        }
                    }
                }

                foreach (array_values(array_unique($kandidatLogs)) as $ts) {
                    $scanBatas[$a->karyawan_id][] = [
                        'waktu' => Carbon::parse($ts),
                        'status_io' => null,
                        'pin' => $a->pin_mesin,
                        'nama' => $a->nama_di_mesin,
                        'sumber' => 'batas_db',
                    ];
                }
            });

        return $scanBatas;
    }

    /**
     * Menggabungkan seluruh `log_scan` mentah milik baris hasil import mesin (lintas
     * bulan / lintas file import) dalam rentang [$mulai - 1, $selesai + 1], lalu
     * menjalankan ulang `PenalarSesiAbsensi` sebagai satu rangkaian utuh per karyawan.
     * Baris yang diedit manual oleh HRD atau berstatus Sakit manual tidak disentuh.
     *
     * @param  list<int>  $karyawanIds
     * @param  Collection<int, Shift>  $katalogShift
     * @param  array<int, array<string, JadwalShift>>  $jadwalMap
     * @param  array<int, array<string, Shift>>  $lemburMap
     * @param  array<int, array<string, list<PengajuanCuti>>>  $cutiMap
     * @param  array<string, HariLibur>  $liburMap
     * @return array{0: int, 1: array<string, bool>}
     */
    private function nalarUlangLintasSumberUntukRentang(
        array $karyawanIds,
        string $mulai,
        string $selesai,
        Collection $katalogShift,
        array $jadwalMap,
        array $lemburMap,
        array $cutiMap,
        array $liburMap,
    ): array {
        if ($karyawanIds === []) {
            return [0, []];
        }

        $mulaiBatas = Carbon::parse($mulai)->subDay()->toDateString();
        $selesaiBatas = Carbon::parse($selesai)->addDay()->toDateString();

        $semuaBaris = Absensi::query()
            ->with('importAbsensi:id,toleransi_terlambat_menit')
            ->whereIn('karyawan_id', $karyawanIds)
            ->whereBetween('tanggal', [$mulaiBatas, $selesaiBatas])
            ->orderBy('tanggal')
            ->get()
            ->groupBy('karyawan_id');

        $diperbarui = 0;
        $kunciDiproses = [];

        DB::transaction(function () use (
            $semuaBaris,
            $mulai,
            $selesai,
            $katalogShift,
            $jadwalMap,
            $lemburMap,
            $cutiMap,
            $liburMap,
            &$diperbarui,
            &$kunciDiproses,
        ): void {
            foreach ($semuaBaris as $karyawanId => $barisKaryawan) {
                $karyawanId = (int) $karyawanId;

                /** @var array<string, Absensi> $semuaByTgl */
                $semuaByTgl = [];
                /** @var array<string, Absensi> $mesinByTgl */
                $mesinByTgl = [];
                /** @var array<string, bool> $terproteksiByTgl */
                $terproteksiByTgl = [];

                foreach ($barisKaryawan as $row) {
                    $tglRow = $row->tanggal->toDateString();
                    $semuaByTgl[$tglRow] = $row;

                    if ($row->terkunci_manual) {
                        $terproteksiByTgl[$tglRow] = true;

                        continue;
                    }

                    $cutiRow = $this->pilihCutiRelevan($cutiMap[$karyawanId][$tglRow] ?? []);
                    $adalahSakitManual = $row->jam_masuk === null
                        && $row->jam_pulang === null
                        && in_array($row->status, [
                            StatusAbsensi::SakitDenganSurat,
                            StatusAbsensi::SakitTanpaSurat,
                        ], true)
                        && ($cutiRow === null || $cutiRow->status !== StatusPengajuan::Disetujui);

                    if ($adalahSakitManual) {
                        $terproteksiByTgl[$tglRow] = true;

                        continue;
                    }

                    if ($this->adalahBarisMesinMurni($row)) {
                        $mesinByTgl[$tglRow] = $row;
                    } elseif ($row->jam_masuk !== null || $row->jam_pulang !== null) {
                        // Baris diedit/diinput manual oleh HRD: proteksi agar tidak ditimpa
                        $terproteksiByTgl[$tglRow] = true;
                    }
                }

                if ($mesinByTgl === []) {
                    continue;
                }

                // Gabungkan seluruh timestamp mentah dari semua baris mesin milik karyawan ini
                $rawScans = [];
                $metaDefault = null;
                foreach ($mesinByTgl as $row) {
                    $metaDefault ??= [
                        'import_absensi_id' => $row->import_absensi_id,
                        'pin_mesin' => $row->pin_mesin,
                        'nama_di_mesin' => $row->nama_di_mesin,
                        'merek_mesin' => $row->merek_mesin,
                        'toleransi' => $row->importAbsensi->toleransi_terlambat_menit ?? 0,
                    ];

                    foreach ((array) $row->log_scan as $ts) {
                        $tsStr = trim((string) $ts);
                        if ($tsStr === '') {
                            continue;
                        }
                        $rawScans[] = [
                            'waktu' => Carbon::parse($tsStr),
                            'status_io' => null,
                            'pin' => $row->pin_mesin,
                            'nama' => $row->nama_di_mesin,
                            'sumber' => 'sinkron_lintas_sumber',
                        ];
                    }
                }

                if ($rawScans === [] || $metaDefault === null) {
                    continue;
                }

                // Deduplikasi timestamp mentah persis yang mungkin muncul ganda di 2 file bulan bersebelahan
                $uniqRaw = [];
                foreach ($rawScans as $s) {
                    $uniqRaw[$s['waktu']->format('Y-m-d H:i:s')] = $s;
                }
                $rawScans = array_values($uniqRaw);

                $tanggalMesin = array_keys($mesinByTgl);
                $periodeAwalMesin = min($tanggalMesin);

                $sesiBaru = $this->penalarSesi->susunSesiHarian(
                    $rawScans,
                    $jadwalMap[$karyawanId] ?? [],
                    $lemburMap[$karyawanId] ?? [],
                    $katalogShift,
                    $periodeAwalMesin,
                );

                // 1. Terapkan setiap sesi hasil penalaran ulang ke DB
                foreach ($sesiBaru as $tgl => $data) {
                    if (isset($terproteksiByTgl[$tgl])) {
                        continue;
                    }

                    $dalamRentang = $tgl >= $mulai && $tgl <= $selesai;
                    $sudahAdaDiMesin = isset($mesinByTgl[$tgl]);
                    if (! $dalamRentang && ! $sudahAdaDiMesin) {
                        continue;
                    }

                    $jadwal = $jadwalMap[$karyawanId][$tgl] ?? null;
                    $lemburShift = $lemburMap[$karyawanId][$tgl] ?? null;
                    $cuti = $this->pilihCutiRelevan($cutiMap[$karyawanId][$tgl] ?? []);
                    $libur = $liburMap[$tgl] ?? null;
                    $existing = $semuaByTgl[$tgl] ?? null;
                    $toleransi = $existing?->importAbsensi?->toleransi_terlambat_menit ?? $metaDefault['toleransi'];

                    $shiftResolusi = $this->tentukanShiftEfektif(
                        $tgl,
                        $data['jam_masuk'],
                        $data['jam_pulang'],
                        $jadwal,
                        $lemburShift,
                        $data['shift_terdeteksi'] ?? null,
                        $katalogShift,
                        $libur,
                    );

                    $evaluasi = $this->evaluasiStatusHarian(
                        $tgl,
                        $data['jam_masuk'],
                        $data['jam_pulang'],
                        $jadwal,
                        $shiftResolusi['shift'],
                        $shiftResolusi['terapkan_penalti'],
                        $cuti,
                        $libur,
                        $toleransi,
                        $data['catatan_agregasi'],
                        $shiftResolusi['catatan_shift'],
                    );

                    $atribut = [
                        'jam_masuk' => $data['jam_masuk'],
                        'jam_pulang' => $data['jam_pulang'],
                        'durasi_kerja_menit' => $evaluasi['durasi_kerja_menit'],
                        'log_scan' => $data['log_scan'],
                        'jadwal_shift_id' => $jadwal?->id,
                        'shift_id' => $shiftResolusi['shift']?->id,
                        'pengajuan_cuti_id' => $evaluasi['pengajuan_cuti_id'],
                        'konflik_cuti' => $evaluasi['konflik_cuti'],
                        'status' => $evaluasi['status'],
                        'menit_terlambat' => $evaluasi['menit_terlambat'],
                        'menit_pulang_cepat' => $evaluasi['menit_pulang_cepat'],
                        'keterangan' => $evaluasi['keterangan'],
                    ];

                    if ($existing !== null) {
                        $existing->fill($atribut);
                        if ($existing->isDirty()) {
                            $existing->save();
                            $diperbarui++;
                        }
                    } else {
                        Absensi::query()->create(array_merge($atribut, [
                            'karyawan_id' => $karyawanId,
                            'import_absensi_id' => $metaDefault['import_absensi_id'],
                            'tanggal' => $tgl,
                            'pin_mesin' => $data['pin_mesin'] ?? $metaDefault['pin_mesin'],
                            'nama_di_mesin' => $data['nama_di_mesin'] ?? $metaDefault['nama_di_mesin'],
                            'merek_mesin' => $metaDefault['merek_mesin'],
                        ]));
                        $diperbarui++;
                    }

                    $kunciDiproses[$karyawanId.'|'.$tgl] = true;
                }

                // 2. Bersihkan baris mesin usang (mis. Sab 05 Des SK 07:32 / — yang scan-nya
                // sudah ditarik menjadi jam_pulang Shift Malam Jum 04 Des!)
                foreach ($mesinByTgl as $tgl => $rowLama) {
                    if (isset($sesiBaru[$tgl])) {
                        continue;
                    }
                    if ($tgl < $mulai || $tgl > $selesai) {
                        continue;
                    }

                    $jadwal = $jadwalMap[$karyawanId][$tgl] ?? null;
                    $cuti = $this->pilihCutiRelevan($cutiMap[$karyawanId][$tgl] ?? []);
                    $libur = $liburMap[$tgl] ?? null;
                    $punyaCutiAktif = $cuti !== null && in_array($cuti->status, [StatusPengajuan::Disetujui, StatusPengajuan::Pending], true);

                    if ($jadwal === null && ! $punyaCutiAktif) {
                        $rowLama->delete();
                        $diperbarui++;
                    } else {
                        $evaluasi = $this->evaluasiStatusHarian(
                            $tgl,
                            null,
                            null,
                            $jadwal,
                            $jadwal?->shift,
                            $jadwal !== null,
                            $cuti,
                            $libur,
                            $rowLama->importAbsensi->toleransi_terlambat_menit ?? 0,
                        );

                        $rowLama->fill([
                            'jam_masuk' => null,
                            'jam_pulang' => null,
                            'durasi_kerja_menit' => null,
                            'log_scan' => [],
                            'jadwal_shift_id' => $jadwal?->id,
                            'shift_id' => $jadwal?->shift_id,
                            'pengajuan_cuti_id' => $evaluasi['pengajuan_cuti_id'],
                            'konflik_cuti' => false,
                            'status' => $evaluasi['status'],
                            'menit_terlambat' => 0,
                            'menit_pulang_cepat' => 0,
                            'keterangan' => $evaluasi['keterangan'],
                        ]);

                        if ($rowLama->isDirty()) {
                            $rowLama->save();
                            $diperbarui++;
                        }
                    }

                    $kunciDiproses[$karyawanId.'|'.$tgl] = true;
                }
            }
        });

        return [$diperbarui, $kunciDiproses];
    }

    /**
     * Memeriksa apakah baris absensi berasal murni dari import mesin (memiliki
     * `import_absensi_id` & `log_scan`, serta `jam_masuk`/`jam_pulang` belum
     * diubah manual oleh HRD ke nilai di luar `log_scan`).
     */
    private function adalahBarisMesinMurni(Absensi $absensi): bool
    {
        if ($absensi->terkunci_manual || $absensi->import_absensi_id === null || ! is_array($absensi->log_scan) || $absensi->log_scan === []) {
            return false;
        }

        if ($absensi->jam_masuk !== null && ! in_array($absensi->jam_masuk->format('Y-m-d H:i:s'), $absensi->log_scan, true)) {
            return false;
        }

        if ($absensi->jam_pulang !== null && ! in_array($absensi->jam_pulang->format('Y-m-d H:i:s'), $absensi->log_scan, true)) {
            return false;
        }

        return true;
    }

    /**
     * Agregasi seluruh record milik 1 karyawan (Log Scan, Matriks USB, maupun
     * Rekap Harian yang terpecah lintas tengah malam) melalui mesin penalaran
     * sesi DP 3-shift, termasuk menyambung scan batas dari file/bulan sebelumnya.
     *
     * @param  list<array{record: array<string, mixed>, karyawan: Karyawan, sumber_cocok: string}>  $items
     * @param  array<string, JadwalShift>  $jadwalPerTanggal
     * @param  array<string, Shift>  $lemburPerTanggal
     * @param  Collection<int, Shift>  $katalogShift
     * @param  list<array{waktu: Carbon, status_io: null, pin: string|null, nama: string|null, sumber: string}>  $scanBatasDb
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
    private function agregasiUntukKaryawan(
        array $items,
        array $jadwalPerTanggal,
        array $lemburPerTanggal,
        Collection $katalogShift,
        string $periodeMulaiGlobal,
        array $scanBatasDb = [],
    ): array {
        $rawScans = [];
        $barisKosongRekap = [];
        $timestampDariFile = [];
        $metaFileDefault = null;

        foreach ($items as $item) {
            $rec = $item['record'];
            $sumber = $item['sumber_cocok'];
            $pin = isset($rec['pin']) ? (string) $rec['pin'] : null;
            $nama = isset($rec['nama']) ? (string) $rec['nama'] : null;
            $metaFileDefault ??= ['pin' => $pin, 'nama' => $nama, 'sumber' => $sumber];

            if ($rec['tipe'] === 'rekap_harian') {
                $tgl = (string) $rec['tanggal'];
                /** @var list<string> $scans */
                $scans = array_values(array_filter(
                    array_map('strval', (array) ($rec['semua_scan'] ?? [])),
                    fn (string $v): bool => trim($v) !== '',
                ));

                if ($scans === []) {
                    if (isset($rec['jam_masuk']) && $rec['jam_masuk'] !== null) {
                        $scans[] = (string) $rec['jam_masuk'];
                    }
                    if (isset($rec['jam_pulang']) && $rec['jam_pulang'] !== null) {
                        $scans[] = (string) $rec['jam_pulang'];
                    }
                }

                $scans = array_values(array_unique($scans));

                if ($scans === []) {
                    $barisKosongRekap[$tgl] = [
                        'pin_mesin' => $pin,
                        'nama_di_mesin' => $nama,
                        'sumber_cocok' => $sumber,
                    ];

                    continue;
                }

                foreach ($scans as $ts) {
                    $dt = Carbon::parse($ts);
                    $timestampDariFile[$dt->format('Y-m-d H:i:s')] = true;
                    $rawScans[] = [
                        'waktu' => $dt,
                        'status_io' => null,
                        'pin' => $pin,
                        'nama' => $nama,
                        'sumber' => $sumber,
                    ];
                }
            } else {
                $dt = Carbon::parse((string) $rec['waktu_scan']);
                $timestampDariFile[$dt->format('Y-m-d H:i:s')] = true;
                $rawScans[] = [
                    'waktu' => $dt,
                    'status_io' => isset($rec['status_io']) ? (string) $rec['status_io'] : null,
                    'pin' => $pin,
                    'nama' => $nama,
                    'sumber' => $sumber,
                ];
            }
        }

        // Gabungkan scan batas DB (H-1 / H+1 dari file bulan sebelah) yang belum ada di file ini
        $adaScanBatas = false;
        foreach ($scanBatasDb as $scanBatas) {
            $kunciTs = $scanBatas['waktu']->format('Y-m-d H:i:s');
            if (! isset($timestampDariFile[$kunciTs])) {
                $adaScanBatas = true;
                $rawScans[] = [
                    'waktu' => $scanBatas['waktu'],
                    'status_io' => null,
                    'pin' => $scanBatas['pin'] ?? ($metaFileDefault['pin'] ?? null),
                    'nama' => $scanBatas['nama'] ?? ($metaFileDefault['nama'] ?? null),
                    'sumber' => $metaFileDefault['sumber'] ?? $scanBatas['sumber'],
                ];
            }
        }

        $hasil = $this->penalarSesi->susunSesiHarian(
            $rawScans,
            $jadwalPerTanggal,
            $lemburPerTanggal,
            $katalogShift,
            $periodeMulaiGlobal,
        );

        // Jika scan batas DB tidak berpasangan dengan scan mana pun dari file baru,
        // jangan ikutkan baris batas yang tidak berubah tersebut ke hasil import file baru.
        if ($adaScanBatas) {
            foreach ($hasil as $tgl => $data) {
                $punyaScanFile = false;
                foreach ($data['log_scan'] as $ts) {
                    if (isset($timestampDariFile[$ts])) {
                        $punyaScanFile = true;
                        break;
                    }
                }
                if (! $punyaScanFile) {
                    unset($hasil[$tgl]);
                }
            }
        }

        // Pertahankan baris rekap harian yang memang sengaja kosong (tanpa scan)
        foreach ($barisKosongRekap as $tgl => $meta) {
            if (! isset($hasil[$tgl])) {
                $hasil[$tgl] = [
                    'pin_mesin' => $meta['pin_mesin'],
                    'nama_di_mesin' => $meta['nama_di_mesin'],
                    'sumber_cocok' => $meta['sumber_cocok'],
                    'jam_masuk' => null,
                    'jam_pulang' => null,
                    'log_scan' => [],
                    'catatan_agregasi' => null,
                    'shift_terdeteksi' => null,
                ];
            }
        }

        return $hasil;
    }

    /**
     * Menentukan shift efektif untuk evaluasi & tampilan:
     * - Jika ada `JadwalShift`: pakai shift jadwal, KECUALI scan aktual secara
     *   tak terbantahkan cocok dengan shift lain (mis. terjadwal Shift Pagi tapi
     *   aktual bekerja Shift Malam 22:50 -> 07:35 atau Shift Siang 14:55 -> 23:35).
     * - Jika tidak ada `JadwalShift` reguler:
     *   - Pada akhir pekan (Sabtu/Minggu), Hari Libur, atau penugasan `Lembur` saja:
     *     tampilkan shift terdeteksi/lembur tanpa mengenakan penalti telat/pulang cepat.
     *   - Pada hari kerja biasa (Senin–Jumat bukan Hari Libur) saat shift aktual
     *     terdeteksi jelas dari katalog master shift: tetap hitung keterlambatan &
     *     pulang cepat terhadap shift acuan tersebut agar keterlambatan (mis. masuk
     *     15:03 pada Shift Siang 15:00–23:30) tidak terlewat meski jadwal shift belum diisi.
     *
     * @param  Collection<int, Shift>  $katalogShift
     * @return array{shift: Shift|null, terapkan_penalti: bool, catatan_shift: string|null}
     */
    private function tentukanShiftEfektif(
        string $tanggal,
        ?CarbonInterface $jamMasuk,
        ?CarbonInterface $jamPulang,
        ?JadwalShift $jadwal,
        ?Shift $lemburShift,
        ?Shift $shiftTerdeteksi,
        Collection $katalogShift,
        ?HariLibur $libur = null,
    ): array {
        $adaScan = $jamMasuk !== null || $jamPulang !== null;

        if ($jadwal !== null && $jadwal->shift !== null) {
            $shiftJadwal = $jadwal->shift;

            if (! $adaScan || $katalogShift->count() < 2) {
                return [
                    'shift' => $shiftJadwal,
                    'terapkan_penalti' => true,
                    'catatan_shift' => null,
                ];
            }

            $kandidatAktual = $this->deteksiShiftAktualBerbeda(
                $tanggal,
                $jamMasuk,
                $jamPulang,
                $shiftJadwal,
                $shiftTerdeteksi,
                $katalogShift,
            );

            if ($kandidatAktual !== null) {
                return [
                    'shift' => $kandidatAktual,
                    'terapkan_penalti' => true,
                    'catatan_shift' => "Terdeteksi aktual Shift {$kandidatAktual->nama_shift} (jadwal: Shift {$shiftJadwal->nama_shift})",
                ];
            }

            return [
                'shift' => $shiftJadwal,
                'terapkan_penalti' => true,
                'catatan_shift' => null,
            ];
        }

        // Tanpa JadwalShift reguler (mis. Lembur hari Minggu/Sabtu atau jadwal belum diisi)
        if ($lemburShift !== null) {
            return [
                'shift' => $lemburShift,
                'terapkan_penalti' => false,
                'catatan_shift' => null,
            ];
        }

        if ($adaScan) {
            $inferensi = $shiftTerdeteksi ?? $this->cariShiftPalingCocok($tanggal, $jamMasuk, $jamPulang, $katalogShift);
            $adalahHariKerjaBiasa = $libur === null && ! Carbon::parse($tanggal)->isWeekend();

            return [
                'shift' => $inferensi,
                'terapkan_penalti' => $inferensi !== null && $adalahHariKerjaBiasa,
                'catatan_shift' => null,
            ];
        }

        return [
            'shift' => null,
            'terapkan_penalti' => false,
            'catatan_shift' => null,
        ];
    }

    /**
     * Memeriksa apakah scan aktual pada suatu tanggal secara meyakinkan (tidak ambigu)
     * milik shift lain dibanding `JadwalShift` (mis. tukar shift mendadak yang belum
     * diperbarui di jadwal). Tidak akan pernah salah mengklasifikasi keterlambatan
     * biasa, pulang cepat biasa, maupun izin geser jam (05:xx -> 14:30).
     *
     * @param  Collection<int, Shift>  $katalogShift
     */
    private function deteksiShiftAktualBerbeda(
        string $tanggal,
        ?CarbonInterface $jamMasuk,
        ?CarbonInterface $jamPulang,
        Shift $shiftJadwal,
        ?Shift $shiftTerdeteksi,
        Collection $katalogShift,
    ): ?Shift {
        $terbaik = $shiftTerdeteksi ?? $this->cariShiftPalingCocok($tanggal, $jamMasuk, $jamPulang, $katalogShift);

        if ($terbaik === null || $terbaik->id === $shiftJadwal->id) {
            return null;
        }

        [$mulaiJadwal, $selesaiJadwal] = $this->rentangWaktuShift($tanggal, $shiftJadwal);
        [$mulaiTerbaik, $selesaiTerbaik] = $this->rentangWaktuShift($tanggal, $terbaik);

        // Kasus 1: Pasangan lengkap (Masuk + Pulang)
        if ($jamMasuk !== null && $jamPulang !== null) {
            $jarakMasukJadwal = abs($jamMasuk->diffInMinutes($mulaiJadwal));
            $jarakPulangJadwal = abs($jamPulang->diffInMinutes($selesaiJadwal));

            $lintasHariAktual = $jamPulang->toDateString() > $tanggal;
            $jadwalShiftPagi = ! $this->adalahShiftLintasHari($shiftJadwal) && $shiftJadwal->jam_mulai->format('H:i') < '12:00';

            $jauhDariJadwal = ($jarakMasukJadwal >= 240 && $jarakPulangJadwal >= 240)
                || ($lintasHariAktual && $jadwalShiftPagi && $jamMasuk->hour >= 14)
                || ($lintasHariAktual && ! $this->adalahShiftLintasHari($shiftJadwal) && $jarakMasukJadwal >= 180 && $jarakPulangJadwal >= 240);

            if (! $jauhDariJadwal) {
                return null;
            }

            $errJadwal = $this->hitungSkorDeviasiShift($jamMasuk, $jamPulang, $mulaiJadwal, $selesaiJadwal);
            $errTerbaik = $this->hitungSkorDeviasiShift($jamMasuk, $jamPulang, $mulaiTerbaik, $selesaiTerbaik);
            $masukAwalTerbaik = $jamMasuk->lessThan($mulaiTerbaik) ? (int) $jamMasuk->diffInMinutes($mulaiTerbaik) : 0;
            $masukTelatTerbaik = $jamMasuk->greaterThan($mulaiTerbaik) ? (int) $mulaiTerbaik->diffInMinutes($jamMasuk) : 0;

            // Izinkan masuk awal hingga 6 jam (mis. OT awal Shift 3 jam 18:30–18:50 -> 07:00 H+1),
            // sementara keterlambatan masuk tetap ketat (<= 3 jam) agar tidak salah tukar shift.
            if ($masukAwalTerbaik <= 360 && $masukTelatTerbaik <= 180 && $errTerbaik <= 200.0 && ($errTerbaik * 2.5) < $errJadwal) {
                return $terbaik;
            }

            return null;
        }

        // Kasus 2: Scan tunggal (hanya Masuk ATAU hanya Pulang)
        $waktu = $jamMasuk ?? $jamPulang;
        if ($waktu === null) {
            return null;
        }

        $jarakMinJadwal = min(
            abs($waktu->diffInMinutes($mulaiJadwal)),
            abs($waktu->diffInMinutes($selesaiJadwal)),
        );
        $targetTerbaik = $jamMasuk !== null ? $mulaiTerbaik : $selesaiTerbaik;
        $jarakTerbaik = abs($waktu->diffInMinutes($targetTerbaik));

        $pulangBesokPadaJadwalPagi = $jamPulang !== null
            && $jamPulang->toDateString() > $tanggal
            && ! $this->adalahShiftLintasHari($shiftJadwal)
            && $shiftJadwal->jam_mulai->format('H:i') < '12:00';

        if (($jarakMinJadwal >= 240 || $pulangBesokPadaJadwalPagi) && $jarakTerbaik <= 120) {
            return $terbaik;
        }

        return null;
    }

    /**
     * @param  Collection<int, Shift>  $katalogShift
     */
    private function cariShiftPalingCocok(
        string $tanggal,
        ?CarbonInterface $jamMasuk,
        ?CarbonInterface $jamPulang,
        Collection $katalogShift,
    ): ?Shift {
        if ($katalogShift->isEmpty()) {
            return null;
        }

        $terbaik = null;
        $skorTerbaik = INF;

        foreach ($katalogShift as $shift) {
            [$mulaiShift, $selesaiShift] = $this->rentangWaktuShift($tanggal, $shift);

            if ($jamMasuk !== null && $jamPulang !== null) {
                $skor = $this->hitungSkorDeviasiShift($jamMasuk, $jamPulang, $mulaiShift, $selesaiShift);
                if ($skor < $skorTerbaik && $skor <= 240.0) {
                    $skorTerbaik = $skor;
                    $terbaik = $shift;
                }
            } else {
                $waktu = $jamMasuk ?? $jamPulang;
                if ($waktu === null) {
                    continue;
                }
                $target = $jamMasuk !== null ? $mulaiShift : $selesaiShift;
                $jarak = (float) abs($waktu->diffInMinutes($target));
                if ($jarak < $skorTerbaik && $jarak <= 180.0) {
                    $skorTerbaik = $jarak;
                    $terbaik = $shift;
                }
            }
        }

        return $terbaik;
    }

    private function hitungSkorDeviasiShift(
        CarbonInterface $jamMasuk,
        CarbonInterface $jamPulang,
        Carbon $mulaiShift,
        Carbon $selesaiShift,
    ): float {
        $earlyIn = $jamMasuk->lessThan($mulaiShift) ? (int) $jamMasuk->diffInMinutes($mulaiShift) : 0;
        $lateIn = $jamMasuk->greaterThan($mulaiShift) ? (int) $mulaiShift->diffInMinutes($jamMasuk) : 0;
        $earlyOut = $jamPulang->lessThan($selesaiShift) ? (int) $jamPulang->diffInMinutes($selesaiShift) : 0;
        $lateOut = $jamPulang->greaterThan($selesaiShift) ? (int) $selesaiShift->diffInMinutes($jamPulang) : 0;
        $durasiMenit = $jamPulang->greaterThanOrEqualTo($jamMasuk) ? (int) $jamMasuk->diffInMinutes($jamPulang) : 0;
        $durasiShiftMenit = (int) $mulaiShift->diffInMinutes($selesaiShift);

        $skorIn = $earlyIn > 0
            ? (0.20 * min($earlyIn, 45) + 0.45 * min(max(0, $earlyIn - 45), 255) + 0.90 * max(0, $earlyIn - 300))
            : (float) $lateIn;

        $adalahGeserJam = $earlyIn >= PenalarSesiAbsensi::MIN_MASUK_AWAL_GESER_MENIT
            && $earlyOut > 0
            && $earlyOut <= PenalarSesiAbsensi::MAX_PULANG_AWAL_GESER_MENIT
            && $durasiMenit >= ($durasiShiftMenit - 30);

        if ($lateOut > 0) {
            $skorOut = 0.25 * min($lateOut, 300) + 1.25 * max(0, $lateOut - 300);
        } elseif ($adalahGeserJam) {
            $skorOut = 0.25 * $earlyOut;
        } else {
            $skorOut = (float) $earlyOut;
        }

        return $skorIn + $skorOut;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function rentangWaktuShift(string $tanggal, Shift $shift): array
    {
        return $this->penalarSesi->rentangWaktuShift($tanggal, $shift);
    }

    /**
     * Evaluasi status akhir 1 hari berdasarkan scan, shift efektif, cuti, dan hari libur.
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
        ?Shift $shiftEfektif,
        bool $terapkanPenaltiShift,
        ?PengajuanCuti $cuti,
        ?HariLibur $libur,
        int $toleransiTerlambatMenit,
        ?string $catatanAgregasi = null,
        ?string $catatanShift = null,
    ): array {
        $adaScan = $jamMasuk !== null || $jamPulang !== null;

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

        if ($catatanShift !== null) {
            $keteranganBagian[] = $catatanShift;
        }

        $evaluasiWaktu = $this->evaluasiWaktuTerhadapShift(
            $tanggal,
            $jamMasuk,
            $jamPulang,
            $terapkanPenaltiShift ? $shiftEfektif : null,
            $toleransiTerlambatMenit,
        );

        if ($evaluasiWaktu['catatan_geser_jam'] !== null) {
            $keteranganBagian[] = $evaluasiWaktu['catatan_geser_jam'];
        }

        if ($evaluasiWaktu['status'] === StatusAbsensi::ScanTidakLengkap) {
            if ($catatanAgregasi !== null) {
                $keteranganBagian[] = $catatanAgregasi;
            } elseif ($jamMasuk === null) {
                $keteranganBagian[] = 'Tidak ada scan masuk';
            } else {
                $keteranganBagian[] = 'Tidak ada scan pulang';
            }
        }

        return [
            'durasi_kerja_menit' => $evaluasiWaktu['durasi_kerja_menit'],
            'pengajuan_cuti_id' => $pengajuanCutiId,
            'jenis_cuti_nama' => $jenisCutiNama,
            'konflik_cuti' => $konflikCuti,
            'status' => $evaluasiWaktu['status'],
            'menit_terlambat' => $evaluasiWaktu['menit_terlambat'],
            'menit_pulang_cepat' => $evaluasiWaktu['menit_pulang_cepat'],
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
            ->whereDate('tanggal', '>=', $mulai)
            ->whereDate('tanggal', '<=', $selesai)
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
        return $this->penalarSesi->adalahShiftLintasHari($shift);
    }

    private function formatDurasiRingkas(int $menit): string
    {
        $jam = intdiv($menit, 60);
        $sisa = $menit % 60;

        if ($jam === 0) {
            return "{$sisa} mnt";
        }

        return sprintf('%dj %02dm', $jam, $sisa);
    }
}
