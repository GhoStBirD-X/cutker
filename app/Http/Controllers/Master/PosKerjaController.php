<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Concerns\HasPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\PosKerjaRequest;
use App\Models\PosKerja;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function destroy(PosKerja $posKerja): RedirectResponse
    {
        if ($posKerja->jadwalShifts()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Pos kerja tidak bisa dihapus karena masih dipakai di jadwal.']);

            return back();
        }

        $posKerja->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pos kerja berhasil dihapus.']);

        return back();
    }
}
