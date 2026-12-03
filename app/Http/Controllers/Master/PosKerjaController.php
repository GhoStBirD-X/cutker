<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Concerns\HasPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\PosKerjaRequest;
use App\Models\PosKerja;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PosKerjaController extends Controller
{
    use HasPerPage;

    public function index(Request $request): Response
    {
        $search = (string) $request->string('search');

        $posKerjas = PosKerja::query()
            ->withCount('jadwalShifts')
            ->when(
                $search,
                fn ($query) => $query
                    ->where('nama_pos', 'like', "%{$search}%")
                    ->orWhere('keterangan', 'like', "%{$search}%"),
            )
            ->urut()
            ->paginate($this->resolvePerPage($request))
            ->withQueryString();

        return Inertia::render('master/pos-kerja', [
            'posKerjas' => $posKerjas,
            'filters' => ['search' => $search],
        ]);
    }

    public function store(PosKerjaRequest $request): RedirectResponse
    {
        $data = $request->validated();

        if (! isset($data['urutan'])) {
            $data['urutan'] = (int) PosKerja::query()->max('urutan') + 1;
        }

        PosKerja::query()->create($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pos kerja berhasil ditambahkan.']);

        return back();
    }

    public function update(PosKerjaRequest $request, PosKerja $posKerja): RedirectResponse
    {
        $data = $request->validated();

        if (! array_key_exists('urutan', $data) || $data['urutan'] === null) {
            unset($data['urutan']);
        }

        $posKerja->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pos kerja berhasil diperbarui.']);

        return back();
    }

    public function reorder(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct', 'exists:pos_kerjas,id'],
        ]);

        /** @var list<int> $orderedSubset */
        $orderedSubset = array_map('intval', $data['ids']);
        $subsetLookup = array_flip($orderedSubset);

        DB::transaction(function () use ($orderedSubset, $subsetLookup): void {
            /** @var list<int> $allIds */
            $allIds = PosKerja::query()->urut()->pluck('id')->map(fn ($id): int => (int) $id)->all();

            $subsetIndex = 0;
            $finalIds = [];

            foreach ($allIds as $id) {
                if (isset($subsetLookup[$id])) {
                    $finalIds[] = $orderedSubset[$subsetIndex++];
                } else {
                    $finalIds[] = $id;
                }
            }

            foreach ($finalIds as $urutan => $id) {
                PosKerja::query()->whereKey($id)->update(['urutan' => $urutan + 1]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Urutan pos kerja berhasil diperbarui.']);

        return back();
    }

    public function destroy(PosKerja $posKerja): RedirectResponse
    {
        if ($posKerja->jadwalShifts()->exists() || $posKerja->lemburs()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Pos kerja tidak bisa dihapus karena masih dipakai di jadwal atau lembur.']);

            return back();
        }

        $posKerja->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pos kerja berhasil dihapus.']);

        return back();
    }
}
