<?php

namespace App\Http\Controllers\Absensi;

use App\Enums\MerekMesinAbsensi;
use App\Exports\ContohFormatAbsensiExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Absensi\PratinjauAbsensiRequest;
use App\Http\Requests\Absensi\SimpanImportAbsensiRequest;
use App\Http\Requests\Absensi\UlangPratinjauAbsensiRequest;
use App\Models\ImportAbsensi;
use App\Models\PemetaanAbsensiKaryawan;
use App\Models\User;
use App\Services\Absensi\AbsensiImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImportAbsensiController extends Controller
{
    public function __construct(
        protected AbsensiImportService $importService,
    ) {}

    public function pratinjau(PratinjauAbsensiRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $token = $this->importService->simpanFileSementara($request->file('file'), $user);
            $pratinjau = $this->importService->buatPratinjauDariToken($token, $user, [
                'merek_mesin' => $request->string('merek_mesin')->toString() ?: 'auto',
            ]);

            return response()->json($pratinjau);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function ulangPratinjau(UlangPratinjauAbsensiRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        try {
            $pratinjau = $this->importService->buatPratinjauDariToken(
                (string) $data['token'],
                $user,
                $this->ekstrakOpsi($data),
            );

            return response()->json($pratinjau);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function simpan(SimpanImportAbsensiRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        try {
            $import = $this->importService->simpanDariToken(
                (string) $data['token'],
                $user,
                [
                    ...$this->ekstrakOpsi($data),
                    'simpan_pemetaan' => (bool) ($data['simpan_pemetaan'] ?? true),
                    'catatan' => $data['catatan'] ?? null,
                ],
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['import' => $e->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$import->jumlah_tersimpan} data absensi dari {$import->merek_mesin->label()} berhasil disimpan.",
        ]);

        return to_route('absensi.index');
    }

    public function destroy(ImportAbsensi $importAbsensi): RedirectResponse
    {
        $jumlah = DB::transaction(function () use ($importAbsensi): int {
            $count = $importAbsensi->absensis()->count();
            $importAbsensi->absensis()->delete();
            $importAbsensi->delete();

            return $count;
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Riwayat import beserta {$jumlah} baris absensi terkait berhasil dihapus.",
        ]);

        return back();
    }

    public function hapusPemetaan(PemetaanAbsensiKaryawan $pemetaanAbsensiKaryawan): RedirectResponse
    {
        $pemetaanAbsensiKaryawan->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Memori pemetaan nama/PIN mesin berhasil dihapus.',
        ]);

        return back();
    }

    public function contohTemplate(string $merek): BinaryFileResponse
    {
        $enum = MerekMesinAbsensi::tryFrom($merek);
        abort_if($enum === null, 404);

        return Excel::download(
            new ContohFormatAbsensiExport($enum),
            "contoh-absensi-{$enum->value}.xlsx",
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function ekstrakOpsi(array $data): array
    {
        return [
            'sheet_index' => isset($data['sheet_index']) ? (int) $data['sheet_index'] : null,
            'header_row' => isset($data['header_row']) ? (int) $data['header_row'] : null,
            'merek_mesin' => isset($data['merek_mesin']) ? (string) $data['merek_mesin'] : 'auto',
            'format_laporan' => isset($data['format_laporan']) ? (string) $data['format_laporan'] : 'auto',
            'urutan_tanggal' => isset($data['urutan_tanggal']) ? (string) $data['urutan_tanggal'] : null,
            'peta_kolom' => isset($data['peta_kolom']) && is_array($data['peta_kolom']) ? $data['peta_kolom'] : null,
            'toleransi_terlambat_menit' => isset($data['toleransi_terlambat_menit']) ? (int) $data['toleransi_terlambat_menit'] : 0,
            'pemetaan_manual' => isset($data['pemetaan_manual']) && is_array($data['pemetaan_manual']) ? $data['pemetaan_manual'] : [],
            'sertakan_alpha_dan_cuti' => array_key_exists('sertakan_alpha_dan_cuti', $data) ? (bool) $data['sertakan_alpha_dan_cuti'] : true,
        ];
    }
}
