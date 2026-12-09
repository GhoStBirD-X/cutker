<?php

namespace App\Http\Controllers\WhatsApp;

use App\Enums\StatusAntrianWhatsapp;
use App\Http\Controllers\Concerns\HasPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\WhatsApp\UpdateAntrianWhatsappRequest;
use App\Models\AntrianWhatsapp;
use App\Models\Karyawan;
use App\Services\AntrianWhatsappService;
use App\Services\TemplatePesanWhatsappService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AntrianWhatsappController extends Controller
{
    use HasPerPage;

    public function __construct(
        public AntrianWhatsappService $antrianWhatsappService,
        public TemplatePesanWhatsappService $templatePesanWhatsappService,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        $penerimaByNomor = $this->petaPenerimaByNomor();

        $query = AntrianWhatsapp::query()
            ->when(
                $filters['status'] === 'belum_terkirim',
                fn ($q) => $q->whereIn('status', [StatusAntrianWhatsapp::Pending, StatusAntrianWhatsapp::Gagal]),
            )
            ->when(
                $filters['status'] !== null && $filters['status'] !== 'belum_terkirim',
                fn ($q) => $q->where('status', $filters['status']),
            )
            ->when($filters['dari'], fn ($q) => $q->whereDate('created_at', '>=', $filters['dari']))
            ->when($filters['sampai'], fn ($q) => $q->whereDate('created_at', '<=', $filters['sampai']))
            ->when($filters['search'], function ($q, string $search) use ($penerimaByNomor): void {
                $needle = mb_strtolower($search);
                $nomorCocok = [];

                foreach ($penerimaByNomor as $nomor => $info) {
                    if (str_contains(mb_strtolower($info['nama']), $needle)) {
                        $nomorCocok[] = $nomor;
                    }
                }

                $q->where(function ($sub) use ($search, $nomorCocok): void {
                    $sub->where('nomor', 'like', "%{$search}%")
                        ->orWhere('pesan', 'like', "%{$search}%")
                        ->orWhere('error_terakhir', 'like', "%{$search}%");

                    if ($nomorCocok !== []) {
                        $sub->orWhereIn('nomor', $nomorCocok);
                    }
                });
            });

        $antrians = $query
            ->latest('id')
            ->paginate($this->resolvePerPage($request, 15))
            ->withQueryString()
            ->through(function (AntrianWhatsapp $item) use ($penerimaByNomor): array {
                $penerima = $penerimaByNomor[$item->nomor] ?? null;

                return [
                    'id' => $item->id,
                    'nomor' => $item->nomor,
                    'pesan' => $item->pesan,
                    'status' => $item->status->value,
                    'status_label' => $item->status->label(),
                    'percobaan' => $item->percobaan,
                    'error_terakhir' => $item->error_terakhir,
                    'terkirim_pada' => $item->terkirim_pada?->toIso8601String(),
                    'created_at' => $item->created_at?->toIso8601String(),
                    'updated_at' => $item->updated_at?->toIso8601String(),
                    'penerima' => $penerima,
                ];
            });

        $statusCounts = AntrianWhatsapp::query()
            ->selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');

        $pending = (int) ($statusCounts[StatusAntrianWhatsapp::Pending->value] ?? 0);
        $gagal = (int) ($statusCounts[StatusAntrianWhatsapp::Gagal->value] ?? 0);
        $terkirim = (int) ($statusCounts[StatusAntrianWhatsapp::Terkirim->value] ?? 0);

        $whatsappEnabled = (bool) config('services.evolution.enabled');

        return Inertia::render('antrian-whatsapp/index', [
            'antrians' => $antrians,
            'summary' => [
                'total' => $pending + $gagal + $terkirim,
                'belum_terkirim' => $pending + $gagal,
                'pending' => $pending,
                'gagal' => $gagal,
                'terkirim' => $terkirim,
            ],
            'whatsappStatus' => [
                'enabled' => $whatsappEnabled,
                'connected' => $whatsappEnabled ? $this->antrianWhatsappService->terhubung() : false,
                'instance' => (string) config('services.evolution.instance'),
                'maksimal_percobaan' => AntrianWhatsappService::MAKSIMAL_PERCOBAAN,
            ],
            'templates' => $this->templatePesanWhatsappService->semuaUntukUi(),
            'filters' => $filters,
        ]);
    }

    public function update(UpdateAntrianWhatsappRequest $request, AntrianWhatsapp $antrianWhatsapp): RedirectResponse
    {
        if ($antrianWhatsapp->status === StatusAntrianWhatsapp::Terkirim) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Pesan yang sudah terkirim tidak dapat diedit.',
            ]);

            return back();
        }

        $data = $request->validated();
        $payload = [
            'pesan' => trim($data['pesan']),
        ];

        if (array_key_exists('nomor', $data)) {
            $nomor = $this->antrianWhatsappService->keNomorInternasional((string) $data['nomor']);

            if ($nomor !== '') {
                $payload['nomor'] = $nomor;
            }
        }

        $antrianWhatsapp->update($payload);

        if (! empty($data['kirim_sekarang'])) {
            if (! config('services.evolution.enabled')) {
                Inertia::flash('toast', [
                    'type' => 'warning',
                    'message' => 'Pesan disimpan, tetapi notifikasi WhatsApp sedang dimatikan (NOTIFIKASI_WHATSAPP=false).',
                ]);

                return back();
            }

            $error = $this->antrianWhatsappService->kirimUlangItem($antrianWhatsapp);

            if ($error === null) {
                Inertia::flash('toast', [
                    'type' => 'success',
                    'message' => "Pesan diperbarui dan berhasil dikirim ke {$antrianWhatsapp->nomor}.",
                ]);
            } else {
                Inertia::flash('toast', [
                    'type' => 'error',
                    'message' => "Pesan diperbarui, tetapi gagal dikirim ke {$antrianWhatsapp->nomor}: {$error}",
                ]);
            }

            return back();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Isi pesan WhatsApp berhasil diperbarui.',
        ]);

        return back();
    }

    public function kirimUlang(AntrianWhatsapp $antrianWhatsapp): RedirectResponse
    {
        if (! config('services.evolution.enabled')) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Notifikasi WhatsApp sedang dimatikan (NOTIFIKASI_WHATSAPP=false).',
            ]);

            return back();
        }

        if ($antrianWhatsapp->status === StatusAntrianWhatsapp::Terkirim) {
            Inertia::flash('toast', [
                'type' => 'info',
                'message' => 'Pesan ini sudah berstatus terkirim.',
            ]);

            return back();
        }

        $error = $this->antrianWhatsappService->kirimUlangItem($antrianWhatsapp);

        if ($error === null) {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => "Pesan WhatsApp ke {$antrianWhatsapp->nomor} berhasil dikirim ulang.",
            ]);
        } else {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => "Gagal mengirim ulang ke {$antrianWhatsapp->nomor}: {$error}",
            ]);
        }

        return back();
    }

    public function antrekanUlangGagal(): RedirectResponse
    {
        $jumlah = AntrianWhatsapp::query()
            ->where('status', StatusAntrianWhatsapp::Gagal)
            ->update([
                'status' => StatusAntrianWhatsapp::Pending,
                'percobaan' => 0,
            ]);

        if ($jumlah === 0) {
            Inertia::flash('toast', [
                'type' => 'info',
                'message' => 'Tidak ada pesan gagal untuk diantrekan ulang.',
            ]);

            return back();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "{$jumlah} pesan gagal dimasukkan kembali ke antrian dan akan dikirim otomatis oleh scheduler.",
        ]);

        return back();
    }

    public function destroy(AntrianWhatsapp $antrianWhatsapp): RedirectResponse
    {
        if ($antrianWhatsapp->status === StatusAntrianWhatsapp::Terkirim) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Pesan yang sudah terkirim tidak dapat dihapus.',
            ]);

            return back();
        }

        $antrianWhatsapp->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Pesan dari antrian WhatsApp berhasil dihapus.',
        ]);

        return back();
    }

    /**
     * @return array{status: string|null, search: string|null, dari: string|null, sampai: string|null}
     */
    protected function filters(Request $request): array
    {
        $status = $request->string('status')->toString() ?: null;
        $validStatuses = array_merge(
            array_map(fn (StatusAntrianWhatsapp $case): string => $case->value, StatusAntrianWhatsapp::cases()),
            ['belum_terkirim'],
        );

        if ($status !== null && ! in_array($status, $validStatuses, true)) {
            $status = null;
        }

        return [
            'status' => $status,
            'search' => $request->string('search')->trim()->toString() ?: null,
            'dari' => $request->string('dari')->toString() ?: null,
            'sampai' => $request->string('sampai')->toString() ?: null,
        ];
    }

    /**
     * Peta nomor WA internasional -> nama & departemen karyawan untuk memudahkan
     * identifikasi penerima pada tabel antrian.
     *
     * @return array<string, array{nama: string, departemen: string|null}>
     */
    protected function petaPenerimaByNomor(): array
    {
        $peta = [];

        $karyawans = Karyawan::query()
            ->with('departemen:id,nama_departemen')
            ->whereNotNull('no_hp')
            ->where('no_hp', '!=', '')
            ->get(['id', 'nama', 'no_hp', 'departemen_id']);

        foreach ($karyawans as $karyawan) {
            $nomor = $this->antrianWhatsappService->keNomorInternasional((string) $karyawan->no_hp);

            if ($nomor === '') {
                continue;
            }

            $peta[$nomor] = [
                'nama' => $karyawan->nama,
                'departemen' => $karyawan->departemen->nama_departemen ?? null,
            ];
        }

        return $peta;
    }
}
