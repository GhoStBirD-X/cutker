<?php

namespace App\Services\Absensi;

use App\Enums\FormatLaporanAbsensi;
use App\Enums\MerekMesinAbsensi;

class DetektorFormatMesin
{
    /**
     * Alias header (sudah dinormalisasi: lowercase, tanda baca jadi spasi)
     * untuk tiap field logis dari keempat merek mesin absensi.
     *
     * @var array<string, list<string>>
     */
    public const ALIAS_KOLOM = [
        'pin' => [
            'pin',
            'ac no',
            'acno',
            'account no',
            'no id',
            'noid',
            'no akun',
            'id mesin',
            'person id',
            'personid',
            'employee id',
            'emp id',
            'empid',
            'emp no',
            'user id',
            'userid',
            'badge number',
            'nik',
            'nip',
            'npk',
            'id',
            'no karyawan',
            'id karyawan',
            'no absen',
            'enroll number',
        ],
        'nama' => [
            'nama',
            'name',
            'nama karyawan',
            'employee name',
            'full name',
            'person name',
            'user name',
            'karyawan',
        ],
        'nama_depan' => [
            'first name',
            'firstname',
            'nama depan',
        ],
        'nama_belakang' => [
            'last name',
            'lastname',
            'nama belakang',
        ],
        'waktu' => [
            'time',
            'date time',
            'datetime',
            'tanggal waktu',
            'tanggal jam',
            'tgl jam',
            'waktu',
            'waktu scan',
            'punch time',
            'attendance time',
            'check time',
            'scan time',
            'timestamp',
            'log time',
            'tgl dan jam',
            'tanggal dan jam',
            'date and time',
        ],
        'tanggal' => [
            'tanggal',
            'date',
            'tgl',
            'attendance date',
            'work date',
            'tgl absen',
            'tanggal absen',
            'tanggal kerja',
        ],
        'jam' => [
            'jam',
            'jam scan',
            'hour',
            'clock',
            'waktu scan jam',
        ],
        'jam_masuk' => [
            'clock in',
            'clockin',
            'check in',
            'checkin',
            'first check in',
            'first in',
            'in time',
            'jam masuk',
            'scan masuk',
            'masuk',
            'scan 1',
            'scan1',
            'in',
            'start time',
            'waktu masuk',
            'punch in',
        ],
        'jam_pulang' => [
            'clock out',
            'clockout',
            'check out',
            'checkout',
            'last check out',
            'last out',
            'out time',
            'jam pulang',
            'jam keluar',
            'scan pulang',
            'scan keluar',
            'pulang',
            'keluar',
            'scan 2',
            'scan2',
            'out',
            'end time',
            'waktu pulang',
            'punch out',
        ],
        'status_io' => [
            'state',
            'new state',
            'io',
            'i o',
            'in out',
            'check in check out status',
            'punch state',
            'attendance state',
            'status scan',
            'status io',
            'keterangan io',
            'status',
            'type',
            'jenis scan',
        ],
        'auth_result' => [
            'authentication result',
            'auth result',
            'verify result',
            'hasil verifikasi',
            'result',
        ],
        'departemen' => [
            'department',
            'departemen',
            'dept',
            'bagian',
            'divisi',
        ],
        'mesin' => [
            'device name',
            'device',
            'sn',
            'serial number',
            'mesin',
            'nama mesin',
            'terminal',
            'location',
        ],
    ];

    /**
     * Signature header spesifik per merek untuk membedakan ZKTeco, Fingerspot,
     * Solution, dan Hikvision secara otomatis.
     *
     * @var array<string, list<string>>
     */
    private const SIGNATURE_MEREK = [
        'zkteco' => ['ac no', 'on duty', 'off duty', 'clock in', 'clock out', 'c in', 'new state', 'timetable', 'emp id'],
        'fingerspot' => ['pin', 'sn', 'io', 'waktu scan', 'tanggal jam', 'scan 1', 'scan 2', 'verifikasi', 'kartu scan'],
        'solution' => ['no id', 'no akun', 'scan masuk', 'scan pulang', 'plg cepat', 'telat', 'jml jam kerja', 'jam kerja', 'riil'],
        'hikvision' => ['person id', 'first name', 'last name', 'authentication result', 'attendance time', 'check in check out status', 'first check in', 'last check out', 'early leave'],
    ];

