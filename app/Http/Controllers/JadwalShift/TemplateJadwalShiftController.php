<?php

namespace App\Http\Controllers\JadwalShift;

use App\Http\Controllers\Controller;
use App\Http\Requests\JadwalShift\StoreTemplateJadwalShiftRequest;
use App\Http\Requests\JadwalShift\TerapkanTemplateJadwalShiftRequest;
use App\Models\JadwalShift;
use App\Models\Shift;
use App\Models\TemplateJadwalShift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TemplateJadwalShiftController extends Controller
{
    public function store(StoreTemplateJadwalShiftRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $tanggal = Carbon::parse($data['tanggal'])->toDateString();

        $jadwals = JadwalShift::query()
            ->whereDate('tanggal', $tanggal)
            ->when(
                ! empty($data['departemen_id']),
                fn ($query) => $query->whereHas('karyawan', fn ($q) => $q->where('departemen_id', $data['departemen_id'])),
            )
            ->get(['karyawan_id', 'shift_id', 'pos_kerja_id']);

        if ($jadwals->isEmpty()) {
            throw ValidationException::withMessages([
                'tanggal' => 'Tidak ada jadwal shift pada tanggal ini untuk dijadikan template.',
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
        $items = $templateJadwalShift->items()->get(['karyawan_id', 'shift_id', 'pos_kerja_id']);

        if ($items->isEmpty()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Template ini tidak memiliki data karyawan untuk diterapkan.',
            ]);

            return back();
        }

        $orderedShiftIds = Shift::query()->orderBy('jam_mulai')->pluck('id')->values()->all();
        $shiftCount = count($orderedShiftIds);
        $rotasi = (int) ($data['rotasi_shift'] ?? 0);

        $awal = Carbon::parse($data['tanggal_mulai']);
        $akhir = Carbon::parse($data['tanggal_selesai']);

        DB::transaction(function () use ($items, $orderedShiftIds, $shiftCount, $rotasi, $awal, $akhir): void {
            for ($tanggal = $awal->copy(); $tanggal->lte($akhir); $tanggal->addDay()) {
                foreach ($items as $item) {
                    $targetShiftId = $item->shift_id;

                    if ($rotasi > 0 && $shiftCount > 1) {
                        $index = array_search($item->shift_id, $orderedShiftIds, true);

                        if ($index !== false) {
                            $targetShiftId = $orderedShiftIds[($index + $rotasi) % $shiftCount];
                        }
                    }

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
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Template \"{$templateJadwalShift->nama}\" berhasil diterapkan untuk {$items->count()} karyawan selama {$jumlahHari} hari.",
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
}
