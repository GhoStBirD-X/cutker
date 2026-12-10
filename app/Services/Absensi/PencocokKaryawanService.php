<?php

namespace App\Services\Absensi;

use App\Models\Karyawan;
use App\Models\PemetaanAbsensiKaryawan;
use Illuminate\Support\Collection;

class PencocokKaryawanService
{
    /**
     * Daftar gelar umum Indonesia (depan & belakang) yang dihapus saat
     * normalisasi nama agar "Moh. Agus Setiawan, S.T." cocok dengan
     * "Moh Agus Setiawan".
     *
     * @var list<string>
     */
    private const GELAR_UMUM = [
        'dr', 'drs', 'dra', 'ir', 'prof', 'hj', 'h',
        'st', 'se', 'sh', 'sp', 'ss', 'spd', 'skom', 'skm', 'skep', 'spsi', 'si', 'sip', 'ssos', 'sag', 'sfil', 'shum', 'sfarm', 'sgt', 'sstat', 'sars', 'str',
        'mt', 'mm', 'msi', 'mpd', 'mkom', 'mh', 'mba', 'msc', 'ma', 'med', 'mkes',
        'amd', 'amd kom', 'amdkom', 'amd keb', 'amd kep', 'apt', 'ns', 'ak', 'ca', 'phd',
    ];

    /**
     * Singkatan kata nama depan yang umum di Indonesia.
     *
     * @var array<string, list<string>>
     */
    private const SINGKATAN_NAMA = [
        'm' => ['muhammad', 'mohammad', 'mohamad', 'muhamad', 'mochamad', 'mochammad'],
        'moh' => ['muhammad', 'mohammad', 'mohamad', 'muhamad'],
        'muh' => ['muhammad', 'mohammad', 'mohamad', 'muhamad'],
        'moch' => ['mochamad', 'mochammad', 'muhammad', 'mohammad'],
        'abd' => ['abdul', 'abdurrahman', 'abdullah'],
        'ahm' => ['ahmad', 'achmad'],
        'ach' => ['achmad', 'ahmad'],
        'st' => ['siti'],
        'ny' => ['nyoman'],
        'i' => ['i'],
    ];

    /**
     * Normalisasi nama untuk perbandingan: lowercase, hapus teks dalam kurung
     * (mis. "(PROD)"), hapus tanda baca, hapus gelar umum, rapikan spasi.
     */
    public function normalisasiNama(?string $nama): string
    {
        if ($nama === null) {
            return '';
        }

        $teks = mb_strtolower(trim($nama));
        // Hapus teks dalam kurung seperti "(PROD)" atau "(SHIFT 1)"
        $teks = (string) preg_replace('/\([^)]*\)/u', ' ', $teks);
        // Satukan singkatan gelar bertitik (mis. "s.t." -> "st", "a.md." -> "amd", "s.kom" -> "skom")
        $teks = (string) preg_replace('/\b([a-z]{1,2})\.(?=[a-z]{1,4}\b)/u', '$1', $teks);
        // Ganti tanda baca dengan spasi
        $teks = (string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $teks);
        $tokens = array_values(array_filter(explode(' ', trim((string) preg_replace('/\s+/u', ' ', $teks)))));

        // Hapus token gelar di awal/akhir
        while (count($tokens) > 1 && in_array($tokens[0], self::GELAR_UMUM, true)) {
            array_shift($tokens);
        }
        while (count($tokens) > 1 && in_array($tokens[array_key_last($tokens)], self::GELAR_UMUM, true)) {
            array_pop($tokens);
        }

        return implode(' ', $tokens);
    }