    /**
     * Normalisasi teks header menjadi lowercase alfanumerik berspasi tunggal.
     */
    public function normalisasiHeader(string $header): string
    {
        $teks = mb_strtolower(trim($header));
        $teks = (string) preg_replace('/[^a-z0-9]+/u', ' ', $teks);

        return trim((string) preg_replace('/\s+/u', ' ', $teks));
    }

    /**
     * Deteksi baris header (scan hingga 15 baris pertama), peta kolom, merek,
     * dan format laporan dari matrix baris sebuah sheet.
     *
     * @param  array<int, array<int, mixed>>  $rows  Indeks 0-based
     * @return array{
     *     header_row: int,
     *     headers: list<array{index: int, label: string, normalized: string}>,
     *     peta_kolom: array<string, int|null>,
     *     kolom_scan_tambahan: list<int>,
     *     merek: MerekMesinAbsensi,
     *     format: FormatLaporanAbsensi,
     *     skor_header: int
     * }
     */
    public function deteksiSheet(array $rows, ?int $overrideHeaderRow = null, ?MerekMesinAbsensi $overrideMerek = null, ?FormatLaporanAbsensi $overrideFormat = null): array
    {
        if ($overrideFormat === null && $overrideHeaderRow === null && $this->apakahMatriksUsb($rows)) {
            $merek = $overrideMerek ?? $this->deteksiMerekDariTeksMentah($rows);

            return [
                'header_row' => 1,
                'headers' => [],
                'peta_kolom' => $this->petaKolomKosong(),
                'kolom_scan_tambahan' => [],
                'merek' => $merek,
                'format' => FormatLaporanAbsensi::MatriksUsb,
                'skor_header' => 100,
            ];
        }

        $barisTerbaik = 0;
        $skorTerbaik = -1;
        $petaTerbaik = $this->petaKolomKosong();
        $scanTambahanTerbaik = [];

        if ($overrideHeaderRow !== null) {
            $barisTerbaik = max(0, $overrideHeaderRow - 1);
            $baris = $rows[$barisTerbaik] ?? [];
            [$petaTerbaik, $scanTambahanTerbaik, $skorTerbaik] = $this->analisisBarisHeader($baris);
        } else {
            $batas = min(count($rows), 15);
            for ($i = 0; $i < $batas; $i++) {
                [$peta, $scanTambahan, $skor] = $this->analisisBarisHeader($rows[$i] ?? []);
                if ($skor > $skorTerbaik) {
                    $skorTerbaik = $skor;
                    $barisTerbaik = $i;
                    $petaTerbaik = $peta;
                    $scanTambahanTerbaik = $scanTambahan;
                }
            }
        }

        $barisHeader = $rows[$barisTerbaik] ?? [];
        $headers = [];
        foreach ($barisHeader as $idx => $nilai) {
            $label = trim((string) $nilai);
            if ($label === '' && ! in_array($idx, $petaTerbaik, true)) {
                continue;
            }
            $headers[] = [
                'index' => (int) $idx,
                'label' => $label !== '' ? $label : 'Kolom '.($idx + 1),
                'normalized' => $this->normalisasiHeader($label),
            ];
        }

        $format = $overrideFormat ?? $this->tentukanFormat($petaTerbaik, $scanTambahanTerbaik);
        $merek = $overrideMerek ?? $this->deteksiMerek($headers, $rows);

        return [
            'header_row' => $barisTerbaik + 1,
            'headers' => $headers,
            'peta_kolom' => $petaTerbaik,
            'kolom_scan_tambahan' => $scanTambahanTerbaik,
            'merek' => $merek,
            'format' => $format,
            'skor_header' => max(0, $skorTerbaik),
        ];
    }

