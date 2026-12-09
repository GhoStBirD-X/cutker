<?php

namespace Tests\Feature\JadwalShift;

use App\Enums\StatusKaryawan;
use App\Http\Controllers\JadwalShift\TemplateJadwalShiftController;
use App\Models\Departemen;
use App\Models\Jabatan;
use App\Models\JadwalShift;
use App\Models\Karyawan;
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

    public function test_apply_template_with_tukar_1_3_acak_2_swaps_shifts_and_picks_3_random_consistent_across_range(): void
    {
        $hrd = $this->karyawanUser('hrd');

        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $posBuf1A = PosKerja::factory()->create(['nama_pos' => 'Buf.1 CG 2DP (Before Mach)']);
        $posBuf1B = PosKerja::factory()->create(['nama_pos' => 'Buf.1 CG 63 (Sander)']);
        $posBuf2A = PosKerja::factory()->create(['nama_pos' => 'Buffing 2 CG 54(pos 1)']);
        $posBuf2B = PosKerja::factory()->create(['nama_pos' => 'Buffing 2 CG BYW(pos 2)']);
        $posFinalA = PosKerja::factory()->create(['nama_pos' => 'Final CG 2DP']);
        $posFinalB = PosKerja::factory()->create(['nama_pos' => 'Final UB BJM']);
        $posMachining = PosKerja::factory()->create(['nama_pos' => 'Machining CG line 01']);
        $posBufOuter = PosKerja::factory()->create(['nama_pos' => 'Buffing Outer Tube']);

        $departemen = Departemen::factory()->create();
        $jabatan = Jabatan::factory()->create();
        $buatKaryawan = fn (): Karyawan => Karyawan::factory()->create([
            'departemen_id' => $departemen->id,
            'jabatan_id' => $jabatan->id,
        ]);

        // Shift 1 (Pagi): 2 Buffing 1, 2 Buffing 2, 2 Final, 2 non-eligible pos
        $kBuf1A = $buatKaryawan();
        $kBuf1B = $buatKaryawan();
        $kBuf2A = $buatKaryawan();
        $kBuf2B = $buatKaryawan();
        $kFinalA = $buatKaryawan();
        $kFinalB = $buatKaryawan();
        $kMachining = $buatKaryawan();
        $kBufOuter = $buatKaryawan();

        // Shift 2 (Siang) lama & Shift 3 (Malam) lama
        $kSiangLama = $buatKaryawan();
        $kMalamLama = $buatKaryawan();

        $template = TemplateJadwalShift::query()->create(['nama' => 'Pola Tukar 1-3 Acak 2']);
        $template->items()->createMany([
            ['karyawan_id' => $kBuf1A->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posBuf1A->id],
            ['karyawan_id' => $kBuf1B->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posBuf1B->id],
            ['karyawan_id' => $kBuf2A->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posBuf2A->id],
            ['karyawan_id' => $kBuf2B->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posBuf2B->id],
            ['karyawan_id' => $kFinalA->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posFinalA->id],
            ['karyawan_id' => $kFinalB->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posFinalB->id],
            ['karyawan_id' => $kMachining->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posMachining->id],
            ['karyawan_id' => $kBufOuter->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posBufOuter->id],
            ['karyawan_id' => $kSiangLama->id, 'shift_id' => $shiftSiang->id, 'pos_kerja_id' => $posBuf1A->id],
            ['karyawan_id' => $kMalamLama->id, 'shift_id' => $shiftMalam->id, 'pos_kerja_id' => $posFinalA->id],
        ]);

        $mulai = now()->addWeek()->startOfWeek();
        $selesai = $mulai->copy()->addDays(2);

        $this->actingAs($hrd)->post(route('jadwal-shift.template.terapkan', $template), [
            'tanggal_mulai' => $mulai->toDateString(),
            'tanggal_selesai' => $selesai->toDateString(),
            'rotasi_shift' => TemplateJadwalShiftController::ROTASI_TUKAR_1_3_ACAK_2,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $hari1 = $mulai->toDateString();
        $hari2 = $mulai->copy()->addDay()->toDateString();
        $hari3 = $selesai->toDateString();

        // Shift 2 baru berisi tepat 3 orang: 1 dari Buffing 1, 1 dari Buffing 2, 1 dari Final
        $shift2Hari1 = JadwalShift::query()
            ->whereDate('tanggal', $hari1)
            ->where('shift_id', $shiftSiang->id)
            ->pluck('karyawan_id')
            ->sort()
            ->values()
            ->all();

        $this->assertCount(3, $shift2Hari1);
        $this->assertCount(1, array_intersect($shift2Hari1, [$kBuf1A->id, $kBuf1B->id]));
        $this->assertCount(1, array_intersect($shift2Hari1, [$kBuf2A->id, $kBuf2B->id]));
        $this->assertCount(1, array_intersect($shift2Hari1, [$kFinalA->id, $kFinalB->id]));

        // 3 orang yang sama tetap berada di Shift 2 selama rentang tanggal
        foreach ([$hari2, $hari3] as $hari) {
            $shift2HariIni = JadwalShift::query()
                ->whereDate('tanggal', $hari)
                ->where('shift_id', $shiftSiang->id)
                ->pluck('karyawan_id')
                ->sort()
                ->values()
                ->all();

            $this->assertSame($shift2Hari1, $shift2HariIni);
        }

        // Shift 3 lama -> Shift 1 baru (hanya kMalamLama)
        $this->assertDatabaseHas('jadwal_shifts', [
            'karyawan_id' => $kMalamLama->id,
            'shift_id' => $shiftPagi->id,
            'pos_kerja_id' => $posFinalA->id,
            'tanggal' => $hari1,
        ]);

        // Shift 2 lama & Shift 1 non-kandidat -> Shift 3 baru
        foreach ([
            [$kSiangLama->id, $posBuf1A->id],
            [$kMachining->id, $posMachining->id],
            [$kBufOuter->id, $posBufOuter->id],
        ] as [$karyawanId, $posId]) {
            $this->assertDatabaseHas('jadwal_shifts', [
                'karyawan_id' => $karyawanId,
                'shift_id' => $shiftMalam->id,
                'pos_kerja_id' => $posId,
                'tanggal' => $hari1,
            ]);
        }

        // Total di Shift 3 pada hari 1 = 3 sisa kandidat Shift 1 + 2 non-kandidat Shift 1 + 1 Shift 2 lama = 6 orang
        $this->assertSame(
            6,
            JadwalShift::query()->whereDate('tanggal', $hari1)->where('shift_id', $shiftMalam->id)->count(),
        );
    }

    public function test_apply_template_with_tukar_1_3_acak_2_handles_partial_categories_gracefully(): void
    {
        $hrd = $this->karyawanUser('hrd');

        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $shiftMalam = Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);

        $posBuf1 = PosKerja::factory()->create(['nama_pos' => 'Buffing 1 Line A']);
        $posMachining = PosKerja::factory()->create(['nama_pos' => 'Machining UB B74']);

        $kBuf1 = $this->karyawanUser('karyawan')->karyawan;
        $kMachining = $this->karyawanUser('karyawan')->karyawan;

        $template = TemplateJadwalShift::query()->create(['nama' => 'Pola Parsial']);
        $template->items()->createMany([
            ['karyawan_id' => $kBuf1->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posBuf1->id],
            ['karyawan_id' => $kMachining->id, 'shift_id' => $shiftPagi->id, 'pos_kerja_id' => $posMachining->id],
        ]);

        $targetTanggal = now()->addDays(4)->toDateString();

        $this->actingAs($hrd)->post(route('jadwal-shift.template.terapkan', $template), [
            'tanggal_mulai' => $targetTanggal,
            'tanggal_selesai' => $targetTanggal,
            'rotasi_shift' => TemplateJadwalShiftController::ROTASI_TUKAR_1_3_ACAK_2,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('jadwal_shifts', [
            'karyawan_id' => $kBuf1->id,
            'shift_id' => $shiftSiang->id,
            'pos_kerja_id' => $posBuf1->id,
            'tanggal' => $targetTanggal,
        ]);
        $this->assertDatabaseHas('jadwal_shifts', [
            'karyawan_id' => $kMachining->id,
            'shift_id' => $shiftMalam->id,
            'pos_kerja_id' => $posMachining->id,
            'tanggal' => $targetTanggal,
        ]);
    }

    public function test_apply_template_with_tukar_1_3_acak_2_requires_three_shifts_and_rejects_invalid_value(): void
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
            'rotasi_shift' => TemplateJadwalShiftController::ROTASI_TUKAR_1_3_ACAK_2,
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
}
