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
    public const ROTASI_TUKAR_1_3_PILIH_2 = 'tukar_1_3_pilih_2';

    /**
     * Alias lama untuk kompatibilitas backward; perilakunya mengikuti
     * ROTASI_TUKAR_1_3_PILIH_2 (tanpa acak).
     */
    public const ROTASI_TUKAR_1_3_ACAK_2 = 'tukar_1_3_acak_2';

    public function store(StoreTemplateJadwalShiftRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $tanggal = Carbon::parse($data['tanggal'])->toDateString();

        $jadwals = JadwalShift::query()
            ->whereDate('tanggal', $tanggal)
            ->where(fn ($q) => $q
                ->whereHas('karyawan', fn ($sub) => $sub->where('status', StatusKaryawan::Aktif))
                ->orWhereHas('pesertaOjt', fn ($sub) => $sub->aktif()),
            )
            ->when(
                ! empty($data['departemen_id']),
                fn ($query) => $query->where(fn ($q) => $q
                    ->whereHas('karyawan', fn ($sub) => $sub->where('departemen_id', $data['departemen_id']))
                    ->orWhereHas('pesertaOjt', fn ($sub) => $sub->where('departemen_id', $data['departemen_id'])),
                ),
            )
            ->get(['karyawan_id', 'peserta_ojt_id', 'shift_id', 'pos_kerja_id']);

        if ($jadwals->isEmpty()) {
            throw ValidationException::withMessages([
                'tanggal' => 'Tidak ada jadwal shift peserta aktif pada tanggal ini untuk dijadikan template.',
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
                    'peserta_ojt_id' => $jadwal->peserta_ojt_id,
                    'shift_id' => $jadwal->shift_id,
                    'pos_kerja_id' => $jadwal->pos_kerja_id,
                ])->all(),
            );

            return $template;
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Template \"{$template->nama}\" berhasil disimpan ({$jadwals->count()} orang).",
        ]);

        return back();
    }

    public function terapkan(TerapkanTemplateJadwalShiftRequest $request, TemplateJadwalShift $templateJadwalShift): RedirectResponse
    {
        $data = $request->validated();
        $totalItems = $templateJadwalShift->items()->count();
        $items = $templateJadwalShift->items()
            ->where(fn ($q) => $q
                ->whereHas('karyawan', fn ($sub) => $sub->where('status', StatusKaryawan::Aktif))
                ->orWhereHas('pesertaOjt', fn ($sub) => $sub->aktif()),
            )
            ->with(['posKerja:id,nama_pos', 'karyawan:id,nama', 'pesertaOjt:id,nama'])
            ->get(['id', 'karyawan_id', 'peserta_ojt_id', 'shift_id', 'pos_kerja_id']);

        if ($items->isEmpty()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $totalItems > 0
                    ? 'Template ini tidak memiliki karyawan atau peserta OJT aktif untuk diterapkan.'
                    : 'Template ini tidak memiliki data peserta untuk diterapkan.',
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

        /** @var list<int> $shift2ItemIds */
        $shift2ItemIds = array_values(array_unique(array_map('intval', $data['shift_2_item_ids'] ?? [])));

        $hasilRotasi = $this->hitungTargetShift($items, $orderedShiftIds, $rotasi, $shift2ItemIds);
        $pemetaanShift = $hasilRotasi['pemetaan'];
        $terpilihShift2 = $hasilRotasi['terpilih_shift_2'];

        $awal = Carbon::parse($data['tanggal_mulai']);
        $akhir = Carbon::parse($data['tanggal_selesai']);

        DB::transaction(function () use ($items, $pemetaanShift, $awal, $akhir): void {
            for ($tanggal = $awal->copy(); $tanggal->lte($akhir); $tanggal->addDay()) {
                foreach ($items as $item) {
                    $targetShiftId = $pemetaanShift[$item->id] ?? $item->shift_id;
                    $kunciPeserta = $item->karyawan_id !== null
                        ? ['karyawan_id' => $item->karyawan_id, 'tanggal' => $tanggal->toDateString()]
                        : ['peserta_ojt_id' => $item->peserta_ojt_id, 'tanggal' => $tanggal->toDateString()];

                    JadwalShift::query()->updateOrCreate(
                        $kunciPeserta,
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
        $pesan = "Template \"{$templateJadwalShift->nama}\" berhasil diterapkan untuk {$items->count()} orang selama {$jumlahHari} hari.";

        if ($jumlahDilewati > 0) {
            $pesan .= " ({$jumlahDilewati} peserta nonaktif/selesai OJT dilewati.)";
        }

        if ($this->isRotasiTukar13($rotasi)) {
            if ($terpilihShift2 !== []) {
                $daftarNama = implode(', ', $terpilihShift2);
                $pesan .= ' Dipindahkan ke Shift 2 ('.count($terpilihShift2)." org): {$daftarNama}.";
            } else {
                $pesan .= ' Rotasi tukar Shift 1 ↔ 3 tanpa pemilihan Shift 2.';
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

    private function isRotasiTukar13(string $rotasi): bool
    {
        return in_array($rotasi, [
            self::ROTASI_TUKAR_1_3_PILIH_2,
            self::ROTASI_TUKAR_1_3_ACAK_2,
        ], true);
    }

    /**
     * Hitung pemetaan target shift per item template sekali sebelum diterapkan ke rentang tanggal.
     *
     * @param  Collection<int, TemplateJadwalShiftItem>  $items
     * @param  list<int>  $orderedShiftIds
     * @param  list<int>  $shift2ItemIds
     * @return array{pemetaan: array<int, int>, terpilih_shift_2: list<string>}
     */
    private function hitungTargetShift(Collection $items, array $orderedShiftIds, string $rotasi, array $shift2ItemIds): array
    {
        $shiftCount = count($orderedShiftIds);

        if ($this->isRotasiTukar13($rotasi) && $shiftCount >= 3) {
            return $this->hitungRotasiTukar13Pilih2($items, $orderedShiftIds, $shift2ItemIds);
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

            $pemetaan[$item->id] = $targetShiftId;
        }

        return [
            'pemetaan' => $pemetaan,
            'terpilih_shift_2' => [],
        ];
    }

    /**
     * Rotasi tukar Shift 1 ↔ 3 dengan pilihan manual Shift 2:
     * - Shift 1 (index 0) -> Shift 2 (index 1) jika item dipilih di $shift2ItemIds,
     *   selain itu -> Shift 3 (index 2). Jika tidak ada yang dipilih, seluruh Shift 1 -> Shift 3.
     * - Shift 2 (index 1) sebelumnya -> Shift 3 (index 2)
     * - Shift 3 (index 2) -> Shift 1 (index 0)
     *
     * @param  Collection<int, TemplateJadwalShiftItem>  $items
     * @param  list<int>  $orderedShiftIds
     * @param  list<int>  $shift2ItemIds
     * @return array{pemetaan: array<int, int>, terpilih_shift_2: list<string>}
     */
    private function hitungRotasiTukar13Pilih2(Collection $items, array $orderedShiftIds, array $shift2ItemIds): array
    {
        $shift1Id = $orderedShiftIds[0];
        $shift2Id = $orderedShiftIds[1];
        $shift3Id = $orderedShiftIds[2];

        $pemetaan = [];
        $namaTerpilihShift2 = [];

        foreach ($items as $item) {
            if ($item->shift_id === $shift1Id) {
                if (in_array($item->id, $shift2ItemIds, true)) {
                    $pemetaan[$item->id] = $shift2Id;
                    $nama = $item->karyawan->nama ?? $item->pesertaOjt?->nama;

                    if ($nama !== null) {
                        $namaTerpilihShift2[] = $nama;
                    }
                } else {
                    $pemetaan[$item->id] = $shift3Id;
                }
            } elseif ($item->shift_id === $shift2Id) {
                $pemetaan[$item->id] = $shift3Id;
            } elseif ($item->shift_id === $shift3Id) {
                $pemetaan[$item->id] = $shift1Id;
            } else {
                $pemetaan[$item->id] = $item->shift_id;
            }
        }

        return [
            'pemetaan' => $pemetaan,
            'terpilih_shift_2' => $namaTerpilihShift2,
        ];
    }
}
