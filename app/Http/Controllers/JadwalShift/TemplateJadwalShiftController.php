<?php

namespace App\Http\Controllers\JadwalShift;

use App\Enums\StatusKaryawan;
use App\Http\Controllers\Controller;
use App\Http\Requests\JadwalShift\StoreTemplateJadwalShiftRequest;
use App\Http\Requests\JadwalShift\TerapkanTemplateJadwalShiftRequest;
use App\Models\JadwalShift;
use App\Models\Shift;
use App\Models\TemplateJadwalShift;
use App\Models\TemplateJadwalShiftItem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TemplateJadwalShiftController extends Controller
{
    public const ROTASI_TUKAR_1_3_ACAK_2 = 'tukar_1_3_acak_2';

    public function store(StoreTemplateJadwalShiftRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $tanggal = Carbon::parse($data['tanggal'])->toDateString();

        $jadwals = JadwalShift::query()
            ->whereDate('tanggal', $tanggal)
            ->whereHas('karyawan', fn ($q) => $q->where('status', StatusKaryawan::Aktif))
            ->when(
                ! empty($data['departemen_id']),
                fn ($query) => $query->whereHas('karyawan', fn ($q) => $q->where('departemen_id', $data['departemen_id'])),
            )
            ->get(['karyawan_id', 'shift_id', 'pos_kerja_id']);

        if ($jadwals->isEmpty()) {
            throw ValidationException::withMessages([
                'tanggal' => 'Tidak ada jadwal shift karyawan aktif pada tanggal ini untuk dijadikan template.',
            ]);
        }

        $template = DB::transaction(function () use ($request, $data, $jadwals): TemplateJadwalShift {
            $template = TemplateJadwalShift::query()->create([
                'nama' => $data['nama'],
                'keterangan' => $data['keterangan'] ?? null,
                'dibuat_oleh_id' => $request->user()->id,
            ]);

            $template->items()->createMany(
                $jadwals->map(fn (JadwalShift $jadwal): array => [
                    'karyawan_id' => $jadwal->karyawan_id,
                    'shift_id' => $jadwal->shift_id,
                    'pos_kerja_id' => $jadwal->pos_kerja_id,
                ])->all(),
            );

            return $template;
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Template \"{$template->nama}\" berhasil disimpan ({$jadwals->count()} karyawan).",
        ]);

        return back();
    }

    public function terapkan(TerapkanTemplateJadwalShiftRequest $request, TemplateJadwalShift $templateJadwalShift): RedirectResponse
    {
        $data = $request->validated();
        $totalItems = $templateJadwalShift->items()->count();
        $items = $templateJadwalShift->items()
            ->whereHas('karyawan', fn ($query) => $query->where('status', StatusKaryawan::Aktif))
            ->with(['posKerja:id,nama_pos', 'karyawan:id,nama'])
            ->get(['karyawan_id', 'shift_id', 'pos_kerja_id']);

        if ($items->isEmpty()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $totalItems > 0
                    ? 'Template ini tidak memiliki karyawan aktif untuk diterapkan.'
                    : 'Template ini tidak memiliki data karyawan untuk diterapkan.',
            ]);

            return back();
        }

        $orderedShiftIds = array_values(
            Shift::query()
                ->orderBy('jam_mulai')
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all(),
        );

        $rotasi = isset($data['rotasi_shift']) && $data['rotasi_shift'] !== ''
            ? (string) $data['rotasi_shift']
            : '0';

        $hasilRotasi = $this->hitungTargetShift($items, $orderedShiftIds, $rotasi);
        $pemetaanShift = $hasilRotasi['pemetaan'];
        $terpilihShift2 = $hasilRotasi['terpilih_shift_2'];

        $awal = Carbon::parse($data['tanggal_mulai']);
        $akhir = Carbon::parse($data['tanggal_selesai']);

        DB::transaction(function () use ($items, $pemetaanShift, $awal, $akhir): void {
            for ($tanggal = $awal->copy(); $tanggal->lte($akhir); $tanggal->addDay()) {
                foreach ($items as $item) {
                    $targetShiftId = $pemetaanShift[$item->karyawan_id] ?? $item->shift_id;

                    JadwalShift::query()->updateOrCreate(
                        ['karyawan_id' => $item->karyawan_id, 'tanggal' => $tanggal->toDateString()],
                        [
                            'shift_id' => $targetShiftId,
                            'pos_kerja_id' => $item->pos_kerja_id,
                        ],
                    );
                }
            }
        });

        $jumlahHari = $awal->diffInDays($akhir) + 1;
        $jumlahDilewati = $totalItems - $items->count();
        $pesan = "Template \"{$templateJadwalShift->nama}\" berhasil diterapkan untuk {$items->count()} karyawan selama {$jumlahHari} hari.";

        if ($jumlahDilewati > 0) {
            $pesan .= " ({$jumlahDilewati} karyawan nonaktif dilewati.)";
        }

        if ($rotasi === self::ROTASI_TUKAR_1_3_ACAK_2) {
            if ($terpilihShift2 !== []) {
                $daftarNama = implode(', ', $terpilihShift2);
                $pesan .= ' Shift 2 acak ('.count($terpilihShift2)." org): {$daftarNama}.";
            } else {
                $pesan .= ' Tidak ada kandidat Shift 1 pada pos Buffing 1, Buffing 2, atau Final untuk Shift 2.';
            }
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $pesan,
        ]);

        return redirect()->route('jadwal-shift.index', [
            'bulan' => $awal->month,
            'tahun' => $awal->year,
        ]);
    }

    public function destroy(TemplateJadwalShift $templateJadwalShift): RedirectResponse
    {
        $templateJadwalShift->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Template jadwal shift berhasil dihapus.']);

        return back();
    }

    /**
     * Hitung pemetaan target shift per karyawan sekali sebelum diterapkan ke rentang tanggal.
     *
     * @param  Collection<int, TemplateJadwalShiftItem>  $items
     * @param  list<int>  $orderedShiftIds
     * @return array{pemetaan: array<int, int>, terpilih_shift_2: list<string>}
     */
    private function hitungTargetShift(Collection $items, array $orderedShiftIds, string $rotasi): array
    {
        $shiftCount = count($orderedShiftIds);

        if ($rotasi === self::ROTASI_TUKAR_1_3_ACAK_2 && $shiftCount >= 3) {
            return $this->hitungRotasiTukar13Acak2($items, $orderedShiftIds);
        }

        $offset = (int) $rotasi;
        $pemetaan = [];

        foreach ($items as $item) {
            $targetShiftId = $item->shift_id;

            if ($offset > 0 && $shiftCount > 1) {
                $index = array_search($item->shift_id, $orderedShiftIds, true);

                if ($index !== false) {
                    $targetShiftId = $orderedShiftIds[($index + $offset) % $shiftCount];
                }
            }

            $pemetaan[$item->karyawan_id] = $targetShiftId;
        }

        return [
            'pemetaan' => $pemetaan,
            'terpilih_shift_2' => [],
        ];
    }

    /**
     * Rotasi khusus:
     * - Shift 1 (index 0) -> Shift 3 (index 2), kecuali maksimal 3 orang yang diambil acak
     *   ke Shift 2 (masing-masing 1 orang dari pos Buffing 1, Buffing 2, dan Final)
     * - Shift 2 (index 1) sebelumnya -> Shift 3 (index 2)
     * - Shift 3 (index 2) -> Shift 1 (index 0)
     *
     * @param  Collection<int, TemplateJadwalShiftItem>  $items
     * @param  list<int>  $orderedShiftIds
     * @return array{pemetaan: array<int, int>, terpilih_shift_2: list<string>}
     */
    private function hitungRotasiTukar13Acak2(Collection $items, array $orderedShiftIds): array
    {
        $shift1Id = $orderedShiftIds[0];
        $shift2Id = $orderedShiftIds[1];
        $shift3Id = $orderedShiftIds[2];

        /** @var array<string, list<TemplateJadwalShiftItem>> $kandidatPerKategori */
        $kandidatPerKategori = [
            'buffing_1' => [],
            'buffing_2' => [],
            'final' => [],
        ];

        foreach ($items as $item) {
            if ($item->shift_id !== $shift1Id) {
                continue;
            }

            $kategori = $this->kategoriPosRotasiShift2($item->posKerja?->nama_pos);

            if ($kategori !== null) {
                $kandidatPerKategori[$kategori][] = $item;
            }
        }

        $terpilihShift2Ids = [];
        $namaTerpilihShift2 = [];

        foreach ($kandidatPerKategori as $kandidat) {
            if ($kandidat === []) {
                continue;
            }

            $terpilih = $kandidat[random_int(0, count($kandidat) - 1)];
            $terpilihShift2Ids[] = $terpilih->karyawan_id;

            if ($terpilih->karyawan !== null) {
                $namaTerpilihShift2[] = $terpilih->karyawan->nama;
            }
        }

        $pemetaan = [];

        foreach ($items as $item) {
            if ($item->shift_id === $shift1Id) {
                $pemetaan[$item->karyawan_id] = in_array($item->karyawan_id, $terpilihShift2Ids, true)
                    ? $shift2Id
                    : $shift3Id;
            } elseif ($item->shift_id === $shift2Id) {
                $pemetaan[$item->karyawan_id] = $shift3Id;
            } elseif ($item->shift_id === $shift3Id) {
                $pemetaan[$item->karyawan_id] = $shift1Id;
            } else {
                $pemetaan[$item->karyawan_id] = $item->shift_id;
            }
        }

        return [
            'pemetaan' => $pemetaan,
            'terpilih_shift_2' => $namaTerpilihShift2,
        ];
    }

    private function kategoriPosRotasiShift2(?string $namaPos): ?string
    {
        if ($namaPos === null) {
            return null;
        }

        $trimmed = trim($namaPos);

        if (preg_match('/^(?:buf\.?\s*1|buffing\.?\s*1)\b/i', $trimmed) === 1) {
            return 'buffing_1';
        }

        if (preg_match('/^(?:buf\.?\s*2|buffing\.?\s*2)\b/i', $trimmed) === 1) {
            return 'buffing_2';
        }

        if (preg_match('/^final\b/i', $trimmed) === 1) {
            return 'final';
        }

        return null;
    }
}
