<?php

namespace Tests\Feature\WhatsApp;

use App\Enums\StatusAntrianWhatsapp;
use App\Models\AntrianWhatsapp;
use App\Models\Departemen;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Services\AntrianWhatsappService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithKaryawan;
use Tests\TestCase;

class AntrianWhatsappManagementTest extends TestCase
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

    public function test_only_hrd_and_admin_can_access_antrian_whatsapp_page(): void
    {
        Http::fake([
            'http://evolution.test/instance/connectionState/*' => Http::response(['instance' => ['state' => 'open']]),
        ]);

        $departemen = Departemen::factory()->create();
        $jabatan = Jabatan::factory()->create();

        $hrd = $this->karyawanUser('hrd', ['departemen_id' => $departemen->id, 'jabatan_id' => $jabatan->id]);
        $admin = $this->karyawanUser('admin', ['departemen_id' => $departemen->id, 'jabatan_id' => $jabatan->id]);
        $karyawan = $this->karyawanUser('karyawan', ['departemen_id' => $departemen->id, 'jabatan_id' => $jabatan->id]);
        $manager = $this->karyawanUser('manager', ['departemen_id' => $departemen->id, 'jabatan_id' => $jabatan->id]);

        $this->actingAs($hrd)->get(route('antrian-whatsapp.index'))->assertOk();
        $this->actingAs($admin)->get(route('antrian-whatsapp.index'))->assertOk();
        $this->actingAs($karyawan)->get(route('antrian-whatsapp.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('antrian-whatsapp.index'))->assertForbidden();
    }

    public function test_index_displays_summary_connection_status_recipient_info_and_filters(): void
    {
        Http::fake([
            'http://evolution.test/instance/connectionState/*' => Http::response(['instance' => ['state' => 'open']]),
        ]);

        $departemen = Departemen::factory()->create(['nama_departemen' => 'Produksi']);
        $jabatan = Jabatan::factory()->create();

        $hrd = $this->karyawanUser('hrd', ['departemen_id' => $departemen->id, 'jabatan_id' => $jabatan->id]);
        Karyawan::factory()->create([
            'nama' => 'Budi Santoso',
            'no_hp' => '081234567890',
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);

        $pending = AntrianWhatsapp::factory()->create([
            'nomor' => '6281234567890',
            'pesan' => 'Pengajuan Cuti baru menunggu persetujuan',
            'status' => StatusAntrianWhatsapp::Pending,
            'error_terakhir' => 'Connection refused',
        ]);
        $gagal = AntrianWhatsapp::factory()->gagal()->create([
            'nomor' => '6289999999999',
            'pesan' => 'Update Pengajuan Cuti ditolak',
        ]);
        $terkirim = AntrianWhatsapp::factory()->terkirim()->create([
            'nomor' => '6281111111111',
            'pesan' => 'Pengajuan Cuti disetujui',
        ]);

        // Filter belum_terkirim (pending + gagal) & cek summary + penerima
        $this->actingAs($hrd)
            ->get(route('antrian-whatsapp.index', ['status' => 'belum_terkirim']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('antrian-whatsapp/index')
                ->has('antrians.data', 2)
                ->where('summary.total', 3)
                ->where('summary.belum_terkirim', 2)
                ->where('summary.pending', 1)
                ->where('summary.gagal', 1)
                ->where('summary.terkirim', 1)
                ->where('whatsappStatus.enabled', true)
                ->where('whatsappStatus.connected', true)
                ->where('antrians.data', fn ($rows) => collect($rows)->contains(
                    fn ($row) => $row['id'] === $pending->id
                        && $row['penerima']['nama'] === 'Budi Santoso'
                        && $row['penerima']['departemen'] === 'Produksi',
                ) && collect($rows)->contains('id', $gagal->id)
                    && ! collect($rows)->contains('id', $terkirim->id))
            );

        // Pencarian berdasarkan nama karyawan penerima
        $this->actingAs($hrd)
            ->get(route('antrian-whatsapp.index', ['search' => 'Budi Santoso']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('antrians.data', 1)
                ->where('antrians.data.0.id', $pending->id)
            );
    }

    public function test_hrd_can_resend_pending_or_gagal_message_and_skips_already_sent(): void
    {
        $hrd = $this->karyawanUser('hrd');

        $itemSukses = AntrianWhatsapp::factory()->gagal()->create([
            'nomor' => '6281234567890',
            'pesan' => 'Pengajuan Cuti disetujui',
        ]);

        Http::fake([
            'http://evolution.test/message/sendText/*' => Http::response(['key' => ['id' => 'ok']], 201),
        ]);

        $this->actingAs($hrd)
            ->post(route('antrian-whatsapp.kirim-ulang', $itemSukses))
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'success');

        $itemSukses->refresh();
        $this->assertSame(StatusAntrianWhatsapp::Terkirim, $itemSukses->status);
        $this->assertNull($itemSukses->error_terakhir);
        $this->assertNotNull($itemSukses->terkirim_pada);
        $this->assertSame(11, $itemSukses->percobaan);

        // Pesan yang sudah terkirim tidak boleh dikirim ulang
        $this->actingAs($hrd)
            ->post(route('antrian-whatsapp.kirim-ulang', $itemSukses))
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'info');
        Http::assertSentCount(1);
    }

    public function test_resend_failure_records_error_and_marks_gagal_at_max_attempts(): void
    {
        $hrd = $this->karyawanUser('hrd');

        $itemGagal = AntrianWhatsapp::factory()->create([
            'nomor' => '6281299999999',
            'status' => StatusAntrianWhatsapp::Pending,
            'percobaan' => AntrianWhatsappService::MAKSIMAL_PERCOBAAN - 1,
        ]);

        Http::fake([
            'http://evolution.test/message/sendText/*' => Http::response('Bad Gateway', 502),
        ]);

        $this->actingAs($hrd)
            ->post(route('antrian-whatsapp.kirim-ulang', $itemGagal))
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'error');

        $itemGagal->refresh();
        $this->assertSame(StatusAntrianWhatsapp::Gagal, $itemGagal->status);
        $this->assertSame(AntrianWhatsappService::MAKSIMAL_PERCOBAAN, $itemGagal->percobaan);
        $this->assertSame('HTTP 502', $itemGagal->error_terakhir);
    }

    public function test_hrd_can_requeue_all_gagal_messages_and_delete_unsent_message(): void
    {
        $hrd = $this->karyawanUser('hrd');

        $gagalA = AntrianWhatsapp::factory()->gagal()->create();
        $gagalB = AntrianWhatsapp::factory()->gagal()->create();
        $terkirim = AntrianWhatsapp::factory()->terkirim()->create();

        $this->actingAs($hrd)
            ->post(route('antrian-whatsapp.antrekan-ulang-gagal'))
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'success');

        $this->assertDatabaseHas('antrian_whatsapps', [
            'id' => $gagalA->id,
            'status' => StatusAntrianWhatsapp::Pending->value,
            'percobaan' => 0,
        ]);
        $this->assertDatabaseHas('antrian_whatsapps', [
            'id' => $gagalB->id,
            'status' => StatusAntrianWhatsapp::Pending->value,
            'percobaan' => 0,
        ]);
        $this->assertDatabaseHas('antrian_whatsapps', [
            'id' => $terkirim->id,
            'status' => StatusAntrianWhatsapp::Terkirim->value,
        ]);

        // Hapus pesan yang belum terkirim -> berhasil
        $this->actingAs($hrd)
            ->delete(route('antrian-whatsapp.destroy', $gagalA))
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'success');
        $this->assertDatabaseMissing('antrian_whatsapps', ['id' => $gagalA->id]);

        // Hapus pesan yang sudah terkirim -> ditolak
        $this->actingAs($hrd)
            ->delete(route('antrian-whatsapp.destroy', $terkirim))
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'error');
        $this->assertDatabaseHas('antrian_whatsapps', ['id' => $terkirim->id]);
    }

    public function test_hrd_can_edit_unsent_message_and_optionally_send_immediately(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $item = AntrianWhatsapp::factory()->gagal()->create([
            'nomor' => '6281200000001',
            'pesan' => 'Pesan lama',
        ]);

        // Edit teks & nomor (08... dinormalisasi ke 628...) tanpa langsung kirim
        $this->actingAs($hrd)
            ->patch(route('antrian-whatsapp.update', $item), [
                'nomor' => '0812-3456-7890',
                'pesan' => 'Pesan hasil revisi HRD',
            ])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors()
            ->assertInertiaFlash('toast.type', 'success');

        $item->refresh();
        $this->assertSame('6281234567890', $item->nomor);
        $this->assertSame('Pesan hasil revisi HRD', $item->pesan);
        $this->assertSame(StatusAntrianWhatsapp::Gagal, $item->status);

        // Simpan & langsung kirim
        Http::fake([
            'http://evolution.test/message/sendText/*' => Http::response(['key' => ['id' => 'ok']], 201),
        ]);

        $this->actingAs($hrd)
            ->patch(route('antrian-whatsapp.update', $item), [
                'nomor' => '6281234567890',
                'pesan' => 'Pesan final siap kirim',
                'kirim_sekarang' => true,
            ])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors()
            ->assertInertiaFlash('toast.type', 'success');

        $item->refresh();
        $this->assertSame('Pesan final siap kirim', $item->pesan);
        $this->assertSame(StatusAntrianWhatsapp::Terkirim, $item->status);
        $this->assertNotNull($item->terkirim_pada);
        Http::assertSent(fn ($request) => $request['text'] === 'Pesan final siap kirim' && $request['number'] === '6281234567890');

        // Pesan yang sudah terkirim tidak boleh diedit
        $this->actingAs($hrd)
            ->patch(route('antrian-whatsapp.update', $item), [
                'pesan' => 'Coba ubah yang sudah terkirim',
            ])
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'error');

        $this->assertSame('Pesan final siap kirim', $item->fresh()->pesan);
    }

    public function test_update_validates_pesan_and_nomor(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $item = AntrianWhatsapp::factory()->create();

        $this->actingAs($hrd)
            ->patch(route('antrian-whatsapp.update', $item), [
                'nomor' => 'bukan-nomor',
                'pesan' => '',
            ])
            ->assertSessionHasErrors(['nomor', 'pesan']);
    }
}
