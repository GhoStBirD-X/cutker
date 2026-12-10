<?php

namespace Tests\Feature\JadwalShift;

use App\Enums\StatusIzinLembur;
use App\Models\IzinLembur;
use App\Models\JadwalShift;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\PosKerja;
use App\Models\Shift;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithKaryawan;
use Tests\TestCase;

class LemburTerpisahTest extends TestCase
{
    use InteractsWithKaryawan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_koordinator_dapat_menambah_ot_di_pos_berbeda_tanpa_mengubah_shift_reguler(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawan = $this->karyawanUser('karyawan');
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $posReguler = PosKerja::factory()->create(['nama_pos' => 'Machining Line A', 'urutan' => 1]);
        $posOt = PosKerja::factory()->create(['nama_pos' => 'Cleaning Line B', 'urutan' => 2]);

        $jadwal = JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shiftPagi->id,
            'pos_kerja_id' => $posReguler->id,
            'tanggal' => '2030-01-03',
            'jam_lembur' => null,
        ]);

        $this->actingAs($koordinator)->post(route('jadwal-shift.lembur.store'), [
            'karyawan_ids' => [$karyawan->karyawan->id],
            'tanggal' => '2030-01-03',
            'shift_id' => $shiftPagi->id,
            'pos_kerja_id' => $posOt->id,
            'jam_lembur' => 2,
            'catatan' => 'Bantu cleaning line B',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        // Shift reguler tetap di Pos A tanpa jam_lembur
        $this->assertDatabaseHas('jadwal_shifts', [
            'id' => $jadwal->id,
            'pos_kerja_id' => $posReguler->id,
            'jam_lembur' => null,
        ]);

        // Entri OT tersimpan terpisah di Pos B
        $this->assertDatabaseHas('lemburs', [
            'karyawan_id' => $karyawan->karyawan->id,
            'tanggal' => '2030-01-03',
            'shift_id' => $shiftPagi->id,
            'pos_kerja_id' => $posOt->id,
            'jam_lembur' => 2,
            'catatan' => 'Bantu cleaning line B',
        ]);

        // Halaman jadwal-shift memuat lemburs terpisah
        $this->actingAs($koordinator)
            ->get(route('jadwal-shift.index', ['bulan' => 1, 'tahun' => 2030]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('lemburs', 1)
                ->where('lemburs.0.pos_kerja_id', $posOt->id)
            );
    }

    public function test_multi_entri_ot_dalam_sehari_dihitung_tul_kumulatif_dan_memicu_warning_jika_lewat_4_jam(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $hrd = $this->karyawanUser('hrd');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();
        $posB = PosKerja::factory()->create(['nama_pos' => 'Pos B', 'urutan' => 1]);
        $posC = PosKerja::factory()->create(['nama_pos' => 'Pos C', 'urutan' => 2]);

        // 2030-01-03 = Kamis (hari kerja biasa)
        // Entri OT #1: 2 jam di Pos B
        $this->actingAs($koordinator)->post(route('jadwal-shift.lembur.store'), [
            'karyawan_id' => $karyawan->karyawan->id,
            'tanggal' => '2030-01-03',
            'shift_id' => $shift->id,
            'pos_kerja_id' => $posB->id,
            'jam_lembur' => 2,
        ])->assertRedirect()->assertInertiaFlash('toast.type', 'success');

        // Entri OT #2: 2.5 jam di Pos C -> total hari ini 4.5 jam (> 4 jam -> soft warning)
        $this->actingAs($koordinator)->post(route('jadwal-shift.lembur.store'), [
            'karyawan_id' => $karyawan->karyawan->id,
            'tanggal' => '2030-01-03',
            'shift_id' => $shift->id,
            'pos_kerja_id' => $posC->id,
            'jam_lembur' => 2.5,
        ])->assertRedirect()->assertInertiaFlash('toast.type', 'warning');

        // Laporan menghitung TUL KUMULATIF harian: 4.5 jam hari kerja = 1*1.5 + 3.5*2 = 8.5 TUL
        $this->actingAs($hrd)
            ->get(route('laporan.index', ['dari' => '2030-01-01', 'sampai' => '2030-01-31']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('lemburSummary.0.karyawan_id', $karyawan->karyawan->id)
                ->where('lemburSummary.0.total_jam_lembur', 4.5)
                ->where('lemburSummary.0.total_poin_tul', 8.5)
                ->where('lemburSummary.0.jumlah_hari_lembur', 1)
                ->where('lemburSummary.0.melebihi_batas_harian', true)
            );
    }

    public function test_shift_reguler_sabtu_tidak_otomatis_ot_dan_ot_terpisah_sabtu_mendapat_17_dan_25_tul(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();
        $posA = PosKerja::factory()->create(['nama_pos' => 'Pos A']);
        $posB = PosKerja::factory()->create(['nama_pos' => 'Pos B']);

        // 2030-01-05 = Sabtu: shift reguler saja tidak lagi otomatis OT
        JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'pos_kerja_id' => $posA->id,
            'tanggal' => '2030-01-05',
            'jam_lembur' => null,
        ]);

        $this->actingAs($hrd)
            ->get(route('laporan.index', ['dari' => '2030-01-01', 'sampai' => '2030-01-31']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('lemburSummary', 0));

        // Tambah entri OT terpisah 8 jam di Pos A -> 17 TUL
        Lembur::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'pos_kerja_id' => $posA->id,
            'tanggal' => '2030-01-05',
            'jam_lembur' => 8,
        ]);

        $this->actingAs($hrd)
            ->get(route('laporan.index', ['dari' => '2030-01-01', 'sampai' => '2030-01-31']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('lemburSummary.0.total_jam_lembur', 8)
                ->where('lemburSummary.0.total_poin_tul', 17)
                ->where('lemburSummary.0.jam_hari_libur', 8)
                ->where('lemburSummary.0.poin_tul_hari_libur', 17)
            );

        // Tambah entri OT terpisah 2 jam di Pos B -> kumulatif 10 jam = 25 TUL
        Lembur::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'pos_kerja_id' => $posB->id,
            'tanggal' => '2030-01-05',
            'jam_lembur' => 2,
        ]);

        $this->actingAs($hrd)
            ->get(route('laporan.index', ['dari' => '2030-01-01', 'sampai' => '2030-01-31']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('lemburSummary.0.total_jam_lembur', 10)
                ->where('lemburSummary.0.total_poin_tul', 25)
                ->where('lemburSummary.0.jam_hari_libur', 10)
                ->where('lemburSummary.0.poin_tul_hari_libur', 25)
            );
    }

    public function test_koordinator_dapat_memindahkan_pos_ot_dan_menghapus_ot_terpisah(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawan = $this->karyawanUser('karyawan');
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang']);
        $posA = PosKerja::factory()->create();
        $posB = PosKerja::factory()->create();

        $lembur = Lembur::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'tanggal' => '2030-01-03',
            'shift_id' => $shiftPagi->id,
            'pos_kerja_id' => $posA->id,
            'jam_lembur' => 1.5,
        ]);

        $this->actingAs($koordinator)
            ->patch(route('jadwal-shift.lembur.update', $lembur), [
                'shift_id' => $shiftSiang->id,
                'pos_kerja_id' => $posB->id,
                'jam_lembur' => 2.5,
                'catatan' => 'Pindah ke Pos B',
            ])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('lemburs', [
            'id' => $lembur->id,
            'shift_id' => $shiftSiang->id,
            'pos_kerja_id' => $posB->id,
            'jam_lembur' => 2.5,
            'catatan' => 'Pindah ke Pos B',
        ]);

        $this->actingAs($koordinator)
            ->delete(route('jadwal-shift.lembur.destroy', $lembur))
            ->assertRedirect();

        $this->assertDatabaseMissing('lemburs', ['id' => $lembur->id]);
    }

    public function test_izin_lembur_dari_entri_ot_terpisah_memindahkan_ot_ke_pengganti_tanpa_mengubah_shift_reguler(): void
    {
        Notification::fake();

        $koordinator = $this->karyawanUser('koordinator_shift');
        $pengaju = $this->karyawanUser('karyawan');
        $pengganti = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();
        $posReguler = PosKerja::factory()->create(['nama_pos' => 'Pos Reguler']);
        $posOt = PosKerja::factory()->create(['nama_pos' => 'Pos OT Khusus']);

        $jadwalReguler = JadwalShift::factory()->create([
            'karyawan_id' => $pengaju->karyawan->id,
            'shift_id' => $shift->id,
            'pos_kerja_id' => $posReguler->id,
            'tanggal' => '2030-01-08',
            'jam_lembur' => null,
        ]);

        $lembur = Lembur::factory()->create([
            'karyawan_id' => $pengaju->karyawan->id,
            'shift_id' => $shift->id,
            'pos_kerja_id' => $posOt->id,
            'tanggal' => '2030-01-08',
            'jam_lembur' => 2,
        ]);

        $this->actingAs($pengaju)->post(route('izin-lembur.store'), [
            'lembur_id' => $lembur->id,
            'alasan' => 'Ada keperluan mendadak',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $izin = IzinLembur::query()->where('lembur_id', $lembur->id)->firstOrFail();

        $this->actingAs($koordinator)
            ->post(route('izin-lembur.approve', $izin), ['pengganti_id' => $pengganti->karyawan->id])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('izin_lemburs', [
            'id' => $izin->id,
            'status' => StatusIzinLembur::Disetujui->value,
            'pengganti_id' => $pengganti->karyawan->id,
        ]);

        // Shift reguler pengaju tetap di Pos Reguler
        $this->assertDatabaseHas('jadwal_shifts', [
            'id' => $jadwalReguler->id,
            'karyawan_id' => $pengaju->karyawan->id,
            'pos_kerja_id' => $posReguler->id,
        ]);

        // Entri OT berpindah ke pengganti pada Pos OT yang sama
        $this->assertDatabaseHas('lemburs', [
            'id' => $lembur->id,
            'karyawan_id' => $pengganti->karyawan->id,
            'pos_kerja_id' => $posOt->id,
            'jam_lembur' => 2,
        ]);
    }

    public function test_presisi_empat_desimal_menjaga_nilai_tul_dan_jam_menit_tetap_akurat(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $hrd = $this->karyawanUser('hrd');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();

        // 2030-01-03 = Kamis (hari kerja): input 1 TUL -> 0.6667 jam (40 menit)
        $this->actingAs($koordinator)->post(route('jadwal-shift.lembur.store'), [
            'karyawan_id' => $karyawan->karyawan->id,
            'tanggal' => '2030-01-03',
            'shift_id' => $shift->id,
            'jam_lembur' => 0.6667,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        // 2030-01-05 = Sabtu (hari libur): input 15 TUL -> 7.3333 jam (7 jam 20 menit)
        $this->actingAs($koordinator)->post(route('jadwal-shift.lembur.store'), [
            'karyawan_id' => $karyawan->karyawan->id,
            'tanggal' => '2030-01-05',
            'shift_id' => $shift->id,
            'jam_lembur' => 7.3333,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->actingAs($hrd)
            ->get(route('laporan.index', ['dari' => '2030-01-01', 'sampai' => '2030-01-31']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('lemburSummary.0.poin_tul_hari_kerja', 1)
                ->where('lemburSummary.0.poin_tul_hari_libur', 15)
                ->where('lemburSummary.0.total_poin_tul', 16)
            );
    }

    public function test_store_lembur_rejects_nonaktif_karyawan(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawanNonaktif = Karyawan::factory()->nonaktif()->create();
        $shift = Shift::factory()->create();

        $this->actingAs($koordinator)->post(route('jadwal-shift.lembur.store'), [
            'karyawan_ids' => [$karyawanNonaktif->id],
            'tanggal' => '2030-01-03',
            'shift_id' => $shift->id,
            'jam_lembur' => 2,
        ])->assertSessionHasErrors('karyawan_ids');

        $this->actingAs($koordinator)->post(route('jadwal-shift.lembur.store'), [
            'karyawan_id' => $karyawanNonaktif->id,
            'tanggal' => '2030-01-03',
            'shift_id' => $shift->id,
            'jam_lembur' => 2,
        ])->assertSessionHasErrors('karyawan_id');

        $this->assertDatabaseCount('lemburs', 0);
    }

    public function test_koordinator_dapat_menghapus_massal_semua_ot_terpilih(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawanBiasa = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();

        $l1 = Lembur::factory()->create(['tanggal' => '2030-01-05', 'shift_id' => $shift->id, 'jam_lembur' => 2]);
        $l2 = Lembur::factory()->create(['tanggal' => '2030-01-05', 'shift_id' => $shift->id, 'jam_lembur' => 3]);
        $l3 = Lembur::factory()->create(['tanggal' => '2030-01-06', 'shift_id' => $shift->id, 'jam_lembur' => 2]);

        // Karyawan biasa ditolak 403
        $this->actingAs($karyawanBiasa)->post(route('jadwal-shift.lembur.hapus-massal'), [
            'lembur_ids' => [$l1->id, $l2->id],
        ])->assertForbidden();

        // Koordinator menghapus 2 OT terpilih sekaligus (OT tanggal lain tetap utuh)
        $this->actingAs($koordinator)->post(route('jadwal-shift.lembur.hapus-massal'), [
            'lembur_ids' => [$l1->id, $l2->id],
        ])->assertRedirect();

        $this->assertDatabaseMissing('lemburs', ['id' => $l1->id]);
        $this->assertDatabaseMissing('lemburs', ['id' => $l2->id]);
        $this->assertDatabaseHas('lemburs', ['id' => $l3->id]);
    }
}
