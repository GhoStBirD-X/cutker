<?php

namespace App\Services\Absensi;

use App\Enums\FormatLaporanAbsensi;
use App\Enums\MerekMesinAbsensi;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv as CsvReader;
use PhpOffice\PhpSpreadsheet\Reader\Html as HtmlReader;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Reader\Xml as XmlReader;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;
use Throwable;

class AbsensiExcelReader
{
    /**
     * Terjemahan nama bulan Bahasa Indonesia ke Inggris untuk parsing tanggal.
     *
     * @var array<string, string>
     */
    private const BULAN_ID = [
        'januari' => 'January',
        'februari' => 'February',
        'pebruari' => 'February',
        'maret' => 'March',
        'april' => 'April',
        'mei' => 'May',
        'juni' => 'June',
        'juli' => 'July',
        'agustus' => 'August',
        'september' => 'September',
        'oktober' => 'October',
        'november' => 'November',
        'nopember' => 'November',
        'desember' => 'December',
        'agt' => 'Aug',
        'agu' => 'Aug',
        'okt' => 'Oct',
        'nop' => 'Nov',
        'des' => 'Dec',
    ];

    /**
     * Nilai placeholder kosong yang umum muncul di export mesin absensi.
     *
     * @var list<string>
     */
    private const PLACEHOLDER_KOSONG = [
        '',
        '-',
        '--',
        '---',
        '--:--',
        '--:--:--',
        'n/a',
        'na',
        'null',
        'none',
        'absent',
        'absen',
        'off',
        'libur',
        'holiday',
        'leave',
        'cuti',
        'tidak hadir',
    ];

    /**
     * Penanda baris footer/summary yang harus dilewati (bukan error).
     *
     * @var list<string>
     */
    private const PREFIX_FOOTER = [
        'total',
        'grand total',
        'subtotal',
        'sub total',
        'jumlah',
        'rata-rata',
        'average',
        'printed',
        'dicetak',
        'keterangan',
        'catatan',
        'note',
    ];

    public function __construct(
        protected DetektorFormatMesin $detektor,
    ) {}