    /**
     * Deteksi format matriks kalender langsung dari USB ZKTeco / Solution
     * (ciri khas: ada blok "ID:" / "No:" + "Name:"/"Nama:" dan deretan angka
     * tanggal 1..28+ berurutan dalam satu baris).
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    public function apakahMatriksUsb(array $rows): bool
    {
        $adaDeretHari = false;
        $adaBlokKaryawan = false;

        $batas = min(count($rows), 40);
        for ($i = 0; $i < $batas; $i++) {
            $baris = $rows[$i] ?? [];
            $angkaBerurutan = 0;
            $ekspektasi = 1;

            foreach ($baris as $sel) {
                $str = trim((string) $sel);

                if (preg_match('/^(id|no|userid|pin)\s*[:：]/iu', $str) === 1 || preg_match('/^(name|nama)\s*[:：]/iu', $str) === 1) {
                    $adaBlokKaryawan = true;
                }

                if (ctype_digit($str) && (int) $str === $ekspektasi) {
                    $angkaBerurutan++;
                    $ekspektasi++;
                }
            }

            if ($angkaBerurutan >= 15) {
                $adaDeretHari = true;
            }
        }

        return $adaDeretHari && $adaBlokKaryawan;
    }

    /**
     * @return array<string, int|null>
     */
    public function petaKolomKosong(): array
    {
        return [
            'pin' => null,
            'nama' => null,
            'nama_depan' => null,
            'nama_belakang' => null,
            'waktu' => null,
            'tanggal' => null,
            'jam' => null,
            'jam_masuk' => null,
            'jam_pulang' => null,
            'status_io' => null,
            'auth_result' => null,
            'departemen' => null,
            'mesin' => null,
        ];
    }

    /**
     * @param  array<int, mixed>  $baris
     * @return array{0: array<string, int|null>, 1: list<int>, 2: int}
     */
    private function analisisBarisHeader(array $baris): array
    {
        $peta = $this->petaKolomKosong();
        $scanTambahan = [];
        $skor = 0;

        foreach ($baris as $idx => $nilai) {
            $norm = $this->normalisasiHeader((string) $nilai);
            if ($norm === '') {
                continue;
            }

            // Deteksi kolom Scan 3, Scan 4, Scan 5, dst. (Fingerspot/Solution)
            if (preg_match('/^scan\s*([3-9]|1[0-9])$/', $norm) === 1) {
                $scanTambahan[] = (int) $idx;
                $skor += 2;

                continue;
            }

            $fieldCocok = $this->cariFieldCocok($norm);
            if ($fieldCocok === null) {
                continue;
            }

            if ($peta[$fieldCocok] === null) {
                $peta[$fieldCocok] = (int) $idx;
                $skor += $this->bobotField($fieldCocok);
            }
        }

        // Bonus bila memiliki kombinasi identitas + waktu yang lengkap
        $punyaIdentitas = $peta['pin'] !== null || $peta['nama'] !== null || $peta['nama_depan'] !== null;
        $punyaWaktu = $peta['waktu'] !== null || $peta['tanggal'] !== null || $peta['jam_masuk'] !== null;
        if ($punyaIdentitas && $punyaWaktu) {
            $skor += 15;
        }

        return [$peta, $scanTambahan, $skor];
    }

    private function cariFieldCocok(string $norm): ?string
    {
        // Urutan prioritas: cocok persis lebih dulu
        foreach (self::ALIAS_KOLOM as $field => $aliases) {
            if (in_array($norm, $aliases, true)) {
                return $field;
            }
        }

        // Fallback partial match untuk variasi header seperti "Clock-In Time" / "Late(min)" / "Jam Masuk (1)"
        $pola = [
            'jam_masuk' => ['clock in', 'check in', 'jam masuk', 'scan masuk', 'punch in'],
            'jam_pulang' => ['clock out', 'check out', 'jam pulang', 'scan pulang', 'jam keluar', 'punch out'],
            'waktu' => ['punch time', 'attendance time', 'tanggal waktu', 'date time', 'waktu scan'],
            'pin' => ['ac no', 'person id', 'employee id', 'emp id', 'user id', 'no id', 'no akun'],
            'nama' => ['nama karyawan', 'employee name', 'person name'],
            'status_io' => ['check in check out', 'punch state', 'attendance state'],
            'auth_result' => ['authentication result', 'auth result'],
        ];

        foreach ($pola as $field => $substrings) {
            foreach ($substrings as $sub) {
                if (str_contains($norm, $sub)) {
                    return $field;
                }
            }
        }

        return null;
    }