    /**
     * Ekstrak bagian angka dari NPK/PIN (menghapus prefix seperti "K-", "EMP-",
     * spasi, tanda hubung, dan leading zero: "K-00123" -> "123", "00123" -> "123").
     */
    public function normalisasiKodeNumerik(?string $kode): ?string
    {
        if ($kode === null) {
            return null;
        }

        $str = trim($kode);
        if ($str === '') {
            return null;
        }

        // Hapus trailing .0 bila angka float
        if (preg_match('/^\d+\.0+$/', $str) === 1) {
            $str = (string) preg_replace('/\.0+$/', '', $str);
        }

        // Ambil hanya digit; jika tidak ada digit sama sekali, kembalikan null
        $digits = (string) preg_replace('/\D+/', '', $str);
        if ($digits === '') {
            return null;
        }

        $tanpaNol = ltrim($digits, '0');

        return $tanpaNol === '' ? '0' : $tanpaNol;
    }

    /**
     * Kunci unik untuk mengelompokkan identitas mentah dari mesin pada langkah
     * pratinjau/pemetaan manual.
     */
    public function buatKunciIdentitas(?string $pin, ?string $nama): string
    {
        $pinNorm = $pin !== null ? mb_strtolower(trim($pin)) : '';
        $namaNorm = $this->normalisasiNama($nama);

        return $pinNorm.'|'.$namaNorm;
    }

    /**
     * Mencocokkan seluruh baris mentah hasil pembacaan Excel dengan data Karyawan
     * menggunakan strategi 4 lapis + memori pemetaan + saran kandidat mirip.
     *
     * @param  list<array<string, mixed>>  $records
     * @param  array<string, int>  $pemetaanManual  Map [kunciIdentitas => karyawan_id]
     * @return array{
     *     matched: list<array{
     *         record: array<string, mixed>,
     *         karyawan: Karyawan,
     *         sumber_cocok: string
     *     }>,
     *     unmatched: list<array{
     *         kunci: string,
     *         pin: string|null,
     *         nama_mesin: string|null,
     *         jumlah_baris: int,
     *         peringatan: string|null,
     *         saran: list<array{
     *             karyawan_id: int,
     *             nip: string,
     *             nama: string,
     *             departemen: string|null,
     *             skor: int,
     *             alasan: string
     *         }>
     *     }>,
     *     katalog_karyawan: Collection<int, Karyawan>
     * }
     */
    public function cocokkan(array $records, array $pemetaanManual = []): array
    {
        /** @var Collection<int, Karyawan> $semuaKaryawan */
        $semuaKaryawan = Karyawan::query()
            ->with('departemen:id,nama_departemen')
            ->get(['id', 'nip', 'pin_absensi', 'nama', 'departemen_id', 'status']);

        $karyawanById = $semuaKaryawan->keyBy('id');

        // Indeks pencarian cepat Lapis 1 & 2
        $byPinExact = [];
        $byPinNumerik = [];
        $byNipExact = [];
        $byNipNumerik = [];
        $byNamaNorm = [];
        $namaNormPerKaryawan = [];

        foreach ($semuaKaryawan as $k) {
            if ($k->pin_absensi !== null && trim($k->pin_absensi) !== '') {
                $pinKey = mb_strtolower(trim($k->pin_absensi));
                $byPinExact[$pinKey] = $k;
                $pinNum = $this->normalisasiKodeNumerik($k->pin_absensi);
                if ($pinNum !== null) {
                    $byPinNumerik[$pinNum][] = $k;
                }
            }

            $nipKey = mb_strtolower(trim($k->nip));
            $byNipExact[$nipKey] = $k;

            $nipNum = $this->normalisasiKodeNumerik($k->nip);
            if ($nipNum !== null) {
                $byNipNumerik[$nipNum][] = $k;
            }

            $namaNorm = $this->normalisasiNama($k->nama);
            $namaNormPerKaryawan[$k->id] = $namaNorm;
            if ($namaNorm !== '') {
                $byNamaNorm[$namaNorm][] = $k;
            }
        }

        // Indeks memori pemetaan (pemetaan_absensi_karyawans)
        $aliasByPin = [];
        $aliasByPinNum = [];
        $aliasByNama = [];

        PemetaanAbsensiKaryawan::query()->get()->each(function (PemetaanAbsensiKaryawan $p) use ($karyawanById, &$aliasByPin, &$aliasByPinNum, &$aliasByNama): void {
            $k = $karyawanById->get($p->karyawan_id);
            if (! $k) {
                return;
            }

            if ($p->pin_mesin !== null && trim($p->pin_mesin) !== '') {
                $pinKey = mb_strtolower(trim($p->pin_mesin));
                $aliasByPin[$pinKey] = $k;
                $pinNum = $this->normalisasiKodeNumerik($p->pin_mesin);
                if ($pinNum !== null) {
                    $aliasByPinNum[$pinNum][] = $k;
                }
            }

            if ($p->nama_normalisasi !== null && $p->nama_normalisasi !== '') {
                $aliasByNama[$p->nama_normalisasi] = $k;
            }
        });

        $matched = [];
        $unmatchedMap = [];
        $cacheHasil = [];

        foreach ($records as $record) {
            $pin = isset($record['pin']) ? (string) $record['pin'] : null;
            $pin = ($pin !== null && trim($pin) !== '') ? trim($pin) : null;
            $nama = isset($record['nama']) ? (string) $record['nama'] : null;
            $nama = ($nama !== null && trim($nama) !== '') ? trim($nama) : null;

            $kunci = $this->buatKunciIdentitas($pin, $nama);

            if (! array_key_exists($kunci, $cacheHasil)) {
                $cacheHasil[$kunci] = $this->resolusiIdentitas(
                    $kunci,
                    $pin,
                    $nama,
                    $pemetaanManual,
                    $karyawanById,
                    $semuaKaryawan,
                    $namaNormPerKaryawan,
                    $byPinExact,
                    $byPinNumerik,
                    $byNipExact,
                    $byNipNumerik,
                    $byNamaNorm,
                    $aliasByPin,
                    $aliasByPinNum,
                    $aliasByNama,
                );
            }

            $hasil = $cacheHasil[$kunci];

            if ($hasil['karyawan'] !== null) {
                $matched[] = [
                    'record' => $record,
                    'karyawan' => $hasil['karyawan'],
                    'sumber_cocok' => $hasil['sumber_cocok'],
                ];
            } else {
                if (! isset($unmatchedMap[$kunci])) {
                    $unmatchedMap[$kunci] = [
                        'kunci' => $kunci,
                        'pin' => $pin,
                        'nama_mesin' => $nama,
                        'jumlah_baris' => 0,
                        'peringatan' => $hasil['peringatan'],
                        'saran' => $hasil['saran'],
                    ];
                }
                $unmatchedMap[$kunci]['jumlah_baris']++;
            }
        }

        return [
            'matched' => $matched,
            'unmatched' => array_values($unmatchedMap),
            'katalog_karyawan' => $karyawanById,
        ];
    }

