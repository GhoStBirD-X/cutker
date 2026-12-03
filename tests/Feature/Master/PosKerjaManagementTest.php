<?php

namespace Tests\Feature\Master;

use App\Models\JadwalShift;
use App\Models\Lembur;
use App\Models\PosKerja;
use Database\Seeders\PosKerjaSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithKaryawan;
use Tests\TestCase;

class PosKerjaManagementTest extends TestCase
{
    use InteractsWithKaryawan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_hrd_can_create_update_and_delete_pos_kerja(): void
    {
        $hrd = $this->karyawanUser('hrd');

        $createResponse = $this->actingAs($hrd)->post(route('master.pos-kerja.store'), [
            'nama_pos' => 'Pos Gerbang Utama',
            'keterangan' => 'Akses masuk pabrik',
        ]);

        $createResponse->assertRedirect();
        $createResponse->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('pos_kerjas', [
            'nama_pos' => 'Pos Gerbang Utama',
            'keterangan' => 'Akses masuk pabrik',
        ]);

        $posKerja = PosKerja::query()->where('nama_pos', 'Pos Gerbang Utama')->firstOrFail();

        $updateResponse = $this->actingAs($hrd)->put(route('master.pos-kerja.update', $posKerja), [
            'nama_pos' => 'Pos 1 - Gerbang Utama',
            'keterangan' => 'Pintu masuk utama',
        ]);

        $updateResponse->assertRedirect();
        $updateResponse->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('pos_kerjas', [
            'id' => $posKerja->id,
            'nama_pos' => 'Pos 1 - Gerbang Utama',
            'keterangan' => 'Pintu masuk utama',
        ]);

        $deleteResponse = $this->actingAs($hrd)->delete(route('master.pos-kerja.destroy', $posKerja));

        $deleteResponse->assertRedirect();
        $this->assertDatabaseMissing('pos_kerjas', ['id' => $posKerja->id]);
    }

    public function test_koordinator_shift_can_manage_pos_kerja(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');

        $this->actingAs($koordinator)
            ->get(route('master.pos-kerja.index'))
            ->assertOk();

        $this->actingAs($koordinator)
            ->post(route('master.pos-kerja.store'), [
                'nama_pos' => 'Line A',
                'keterangan' => null,
            ])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('pos_kerjas', ['nama_pos' => 'Line A']);
    }

    public function test_duplicate_nama_pos_is_rejected(): void
    {
        $hrd = $this->karyawanUser('hrd');
        PosKerja::factory()->create(['nama_pos' => 'Pos 1']);

        $response = $this->actingAs($hrd)->post(route('master.pos-kerja.store'), [
            'nama_pos' => 'Pos 1',
        ]);

        $response->assertSessionHasErrors('nama_pos');
    }

    public function test_pos_kerja_in_use_cannot_be_deleted(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $posKerja = PosKerja::factory()->create(['nama_pos' => 'Gudang Timur']);
        JadwalShift::factory()->create(['pos_kerja_id' => $posKerja->id]);

        $response = $this->actingAs($hrd)->delete(route('master.pos-kerja.destroy', $posKerja));

        $response->assertRedirect();
        $this->assertDatabaseHas('pos_kerjas', ['id' => $posKerja->id]);
    }

    public function test_karyawan_cannot_access_master_pos_kerja(): void
    {
        $karyawan = $this->karyawanUser('karyawan');

        $this->actingAs($karyawan)
            ->get(route('master.pos-kerja.index'))
            ->assertForbidden();

        $this->actingAs($karyawan)
            ->post(route('master.pos-kerja.store'), ['nama_pos' => 'Pos Rahasia'])
            ->assertForbidden();
    }

    public function test_pos_kerja_seeder_is_idempotent_and_seeds_all_factory_posts(): void
    {
        $this->seed(PosKerjaSeeder::class);
        $this->seed(PosKerjaSeeder::class);

        $this->assertDatabaseCount('pos_kerjas', count(PosKerjaSeeder::DAFTAR_POS_KERJA));
        $this->assertDatabaseHas('pos_kerjas', ['nama_pos' => 'Machining CG line BYW', 'urutan' => 1]);
        $this->assertDatabaseHas('pos_kerjas', ['nama_pos' => 'Buf.1 CG 2DP (Before Mach)', 'keterangan' => '4 slot/shift', 'urutan' => 16]);
        $this->assertDatabaseHas('pos_kerjas', ['nama_pos' => 'Buf.1 CG 63/OG (Sander)', 'keterangan' => '2 slot/shift', 'urutan' => 18]);
        $this->assertDatabaseHas('pos_kerjas', ['nama_pos' => 'Repair paint', 'urutan' => 30]);
        $this->assertDatabaseHas('pos_kerjas', ['nama_pos' => 'Section Head Prod/ENG', 'urutan' => 41]);
    }

    public function test_store_auto_increments_urutan_and_index_orders_by_urutan(): void
    {
        $hrd = $this->karyawanUser('hrd');
        PosKerja::factory()->create(['nama_pos' => 'Z Pos Pertama', 'urutan' => 1]);
        PosKerja::factory()->create(['nama_pos' => 'A Pos Kedua', 'urutan' => 2]);

        $this->actingAs($hrd)->post(route('master.pos-kerja.store'), [
            'nama_pos' => 'B Pos Ketiga',
            'keterangan' => null,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('pos_kerjas', ['nama_pos' => 'B Pos Ketiga', 'urutan' => 3]);

        $this->actingAs($hrd)
            ->get(route('master.pos-kerja.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('posKerjas.data.0.nama_pos', 'Z Pos Pertama')
                ->where('posKerjas.data.1.nama_pos', 'A Pos Kedua')
                ->where('posKerjas.data.2.nama_pos', 'B Pos Ketiga')
            );
    }

    public function test_koordinator_can_reorder_pos_kerja_and_karyawan_is_forbidden(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawan = $this->karyawanUser('karyawan');
        $posA = PosKerja::factory()->create(['nama_pos' => 'Pos A', 'urutan' => 1]);
        $posB = PosKerja::factory()->create(['nama_pos' => 'Pos B', 'urutan' => 2]);
        $posC = PosKerja::factory()->create(['nama_pos' => 'Pos C', 'urutan' => 3]);

        $this->actingAs($karyawan)
            ->post(route('master.pos-kerja.reorder'), ['ids' => [$posC->id, $posA->id, $posB->id]])
            ->assertForbidden();

        $this->actingAs($koordinator)
            ->post(route('master.pos-kerja.reorder'), ['ids' => [$posC->id, $posA->id, $posB->id]])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('pos_kerjas', ['id' => $posC->id, 'urutan' => 1]);
        $this->assertDatabaseHas('pos_kerjas', ['id' => $posA->id, 'urutan' => 2]);
        $this->assertDatabaseHas('pos_kerjas', ['id' => $posB->id, 'urutan' => 3]);
    }

    public function test_pos_kerja_in_use_by_lembur_cannot_be_deleted(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $posKerja = PosKerja::factory()->create(['nama_pos' => 'Pos OT Aktif']);
        Lembur::factory()->create(['pos_kerja_id' => $posKerja->id]);

        $this->actingAs($hrd)
            ->delete(route('master.pos-kerja.destroy', $posKerja))
            ->assertRedirect();

        $this->assertDatabaseHas('pos_kerjas', ['id' => $posKerja->id]);
    }
}
