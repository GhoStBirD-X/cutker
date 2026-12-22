<?php

namespace App\Services\Absensi;

use App\Enums\MerekMesinAbsensi;
use App\Enums\StatusAbsensi;
use App\Models\Absensi;
use App\Models\HariLibur;
use App\Models\ImportAbsensi;
use App\Models\Karyawan;
use App\Models\PemetaanAbsensiKaryawan;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class AbsensiImportService
{
    private const TMP_DIR = 'tmp-absensi';

    private const TTL_DETIK = 7200; // 2 jam

    private const BATAS_SAMPEL_PRATINJAU = 50;

    private const BATAS_ERROR_PRATINJAU = 100;

    private const CHUNK_UPSERT = 100;

    public function __construct(
        protected AbsensiExcelReader $reader,
        protected PencocokKaryawanService $pencocok,
        protected AbsensiRekonsiliasiService $rekonsiliasi,
    ) {}

    /**
     * Simpan file upload sementara (per user) dan kembalikan token UUID.
     */
    public function simpanFileSementara(UploadedFile $file, User $pengguna): string
    {
        $this->bersihkanFileKadaluarsa();

        $token = (string) Str::uuid();
        $ext = strtolower($file->getClientOriginalExtension() ?: 'xlsx');
        $relatif = Storage::disk('local')->putFileAs(self::TMP_DIR, $file, "{$token}.{$ext}");

        if ($relatif === false) {
            throw new RuntimeException('Gagal menyimpan file sementara untuk pratinjau.');
        }

        Cache::put($this->cacheKey($pengguna->id, $token), [
            'path' => $relatif,
            'nama_file' => $file->getClientOriginalName(),
        ], self::TTL_DETIK);

        return $token;
    }

    /**
     * Menghasilkan pratinjau lengkap dari token file sementara.
     *
     * @param  array{
     *     sheet_index?: int|null,
     *     header_row?: int|null,
     *     merek_mesin?: string|null,
     *     format_laporan?: string|null,
     *     peta_kolom?: array<string, int|null>|null,
     *     urutan_tanggal?: string|null,
     *     toleransi_terlambat_menit?: int,
     *     pemetaan_manual?: array<string, int|string|null>,
     *     sertakan_alpha_dan_cuti?: bool
     * }  $opsi
     * @return array<string, mixed>
     */
    public function buatPratinjauDariToken(string $token, User $pengguna, array $opsi = []): array
    {
        $meta = $this->ambilMetaToken($token, $pengguna);
        $fullPath = Storage::disk('local')->path($meta['path']);

        $bacaan = $this->reader->baca($fullPath, $opsi);

        $pemetaanManual = isset($opsi['pemetaan_manual'])
            ? array_map('intval', array_filter($opsi['pemetaan_manual'], fn (mixed $v): bool => $v !== null && $v !== ''))
            : [];

        $cocokan = $this->pencocok->cocokkan($bacaan['records'], $pemetaanManual);

        $toleransi = max(0, (int) ($opsi['toleransi_terlambat_menit'] ?? 0));
        $sertakanAlpha = (bool) ($opsi['sertakan_alpha_dan_cuti'] ?? true);

        $hasil = $this->rekonsiliasi->rekonsiliasi(
            $cocokan['matched'],
            $bacaan['merek_mesin'],
            $toleransi,
            $sertakanAlpha,
        );

        $ringkasanStatus = [];
        $jumlahKonflik = 0;
        foreach ($hasil['rows'] as $row) {
            $ringkasanStatus[$row['status']] = ($ringkasanStatus[$row['status']] ?? 0) + 1;
            if ($row['konflik_cuti']) {
                $jumlahKonflik++;
            }
        }

        return [
            'token' => $token,
            'nama_file' => $meta['nama_file'],
            'sheets' => $bacaan['sheets'],
            'sheet_index' => $bacaan['sheet_index'],
            'header_row' => $bacaan['header_row'],
            'headers' => $bacaan['headers'],
            'peta_kolom' => $bacaan['peta_kolom'],
            'merek_mesin' => $bacaan['merek_mesin']->value,
            'merek_label' => $bacaan['merek_mesin']->label(),
            'format_laporan' => $bacaan['format_laporan']->value,
            'format_label' => $bacaan['format_laporan']->label(),
            'urutan_tanggal' => $bacaan['urutan_tanggal'],
            'toleransi_terlambat_menit' => $toleransi,
            'sertakan_alpha_dan_cuti' => $sertakanAlpha,
            'periode_mulai' => $hasil['periode_mulai'],
            'periode_selesai' => $hasil['periode_selesai'],
            'total_baris_mentah' => $bacaan['total_baris_mentah'],
            'total_siap_simpan' => count($hasil['rows']),
            'jumlah_tidak_cocok' => count($cocokan['unmatched']),
            'jumlah_gagal' => count($bacaan['failures']),
            'jumlah_konflik_cuti' => $jumlahKonflik,
            'ringkasan_status' => $ringkasanStatus,
            'unmatched' => $cocokan['unmatched'],
            'sampel' => array_slice($hasil['rows'], 0, self::BATAS_SAMPEL_PRATINJAU),
            'failures' => array_slice($bacaan['failures'], 0, self::BATAS_ERROR_PRATINJAU),
        ];
    }

    /**
     * Menyimpan hasil bacaan & rekonsiliasi secara transaksional ke database
     * (upsert chunked aman SQLite + update memori pemetaan & PIN).
     *
     * @param  array{
     *     sheet_index?: int|null,
     *     header_row?: int|null,
     *     merek_mesin?: string|null,
     *     format_laporan?: string|null,
     *     peta_kolom?: array<string, int|null>|null,
     *     urutan_tanggal?: string|null,
     *     toleransi_terlambat_menit?: int,
     *     pemetaan_manual?: array<string, int|string|null>,
     *     sertakan_alpha_dan_cuti?: bool,
     *     simpan_pemetaan?: bool,
     *     catatan?: string|null
     * }  $opsi
     */
    public function simpanDariToken(string $token, User $pengguna, array $opsi = []): ImportAbsensi
    {
        $meta = $this->ambilMetaToken($token, $pengguna);
        $fullPath = Storage::disk('local')->path($meta['path']);

        $bacaan = $this->reader->baca($fullPath, $opsi);

        $pemetaanManual = isset($opsi['pemetaan_manual'])
            ? array_map('intval', array_filter($opsi['pemetaan_manual'], fn (mixed $v): bool => $v !== null && $v !== ''))
            : [];

        $cocokan = $this->pencocok->cocokkan($bacaan['records'], $pemetaanManual);

        $toleransi = max(0, (int) ($opsi['toleransi_terlambat_menit'] ?? 0));
        $sertakanAlpha = (bool) ($opsi['sertakan_alpha_dan_cuti'] ?? true);
        $simpanPemetaan = (bool) ($opsi['simpan_pemetaan'] ?? true);

        $hasil = $this->rekonsiliasi->rekonsiliasi(
            $cocokan['matched'],
            $bacaan['merek_mesin'],
            $toleransi,
            $sertakanAlpha,
        );

        if ($hasil['rows'] === []) {
            throw new RuntimeException('Tidak ada baris absensi yang cocok dan siap disimpan.');
        }

        $import = DB::transaction(function () use ($meta, $bacaan, $cocokan, $hasil, $toleransi, $pengguna, $opsi, $pemetaanManual, $simpanPemetaan): ImportAbsensi {
            $import = ImportAbsensi::query()->create([
                'nama_file' => $meta['nama_file'],
                'merek_mesin' => $bacaan['merek_mesin'],
                'format_laporan' => $bacaan['format_laporan'],
                'periode_mulai' => $hasil['periode_mulai'],
                'periode_selesai' => $hasil['periode_selesai'],
                'toleransi_terlambat_menit' => $toleransi,
                'total_baris_mentah' => $bacaan['total_baris_mentah'],
                'jumlah_tersimpan' => count($hasil['rows']),
                'jumlah_tidak_cocok' => count($cocokan['unmatched']),
                'jumlah_gagal' => count($bacaan['failures']),
                'diimpor_oleh_id' => $pengguna->id,
                'catatan' => isset($opsi['catatan']) && trim((string) $opsi['catatan']) !== '' ? trim((string) $opsi['catatan']) : null,
            ]);

            $now = now()->format('Y-m-d H:i:s');

            // Jangan timpa catatan manual Sakit (Surat Dokter / Tanpa Surat Dokter)
            // dengan baris Alpha otomatis, serta jangan timpa baris yang sudah dikunci
            // manual oleh HRD (`terkunci_manual = true`).
            $kunciSakitTersimpan = [];
            $kunciTerkunciManual = [];
            if ($hasil['periode_mulai'] !== null && $hasil['periode_selesai'] !== null) {
                $karyawanIdsHasil = array_values(array_unique(array_map(fn (array $r): int => $r['karyawan_id'], $hasil['rows'])));
                $mulaiCek = Carbon::parse($hasil['periode_mulai'])->subDay()->toDateString();
                $selesaiCek = Carbon::parse($hasil['periode_selesai'])->addDay()->toDateString();

                Absensi::query()
                    ->whereIn('karyawan_id', $karyawanIdsHasil)
                    ->whereBetween('tanggal', [$mulaiCek, $selesaiCek])
                    ->where(function ($q): void {
                        $q->where('terkunci_manual', true)
                            ->orWhereIn('status', [
                                StatusAbsensi::SakitDenganSurat->value,
                                StatusAbsensi::SakitTanpaSurat->value,
                            ]);
                    })
                    ->get(['karyawan_id', 'tanggal', 'status', 'terkunci_manual'])
                    ->each(function (Absensi $a) use (&$kunciSakitTersimpan, &$kunciTerkunciManual): void {
                        $kunci = $a->karyawan_id.'|'.$a->tanggal->toDateString();
                        if ($a->terkunci_manual) {
                            $kunciTerkunciManual[$kunci] = true;
                        }
                        if (in_array($a->status, [StatusAbsensi::SakitDenganSurat, StatusAbsensi::SakitTanpaSurat], true)) {
                            $kunciSakitTersimpan[$kunci] = true;
                        }
                    });
            }

            $rowsUntukUpsert = array_values(array_filter(
                $hasil['rows'],
                function (array $row) use ($kunciSakitTersimpan, $kunciTerkunciManual): bool {
                    $kunci = $row['karyawan_id'].'|'.$row['tanggal'];
                    if (isset($kunciTerkunciManual[$kunci])) {
                        return false;
                    }
                    $tanpaScan = $row['jam_masuk'] === null && $row['jam_pulang'] === null;

                    return ! ($tanpaScan && $row['status'] === StatusAbsensi::Alpha->value && isset($kunciSakitTersimpan[$kunci]));
                },
            ));

            // Proteksi & penggabungan batas antar-periode (mis. import 21 Nov–20 Des membawa
            // scan pulang 21 Nov 07:35 / 01:30 milik Shift 3 / OT Shift 2 tanggal 20 Nov):
            // jangan timpa jam_masuk 20 Nov menjadi null, melainkan gabungkan & evaluasi ulang!
            if ($hasil['periode_mulai'] !== null) {
                $rowsUntukUpsert = $this->gabungkanLintasPeriodeDenganExisting(
                    $rowsUntukUpsert,
                    $hasil['periode_mulai'],
                    $toleransi,
                );
            }

            $payload = array_map(fn (array $row): array => [
                'karyawan_id' => $row['karyawan_id'],
                'import_absensi_id' => $import->id,
                'tanggal' => $row['tanggal'],
                'pin_mesin' => $row['pin_mesin'],
                'nama_di_mesin' => $row['nama_di_mesin'],
                'merek_mesin' => $row['merek_mesin'],
                'jam_masuk' => $row['jam_masuk'],
                'jam_pulang' => $row['jam_pulang'],
                'durasi_kerja_menit' => $row['durasi_kerja_menit'],
                'log_scan' => json_encode($row['log_scan'], JSON_THROW_ON_ERROR),
                'jadwal_shift_id' => $row['jadwal_shift_id'],
                'shift_id' => $row['shift_id'],
                'pengajuan_cuti_id' => $row['pengajuan_cuti_id'],
                'konflik_cuti' => $row['konflik_cuti'] ? 1 : 0,
                'status' => $row['status'],
                'menit_terlambat' => $row['menit_terlambat'],
                'menit_pulang_cepat' => $row['menit_pulang_cepat'],
                'keterangan' => $row['keterangan'],
                'created_at' => $now,
                'updated_at' => $now,
            ], $rowsUntukUpsert);

            // Chunk per 100 baris agar aman terhadap batas SQLITE_MAX_VARIABLE_NUMBER
            foreach (array_chunk($payload, self::CHUNK_UPSERT) as $chunk) {
                Absensi::query()->upsert(
                    $chunk,
                    ['karyawan_id', 'tanggal'],
                    [
                        'import_absensi_id',
                        'pin_mesin',
                        'nama_di_mesin',
                        'merek_mesin',
                        'jam_masuk',
                        'jam_pulang',
                        'durasi_kerja_menit',
                        'log_scan',
                        'jadwal_shift_id',
                        'shift_id',
                        'pengajuan_cuti_id',
                        'konflik_cuti',
                        'status',
                        'menit_terlambat',
                        'menit_pulang_cepat',
                        'keterangan',
                        'updated_at',
                    ],
                );
            }

            if ($simpanPemetaan && $pemetaanManual !== []) {
                $this->simpanMemoriPemetaan($cocokan['matched'], $bacaan['merek_mesin'], $pengguna);
            }

            return $import;
        });

        // Bersihkan file sementara & cache token setelah berhasil commit
        Storage::disk('local')->delete($meta['path']);
        Cache::forget($this->cacheKey($pengguna->id, $token));

        return $import;
    }

    /**
     * Menggabungkan scan pulang pra-periode (H-1 dari awal file, mis. pulang pagi
     * Shift 3 atau pulang OT Shift 2 lewat tengah malam) dengan catatan `jam_masuk`
     * yang sudah tersimpan di database dari periode import sebelumnya.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function gabungkanLintasPeriodeDenganExisting(array $rows, string $periodeMulai, int $toleransi): array
    {
        $kandidatIdx = [];
        $karyawanIds = [];
        $tanggalSet = [];

        foreach ($rows as $idx => $row) {
            if ($row['tanggal'] < $periodeMulai && $row['jam_masuk'] === null && $row['jam_pulang'] !== null) {
                $kandidatIdx[] = $idx;
                $karyawanIds[] = (int) $row['karyawan_id'];
                $tanggalSet[] = (string) $row['tanggal'];
            }
        }

        if ($kandidatIdx === []) {
            return $rows;
        }

        $existingMap = [];
        Absensi::query()
            ->with('shift')
            ->whereIn('karyawan_id', array_values(array_unique($karyawanIds)))
            ->whereIn('tanggal', array_values(array_unique($tanggalSet)))
            ->whereNotNull('jam_masuk')
            ->get()
            ->each(function (Absensi $a) use (&$existingMap): void {
                $existingMap[$a->karyawan_id.'|'.$a->tanggal->toDateString()] = $a;
            });

        if ($existingMap === []) {
            return $rows;
        }

        $shiftIds = array_values(array_unique(array_filter(array_map(
            fn (int $idx): ?int => isset($rows[$idx]['shift_id']) ? (int) $rows[$idx]['shift_id'] : null,
            $kandidatIdx,
        ))));
        $shiftsById = $shiftIds !== [] ? Shift::query()->whereIn('id', $shiftIds)->get()->keyBy('id') : collect();

        foreach ($kandidatIdx as $idx) {
            $row = $rows[$idx];
            $kunci = $row['karyawan_id'].'|'.$row['tanggal'];
            /** @var Absensi|null $existing */
            $existing = $existingMap[$kunci] ?? null;

            if ($existing === null || $existing->jam_masuk === null) {
                continue;
            }

            $pulangBaru = Carbon::parse((string) $row['jam_pulang']);
            if ($existing->jam_pulang !== null && $existing->jam_pulang->greaterThan($pulangBaru)) {
                $pulangBaru = $existing->jam_pulang->copy();
            }

            if ($pulangBaru->lessThanOrEqualTo($existing->jam_masuk)) {
                continue;
            }

            if ((int) $existing->jam_masuk->diffInMinutes($pulangBaru) > 1080) {
                continue;
            }

            $logGabung = array_values(array_unique(array_merge(
                is_array($existing->log_scan) ? $existing->log_scan : [],
                is_array($row['log_scan']) ? $row['log_scan'] : [],
            )));
            sort($logGabung);

            $shiftId = $row['shift_id'] ?? $existing->shift_id;
            $shift = $shiftId !== null
                ? ($shiftsById->get((int) $shiftId) ?? $existing->shift)
                : null;
            $adaJadwal = ($row['jadwal_shift_id'] ?? $existing->jadwal_shift_id) !== null;
            $tglRowStr = (string) $row['tanggal'];
            $adalahHariKerjaBiasa = ! Carbon::parse($tglRowStr)->isWeekend()
                && ! HariLibur::query()->whereDate('tanggal', $tglRowStr)->exists();

            $evaluasi = $this->rekonsiliasi->evaluasiWaktuTerhadapShift(
                $tglRowStr,
                $existing->jam_masuk,
                $pulangBaru,
                ($adaJadwal || $adalahHariKerjaBiasa) ? $shift : null,
                $toleransi,
            );

            $rows[$idx]['jam_masuk'] = $existing->jam_masuk->format('Y-m-d H:i:s');
            $rows[$idx]['jam_pulang'] = $pulangBaru->format('Y-m-d H:i:s');
            $rows[$idx]['durasi_kerja_menit'] = $evaluasi['durasi_kerja_menit'];
            $rows[$idx]['log_scan'] = $logGabung;
            $rows[$idx]['jadwal_shift_id'] = $row['jadwal_shift_id'] ?? $existing->jadwal_shift_id;
            $rows[$idx]['shift_id'] = $shiftId;
            $rows[$idx]['status'] = $evaluasi['status']->value;
            $rows[$idx]['menit_terlambat'] = $evaluasi['menit_terlambat'];
            $rows[$idx]['menit_pulang_cepat'] = $evaluasi['menit_pulang_cepat'];
            $rows[$idx]['keterangan'] = $evaluasi['catatan_geser_jam'];
        }

        return $rows;
    }

    /**
     * Menyimpan pemetaan manual ke `pemetaan_absensi_karyawans` dan mengisi
     * `karyawans.pin_absensi` secara aman (termasuk memindahkan kepemilikan PIN
     * bila PIN bekas karyawan lama/resign dipakai ulang karyawan baru).
     *
     * @param  list<array{record: array<string, mixed>, karyawan: Karyawan, sumber_cocok: string}>  $matched
     */
    private function simpanMemoriPemetaan(array $matched, MerekMesinAbsensi $merekMesin, User $pengguna): void
    {
        $diproses = [];

        foreach ($matched as $item) {
            if ($item['sumber_cocok'] !== 'manual') {
                continue;
            }

            $karyawan = $item['karyawan'];
            $pin = isset($item['record']['pin']) && trim((string) $item['record']['pin']) !== ''
                ? trim((string) $item['record']['pin'])
                : null;
            $namaMesin = isset($item['record']['nama']) && trim((string) $item['record']['nama']) !== ''
                ? trim((string) $item['record']['nama'])
                : null;
            $namaNorm = $this->pencocok->normalisasiNama($namaMesin);

            $kunciUnik = $karyawan->id.'|'.($pin ?? '').'|'.$namaNorm;
            if (isset($diproses[$kunciUnik])) {
                continue;
            }
            $diproses[$kunciUnik] = true;

            // Jika ada PIN: bebaskan dulu dari karyawan/pemetaan lain agar tidak menabrak unique constraint
            if ($pin !== null) {
                Karyawan::query()
                    ->where('pin_absensi', $pin)
                    ->whereKeyNot($karyawan->id)
                    ->update(['pin_absensi' => null]);

                if ($karyawan->pin_absensi === null || $karyawan->pin_absensi === '') {
                    $karyawan->update(['pin_absensi' => $pin]);
                }

                PemetaanAbsensiKaryawan::query()
                    ->where('pin_mesin', $pin)
                    ->where('karyawan_id', '!=', $karyawan->id)
                    ->delete();
            }

            if ($namaNorm !== '') {
                PemetaanAbsensiKaryawan::query()
                    ->where('nama_normalisasi', $namaNorm)
                    ->where('karyawan_id', '!=', $karyawan->id)
                    ->delete();
            }

            if ($pin !== null || $namaNorm !== '') {
                PemetaanAbsensiKaryawan::query()->updateOrCreate(
                    [
                        'karyawan_id' => $karyawan->id,
                        'pin_mesin' => $pin,
                        'nama_normalisasi' => $namaNorm !== '' ? $namaNorm : null,
                    ],
                    [
                        'nama_di_mesin' => $namaMesin,
                        'merek_mesin' => $merekMesin,
                        'dibuat_oleh_id' => $pengguna->id,
                    ],
                );
            }
        }
    }

    /**
     * @return array{path: string, nama_file: string}
     */
    private function ambilMetaToken(string $token, User $pengguna): array
    {
        $meta = Cache::get($this->cacheKey($pengguna->id, $token));

        if (! is_array($meta) || ! isset($meta['path'], $meta['nama_file'])) {
            throw new RuntimeException('Sesi pratinjau file sudah kadaluarsa. Silakan unggah ulang file Excel Anda.');
        }

        if (! Storage::disk('local')->exists((string) $meta['path'])) {
            throw new RuntimeException('File sementara tidak ditemukan. Silakan unggah ulang file Excel Anda.');
        }

        return [
            'path' => (string) $meta['path'],
            'nama_file' => (string) $meta['nama_file'],
        ];
    }

    private function cacheKey(int $userId, string $token): string
    {
        return "absensi_import_tmp:{$userId}:{$token}";
    }

    private function bersihkanFileKadaluarsa(): void
    {
        $disk = Storage::disk('local');
        if (! $disk->exists(self::TMP_DIR)) {
            return;
        }

        $batas = now()->subSeconds(self::TTL_DETIK)->getTimestamp();
        foreach ($disk->files(self::TMP_DIR) as $file) {
            if ($disk->lastModified($file) < $batas) {
                $disk->delete($file);
            }
        }
    }
}