    /**
     * Menghitung skor kemiripan (0–100) antara nama di mesin dan nama di website
     * menggunakan kombinasi prefix truncation, token/singkatan, dan similar_text.
     *
     * @return array{skor: int, alasan: string}
     */
    public function hitungKemiripanNama(string $namaMesinNorm, string $namaWebNorm): array
    {
        if ($namaMesinNorm === '' || $namaWebNorm === '') {
            return ['skor' => 0, 'alasan' => ''];
        }

        if ($namaMesinNorm === $namaWebNorm) {
            return ['skor' => 100, 'alasan' => 'Nama sama persis'];
        }

        $skorTerbaik = 0;
        $alasanTerbaik = 'Kemiripan ejaan';

        // 1. Prefix truncation (nama terpotong batas 16–24 karakter mesin, mis. "muhammad rizky p" vs "muhammad rizky pratama")
        if (mb_strlen($namaMesinNorm) >= 6 && str_starts_with($namaWebNorm, $namaMesinNorm)) {
            $rasio = mb_strlen($namaMesinNorm) / max(1, mb_strlen($namaWebNorm));
            $skorPrefix = (int) round(80 + ($rasio * 18));
            if ($skorPrefix > $skorTerbaik) {
                $skorTerbaik = $skorPrefix;
                $alasanTerbaik = 'Potongan awal nama';
            }
        }

        // 2. Token overlap + dukungan singkatan & urutan terbalik ("Santoso, Budi" vs "Budi Santoso", "M Rizky P" vs "Muhammad Rizky Pratama")
        $tokensA = array_values(array_filter(explode(' ', $namaMesinNorm)));
        $tokensB = array_values(array_filter(explode(' ', $namaWebNorm)));

        if ($tokensA !== [] && $tokensB !== []) {
            $terpakaiB = [];
            $bobotCocok = 0.0;

            foreach ($tokensA as $ta) {
                $terbaikToken = 0.0;
                $idxTerbaik = null;

                foreach ($tokensB as $idxB => $tb) {
                    if (isset($terpakaiB[$idxB])) {
                        continue;
                    }

                    $skorT = $this->skorKecocokanToken($ta, $tb);
                    if ($skorT > $terbaikToken) {
                        $terbaikToken = $skorT;
                        $idxTerbaik = $idxB;
                    }
                }

                if ($idxTerbaik !== null && $terbaikToken >= 0.7) {
                    $terpakaiB[$idxTerbaik] = true;
                    $bobotCocok += $terbaikToken;
                }
            }

            if ($bobotCocok > 0) {
                $cakupanMesin = $bobotCocok / count($tokensA);
                $cakupanWeb = $bobotCocok / count($tokensB);
                // Beri bobot lebih pada cakupan nama mesin (karena nama mesin sering lebih pendek/disingkat)
                $skorToken = (int) round((($cakupanMesin * 0.72) + ($cakupanWeb * 0.28)) * 96);

                if ($skorToken > $skorTerbaik) {
                    $skorTerbaik = $skorToken;
                    $alasanTerbaik = count($tokensA) < count($tokensB)
                        ? 'Singkatan / sebagian kata cocok'
                        : 'Kata nama cocok';
                }
            }
        }

        // 3. Similar text & Levenshtein (menangkap typo 1–2 huruf seperti "Siti Aisah" vs "Siti Aisyah")
        similar_text($namaMesinNorm, $namaWebNorm, $persen);
        $skorSimilar = (int) round($persen);

        if (mb_strlen($namaMesinNorm) <= 60 && mb_strlen($namaWebNorm) <= 60) {
            $jarak = levenshtein($namaMesinNorm, $namaWebNorm);
            $panjangMaks = max(mb_strlen($namaMesinNorm), mb_strlen($namaWebNorm), 1);
            $skorLev = (int) round((1 - ($jarak / $panjangMaks)) * 100);
            $skorSimilar = max($skorSimilar, $skorLev);
        }

        if ($skorSimilar > $skorTerbaik) {
            $skorTerbaik = $skorSimilar;
            $alasanTerbaik = 'Ejaan sangat mirip';
        }

        return ['skor' => min(99, max(0, $skorTerbaik)), 'alasan' => $alasanTerbaik];
    }

