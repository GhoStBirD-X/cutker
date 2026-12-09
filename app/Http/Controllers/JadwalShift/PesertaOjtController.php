<?php

namespace App\Http\Controllers\JadwalShift;

use App\Http\Controllers\Controller;
use App\Http\Requests\JadwalShift\StorePesertaOjtRequest;
use App\Http\Requests\JadwalShift\UpdatePesertaOjtRequest;
use App\Models\PesertaOjt;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class PesertaOjtController extends Controller
{
    public function store(StorePesertaOjtRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $simbol = array_key_exists('simbol', $data) && $data['simbol'] !== null && trim($data['simbol']) !== ''
            ? trim($data['simbol'])
            : null;

        $peserta = PesertaOjt::query()->create([
            'nama' => trim($data['nama']),
            'simbol' => array_key_exists('simbol', $data) ? $simbol : '(OJT)',
            'departemen_id' => $data['departemen_id'] ?? null,
            'tanggal_mulai' => $data['tanggal_mulai'],
            'tanggal_selesai' => $data['tanggal_selesai'],
            'aktif' => true,
            'catatan' => isset($data['catatan']) && trim($data['catatan']) !== '' ? trim($data['catatan']) : null,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Peserta OJT \"{$peserta->nama}\" berhasil ditambahkan.",
        ]);

        return back();
    }

    public function update(UpdatePesertaOjtRequest $request, PesertaOjt $pesertaOjt): RedirectResponse
    {
        $data = $request->validated();

        if (array_key_exists('nama', $data)) {
            $data['nama'] = trim($data['nama']);
        }

        if (array_key_exists('simbol', $data)) {
            $data['simbol'] = $data['simbol'] !== null && trim($data['simbol']) !== ''
                ? trim($data['simbol'])
                : null;
        }

        if (array_key_exists('catatan', $data)) {
            $data['catatan'] = $data['catatan'] !== null && trim($data['catatan']) !== ''
                ? trim($data['catatan'])
                : null;
        }

        $pesertaOjt->update($data);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Data peserta OJT \"{$pesertaOjt->nama}\" berhasil diperbarui.",
        ]);

        return back();
    }

    public function destroy(PesertaOjt $pesertaOjt): RedirectResponse
    {
        $nama = $pesertaOjt->nama;
        $pesertaOjt->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Peserta OJT \"{$nama}\" beserta jadwal shift-nya berhasil dihapus.",
        ]);

        return back();
    }
}
