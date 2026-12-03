<?php

namespace Tests\Feature\JadwalShift;

use App\Models\JadwalShift;
use App\Models\PosKerja;
use App\Models\Shift;
use App\Models\TemplateJadwalShift;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithKaryawan;
use Tests\TestCase;

class TemplateJadwalShiftTest extends TestCase
{
    use InteractsWithKaryawan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_koordinator_can_save_date_schedule_as_template_and_apply_to_range(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawanA = $this->karyawanUser('karyawan');
        $karyawanB = $this->karyawanUser('karyawan');
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $posA = PosKerja::factory()->create(['nama_pos' => 'Machining CG line 01', 'urutan' => 1]);
        $posB = PosKerja::factory()->create(['nama_pos' => 'Cleaning CG 2DP', 'urutan' => 2]);

        $tanggalAsal = now()->startOfWeek()->toDateString();

        JadwalShift::factory()->create([
            'karyawan_id' => $karyawanA->karyawan->id,
            'shift_id' => $shiftPagi->id,
            'pos_kerja_id' => $posA->id,
            'tanggal' => $tanggalAsal,
        ]);
        JadwalShift::factory()->create([
            'karyawan_id' => $karyawanB->karyawan->id,
            'shift_id' => $shiftSiang->id,
            'pos_kerja_id' => $posB->id,
            'tanggal' => $tanggalAsal,
        ]);

        // Simpan sebagai template
        $this->actingAs($koordinator)->post(route('jadwal-shift.template.store'), [
            'nama' => 'Pola Minggu A',
            'keterangan' => 'Pola standar',
            'tanggal' => $tanggalAsal,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $template = TemplateJadwalShift::query()->where('nama', 'Pola Minggu A')->firstOrFail();
        $this->assertDatabaseCount('template_jadwal_shift_items', 2);

        // Terapkan ke 3 hari minggu depan tanpa rotasi
        $mulai = now()->addWeek()->startOfWeek();
        $selesai = $mulai->copy()->addDays(2);

        $this->actingAs($koordinator)->post(route('jadwal-shift.template.terapkan', $template), [
            'tanggal_mulai' => $mulai->toDateString(),
            'tanggal_selesai' => $selesai->toDateString(),
            'rotasi_shift' => 0,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        // 2 jadwal asal + (2 karyawan x 3 hari) = 8 jadwal
        $this->assertDatabaseCount('jadwal_shifts', 8);
        $this->assertDatabaseHas('jadwal_shifts', [
            'karyawan_id' => $karyawanA->karyawan->id,
            'shift_id' => $shiftPagi->id,
            'pos_kerja_id' => $posA->id,
            'tanggal' => $mulai->toDateString(),
        ]);
        $this->assertDatabaseHas('jadwal_shifts', [
            'karyawan_id' => $karyawanB->karyawan->id,
            'shift_id' => $shiftSiang->id,
            'pos_kerja_id' => $posB->id,
            'tanggal' => $selesai->toDateString(),
        ]);
    }

    public function test_apply_template_with_shift_rotation_shifts_employees_chronologically(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawanPagi = $this->karyawanUser('karyawan');
        $karyawanSiang = $this->karyawanUser('karyawan');
        $karyawanMalam = $this->karyawanUser('karyawan');

        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);
        $pos = PosKerja::factory()->create(['nama_pos' => 'Machining UB B74']);

        $template = TemplateJadwalShift::query()->create(['nama' => 'Pola 3 Shift']);
        $template->items()->createMany([
            ['karyawan_id' => $karyawanPagi->karyawan->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $pos->id],
            ['karyawan_id' => $karyawanSiang->karyawan->id, 'shift_id' => $shiftSiang->id, 'pos_kerja_id' => $pos->id],
            ['karyawan_id' => $karyawanMalam->karyawan->id, 'shift_id' => $shiftMalam->id, 'pos_kerja_id' => $pos->id],
        ]);

        $targetTanggal = now()->addDays(5)->toDateString();

        // Rotasi +1: Pagi -> Siang, Siang -> Malam, Malam -> Pagi
        $this->actingAs($hrd)->post(route('jadwal-shift.template.terapkan', $template), [
            'tanggal_mulai' => $targetTanggal,
            'tanggal_selesai' => $targetTanggal,
            'rotasi_shift' => 1,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('jadwal_shifts', [
            'karyawan_id' => $karyawanPagi->karyawan->id,
            'shift_id' => $shiftSiang->id,
            'pos_kerja_id' => $pos->id,
            'tanggal' => $targetTanggal,
        ]);
        $this->assertDatabaseHas('jadwal_shifts', [
            'karyawan_id' => $karyawanSiang->karyawan->id,
            'shift_id' => $shiftMalam->id,
            'pos_kerja_id' => $pos->id,
            'tanggal' => $targetTanggal,
        ]);
        $this->assertDatabaseHas('jadwal_shifts', [
            'karyawan_id' => $karyawanMalam->karyawan->id,
            'shift_id' => $shiftPagi->id,
            'pos_kerja_id' => $pos->id,
            'tanggal' => $targetTanggal,
        ]);
    }

    public function test_saving_template_from_empty_date_is_rejected(): void
    {
        $hrd = $this->karyawanUser('hrd');

        $this->actingAs($hrd)->post(route('jadwal-shift.template.store'), [
            'nama' => 'Template Kosong',
            'tanggal' => now()->addDays(10)->toDateString(),
        ])->assertSessionHasErrors('tanggal');

        $this->assertDatabaseCount('template_jadwal_shifts', 0);
    }

    public function test_hrd_can_delete_template_without_removing_existing_schedules(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();

        $jadwal = JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
        ]);

        $template = TemplateJadwalShift::query()->create(['nama' => 'Pola Lama']);
        $template->items()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'pos_kerja_id' => null,
        ]);

        $this->actingAs($hrd)
            ->delete(route('jadwal-shift.template.destroy', $template))
            ->assertRedirect();

        $this->assertDatabaseMissing('template_jadwal_shifts', ['id' => $template->id]);
        $this->assertDatabaseCount('template_jadwal_shift_items', 0);
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwal->id]);
    }

    public function test_karyawan_cannot_manage_templates(): void
    {
        $karyawan = $this->karyawanUser('karyawan');
        $template = TemplateJadwalShift::query()->create(['nama' => 'Pola Rahasia']);

        $this->actingAs($karyawan)
            ->post(route('jadwal-shift.template.store'), [
                'nama' => 'Coba Simpan',
                'tanggal' => now()->toDateString(),
            ])
            ->assertForbidden();

        $this->actingAs($karyawan)
            ->post(route('jadwal-shift.template.terapkan', $template), [
                'tanggal_mulai' => now()->toDateString(),
                'tanggal_selesai' => now()->toDateString(),
            ])
            ->assertForbidden();

        $this->actingAs($karyawan)
            ->delete(route('jadwal-shift.template.destroy', $template))
            ->assertForbidden();
    }
}