    private function skorKecocokanToken(string $ta, string $tb): float
    {
        if ($ta === $tb) {
            return 1.0;
        }

        // Singkatan inisial 1 huruf ("p" -> "pratama", "m" -> "muhammad")
        if (mb_strlen($ta) === 1 && str_starts_with($tb, $ta)) {
            return 0.85;
        }
        if (mb_strlen($tb) === 1 && str_starts_with($ta, $tb)) {
            return 0.85;
        }

        // Singkatan umum Indonesia ("moh" -> "muhammad", "ach" -> "ahmad")
        if (isset(self::SINGKATAN_NAMA[$ta]) && in_array($tb, self::SINGKATAN_NAMA[$ta], true)) {
            return 0.92;
        }
        if (isset(self::SINGKATAN_NAMA[$tb]) && in_array($ta, self::SINGKATAN_NAMA[$tb], true)) {
            return 0.92;
        }

        // Prefix kata terpotong ("prat" -> "pratama")
        if (mb_strlen($ta) >= 3 && str_starts_with($tb, $ta)) {
            return 0.88;
        }

        // Typo ringan pada 1 kata (panjang >= 4, jarak Levenshtein <= 1)
        if (mb_strlen($ta) >= 4 && mb_strlen($tb) >= 4 && levenshtein($ta, $tb) <= 1) {
            return 0.88;
        }

        return 0.0;
    }

