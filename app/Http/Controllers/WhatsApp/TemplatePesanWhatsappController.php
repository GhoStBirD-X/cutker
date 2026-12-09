<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Http\Requests\WhatsApp\UpdateTemplatePesanWhatsappRequest;
use App\Models\TemplatePesanWhatsapp;
use App\Services\TemplatePesanWhatsappService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class TemplatePesanWhatsappController extends Controller
{
    public function __construct(public TemplatePesanWhatsappService $templateService) {}

    public function update(UpdateTemplatePesanWhatsappRequest $request, string $kode): RedirectResponse
    {
        abort_unless($this->templateService->kodeValid($kode), 404);

        $isi = str_replace(["\r\n", "\r"], "\n", trim((string) $request->validated('isi_template')));
        $definisi = $this->templateService->definisi()[$kode];

        // Jika teks sama persis dengan bawaan, hapus override agar status kembali "Bawaan"
        if ($isi === trim($definisi['default'])) {
            TemplatePesanWhatsapp::query()->where('kode', $kode)->delete();
        } else {
            TemplatePesanWhatsapp::query()->updateOrCreate(
                ['kode' => $kode],
                [
                    'isi_template' => $isi,
                    'diubah_oleh_id' => $request->user()->id,
                ],
            );
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Template \"{$definisi['nama']}\" berhasil disimpan.",
        ]);

        return back();
    }

    public function reset(string $kode): RedirectResponse
    {
        abort_unless($this->templateService->kodeValid($kode), 404);

        $definisi = $this->templateService->definisi()[$kode];
        TemplatePesanWhatsapp::query()->where('kode', $kode)->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Template \"{$definisi['nama']}\" dikembalikan ke teks bawaan.",
        ]);

        return back();
    }
}