    private function bobotField(string $field): int
    {
        return match ($field) {
            'pin', 'nama' => 10,
            'tanggal', 'waktu', 'jam_masuk', 'jam_pulang' => 10,
            'jam', 'nama_depan', 'nama_belakang' => 6,
            'status_io', 'auth_result' => 5,
            default => 3,
        };
    }

    /**
     * @param  array<string, int|null>  $peta
     * @param  list<int>  $scanTambahan
     */
    private function tentukanFormat(array $peta, array $scanTambahan): FormatLaporanAbsensi
    {
        if ($peta['jam_masuk'] !== null || $peta['jam_pulang'] !== null || $scanTambahan !== []) {
            return FormatLaporanAbsensi::RekapHarian;
        }

        return FormatLaporanAbsensi::LogScan;
    }

    /**
     * @param  list<array{index: int, label: string, normalized: string}>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function deteksiMerek(array $headers, array $rows): MerekMesinAbsensi
    {
        $semuaHeader = array_map(fn (array $h): string => $h['normalized'], $headers);
        $skor = [
            'zkteco' => 0,
            'fingerspot' => 0,
            'solution' => 0,
            'hikvision' => 0,
        ];

        foreach (self::SIGNATURE_MEREK as $merek => $kataKunci) {
            foreach ($kataKunci as $kata) {
                foreach ($semuaHeader as $header) {
                    if ($header === $kata) {
                        $skor[$merek] += 5;
                    } elseif (str_contains($header, $kata) && mb_strlen($kata) >= 4) {
                        $skor[$merek] += 2;
                    }
                }
            }
        }

        // Cek juga metadata di 5 baris teratas (mis. "Fingerspot", "ZKTeco", "Hikvision", "Solution")
        $merekMetadata = $this->deteksiMerekDariTeksMentah($rows);
        if ($merekMetadata !== MerekMesinAbsensi::Lainnya) {
            $skor[$merekMetadata->value] += 8;
        }

        arsort($skor);
        $terbaik = array_key_first($skor);

        if ($skor[$terbaik] <= 0) {
            return MerekMesinAbsensi::Lainnya;
        }

        return MerekMesinAbsensi::from($terbaik);
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function deteksiMerekDariTeksMentah(array $rows): MerekMesinAbsensi
    {
        $potongan = '';
        $batas = min(count($rows), 8);
        for ($i = 0; $i < $batas; $i++) {
            $potongan .= ' '.implode(' ', array_map(fn (mixed $v): string => (string) $v, $rows[$i] ?? []));
        }
        $teks = mb_strtolower($potongan);

        if (str_contains($teks, 'hikvision') || str_contains($teks, 'ivms') || str_contains($teks, 'hikcentral')) {
            return MerekMesinAbsensi::Hikvision;
        }

        if (
            str_contains($teks, 'fingerspot')
            || str_contains($teks, 'revo')
            || (str_contains($teks, 'data log') && str_contains($teks, 'tgl print'))
            || str_contains($teks, 'rekap kehadiran')
            || str_contains($teks, 'salah scan')
        ) {
            return MerekMesinAbsensi::Fingerspot;
        }

        if (str_contains($teks, 'solution')) {
            return MerekMesinAbsensi::Solution;
        }

        if (str_contains($teks, 'zkteco') || str_contains($teks, 'zktime') || str_contains($teks, 'att. log') || str_contains($teks, 'attendance record')) {
            return MerekMesinAbsensi::Zkteco;
        }

        return MerekMesinAbsensi::Lainnya;
    }
}