    /**
     * @param  array<string, int>  $pemetaanManual
     * @param  Collection<int, Karyawan>  $karyawanById
     * @param  Collection<int, Karyawan>  $semuaKaryawan
     * @param  array<int, string>  $namaNormPerKaryawan
     * @param  array<string, Karyawan>  $byPinExact
     * @param  array<string, list<Karyawan>>  $byPinNumerik
     * @param  array<string, Karyawan>  $byNipExact
     * @param  array<string, list<Karyawan>>  $byNipNumerik
     * @param  array<string, list<Karyawan>>  $byNamaNorm
     * @param  array<string, Karyawan>  $aliasByPin
     * @param  array<string, list<Karyawan>>  $aliasByPinNum
     * @param  array<string, Karyawan>  $aliasByNama
     * @return array{
     *     karyawan: Karyawan|null,
     *     sumber_cocok: string,
     *     peringatan: string|null,
     *     saran: list<array{karyawan_id: int, nip: string, nama: string, departemen: string|null, skor: int, alasan: string}>
     * }
     */
    private function resolusiIdentitas(
        string $kunci,
        ?string $pin,
        ?string $nama,
        array $pemetaanManual,
        Collection $karyawanById,
        Collection $semuaKaryawan,
        array $namaNormPerKaryawan,
        array $byPinExact,
        array $byPinNumerik,
        array $byNipExact,
        array $byNipNumerik,
        array $byNamaNorm,
        array $aliasByPin,
        array $aliasByPinNum,
        array $aliasByNama,
    ): array {
        // 0. Override manual di pratinjau
        if (isset($pemetaanManual[$kunci])) {
            $k = $karyawanById->get((int) $pemetaanManual[$kunci]);
            if ($k !== null) {
                return ['karyawan' => $k, 'sumber_cocok' => 'manual', 'peringatan' => null, 'saran' => []];
            }
        }

        $pinKey = $pin !== null ? mb_strtolower($pin) : null;
        $pinNum = $this->normalisasiKodeNumerik($pin);
        $namaNorm = $this->normalisasiNama($nama);

        // 1a. Lapis 1a: karyawans.pin_absensi (persis atau numerik unik)
        if ($pinKey !== null && isset($byPinExact[$pinKey])) {
            return ['karyawan' => $byPinExact[$pinKey], 'sumber_cocok' => 'pin', 'peringatan' => null, 'saran' => []];
        }
        if ($pinNum !== null && isset($byPinNumerik[$pinNum]) && count($byPinNumerik[$pinNum]) === 1) {
            return ['karyawan' => $byPinNumerik[$pinNum][0], 'sumber_cocok' => 'pin', 'peringatan' => null, 'saran' => []];
        }

        // 1b. Lapis 1b: Memori pemetaan_absensi_karyawans
        if ($pinKey !== null && isset($aliasByPin[$pinKey])) {
            return ['karyawan' => $aliasByPin[$pinKey], 'sumber_cocok' => 'alias', 'peringatan' => null, 'saran' => []];
        }
        if ($pinNum !== null && isset($aliasByPinNum[$pinNum]) && count($aliasByPinNum[$pinNum]) === 1) {
            return ['karyawan' => $aliasByPinNum[$pinNum][0], 'sumber_cocok' => 'alias', 'peringatan' => null, 'saran' => []];
        }
        if ($namaNorm !== '' && isset($aliasByNama[$namaNorm])) {
            return ['karyawan' => $aliasByNama[$namaNorm], 'sumber_cocok' => 'alias', 'peringatan' => null, 'saran' => []];
        }

        // 1c. Lapis 1c: karyawans.nip persis (mis. file mencantumkan "K-00123")
        if ($pinKey !== null && isset($byNipExact[$pinKey])) {
            return ['karyawan' => $byNipExact[$pinKey], 'sumber_cocok' => 'npk', 'peringatan' => null, 'saran' => []];
        }

        // 1d. Lapis 1d: Angka NPK tanpa prefix (K-00123 <-> 123 / 00123) + PROTEKSI CEK SILANG NAMA
        $peringatan = null;
        if ($pinNum !== null && isset($byNipNumerik[$pinNum]) && count($byNipNumerik[$pinNum]) === 1) {
            $kandidatNip = $byNipNumerik[$pinNum][0];

            if ($namaNorm === '') {
                return ['karyawan' => $kandidatNip, 'sumber_cocok' => 'npk_angka', 'peringatan' => null, 'saran' => []];
            }

            $kemiripan = $this->hitungKemiripanNama($namaNorm, $namaNormPerKaryawan[$kandidatNip->id] ?? '');
            if ($kemiripan['skor'] >= 55) {
                return ['karyawan' => $kandidatNip, 'sumber_cocok' => 'npk_angka', 'peringatan' => null, 'saran' => []];
            }

            // Nama beda jauh: jangan auto-assign karena PIN mesin mungkin nomor urut bebas, bukan angka NPK!
            $peringatan = "ID {$pin} sama dengan angka NPK {$kandidatNip->nip} ({$kandidatNip->nama}), tetapi nama di mesin berbeda jauh. Mohon konfirmasi karyawan yang benar.";
        }

        // 2. Lapis 2: Nama ternormalisasi persis & unik (ditahan bila ada peringatan tabrakan angka NPK di Lapis 1d)
        if ($peringatan === null && $namaNorm !== '' && isset($byNamaNorm[$namaNorm])) {
            if (count($byNamaNorm[$namaNorm]) === 1) {
                return ['karyawan' => $byNamaNorm[$namaNorm][0], 'sumber_cocok' => 'nama', 'peringatan' => null, 'saran' => []];
            }

            $peringatan = 'Terdapat lebih dari satu karyawan dengan nama yang sama di website. Pilih karyawan yang sesuai.';
        }

        // 3. Lapis 3: Saran kandidat mirip (fuzzy matching — tidak auto-assign!)
        $saran = $this->cariSaranKandidat($namaNorm, $pinNum, $semuaKaryawan, $namaNormPerKaryawan);

        return [
            'karyawan' => null,
            'sumber_cocok' => 'tidak_cocok',
            'peringatan' => $peringatan,
            'saran' => $saran,
        ];
    }

