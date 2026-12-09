<?php

namespace Tests\Feature\WhatsApp;

use App\Models\JenisCuti;
use App\Models\PengajuanCuti;
use App\Models\SaldoCuti;
use App\Services\TemplatePesanWhatsappService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithKaryawan;
use Tests\TestCase;

class TemplatePesanWhatsappTest extends TestCase
{
    use InteractsWithKaryawan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        config()->set('services.evolution.enabled', true);
        config()->set('services.evolution.base_url', 'http://evolution.test');
        config()->set('services.evolution.instance', 'cutker');
        config()->set('services.evolution.api_key', 'secret');
    }

    public function test_index_provides_all_five_whatsapp_templates_with_placeholders(): void
    {
        Http::fake([
            'http://evolution.test/instance/connectionState/*' => Http::response(['instance' => ['state' => 'open']]),
        ]);

        $hrd = $this->karyawanUser('hrd');

        $this->actingAs($hrd)
            ->get(route('antrian-whatsapp.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('templates', 5)
                ->where('templates.0.kode', TemplatePesanWhatsappService::PENGAJUAN_CUTI_DIAJUKAN)
                ->where('templates.0.dikustomisasi', false)
            );
    }

    public function test_custom_template_is_used_when_sending_whatsapp_notification_and_can_be_reset(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $kode = TemplatePesanWhatsappService::PENGAJUAN_CUTI_DIAJUKAN;

        // Simpan template kustom
        $this->actingAs($hrd)
            ->put(route('antrian-whatsapp.template.update', $kode), [
                'isi_template' => "Halo Tim Approval,\n*{nama_karyawan}* mengajukan {jenis_cuti} ({jumlah_hari} hari).\nAlasan: {alasan}\n{baris_lampiran}\nCek di sini: {link}",
            ])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors()
            ->assertInertiaFlash('toast.type', 'success');

        $this->assertDatabaseHas('template_pesan_whatsapps', [
            'kode' => $kode,
            'diubah_oleh_id' => $hrd->id,
        ]);

        // Ajukan cuti nyata -> pastikan WA memakai teks kustom baru
        Http::fake(['*/message/sendText/*' => Http::response(['status' => 'PENDING'], 201)]);

        $karyawan = $this->karyawanUser('karyawan', ['nama' => 'Siti Rahma'])->karyawan;
        $this->karyawanUser('kepala_bagian', [
            'departemen_id' => $karyawan->departemen_id,
            'no_hp' => '081298765432',
        ]);

        $jenisCuti = JenisCuti::factory()->create(['nama_jenis' => 'Cuti Tahunan']);
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(7)->toDateString(),
            'alasan' => 'Mengurus KTP',
        ]);

        Http::assertSent(function (Request $request): bool {
            return $request['number'] === '6281298765432'
                && str_contains($request['text'], 'Halo Tim Approval,')
                && str_contains($request['text'], '*Siti Rahma* mengajukan Cuti Tahunan')
                && str_contains($request['text'], 'Alasan: Mengurus KTP')
                && str_contains($request['text'], 'Cek di sini: '.url('/approval'))
                && ! str_contains($request['text'], '{baris_lampiran}');
        });

        // Reset template kembali ke bawaan
        $this->actingAs($hrd)
            ->delete(route('antrian-whatsapp.template.reset', $kode))
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'success');

        $this->assertDatabaseMissing('template_pesan_whatsapps', ['kode' => $kode]);

        // Verifikasi render kembali ke default bawaan
        $pengajuan = PengajuanCuti::query()->with(['karyawan', 'jenisCuti'])->firstOrFail();
        $rendered = app(TemplatePesanWhatsappService::class)->render($kode, [
            'nama_karyawan' => $pengajuan->karyawan->nama,
            'jenis_cuti' => $pengajuan->jenisCuti->nama_jenis,
            'jumlah_hari' => $pengajuan->jumlah_hari,
            'tanggal_mulai' => $pengajuan->tanggal_mulai->toDateString(),
            'tanggal_selesai' => $pengajuan->tanggal_selesai->toDateString(),
            'alasan' => $pengajuan->alasan,
            'baris_lampiran' => '',
            'link' => url('/approval'),
        ]);
        $this->assertStringStartsWith('Pengajuan Cuti Baru', $rendered);
    }

    public function test_template_endpoints_validate_code_input_and_authorization(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = $this->karyawanUser('karyawan');
        $kode = TemplatePesanWhatsappService::PENGAJUAN_CUTI_DISETUJUI;

        $this->actingAs($karyawan)
            ->put(route('antrian-whatsapp.template.update', $kode), ['isi_template' => 'Tes'])
            ->assertForbidden();

        $this->actingAs($karyawan)
            ->delete(route('antrian-whatsapp.template.reset', $kode))
            ->assertForbidden();

        $this->actingAs($hrd)
            ->put(route('antrian-whatsapp.template.update', 'kode_tidak_ada'), ['isi_template' => 'Tes'])
            ->assertNotFound();

        $this->actingAs($hrd)
            ->put(route('antrian-whatsapp.template.update', $kode), ['isi_template' => ''])
            ->assertSessionHasErrors('isi_template');
    }
}