    /**
     * Membaca file Excel/CSV/HTML-XLS/XML-XLS dan mengekstrak seluruh baris
     * mentah yang sudah dinormalisasi.
     *
     * @param  array{
     *     sheet_index?: int|null,
     *     header_row?: int|null,
     *     merek_mesin?: string|null,
     *     format_laporan?: string|null,
     *     peta_kolom?: array<string, int|string|null>|null,
     *     urutan_tanggal?: string|null
     * }  $opsi
     * @return array{
     *     sheets: list<array{index: int, title: string, row_count: int}>,
     *     sheet_index: int,
     *     header_row: int,
     *     headers: list<array{index: int, label: string, normalized: string}>,
     *     peta_kolom: array<string, int|null>,
     *     merek_mesin: MerekMesinAbsensi,
     *     format_laporan: FormatLaporanAbsensi,
     *     urutan_tanggal: string,
     *     total_baris_mentah: int,
     *     records: list<array<string, mixed>>,
     *     failures: list<array{row: int, errors: list<string>}>
     * }
     */
    public function baca(string $path, array $opsi = []): array
    {
        $spreadsheet = $this->muatSpreadsheet($path);

        try {
            $sheetsMeta = [];
            $semuaRowsPerSheet = [];
            $sheetCount = $spreadsheet->getSheetCount();

            for ($i = 0; $i < $sheetCount; $i++) {
                $sheet = $spreadsheet->getSheet($i);
                $rows = $sheet->toArray(null, false, false, false);
                $semuaRowsPerSheet[$i] = $rows;
                $sheetsMeta[] = [
                    'index' => $i,
                    'title' => $sheet->getTitle(),
                    'row_count' => count($rows),
                ];
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        if ($sheetsMeta === []) {
            throw new RuntimeException('File tidak memiliki lembar kerja (sheet) yang dapat dibaca.');
        }

        $overrideMerek = isset($opsi['merek_mesin']) && $opsi['merek_mesin'] !== '' && $opsi['merek_mesin'] !== 'auto'
            ? MerekMesinAbsensi::tryFrom((string) $opsi['merek_mesin'])
            : null;
        $overrideFormat = isset($opsi['format_laporan']) && $opsi['format_laporan'] !== '' && $opsi['format_laporan'] !== 'auto'
            ? FormatLaporanAbsensi::tryFrom((string) $opsi['format_laporan'])
            : null;
        $overrideHeaderRow = isset($opsi['header_row']) && (int) $opsi['header_row'] > 0
            ? (int) $opsi['header_row']
            : null;

        // Pilih sheet: jika user menentukan sheet_index pakai itu, jika tidak pilih sheet dengan skor deteksi terbaik
        $sheetIndex = isset($opsi['sheet_index']) && isset($semuaRowsPerSheet[(int) $opsi['sheet_index']])
            ? (int) $opsi['sheet_index']
            : $this->pilihSheetTerbaik($semuaRowsPerSheet);

        $rows = $semuaRowsPerSheet[$sheetIndex];
        $deteksi = $this->detektor->deteksiSheet($rows, $overrideHeaderRow, $overrideMerek, $overrideFormat);

        $petaKolom = $deteksi['peta_kolom'];
        if (isset($opsi['peta_kolom'])) {
            foreach ($petaKolom as $field => $nilaiDefault) {
                if (array_key_exists($field, $opsi['peta_kolom'])) {
                    $val = $opsi['peta_kolom'][$field];
                    $petaKolom[$field] = ($val === null || $val === '') ? null : (int) $val;
                }
            }
        }

        $urutanTanggal = in_array($opsi['urutan_tanggal'] ?? null, ['dmy', 'mdy'], true)
            ? (string) $opsi['urutan_tanggal']
            : $this->deteksiUrutanTanggal($rows, $deteksi['header_row'], $petaKolom);

        if ($deteksi['format'] === FormatLaporanAbsensi::MatriksUsb) {
            [$records, $failures, $totalBaris] = $this->ekstrakMatriksUsb($rows, $urutanTanggal);
        } elseif ($deteksi['format'] === FormatLaporanAbsensi::RekapHarian) {
            [$records, $failures, $totalBaris] = $this->ekstrakRekapHarian(
                $rows,
                $deteksi['header_row'],
                $petaKolom,
                $deteksi['kolom_scan_tambahan'],
                $urutanTanggal,
            );
        } else {
            [$records, $failures, $totalBaris] = $this->ekstrakLogScan(
                $rows,
                $deteksi['header_row'],
                $petaKolom,
                $urutanTanggal,
            );
        }

        return [
            'sheets' => $sheetsMeta,
            'sheet_index' => $sheetIndex,
            'header_row' => $deteksi['header_row'],
            'headers' => $deteksi['headers'],
            'peta_kolom' => $petaKolom,
            'merek_mesin' => $deteksi['merek'],
            'format_laporan' => $deteksi['format'],
            'urutan_tanggal' => $urutanTanggal,
            'total_baris_mentah' => $totalBaris,
            'records' => $records,
            'failures' => $failures,
        ];
    }

    /**
     * Memuat spreadsheet berdasarkan sniffing isi file (magic bytes), sehingga
     * file .xls palsu berisi HTML table / XML Spreadsheet / CSV/TSV tetap
     * terbaca tanpa gagal.
     */
    protected function muatSpreadsheet(string $path): Spreadsheet
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('File sementara tidak ditemukan atau tidak dapat dibaca.');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Gagal membuka file yang diunggah.');
        }
        $cuplikan = (string) fread($handle, 4096);
        fclose($handle);

        if (trim($cuplikan) === '') {
            throw new RuntimeException('File yang diunggah kosong.');
        }

        $reader = $this->pilihReaderDariIsi($path, $cuplikan);

        try {
            $reader->setReadDataOnly(true);

            return $reader->load($path);
        } catch (Throwable $e) {
            $pesan = mb_strtolower($e->getMessage());

            if (str_contains($pesan, 'password') || str_contains($pesan, 'encrypted')) {
                throw new RuntimeException('File Excel terproteksi password. Hapus proteksi password terlebih dahulu sebelum mengunggah.', 0, $e);
            }

            // Fallback terakhir ke IOFactory jika deteksi awal meleset
            try {
                $fallback = IOFactory::createReaderForFile($path);
                $fallback->setReadDataOnly(true);

                return $fallback->load($path);
            } catch (Throwable) {
                throw new RuntimeException('File tidak dapat dibaca sebagai Excel/CSV yang valid. Pastikan file tidak rusak atau terproteksi password.', 0, $e);
            }
        }
    }