    /**
     * @param  Collection<int, Karyawan>  $semuaKaryawan
     * @param  array<int, string>  $namaNormPerKaryawan
     * @return list<array{karyawan_id: int, nip: string, nama: string, departemen: string|null, skor: int, alasan: string}>
     */
    private function cariSaranKandidat(string $namaNorm, ?string $pinNum, Collection $semuaKaryawan, array $namaNormPerKaryawan): array
    {
        $kandidat = [];

        foreach ($semuaKaryawan as $k) {
            $hasil = $namaNorm !== ''
                ? $this->hitungKemiripanNama($namaNorm, $namaNormPerKaryawan[$k->id] ?? '')
                : ['skor' => 0, 'alasan' => ''];

            $skor = $hasil['skor'];
            $alasan = $hasil['alasan'];

            // Jika angka NPK sama persis tapi tadi ditahan proteksi nama, tetap sertakan sebagai salah satu opsi
            if ($pinNum !== null && $this->normalisasiKodeNumerik($k->nip) === $pinNum && $skor < 50) {
                $skor = 50;
                $alasan = 'Angka NPK sama (nama berbeda)';
            }

            if ($skor >= 50) {
                $kandidat[] = [
                    'karyawan_id' => $k->id,
                    'nip' => $k->nip,
                    'nama' => $k->nama,
                    'departemen' => $k->departemen?->nama_departemen,
                    'skor' => $skor,
                    'alasan' => $alasan,
                ];
            }
        }

        usort($kandidat, fn (array $a, array $b): int => $b['skor'] <=> $a['skor']);

        return array_slice($kandidat, 0, 3);
    }
}
