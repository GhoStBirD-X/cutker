<?php

namespace Tests\Feature\JadwalShift;

use App\Enums\StatusKaryawan;
use App\Http\Controllers\JadwalShift\TemplateJadwalShiftController;
use App\Models\Departemen;
use App\Models\Jabatan;
use App\Models\JadwalShift;
use App\Models\Karyawan;
use App\Models\PesertaOjt;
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

    public function test_apply_template_with_tukar_1_3_pilih_2_moves_only_selected_shift_1_to_shift_2(): void
    {
        $hrd = $this->karyawanUser('hrd');

        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $posA = PosKerja::factory()->create(['nama_pos' => 'Buf.1 CG 2DP']);
        $posB = PosKerja::factory()->create(['nama_pos' => 'Final CG 2DP']);
        $posC = PosKerja::factory()->create(['nama_pos' => 'Machining CG line 01']);

        $departemen = Departemen::factory()->create();
        $jabatan = Jabatan::factory()->create();
        $buatKaryawan = fn (): Karyawan => Karyawan::factory()->create([
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);

        $kShift1DipilihA = $buatKaryawan();
        $kShift1DipilihB = $buatKaryawan();
        $kShift1Lainnya = $buatKaryawan();
        $kShift2Lama = $buatKaryawan();
        $kShift3Lama = $buatKaryawan();

        $template = TemplateJadwalShift::query()->create(['nama' => 'Pola Tukar 1-3 Pilih 2']);
        $itemDipilihA = $template->items()->create(['karyawan_id' => $kShift1DipilihA->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posA->id]);
        $itemDipilihB = $template->items()->create(['karyawan_id' => $kShift1DipilihB->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posB->id]);
        $template->items()->create(['karyawan_id' => $kShift1Lainnya->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posC->id]);
        $template->items()->create(['karyawan_id' => $kShift2Lama->id, 'shift_id' => $shiftSiang->id, 'pos_kerja_id' => $posA->id]);
        $itemShift3 = $template->items()->create(['karyawan_id' => $kShift3Lama->id, 'shift_id' => $shiftMalam->id, 'pos_kerja_id' => $posB->id]);

        $mulai = now()->addWeek()->startOfWeek();
        $selesai = $mulai->copy()->addDays(2);

        // Memilih peserta bukan Shift 1 ditolak
        $this->actingAs($hrd)->post(route('jadwal-shift.template.terapkan', $template), [
            'tanggal_mulai' => $mulai->toDateString(),
            'tanggal_selesai' => $selesai->toDateString(),
            'rotasi_shift' => TemplateJadwalShiftController::ROTASI_TUKAR_1_3_PILIH_2,
            'shift_2_item_ids' => [$itemShift3->id],
        ])->assertSessionHasErrors('shift_2_item_ids');

        // Memilih tepat 2 orang dari Shift 1 ke Shift 2
        $this->actingAs($hrd)->post(route('jadwal-shift.template.terapkan', $template), [
            'tanggal_mulai' => $mulai->toDateString(),
            'tanggal_selesai' => $selesai->toDateString(),
            'rotasi_shift' => TemplateJadwalShiftController::ROTASI_TUKAR_1_3_PILIH_2,
            'shift_2_item_ids' => [$itemDipilihA->id, $itemDipilihB->id],
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        foreach ([
            $mulai->toDateString(),
            $mulai->copy()->addDay()->toDateString(),
            $selesai->toDateString(),
        ] as $hari) {
            // 2 orang yang dipilih -> Shift 2
            $this->assertDatabaseHas('jadwal_shifts', [
                'karyawan_id' => $kShift1DipilihA->id,
                'shift_id' => $shiftSiang->id,
                'pos_kerja_id' => $posA->id,
                'tanggal' => $hari,
            ]);
            $this->assertDatabaseHas('jadwal_shifts', [
                'karyawan_id' => $kShift1DipilihB->id,
                'shift_id' => $shiftSiang->id,
                'pos_kerja_id' => $posB->id,
                'tanggal' => $hari,
            ]);
            // Sisa Shift 1 & Shift 2 lama -> Shift 3
            $this->assertDatabaseHas('jadwal_shifts', [
                'karyawan_id' => $kShift1Lainnya->id,
                'shift_id' => $shiftMalam->id,
                'pos_kerja_id' => $posC->id,
                'tanggal' => $hari,
            ]);
            $this->assertDatabaseHas('jadwal_shifts', [
                'karyawan_id' => $kShift2Lama->id,
                'shift_id' => $shiftMalam->id,
                'pos_kerja_id' => $posA->id,
                'tanggal' => $hari,
            ]);
            // Shift 3 lama -> Shift 1
            $this->assertDatabaseHas('jadwal_shifts', [
                'karyawan_id' => $kShift3Lama->id,
                'shift_id' => $shiftPagi->id,
                'pos_kerja_id' => $posB->id,
                'tanggal' => $hari,
            ]);
        }
    }

    public function test_apply_template_with_tukar_1_3_without_shift_2_selection_only_swaps_shift_1_and_3(): void
    {
        $hrd = $this->karyawanUser('hrd');

        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $posA = PosKerja::factory()->create(['nama_pos' => 'Buffing 1 Line A']);
        $posB = PosKerja::factory()->create(['nama_pos' => 'Machining UB B74']);

        $departemen = Departemen::factory()->create();
        $jabatan = Jabatan::factory()->create();

        $kShift1 = Karyawan::factory()->create(['departemen_id' => $departemen->id, 'jabatan_id' => $jabatan->id]);
        $kShift2 = Karyawan::factory()->create(['departemen_id' => $departemen->id, 'jabatan_id' => $jabatan->id]);
        $kShift3 = Karyawan::factory()->create(['departemen_id' => $departemen->id, 'jabatan_id' => $jabatan->id]);

        $template = TemplateJadwalShift::query()->create(['nama' => 'Pola Tukar 1-3 Saja']);
        $template->items()->createMany([
            ['karyawan_id' => $kShift1->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posA->id],
            ['karyawan_id' => $kShift2->id, 'shift_id' => $shiftSiang->id, 'pos_kerja_id' => $posA->id],
            ['karyawan_id' => $kShift3->id, 'shift_id' => $shiftMalam->id, 'pos_kerja_id' => $posB->id],
        ]);

        $targetTanggal = now()->addDays(4)->toDateString();

        // Tanpa shift_2_item_ids -> tidak ada yang ke Shift 2 (murni Shift 1 -> Shift 3, Shift 2 -> Shift 3, Shift 3 -> Shift 1)
        $this->actingAs($hrd)->post(route('jadwal-shift.template.terapkan', $template), [
            'tanggal_mulai' => $targetTanggal,
            'tanggal_selesai' => $targetTanggal,
            'rotasi_shift' => TemplateJadwalShiftController::ROTASI_TUKAR_1_3_PILIH_2,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertSame(
            0,
            JadwalShift::query()->whereDate('tanggal', $targetTanggal)->where('shift_id', $shiftSiang->id)->count(),
        );
        $this->assertDatabaseHas('jadwal_shifts', [
            'karyawan_id' => $kShift1->id,
            'shift_id' => $shiftMalam->id,
            'tanggal' => $targetTanggal,
        ]);
        $this->assertDatabaseHas('jadwal_shifts', [
            'karyawan_id' => $kShift2->id,
            'shift_id' => $shiftMalam->id,
            'tanggal' => $targetTanggal,
        ]);
        $this->assertDatabaseHas('jadwal_shifts', [
            'karyawan_id' => $kShift3->id,
            'shift_id' => $shiftPagi->id,
            'tanggal' => $targetTanggal,
        ]);
    }

    public function test_apply_template_with_tukar_1_3_pilih_2_requires_three_shifts_and_rejects_invalid_value(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);

        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $template = TemplateJadwalShift::query()->create(['nama' => 'Pola 2 Shift']);
        $template->items()->create([
            'karyawan_id' => $karyawan->id,
            'shift_id' => $shiftPagi->id,
            'pos_kerja_id' => null,
        ]);

        $tanggal = now()->addDays(2)->toDateString();

        $this->actingAs($hrd)->post(route('jadwal-shift.template.terapkan', $template), [
            'tanggal_mulai' => $tanggal,
            'tanggal_selesai' => $tanggal,
            'rotasi_shift' => TemplateJadwalShiftController::ROTASI_TUKAR_1_3_PILIH_2,
        ])->assertSessionHasErrors('rotasi_shift');

        $this->actingAs($hrd)->post(route('jadwal-shift.template.terapkan', $template), [
            'tanggal_mulai' => $tanggal,
            'tanggal_selesai' => $tanggal,
            'rotasi_shift' => 'tidak_valid',
        ])->assertSessionHasErrors('rotasi_shift');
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

    public function test_saving_template_excludes_nonaktif_karyawan(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawanAktif = Karyawan::factory()->create(['status' => StatusKaryawan::Aktif]);
        $karyawanNonaktif = Karyawan::factory()->nonaktif()->create();
        $shift = Shift::factory()->create();
        $tanggalCampuran = now()->startOfWeek()->toDateString();
        $tanggalKhususNonaktif = now()->startOfWeek()->addDay()->toDateString();

        JadwalShift::factory()->create([
            'karyawan_id' => $karyawanAktif->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggalCampuran,
        ]);
        JadwalShift::factory()->create([
            'karyawan_id' => $karyawanNonaktif->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggalCampuran,
        ]);
        JadwalShift::factory()->create([
            'karyawan_id' => $karyawanNonaktif->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggalKhususNonaktif,
        ]);

        $this->actingAs($koordinator)->post(route('jadwal-shift.template.store'), [
            'nama' => 'Pola Aktif Saja',
            'tanggal' => $tanggalCampuran,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $template = TemplateJadwalShift::query()->where('nama', 'Pola Aktif Saja')->firstOrFail();
        $this->assertDatabaseCount('template_jadwal_shift_items', 1);
        $this->assertDatabaseHas('template_jadwal_shift_items', [
            'template_jadwal_shift_id' => $template->id,
            'karyawan_id' => $karyawanAktif->id,
        ]);
        $this->assertDatabaseMissing('template_jadwal_shift_items', [
            'template_jadwal_shift_id' => $template->id,
            'karyawan_id' => $karyawanNonaktif->id,
        ]);

        // Tanggal yang hanya punya karyawan nonaktif ditolak
        $this->actingAs($koordinator)->post(route('jadwal-shift.template.store'), [
            'nama' => 'Pola Nonaktif Saja',
            'tanggal' => $tanggalKhususNonaktif,
        ])->assertSessionHasErrors('tanggal');
    }

    public function test_applying_template_skips_karyawan_who_became_nonaktif(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawanAktif = Karyawan::factory()->create(['status' => StatusKaryawan::Aktif]);
        $karyawanNonaktif = Karyawan::factory()->create(['status' => StatusKaryawan::Aktif]);
        $shift = Shift::factory()->create();

        $template = TemplateJadwalShift::query()->create(['nama' => 'Pola Lama']);
        $template->items()->createMany([
            ['karyawan_id' => $karyawanAktif->id, 'shift_id' => $shift->id, 'pos_kerja_id' => null],
            ['karyawan_id' => $karyawanNonaktif->id, 'shift_id' => $shift->id, 'pos_kerja_id' => null],
        ]);

        // Karyawan kedua dinonaktifkan setelah template tersimpan
        $karyawanNonaktif->update(['status' => StatusKaryawan::Nonaktif]);

        // Hitungan items_count pada halaman index hanya menghitung karyawan aktif
        $this->actingAs($hrd)
            ->get(route('jadwal-shift.index', ['bulan' => now()->month, 'tahun' => now()->year]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('templates.0.id', $template->id)
                ->where('templates.0.items_count', 1)
            );

        $targetTanggal = now()->addDays(5)->toDateString();

        $this->actingAs($hrd)->post(route('jadwal-shift.template.terapkan', $template), [
            'tanggal_mulai' => $targetTanggal,
            'tanggal_selesai' => $targetTanggal,
            'rotasi_shift' => 0,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('jadwal_shifts', [
            'karyawan_id' => $karyawanAktif->id,
            'tanggal' => $targetTanggal,
        ]);
        $this->assertDatabaseMissing('jadwal_shifts', [
            'karyawan_id' => $karyawanNonaktif->id,
            'tanggal' => $targetTanggal,
        ]);

        // Jika seluruh karyawan dalam template sudah nonaktif, tidak ada jadwal baru yang dibuat
        $karyawanAktif->update(['status' => StatusKaryawan::Nonaktif]);
        $tanggalBerikutnya = now()->addDays(6)->toDateString();

        $this->actingAs($hrd)->post(route('jadwal-shift.template.terapkan', $template), [
            'tanggal_mulai' => $tanggalBerikutnya,
            'tanggal_selesai' => $tanggalBerikutnya,
            'rotasi_shift' => 0,
        ])->assertRedirect()->assertInertiaFlash('toast.type', 'error');

        $this->assertDatabaseMissing('jadwal_shifts', [
            'tanggal' => $tanggalBerikutnya,
        ]);
    }

    public function test_template_includes_active_peserta_ojt_and_skips_expired_ojt(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $ojtAktif = PesertaOjt::factory()->create(['nama' => 'Raka OJT']);
        $ojtSelesai = PesertaOjt::factory()->selesai()->create(['nama' => 'Dina Selesai']);
        $shift = Shift::factory()->create();
        $tanggalAsal = now()->startOfWeek()->toDateString();

        JadwalShift::query()->create([
            'peserta_ojt_id' => $ojtAktif->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggalAsal,
        ]);
        JadwalShift::query()->create([
            'peserta_ojt_id' => $ojtSelesai->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggalAsal,
        ]);

        $this->actingAs($koordinator)->post(route('jadwal-shift.template.store'), [
            'nama' => 'Pola dengan OJT',
            'tanggal' => $tanggalAsal,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $template = TemplateJadwalShift::query()->where('nama', 'Pola dengan OJT')->firstOrFail();
        $this->assertDatabaseHas('template_jadwal_shift_items', [
            'template_jadwal_shift_id' => $template->id,
            'peserta_ojt_id' => $ojtAktif->id,
        ]);
        $this->assertDatabaseMissing('template_jadwal_shift_items', [
            'template_jadwal_shift_id' => $template->id,
            'peserta_ojt_id' => $ojtSelesai->id,
        ]);

        $targetTanggal = now()->addDays(5)->toDateString();

        $this->actingAs($koordinator)->post(route('jadwal-shift.template.terapkan', $template), [
            'tanggal_mulai' => $targetTanggal,
            'tanggal_selesai' => $targetTanggal,
            'rotasi_shift' => 0,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('jadwal_shifts', [
            'peserta_ojt_id' => $ojtAktif->id,
            'shift_id' => $shift->id,
            'tanggal' => $targetTanggal,
        ]);
    }
}