    private function pilihReaderDariIsi(string $path, string $cuplikan): IReader
    {
        // ZIP header (PK\x03\x04) -> XLSX / ODS
        if (str_starts_with($cuplikan, "PK\x03\x04")) {
            return new XlsxReader;
        }

        // OLE2 Compound Document (\xD0\xCF\x11\xE0) -> XLS BIFF8 klasik (toleran metadata OLE2 mesin finger)
        if (str_starts_with($cuplikan, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            return new TolerantXlsReader;
        }

        $cuplikanTrim = ltrim($cuplikan, "\xEF\xBB\xBF \t\r\n");
        $awalLower = mb_strtolower(substr($cuplikanTrim, 0, 512));

        // HTML-disguised .xls (sering dari Fingerspot / Solution / web export lama)
        if (
            str_contains($awalLower, '<html')
            || str_contains($awalLower, '<!doctype html')
            || str_contains($awalLower, '<table')
        ) {
            return new HtmlReader;
        }

        // XML Spreadsheet 2003 (.xls berbasis SpreadsheetML)
        if (str_starts_with($awalLower, '<?xml') && (str_contains($awalLower, 'workbook') || str_contains($awalLower, 'spreadsheet'))) {
            return new XmlReader;
        }

        // CSV / TSV / TXT
        $csv = new CsvReader;
        $csv->setDelimiter($this->deteksiDelimiterCsv($cuplikanTrim));
        $csv->setInputEncoding($this->deteksiEncoding($cuplikanTrim));

        return $csv;
    }

    private function deteksiDelimiterCsv(string $cuplikan): string
    {
        $barisPertama = strtok($cuplikan, "\r\n") ?: $cuplikan;
        $kandidat = [
            ';' => substr_count($barisPertama, ';'),
            ',' => substr_count($barisPertama, ','),
            "\t" => substr_count($barisPertama, "\t"),
        ];
        arsort($kandidat);
        $terbaik = array_key_first($kandidat);

        return $kandidat[$terbaik] > 0 ? $terbaik : ',';
    }

    private function deteksiEncoding(string $cuplikan): string
    {
        if (mb_check_encoding($cuplikan, 'UTF-8')) {
            return 'UTF-8';
        }

        return 'CP1252';
    }

    /**
     * @param  array<int, array<int, array<int, mixed>>>  $semuaRowsPerSheet
     */
    private function pilihSheetTerbaik(array $semuaRowsPerSheet): int
    {
        $indexTerbaik = 0;
        $skorTerbaik = -1;

        foreach ($semuaRowsPerSheet as $idx => $rows) {
            if ($rows === []) {
                continue;
            }
            $deteksi = $this->detektor->deteksiSheet($rows);
            if ($deteksi['skor_header'] > $skorTerbaik) {
                $skorTerbaik = $deteksi['skor_header'];
                $indexTerbaik = $idx;
            }
        }

        return $indexTerbaik;
    }

    /**
     * Deteksi otomatis apakah tanggal bertanda "/" atau "-" pada file ini
     * memakai format DMY (Indonesia, default) atau MDY (US) dengan memeriksa
     * komponen angka yang > 12 di seluruh sampel baris.
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<string, int|null>  $peta
     */
    private function deteksiUrutanTanggal(array $rows, int $headerRow, array $peta): string
    {
        $kolomCek = array_values(array_filter([$peta['tanggal'], $peta['waktu']], fn (?int $v): bool => $v !== null));
        if ($kolomCek === []) {
            return 'dmy';
        }

        $buktiDmy = 0;
        $buktiMdy = 0;
        $batas = min(count($rows), $headerRow + 200);

        for ($i = $headerRow; $i < $batas; $i++) {
            foreach ($kolomCek as $col) {
                $nilai = trim((string) ($rows[$i][$col] ?? ''));
                if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})/', $nilai, $m) === 1) {
                    $a = (int) $m[1];
                    $b = (int) $m[2];
                    if ($a > 12 && $b <= 12) {
                        $buktiDmy++;
                    } elseif ($b > 12 && $a <= 12) {
                        $buktiMdy++;
                    }
                }
            }
        }

        return $buktiMdy > $buktiDmy ? 'mdy' : 'dmy';
    }

    /**
     * Ekstraksi format Log Scan (1 baris = 1 tempel jari).
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<string, int|null>  $peta
     * @return array{0: list<array<string, mixed>>, 1: list<array{row: int, errors: list<string>}>, 2: int}
     */
    private function ekstrakLogScan(array $rows, int $headerRow, array $peta, string $urutanTanggal): array
    {
        $records = [];
        $failures = [];
        $totalBaris = 0;
        $pinTerakhir = null;
        $namaTerakhir = null;

        for ($i = $headerRow; $i < count($rows); $i++) {
            $baris = $rows[$i] ?? [];
            $nomorBaris = $i + 1;

            if ($this->barisKosong($baris) || $this->barisFooter($baris)) {
                continue;
            }

            $totalBaris++;

            // Hikvision Authentication Result: lewati scan yang gagal verifikasi
            if ($peta['auth_result'] !== null) {
                $authVal = mb_strtolower(trim((string) ($baris[$peta['auth_result']] ?? '')));
                if ($authVal !== '' && (str_contains($authVal, 'fail') || str_contains($authVal, 'gagal') || str_contains($authVal, 'denied'))) {
                    continue;
                }
            }

            $pin = $this->bersihkanPin($peta['pin'] !== null ? ($baris[$peta['pin']] ?? null) : null);
            $nama = $this->ekstrakNama($baris, $peta);

            // Parse timestamp: bisa 1 kolom datetime (`waktu`) atau terpisah (`tanggal` + `jam`)
            $waktuMentah = $peta['waktu'] !== null ? ($baris[$peta['waktu']] ?? null) : null;
            $tanggalMentah = $peta['tanggal'] !== null ? ($baris[$peta['tanggal']] ?? null) : null;
            $jamMentah = $peta['jam'] !== null ? ($baris[$peta['jam']] ?? null) : null;

            $carbon = $this->parseDateTime($waktuMentah, $tanggalMentah, $jamMentah, $urutanTanggal);

            // Carry-forward PIN/Nama untuk baris fill-down / merged cells bila waktu valid
            if ($pin === null && $nama === null && $carbon !== null && ($pinTerakhir !== null || $namaTerakhir !== null)) {
                $pin = $pinTerakhir;
                $nama = $namaTerakhir;
            } elseif ($pin !== null || $nama !== null) {
                $pinTerakhir = $pin;
                $namaTerakhir = $nama;
            }

            $errors = [];
            if ($pin === null && $nama === null) {
                $errors[] = 'PIN/ID dan Nama karyawan kosong.';
            }
            if ($carbon === null) {
                $errors[] = 'Format tanggal/waktu scan tidak dapat dibaca.';
            }

            if ($errors !== []) {
                $failures[] = ['row' => $nomorBaris, 'errors' => $errors];

                continue;
            }

            $statusIo = $this->normalisasiStatusIo($peta['status_io'] !== null ? ($baris[$peta['status_io']] ?? null) : null);

            $records[] = [
                'baris' => $nomorBaris,
                'tipe' => 'log_scan',
                'pin' => $pin,
                'nama' => $nama,
                'tanggal' => $carbon->toDateString(),
                'waktu_scan' => $carbon->format('Y-m-d H:i:s'),
                'jam_masuk' => null,
                'jam_pulang' => null,
                'semua_scan' => [$carbon->format('Y-m-d H:i:s')],
                'status_io' => $statusIo,
            ];
        }

        return [$records, $failures, $totalBaris];
    }

    /**
     * Ekstraksi format Rekap Harian (1 baris = 1 karyawan 1 hari dengan kolom Jam Masuk & Jam Pulang).
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<string, int|null>  $peta
     * @param  list<int>  $kolomScanTambahan
     * @return array{0: list<array<string, mixed>>, 1: list<array{row: int, errors: list<string>}>, 2: int}
     */
    private function ekstrakRekapHarian(
        array $rows,
        int $headerRow,
        array $peta,
        array $kolomScanTambahan,
        string $urutanTanggal,
    ): array {
        $records = [];
        $failures = [];
        $totalBaris = 0;
        $pinTerakhir = null;
        $namaTerakhir = null;

        for ($i = $headerRow; $i < count($rows); $i++) {
            $baris = $rows[$i] ?? [];
            $nomorBaris = $i + 1;

            if ($this->barisKosong($baris) || $this->barisFooter($baris)) {
                continue;
            }

            $totalBaris++;

            $pin = $this->bersihkanPin($peta['pin'] !== null ? ($baris[$peta['pin']] ?? null) : null);
            $nama = $this->ekstrakNama($baris, $peta);

            $tanggalMentah = $peta['tanggal'] !== null
                ? ($baris[$peta['tanggal']] ?? null)
                : ($peta['waktu'] !== null ? ($baris[$peta['waktu']] ?? null) : null);
            $tanggal = $this->parseTanggal($tanggalMentah, $urutanTanggal);

            if ($pin === null && $nama === null && $tanggal !== null && ($pinTerakhir !== null || $namaTerakhir !== null)) {
                $pin = $pinTerakhir;
                $nama = $namaTerakhir;
            } elseif ($pin !== null || $nama !== null) {
                $pinTerakhir = $pin;
                $namaTerakhir = $nama;
            }

            $errors = [];
            if ($pin === null && $nama === null) {
                $errors[] = 'PIN/ID dan Nama karyawan kosong.';
            }
            if ($tanggal === null) {
                $errors[] = 'Format tanggal tidak valid atau kosong.';
            }

            if ($errors !== []) {
                $failures[] = ['row' => $nomorBaris, 'errors' => $errors];

                continue;
            }

            $masukMentah = $peta['jam_masuk'] !== null ? ($baris[$peta['jam_masuk']] ?? null) : null;
            $pulangMentah = $peta['jam_pulang'] !== null ? ($baris[$peta['jam_pulang']] ?? null) : null;

            $scanMasukList = $this->ekstrakSemuaWaktuPadaTanggal($masukMentah, $tanggal);
            $scanPulangList = $this->ekstrakSemuaWaktuPadaTanggal($pulangMentah, $tanggal);

            $scanEkstra = [];
            foreach ($kolomScanTambahan as $colIdx) {
                foreach ($this->ekstrakSemuaWaktuPadaTanggal($baris[$colIdx] ?? null, $tanggal) as $dt) {
                    $scanEkstra[] = $dt;
                }
            }

            $jamMasuk = $scanMasukList[0] ?? null;
            $jamPulang = $scanPulangList !== [] ? $scanPulangList[array_key_last($scanPulangList)] : null;

            // Jika kolom jam_masuk berisi multi-scan (mis. "07:01\n15:32") dan kolom jam_pulang kosong
            if ($jamPulang === null && count($scanMasukList) >= 2) {
                $jamPulang = $scanMasukList[array_key_last($scanMasukList)];
            }

            // Gabungkan scan ekstra (Scan 3, Scan 4, dst.) untuk mencari jam pulang paling akhir
            if ($scanEkstra !== []) {
                $semuaKandidat = array_merge($scanMasukList, $scanPulangList, $scanEkstra);
                usort($semuaKandidat, fn (Carbon $a, Carbon $b): int => $a->getTimestamp() <=> $b->getTimestamp());
                $jamMasuk = $semuaKandidat[0];
                if (count($semuaKandidat) >= 2) {
                    $jamPulang = $semuaKandidat[array_key_last($semuaKandidat)];
                }
            }

            // Jika jam pulang lebih awal dari jam masuk pada baris harian yang sama -> shift malam lintas hari (+1 hari)
            if ($jamMasuk !== null && $jamPulang !== null && $jamPulang->lessThan($jamMasuk)) {
                $jamPulang = $jamPulang->copy()->addDay();
            }

            $semuaScan = [];
            foreach (array_merge($scanMasukList, $scanPulangList, $scanEkstra) as $dt) {
                $semuaScan[] = $dt->format('Y-m-d H:i:s');
            }
            if ($jamPulang !== null && ! in_array($jamPulang->format('Y-m-d H:i:s'), $semuaScan, true)) {
                $semuaScan[] = $jamPulang->format('Y-m-d H:i:s');
            }
            $semuaScan = array_values(array_unique($semuaScan));
            sort($semuaScan);

            $records[] = [
                'baris' => $nomorBaris,
                'tipe' => 'rekap_harian',
                'pin' => $pin,
                'nama' => $nama,
                'tanggal' => $tanggal->toDateString(),
                'waktu_scan' => null,
                'jam_masuk' => $jamMasuk?->format('Y-m-d H:i:s'),
                'jam_pulang' => $jamPulang?->format('Y-m-d H:i:s'),
                'semua_scan' => $semuaScan,
                'status_io' => null,
            ];
        }

        return [$records, $failures, $totalBaris];
    }

    /**
     * Ekstraksi format Matriks Kalender USB ZKTeco / Solution:
     * Periode "YYYY-MM-DD ~ YYYY-MM-DD", baris angka tanggal 1..31,
     * blok karyawan "ID: 12  Name: Budi", lalu baris sel berisi jam multi-baris.
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @return array{0: list<array<string, mixed>>, 1: list<array{row: int, errors: list<string>}>, 2: int}
     */
    private function ekstrakMatriksUsb(array $rows, string $urutanTanggal): array
    {
        $records = [];
        $failures = [];
        $totalBaris = 0;

        // 1. Cari tahun, bulan, dan hari mulai dari baris periode (mis. "01/12/2026 ~ 07/12" atau "2026-12-01 ~ 2026-12-31")
        $tahun = now()->year;
        $bulan = now()->month;
        $hariMulai = 1;
        $batasPeriode = min(count($rows), 10);

        for ($i = 0; $i < $batasPeriode; $i++) {
            $gabung = implode(' ', array_map(fn (mixed $v): string => (string) $v, $rows[$i] ?? []));
            if (preg_match('/(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})/', $gabung, $m) === 1) {
                $tahun = (int) $m[1];
                $bulan = (int) $m[2];
                $hariMulai = (int) $m[3];
                break;
            }
            if (preg_match('/(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})/', $gabung, $m) === 1) {
                $tahun = (int) $m[3];
                $bulan = $urutanTanggal === 'mdy' ? (int) $m[1] : (int) $m[2];
                $hariMulai = $urutanTanggal === 'mdy' ? (int) $m[2] : (int) $m[1];
                break;
            }
        }

        // 2. Temukan baris yang memuat angka tanggal 1..31 -> peta [colIndex => dayOfMonth]
        $petaKolomHari = [];
        $barisHariIdx = 0;

        for ($i = 0; $i < min(count($rows), 15); $i++) {
            $kandidat = [];
            $ekspektasi = 1;
            foreach ($rows[$i] ?? [] as $colIdx => $sel) {
                $str = trim((string) $sel);
                if (ctype_digit($str) && (int) $str === $ekspektasi) {
                    $kandidat[(int) $colIdx] = $ekspektasi;
                    $ekspektasi++;
                }
            }
            if (count($kandidat) >= 15) {
                $petaKolomHari = $kandidat;
                $barisHariIdx = $i;
                break;
            }
        }

        if ($petaKolomHari === []) {
            return [[], [['row' => 1, 'errors' => ['Struktur kalender matriks USB tidak memiliki baris tanggal 1–31 yang valid.']]], 0];
        }

        // 3. Baca tiap blok karyawan ("ID: ..." / "Name: ...") diikuti baris jam pada kolom hari
        $pinAktif = null;
        $namaAktif = null;

        for ($i = $barisHariIdx + 1; $i < count($rows); $i++) {
            $baris = $rows[$i] ?? [];
            if ($this->barisKosong($baris)) {
                continue;
            }

            $identitas = $this->ekstrakIdentitasBlokUsb($baris);
            if ($identitas !== null) {
                $pinAktif = $identitas['pin'];
                $namaAktif = $identitas['nama'];

                continue;
            }

            if ($pinAktif === null && $namaAktif === null) {
                continue;
            }

            $adaScanDiBaris = false;
            foreach ($petaKolomHari as $colIdx => $hari) {
                $sel = $baris[$colIdx] ?? null;
                if ($sel === null || trim((string) $sel) === '') {
                    continue;
                }

                $tahunHari = $tahun;
                $bulanHari = $bulan;
                if ($hariMulai > 1 && $hari < $hariMulai) {
                    $bulanHari++;
                    if ($bulanHari > 12) {
                        $bulanHari = 1;
                        $tahunHari++;
                    }
                }

                if (! checkdate($bulanHari, $hari, $tahunHari)) {
                    continue;
                }

                $tanggal = Carbon::create($tahunHari, $bulanHari, $hari)->startOfDay();
                $waktuList = $this->ekstrakSemuaWaktuPadaTanggal($sel, $tanggal);

                foreach ($waktuList as $dt) {
                    $adaScanDiBaris = true;
                    $totalBaris++;
                    $records[] = [
                        'baris' => $i + 1,
                        'tipe' => 'log_scan',
                        'pin' => $pinAktif,
                        'nama' => $namaAktif,
                        'tanggal' => $tanggal->toDateString(),
                        'waktu_scan' => $dt->format('Y-m-d H:i:s'),
                        'jam_masuk' => null,
                        'jam_pulang' => null,
                        'semua_scan' => [$dt->format('Y-m-d H:i:s')],
                        'status_io' => null,
                    ];
                }
            }

            if ($adaScanDiBaris) {
                $pinAktif = null;
                $namaAktif = null;
            }
        }

        return [$records, $failures, $totalBaris];
    }

    /**
     * @param  array<int, mixed>  $baris
     * @return array{pin: string|null, nama: string|null}|null
     */
    private function ekstrakIdentitasBlokUsb(array $baris): ?array
    {
        $pin = null;
        $nama = null;
        $ketemu = false;
        $jumlah = count($baris);

        for ($c = 0; $c < $jumlah; $c++) {
            $str = trim((string) ($baris[$c] ?? ''));
            if ($str === '') {
                continue;
            }

            if (preg_match('/^(?:id|no|userid|pin)\s*[:：]\s*(.*)$/iu', $str, $m) === 1) {
                $ketemu = true;
                $val = trim($m[1]);
                if ($val === '') {
                    $val = $this->cariNilaiSelBerikutnya($baris, $c);
                }
                $pin = $this->bersihkanPin($val);
            } elseif (preg_match('/^(?:name|nama)\s*[:：]\s*(.*)$/iu', $str, $m) === 1) {
                $ketemu = true;
                $val = trim($m[1]);
                if ($val === '') {
                    $val = $this->cariNilaiSelBerikutnya($baris, $c);
                }
                $nama = $val !== '' ? $val : null;
            }
        }

        return $ketemu ? ['pin' => $pin, 'nama' => $nama] : null;
    }

    /**
     * Mencari nilai pertama yang tidak kosong hingga 4 kolom ke kanan setelah
     * label (mengatasi merged cell seperti "No:" di kolom A dan nilai di kolom C).
     *
     * @param  array<int, mixed>  $baris
     */
    private function cariNilaiSelBerikutnya(array $baris, int $indeksLabel): string
    {
        $batas = min(count($baris), $indeksLabel + 5);
        for ($j = $indeksLabel + 1; $j < $batas; $j++) {
            $kandidat = trim((string) ($baris[$j] ?? ''));
            if ($kandidat === '') {
                continue;
            }

            // Berhenti jika bertemu label lain (mis. "Nama:" atau "Dept:")
            if (preg_match('/^(?:id|no|userid|pin|name|nama|dept|departemen)\s*[:：]/iu', $kandidat) === 1) {
                return '';
            }

            return $kandidat;
        }

        return '';
    }

    /**
     * @param  array<int, mixed>  $baris
     * @param  array<string, int|null>  $peta
     */
    private function ekstrakNama(array $baris, array $peta): ?string
    {
        if ($peta['nama'] !== null) {
            $nama = trim((string) ($baris[$peta['nama']] ?? ''));
            if ($nama !== '') {
                return (string) preg_replace('/\s+/u', ' ', $nama);
            }
        }

        $depan = $peta['nama_depan'] !== null ? trim((string) ($baris[$peta['nama_depan']] ?? '')) : '';
        $belakang = $peta['nama_belakang'] !== null ? trim((string) ($baris[$peta['nama_belakang']] ?? '')) : '';
        $gabung = trim($depan.' '.$belakang);

        return $gabung !== '' ? (string) preg_replace('/\s+/u', ' ', $gabung) : null;
    }

    public function bersihkanPin(mixed $nilai): ?string
    {
        if ($nilai === null) {
            return null;
        }

        if (is_int($nilai)) {
            return (string) $nilai;
        }

        if (is_float($nilai)) {
            if (floor($nilai) === $nilai) {
                return number_format($nilai, 0, '', '');
            }

            return rtrim(rtrim(sprintf('%.10F', $nilai), '0'), '.');
        }

        $str = trim((string) $nilai);
        if ($str === '' || in_array(mb_strtolower($str), self::PLACEHOLDER_KOSONG, true)) {
            return null;
        }

        // Hapus trailing ".0" pada angka string
        if (preg_match('/^\d+\.0+$/', $str) === 1) {
            $str = (string) preg_replace('/\.0+$/', '', $str);
        }

        return $str;
    }

    /**
     * Parse kombinasi datetime dari 1 kolom `waktu` atau 2 kolom `tanggal` + `jam`.
     */
    public function parseDateTime(mixed $waktu, mixed $tanggal, mixed $jam, string $urutanTanggal = 'dmy'): ?Carbon
    {
        if ($waktu !== null && trim((string) $waktu) !== '') {
            if (is_numeric($waktu)) {
                $angka = (float) $waktu;
                if ($angka > 1.0) {
                    try {
                        return Carbon::instance(ExcelDate::excelToDateTimeObject($angka));
                    } catch (Throwable) {
                        // Lanjut ke parsing terpisah
                    }
                }
            } else {
                $parsed = $this->parseStringDateTime((string) $waktu, $urutanTanggal);
                if ($parsed !== null) {
                    return $parsed;
                }
            }
        }

        // Fallback: tanggal + jam terpisah (atau tanggal di `tanggal` dan jam di `waktu`)
        $tglCarbon = $this->parseTanggal($tanggal, $urutanTanggal);
        if ($tglCarbon === null) {
            return null;
        }

        $sumberJam = ($jam !== null && trim((string) $jam) !== '') ? $jam : $waktu;
        $waktuList = $this->ekstrakSemuaWaktuPadaTanggal($sumberJam, $tglCarbon);

        return $waktuList[0] ?? null;
    }

    public function parseTanggal(mixed $nilai, string $urutanTanggal = 'dmy'): ?Carbon
    {
        if ($nilai === null) {
            return null;
        }

        if (is_numeric($nilai)) {
            $angka = (float) $nilai;
            if ($angka >= 1.0 && $angka < 100000.0) {
                try {
                    return Carbon::instance(ExcelDate::excelToDateTimeObject($angka))->startOfDay();
                } catch (Throwable) {
                    return null;
                }
            }

            return null;
        }

        $str = trim((string) $nilai);
        if ($str === '' || in_array(mb_strtolower($str), self::PLACEHOLDER_KOSONG, true)) {
            return null;
        }

        // Jika string mengandung datetime (mis. "05/12/2026 07:00:00"), ambil bagian tanggalnya dulu
        $dt = $this->parseStringDateTime($str, $urutanTanggal);
        if ($dt !== null) {
            return $dt->startOfDay();
        }

        $str = $this->terjemahkanBulanIndonesia($str);

        // ISO YYYY-MM-DD atau YYYY/MM/DD
        if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})/', $str, $m) === 1) {
            return $this->buatTanggalAman((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        // DD/MM/YYYY atau MM/DD/YYYY (2 atau 4 digit tahun)
        if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{2,4})/', $str, $m) === 1) {
            $a = (int) $m[1];
            $b = (int) $m[2];
            $tahun = (int) $m[3];
            if ($tahun < 100) {
                $tahun += 2000;
            }

            if ($urutanTanggal === 'mdy') {
                return $this->buatTanggalAman($tahun, $a, $b) ?? $this->buatTanggalAman($tahun, $b, $a);
            }

            return $this->buatTanggalAman($tahun, $b, $a) ?? $this->buatTanggalAman($tahun, $a, $b);
        }

        // Format teks seperti "05 Dec 2026" / "Dec 05, 2026"
        try {
            return Carbon::parse($str)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    private function parseStringDateTime(string $str, string $urutanTanggal): ?Carbon
    {
        $str = trim($str);
        if ($str === '' || in_array(mb_strtolower($str), self::PLACEHOLDER_KOSONG, true)) {
            return null;
        }

        $str = $this->terjemahkanBulanIndonesia($str);

        // YYYY-MM-DD HH:MM(:SS)
        if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})[T\s]+(\d{1,2})[:\.](\d{2})(?:[:\.](\d{2}))?(?:\s*(AM|PM))?/i', $str, $m) === 1) {
            $tgl = $this->buatTanggalAman((int) $m[1], (int) $m[2], (int) $m[3]);

            return $tgl ? $this->terapkanJamKeTanggal($tgl, (int) $m[4], (int) $m[5], (int) ($m[6] ?? 0), $m[7] ?? null) : null;
        }

        // DD/MM/YYYY HH:MM(:SS) atau MM/DD/YYYY HH:MM(:SS)
        if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{2,4})[\s,]+(\d{1,2})[:\.](\d{2})(?:[:\.](\d{2}))?(?:\s*(AM|PM))?/i', $str, $m) === 1) {
            $a = (int) $m[1];
            $b = (int) $m[2];
            $tahun = (int) $m[3];
            if ($tahun < 100) {
                $tahun += 2000;
            }

            $tgl = $urutanTanggal === 'mdy'
                ? ($this->buatTanggalAman($tahun, $a, $b) ?? $this->buatTanggalAman($tahun, $b, $a))
                : ($this->buatTanggalAman($tahun, $b, $a) ?? $this->buatTanggalAman($tahun, $a, $b));

            return $tgl ? $this->terapkanJamKeTanggal($tgl, (int) $m[4], (int) $m[5], (int) ($m[6] ?? 0), $m[7] ?? null) : null;
        }

        // Format teks dengan jam ("05 Dec 2026 07:30:00")
        if (preg_match('/\d{1,2}[:\.]\d{2}/', $str) === 1 && preg_match('/[a-zA-Z]{3,}/', $str) === 1) {
            try {
                return Carbon::parse($str);
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Mengekstrak 1 atau beberapa jam (HH:MM / HH:MM:SS / HH.MM / Excel time fraction / jam >= 24:00)
     * yang menempel pada tanggal tertentu.
     *
     * @return list<Carbon>
     */
    public function ekstrakSemuaWaktuPadaTanggal(mixed $nilai, Carbon $tanggal): array
    {
        if ($nilai === null) {
            return [];
        }

        // Pecahan waktu Excel (0.0 .. < 1.0) atau serial datetime penuh (> 10000, mis. >= tahun 1927).
        // Jangan perlakukan string seperti "07.02" (jam bertitik khas Indonesia) sebagai serial Excel!
        $adalahStringJamTitik = is_string($nilai) && preg_match('/^\s*\d{1,2}\.\d{2}\s*$/', $nilai) === 1;
        if (! $adalahStringJamTitik && is_numeric($nilai)) {
            $angka = (float) $nilai;
            if ($angka <= 0.0) {
                return [];
            }

            if ($angka < 1.0 || $angka >= 10000.0) {
                try {
                    $dt = ExcelDate::excelToDateTimeObject($angka);
                    if ($angka < 1.0) {
                        return [$tanggal->copy()->setTime((int) $dt->format('H'), (int) $dt->format('i'), (int) $dt->format('s'))];
                    }

                    return [Carbon::instance($dt)];
                } catch (Throwable) {
                    return [];
                }
            }
        }

        $str = trim((string) $nilai);
        if ($str === '' || in_array(mb_strtolower($str), self::PLACEHOLDER_KOSONG, true)) {
            return [];
        }

        // Abaikan placeholder "00:00" / "00:00:00" jika hanya satu-satunya isi sel
        if (preg_match('/^00[:\.]00(?:[:\.]00)?$/', $str) === 1) {
            return [];
        }

        $hasil = [];

        // Jika sel berisi datetime penuh ("2026-12-01 07:05:00"), ekstrak langsung
        $fullDt = $this->parseStringDateTime($str, 'dmy');
        if ($fullDt !== null) {
            return [$fullDt];
        }

        // Ekstrak seluruh pola jam HH:MM(:SS) atau HH.MM (termasuk multi-baris "07:01\n15:35" atau jam >= 24:00)
        if (preg_match_all('/(?<!\d)(\d{1,2})[:\.](\d{2})(?:[:\.](\d{2}))?(?:\s*(AM|PM))?(?!\d)/i', $str, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $m) {
                $jam = (int) $m[1];
                $menit = (int) $m[2];
                $detik = isset($m[3]) ? (int) $m[3] : 0;
                $ampm = $m[4] ?? null;

                if ($menit > 59 || $detik > 59 || $jam > 36) {
                    continue;
                }

                $dt = $this->terapkanJamKeTanggal($tanggal, $jam, $menit, $detik, $ampm);
                if ($dt !== null) {
                    $hasil[] = $dt;
                }
            }
        }

        return $hasil;
    }

    private function terapkanJamKeTanggal(Carbon $tanggal, int $jam, int $menit, int $detik, ?string $ampm): ?Carbon
    {
        if ($menit > 59 || $detik > 59) {
            return null;
        }

        if ($ampm !== null && $ampm !== '') {
            $upper = strtoupper($ampm);
            if ($upper === 'PM' && $jam < 12) {
                $jam += 12;
            } elseif ($upper === 'AM' && $jam === 12) {
                $jam = 0;
            }
        }

        $tambahanHari = 0;
        if ($jam >= 24) {
            $tambahanHari = intdiv($jam, 24);
            $jam %= 24;
        }

        return $tanggal->copy()->addDays($tambahanHari)->setTime($jam, $menit, $detik);
    }

    private function buatTanggalAman(int $tahun, int $bulan, int $hari): ?Carbon
    {
        if ($tahun < 1990 || $tahun > 2100 || ! checkdate($bulan, $hari, $tahun)) {
            return null;
        }

        return Carbon::create($tahun, $bulan, $hari)->startOfDay();
    }

    private function terjemahkanBulanIndonesia(string $teks): string
    {
        $hasil = $teks;
        foreach (self::BULAN_ID as $id => $en) {
            $hasil = (string) preg_replace('/\b'.preg_quote($id, '/').'\b/iu', $en, $hasil);
        }

        return $hasil;
    }

    private function normalisasiStatusIo(mixed $nilai): ?string
    {
        $str = mb_strtolower(trim((string) $nilai));
        if ($str === '') {
            return null;
        }

        if (
            in_array($str, ['0', 'in', 'c/in', 'check-in', 'check in', 'masuk', 'c/masuk', 'scan masuk', 'clock in', 'i'], true)
            || str_contains($str, 'check-in')
            || str_contains($str, 'check in')
            || str_contains($str, 'masuk')
        ) {
            return 'in';
        }

        if (
            in_array($str, ['1', 'out', 'c/out', 'check-out', 'check out', 'pulang', 'keluar', 'c/keluar', 'scan pulang', 'clock out', 'o'], true)
            || str_contains($str, 'check-out')
            || str_contains($str, 'check out')
            || str_contains($str, 'pulang')
            || str_contains($str, 'keluar')
        ) {
            return 'out';
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $baris
     */
    private function barisKosong(array $baris): bool
    {
        foreach ($baris as $nilai) {
            if (trim((string) $nilai) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, mixed>  $baris
     */
    private function barisFooter(array $baris): bool
    {
        foreach ($baris as $nilai) {
            $str = mb_strtolower(trim((string) $nilai));
            if ($str === '') {
                continue;
            }

            foreach (self::PREFIX_FOOTER as $prefix) {
                if ($str === $prefix || str_starts_with($str, $prefix.' ') || str_starts_with($str, $prefix.':')) {
                    return true;
                }
            }

            // Hanya cek sel terisi pertama
            return false;
        }

        return false;
    }
}
