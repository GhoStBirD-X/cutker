<?php

namespace App\Http\Controllers\JadwalShift;

use App\Http\Controllers\Controller;
use App\Http\Requests\JadwalShift\StoreLemburRequest;
use App\Http\Requests\JadwalShift\UpdateLemburEntryRequest;
use App\Models\Lembur;
use App\Services\LemburService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class LemburController extends Controller
{
    public function __construct(public LemburService $lemburService) {}

    public function store(StoreLemburRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $tanggal = Carbon::parse($data['tanggal'])->toDateString();

        /** @var list<int> $karyawanIds */
        $karyawanIds = isset($data['karyawan_ids'])
            ? array_values(array_unique(array_map('intval', $data['karyawan_ids'])))
            : [(int) $data['karyawan_id']];

        $semuaPeringatan = [];

        DB::transaction(function () use ($karyawanIds, $data, $tanggal, &$semuaPeringatan): void {
            foreach ($karyawanIds as $karyawanId) {
                $peringatan = $this->lemburService->evaluasiPeringatanBatas(
                    $karyawanId,
                    $tanggal,
                    (float) $data['jam_lembur'],
                );

                if ($peringatan !== []) {
                    $semuaPeringatan = array_merge($semuaPeringatan, $peringatan);
                }

                Lembur::query()->create([
                    'karyawan_id' => $karyawanId,
                    'tanggal' => $tanggal,
                    'shift_id' => $data['shift_id'],
                    'pos_kerja_id' => $data['pos_kerja_id'] ?? null,
                    'jam_lembur' => $data['jam_lembur'],
                    'catatan' => $data['catatan'] ?? null,
                ]);
            }
        });

        $jumlah = count($karyawanIds);
        $pesanDasar = $jumlah > 1
            ? "Penugasan OT berhasil ditambahkan untuk {$jumlah} karyawan."
            : 'Penugasan OT berhasil ditambahkan.';

        $peringatanUnik = array_values(array_unique($semuaPeringatan));

        if ($peringatanUnik !== []) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => $pesanDasar.' Peringatan: '.implode('; ', $peringatanUnik).'.',
            ]);
        } else {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => $pesanDasar,
            ]);
        }

        return back();
    }

    public function update(UpdateLemburEntryRequest $request, Lembur $lembur): RedirectResponse
    {
        $data = $request->validated();

        $lembur->update([
            'shift_id' => $data['shift_id'],
            'pos_kerja_id' => $data['pos_kerja_id'] ?? null,
            'jam_lembur' => $data['jam_lembur'],
            'catatan' => $data['catatan'] ?? null,
        ]);

        $peringatan = $this->lemburService->evaluasiPeringatanBatas(
            $lembur->karyawan_id,
            $lembur->tanggal,
            (float) $data['jam_lembur'],
            $lembur->id,
        );

        if ($peringatan !== []) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'Penugasan OT diperbarui. Peringatan: '.implode('; ', $peringatan).'.',
            ]);
        } else {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => 'Penugasan OT berhasil diperbarui.',
            ]);
        }

        return back();
    }

    public function destroy(Lembur $lembur): RedirectResponse
    {
        $lembur->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Penugasan OT berhasil dihapus.',
        ]);

        return back();
    }

    public function destroyMassal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lembur_ids' => ['required', 'array', 'min:1'],
            'lembur_ids.*' => ['integer', 'exists:lemburs,id'],
        ]);

        /** @var list<int> $ids */
        $ids = array_values(array_unique(array_map('intval', $data['lembur_ids'])));
        $jumlah = Lembur::query()->whereIn('id', $ids)->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$jumlah} penugasan OT berhasil dihapus.",
        ]);

        return back();
    }
}
