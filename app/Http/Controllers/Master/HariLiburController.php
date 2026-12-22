<?php

namespace App\Http\Controllers\Master;

use App\Enums\SumberHariLibur;
use App\Http\Controllers\Concerns\HasPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\HariLiburRequest;
use App\Models\HariLibur;
use App\Services\Absensi\AbsensiRekonsiliasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class HariLiburController extends Controller
{
    use HasPerPage;

    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search'));

        $hariLiburs = HariLibur::query()
            ->when($search !== '', fn ($query) => $query->where(function ($sub) use ($search): void {
                $sub->where('keterangan', 'like', "%{$search}%")
                    ->orWhere('tanggal', 'like', "%{$search}%");
            }))
            ->orderByDesc('tanggal')
            ->paginate($this->resolvePerPage($request, 15))
            ->withQueryString();

        return Inertia::render('master/hari-libur', [
            'hariLiburs' => $hariLiburs,
            'filters' => ['search' => $search],
        ]);
    }

    public function store(HariLiburRequest $request, AbsensiRekonsiliasiService $rekonsiliasi): RedirectResponse
    {
        $hariLibur = HariLibur::query()->create([...$request->validated(), 'sumber' => SumberHariLibur::Perusahaan]);
        $tgl = $hariLibur->tanggal->copy();
        $rekonsiliasi->sinkronkanRentang($tgl, $tgl);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Hari libur berhasil ditambahkan.']);

        return back();
    }

    public function update(HariLiburRequest $request, HariLibur $hari_libur, AbsensiRekonsiliasiService $rekonsiliasi): RedirectResponse
    {
        $tanggalLama = $hari_libur->tanggal->copy();
        $hari_libur->update($request->validated());
        $tanggalBaru = $hari_libur->tanggal->copy();

        $rekonsiliasi->sinkronkanRentang($tanggalLama, $tanggalLama);
        if (! $tanggalBaru->isSameDay($tanggalLama)) {
            $rekonsiliasi->sinkronkanRentang($tanggalBaru, $tanggalBaru);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Hari libur berhasil diperbarui.']);

        return back();
    }

    public function destroy(HariLibur $hari_libur, AbsensiRekonsiliasiService $rekonsiliasi): RedirectResponse
    {
        $tanggal = Carbon::parse($hari_libur->tanggal);

        // Hapus seluruh baris pada tanggal kalender yang sama (termasuk bila pernah
        // ada duplikat beda format string 'Y-m-d' vs 'Y-m-d 00:00:00' di SQLite).
        HariLibur::query()
            ->whereDate('tanggal', $tanggal->toDateString())
            ->delete();

        $rekonsiliasi->sinkronkanRentang($tanggal, $tanggal);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Hari libur berhasil dihapus.']);

        return back();
    }
}
