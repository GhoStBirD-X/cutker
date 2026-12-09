<?php

namespace Tests\Feature\JadwalShift;

use App\Enums\StatusKaryawan;
use App\Models\HariLibur;
use App\Models\JadwalShift;
use App\Models\Karyawan;
use App\Models\PosKerja;
use App\Models\Shift;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithKaryawan;
use Tests\TestCase;

class JadwalShiftManagementTest extends TestCase
{
    use InteractsWithKaryawan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_koordinator_shift_can_bulk_add_jadwal_across_all_departments(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $rekanSatuDepartemen = $this->karyawanUser('karyawan', ['departemen_id' => $koordinator->karyawan->departemen_id]);
        $rekanDepartemenLain = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();

        $response = $this->actingAs($koordinator)->post(route('jadwal-shift.store'), [
            'karyawan_ids' => [$rekanSatuDepartemen->karyawan->id, $rekanDepartemenLain->karyawan->id],
            'shift_id' => $shift->id,
            'tanggal_mulai' => now()->addDay()->toDateString(),
            'tanggal_selesai' => now()->addDay()->toDateString(),
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('jadwal_shifts', ['karyawan_id' => $rekanSatuDepartemen->karyawan->id]);
        $this->assertDatabaseHas('jadwal_shifts', ['karyawan_id' => $rekanDepartemenLain->karyawan->id]);
    }

    public function test_bulk_add_creates_one_jadwal_per_karyawan_per_day_in_range(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawanA = $this->karyawanUser('karyawan');
        $karyawanB = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();

        $response = $this->actingAs($hrd)->post(route('jadwal-shift.store'), [
            'karyawan_ids' => [$karyawanA->karyawan->id, $karyawanB->karyawan->id],
            'shift_id' => $shift->id,
            'tanggal_mulai' => now()->addDay()->toDateString(),
            'tanggal_selesai' => now()->addDays(4)->toDateString(),
        ]);

        $response->assertRedirect();
        // 2 karyawan x 4 hari = 8 record
        $this->assertDatabaseCount('jadwal_shifts', 8);
    }

    public function test_bulk_add_overwrites_existing_jadwal_on_the_same_day_instead_of_duplicating(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = $this->karyawanUser('karyawan');
        $shiftLama = Shift::factory()->create();
        $shiftBaru = Shift::factory()->create();
        $tanggal = now()->addDay()->toDateString();

        JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shiftLama->id,
            'tanggal' => $tanggal,
        ]);

        $response = $this->actingAs($hrd)->post(route('jadwal-shift.store'), [
            'karyawan_ids' => [$karyawan->karyawan->id],
            'shift_id' => $shiftBaru->id,
            'tanggal_mulai' => $tanggal,
            'tanggal_selesai' => $tanggal,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseCount('jadwal_shifts', 1);
        $this->assertDatabaseHas('jadwal_shifts', ['karyawan_id' => $karyawan->karyawan->id, 'shift_id' => $shiftBaru->id]);
    }

    public function test_store_redirects_to_the_month_of_tanggal_mulai_so_the_new_jadwal_is_visible(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();
        $tanggalMulai = now()->addMonths(2)->startOfMonth()->addDays(2);

        // HRD sedang melihat bulan/departemen yang berbeda dari jadwal yang
        // mau diinput -- ini skenario yang sebelumnya bikin karyawan yang
        // baru diinput "hilang" karena redirect balik ke filter lama.
        $response = $this->actingAs($hrd)->post(route('jadwal-shift.store', [
            'bulan' => now()->month,
            'tahun' => now()->year,
            'departemen_id' => $hrd->karyawan->departemen_id,
        ]), [
            'karyawan_ids' => [$karyawan->karyawan->id],
            'shift_id' => $shift->id,
            'tanggal_mulai' => $tanggalMulai->toDateString(),
            'tanggal_selesai' => $tanggalMulai->toDateString(),
        ]);

        $response->assertRedirect(route('jadwal-shift.index', [
            'bulan' => $tanggalMulai->month,
            'tahun' => $tanggalMulai->year,
        ]));

        $indexResponse = $this->actingAs($hrd)->get($response->headers->get('Location'));

        $indexResponse->assertInertia(fn ($page) => $page
            ->component('jadwal-shift/calendar')
            ->has('jadwals', 1)
        );
    }

    public function test_hrd_can_bulk_delete_jadwal_shift(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawanA = $this->karyawanUser('karyawan');
        $karyawanB = $this->karyawanUser('karyawan');
        $jadwalA = JadwalShift::factory()->create(['karyawan_id' => $karyawanA->karyawan->id]);
        $jadwalB = JadwalShift::factory()->create(['karyawan_id' => $karyawanB->karyawan->id]);
        $jadwalLain = JadwalShift::factory()->create();

        $response = $this->actingAs($hrd)->post(route('jadwal-shift.hapus-massal'), [
            'jadwal_shift_ids' => [$jadwalA->id, $jadwalB->id],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseMissing('jadwal_shifts', ['id' => $jadwalA->id]);
        $this->assertDatabaseMissing('jadwal_shifts', ['id' => $jadwalB->id]);
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwalLain->id]);
    }

    public function test_karyawan_cannot_bulk_delete_jadwal_shift(): void
    {
        $karyawan = $this->karyawanUser('karyawan');
        $jadwal = JadwalShift::factory()->create(['karyawan_id' => $karyawan->karyawan->id]);

        $response = $this->actingAs($karyawan)->post(route('jadwal-shift.hapus-massal'), [
            'jadwal_shift_ids' => [$jadwal->id],
        ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwal->id]);
    }

    public function test_koordinator_shift_can_delete_jadwal_from_any_departemen(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawanDepartemenLain = $this->karyawanUser('karyawan');
        $jadwal = JadwalShift::factory()->create(['karyawan_id' => $karyawanDepartemenLain->karyawan->id]);

        $response = $this->actingAs($koordinator)->delete(route('jadwal-shift.destroy', $jadwal));

        $response->assertRedirect();
        $this->assertDatabaseMissing('jadwal_shifts', ['id' => $jadwal->id]);
    }

    public function test_date_range_longer_than_31_days_is_rejected(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();

        $response = $this->actingAs($hrd)->post(route('jadwal-shift.store'), [
            'karyawan_ids' => [$karyawan->karyawan->id],
            'shift_id' => $shift->id,
            'tanggal_mulai' => now()->addDay()->toDateString(),
            'tanggal_selesai' => now()->addDays(40)->toDateString(),
        ]);

        $response->assertSessionHasErrors('tanggal_selesai');
    }

    public function test_hrd_can_set_jam_lembur_on_a_jadwal_shift(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = $this->karyawanUser('karyawan');
        $jadwal = JadwalShift::factory()->create(['karyawan_id' => $karyawan->karyawan->id]);

        $response = $this->actingAs($hrd)->patch(route('jadwal-shift.update-lembur', $jadwal), [
            'jam_lembur' => 2.25,
            'catatan_lembur' => 'Lembur tutup buku bulanan',
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('jadwal_shifts', [
            'id' => $jadwal->id,
            'jam_lembur' => 2.25,
            'catatan_lembur' => 'Lembur tutup buku bulanan',
        ]);
    }

    public function test_koordinator_shift_can_set_jam_lembur_for_any_departemen(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawanDepartemenLain = $this->karyawanUser('karyawan');
        $jadwal = JadwalShift::factory()->create(['karyawan_id' => $karyawanDepartemenLain->karyawan->id]);

        $response = $this->actingAs($koordinator)->patch(route('jadwal-shift.update-lembur', $jadwal), [
            'jam_lembur' => 3,
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwal->id, 'jam_lembur' => 3]);
    }

    public function test_koordinator_shift_can_view_jadwal_shift_across_all_departments(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawanDepartemenLain = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();
        $tanggal = now()->startOfMonth()->addDays(2)->toDateString();

        JadwalShift::factory()->create([
            'karyawan_id' => $karyawanDepartemenLain->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
        ]);

        $response = $this->actingAs($koordinator)->get(route('jadwal-shift.index', [
            'bulan' => now()->month,
            'tahun' => now()->year,
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('jadwals', 1)
            ->where('jadwals.0.karyawan_id', $karyawanDepartemenLain->karyawan->id)
            ->where('departemenTerkunci', false)
        );
    }

    public function test_jadwal_tanggal_is_serialized_as_plain_date_not_iso_datetime(): void
    {
        // Kalender di frontend mencocokkan `jadwal.tanggal` dengan string
        // "YYYY-MM-DD" polos (mis. dari input tanggal). Kalau Eloquent
        // menyerialisasikannya sebagai ISO datetime penuh (format default
        // untuk cast "date"), pencocokan itu tidak akan pernah berhasil dan
        // karyawan yang sudah dijadwalkan akan terlihat "hilang" di kalender
        // walaupun datanya tersimpan benar di database.
        $hrd = $this->karyawanUser('hrd');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();
        $tanggal = now()->startOfMonth()->addDays(2)->toDateString();

        JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
        ]);

        $response = $this->actingAs($hrd)->get(route('jadwal-shift.index', [
            'bulan' => now()->month,
            'tahun' => now()->year,
        ]));

        $response->assertInertia(fn ($page) => $page
            ->where('jadwals.0.tanggal', $tanggal)
        );
    }

    public function test_jam_lembur_above_12_hours_is_rejected(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = $this->karyawanUser('karyawan');
        $jadwal = JadwalShift::factory()->create(['karyawan_id' => $karyawan->karyawan->id]);

        $response = $this->actingAs($hrd)->patch(route('jadwal-shift.update-lembur', $jadwal), [
            'jam_lembur' => 13,
        ]);

        $response->assertSessionHasErrors('jam_lembur');
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwal->id, 'jam_lembur' => null]);
    }

    public function test_karyawan_without_jadwal_shift_permission_is_forbidden(): void
    {
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();

        $response = $this->actingAs($karyawan)->post(route('jadwal-shift.store'), [
            'karyawan_ids' => [$karyawan->karyawan->id],
            'shift_id' => $shift->id,
            'tanggal_mulai' => now()->addDay()->toDateString(),
            'tanggal_selesai' => now()->addDay()->toDateString(),
        ]);

        $response->assertForbidden();
    }

    public function test_kepala_bagian_can_view_jadwal_shift_across_all_departments(): void
    {
        $kepalaBagian = $this->karyawanUser('kepala_bagian');
        $karyawanDepartemenLain = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();
        $tanggal = now()->startOfMonth()->addDays(2)->toDateString();

        JadwalShift::factory()->create([
            'karyawan_id' => $karyawanDepartemenLain->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
        ]);

        $response = $this->actingAs($kepalaBagian)->get(route('jadwal-shift.index', [
            'bulan' => now()->month,
            'tahun' => now()->year,
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('jadwals', 1)
            ->where('jadwals.0.karyawan_id', $karyawanDepartemenLain->karyawan->id)
            ->where('karyawans', [])
        );
    }

    public function test_manager_can_view_jadwal_shift_across_all_departments(): void
    {
        $manager = $this->karyawanUser('manager');
        $karyawanDepartemenLain = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();
        $tanggal = now()->startOfMonth()->addDays(2)->toDateString();

        JadwalShift::factory()->create([
            'karyawan_id' => $karyawanDepartemenLain->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
        ]);

        $response = $this->actingAs($manager)->get(route('jadwal-shift.index', [
            'bulan' => now()->month,
            'tahun' => now()->year,
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('jadwals', 1)
            ->where('jadwals.0.karyawan_id', $karyawanDepartemenLain->karyawan->id)
            ->where('karyawans', [])
        );
    }

    public function test_kepala_bagian_cannot_create_jadwal_shift(): void
    {
        $kepalaBagian = $this->karyawanUser('kepala_bagian');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();

        $response = $this->actingAs($kepalaBagian)->post(route('jadwal-shift.store'), [
            'karyawan_ids' => [$karyawan->karyawan->id],
            'shift_id' => $shift->id,
            'tanggal_mulai' => now()->addDay()->toDateString(),
            'tanggal_selesai' => now()->addDay()->toDateString(),
        ]);

        $response->assertForbidden();
    }

    public function test_index_includes_nip_for_karyawan_options_and_pos_kerjas(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawanA = $this->karyawanUser('karyawan', ['nama' => 'Budi Santoso', 'nip' => 'NPK-1001']);
        $karyawanB = $this->karyawanUser('karyawan', ['nama' => 'Budi Santoso', 'nip' => 'NPK-1002']);
        $pos = PosKerja::factory()->create(['nama_pos' => 'Pos 1']);

        $response = $this->actingAs($hrd)->get(route('jadwal-shift.index', [
            'bulan' => now()->month,
            'tahun' => now()->year,
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('posKerjas', 1)
            ->where('posKerjas.0.id', $pos->id)
            ->where('posKerjas.0.nama_pos', 'Pos 1')
            ->where('karyawans', fn ($karyawans) => collect($karyawans)->contains(
                fn ($k) => $k['id'] === $karyawanA->karyawan->id && $k['nip'] === 'NPK-1001',
            ) && collect($karyawans)->contains(
                fn ($k) => $k['id'] === $karyawanB->karyawan->id && $k['nip'] === 'NPK-1002',
            ))
        );
    }

    public function test_store_can_set_optional_pos_kerja_and_update_later(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();
        $posA = PosKerja::factory()->create(['nama_pos' => 'Pos A']);
        $posB = PosKerja::factory()->create(['nama_pos' => 'Pos B']);
        $tanggal = now()->addDay()->toDateString();

        // Buat jadwal dulu tanpa pos kerja
        $this->actingAs($koordinator)->post(route('jadwal-shift.store'), [
            'karyawan_ids' => [$karyawan->karyawan->id],
            'shift_id' => $shift->id,
            'tanggal_mulai' => $tanggal,
            'tanggal_selesai' => $tanggal,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $jadwal = JadwalShift::query()->where('karyawan_id', $karyawan->karyawan->id)->firstOrFail();
        $this->assertNull($jadwal->pos_kerja_id);

        // Tempatkan di Pos A
        $this->actingAs($koordinator)
            ->patch(route('jadwal-shift.update-pos-kerja', $jadwal), ['pos_kerja_id' => $posA->id])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwal->id, 'pos_kerja_id' => $posA->id]);

        // Pindah ke Pos B menyesuaikan keadaan
        $this->actingAs($koordinator)
            ->patch(route('jadwal-shift.update-pos-kerja', $jadwal), ['pos_kerja_id' => $posB->id])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwal->id, 'pos_kerja_id' => $posB->id]);

        // Kosongkan pos kerja kembali
        $this->actingAs($koordinator)
            ->patch(route('jadwal-shift.update-pos-kerja', $jadwal), ['pos_kerja_id' => null])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwal->id, 'pos_kerja_id' => null]);
    }

    public function test_store_with_pos_kerja_and_bulk_update_pos_kerja(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawanA = $this->karyawanUser('karyawan');
        $karyawanB = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();
        $posA = PosKerja::factory()->create(['nama_pos' => 'Pos Awal']);
        $posB = PosKerja::factory()->create(['nama_pos' => 'Pos Baru']);
        $tanggal = now()->addDay()->toDateString();

        $this->actingAs($hrd)->post(route('jadwal-shift.store'), [
            'karyawan_ids' => [$karyawanA->karyawan->id, $karyawanB->karyawan->id],
            'shift_id' => $shift->id,
            'pos_kerja_id' => $posA->id,
            'tanggal_mulai' => $tanggal,
            'tanggal_selesai' => $tanggal,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $jadwalIds = JadwalShift::query()->pluck('id')->all();
        $this->assertCount(2, $jadwalIds);
        $this->assertDatabaseHas('jadwal_shifts', ['karyawan_id' => $karyawanA->karyawan->id, 'pos_kerja_id' => $posA->id]);
        $this->assertDatabaseHas('jadwal_shifts', ['karyawan_id' => $karyawanB->karyawan->id, 'pos_kerja_id' => $posA->id]);

        // Pindah massal ke Pos Baru
        $this->actingAs($hrd)->post(route('jadwal-shift.pos-kerja-massal'), [
            'jadwal_shift_ids' => $jadwalIds,
            'pos_kerja_id' => $posB->id,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('jadwal_shifts', ['karyawan_id' => $karyawanA->karyawan->id, 'pos_kerja_id' => $posB->id]);
        $this->assertDatabaseHas('jadwal_shifts', ['karyawan_id' => $karyawanB->karyawan->id, 'pos_kerja_id' => $posB->id]);
    }

    public function test_karyawan_cannot_update_pos_kerja(): void
    {
        $karyawan = $this->karyawanUser('karyawan');
        $jadwal = JadwalShift::factory()->create(['karyawan_id' => $karyawan->karyawan->id]);
        $pos = PosKerja::factory()->create();

        $this->actingAs($karyawan)
            ->patch(route('jadwal-shift.update-pos-kerja', $jadwal), ['pos_kerja_id' => $pos->id])
            ->assertForbidden();

        $this->actingAs($karyawan)
            ->patch(route('jadwal-shift.update', $jadwal), [
                'shift_id' => $jadwal->shift_id,
                'pos_kerja_id' => $pos->id,
            ])
            ->assertForbidden();

        $this->actingAs($karyawan)
            ->post(route('jadwal-shift.pos-kerja-massal'), [
                'jadwal_shift_ids' => [$jadwal->id],
                'pos_kerja_id' => $pos->id,
            ])
            ->assertForbidden();
    }

    public function test_koordinator_can_update_shift_pos_kerja_and_lembur_in_one_request(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawan = $this->karyawanUser('karyawan');
        $shiftPagi = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftSiang = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $posAwal = PosKerja::factory()->create(['nama_pos' => 'Pos A', 'urutan' => 1]);
        $posBaru = PosKerja::factory()->create(['nama_pos' => 'Pos B', 'urutan' => 2]);

        $jadwal = JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shiftPagi->id,
            'pos_kerja_id' => $posAwal->id,
        ]);

        $this->actingAs($koordinator)
            ->patch(route('jadwal-shift.update', $jadwal), [
                'shift_id' => $shiftSiang->id,
                'pos_kerja_id' => $posBaru->id,
                'jam_lembur' => 0.75,
                'catatan_lembur' => 'Kejar target produksi',
                'simbol' => '*',
            ])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('jadwal_shifts', [
            'id' => $jadwal->id,
            'shift_id' => $shiftSiang->id,
            'pos_kerja_id' => $posBaru->id,
            'jam_lembur' => 0.75,
            'catatan_lembur' => 'Kejar target produksi',
        ]);
        $this->assertDatabaseHas('karyawans', [
            'id' => $karyawan->karyawan->id,
            'simbol' => '*',
        ]);
    }

    public function test_jam_lembur_menerima_durasi_jam_bebas_termasuk_pecahan_desimal(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawan = $this->karyawanUser('karyawan');
        $jadwal = JadwalShift::factory()->create(['karyawan_id' => $karyawan->karyawan->id]);

        // Durasi bebas dalam satuan jam (tidak dibatasi kelipatan 45 menit maupun 0,5 jam)
        foreach ([0.25, 0.5, 0.75, 1, 1.25, 1.5, 2.5, 4] as $jam) {
            $this->actingAs($koordinator)
                ->patch(route('jadwal-shift.update-lembur', $jadwal), ['jam_lembur' => $jam])
                ->assertRedirect()
                ->assertSessionDoesntHaveErrors();

            $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwal->id, 'jam_lembur' => $jam]);
        }

        // Nilai negatif ditolak
        $this->actingAs($koordinator)
            ->patch(route('jadwal-shift.update-lembur', $jadwal), ['jam_lembur' => -0.5])
            ->assertSessionHasErrors('jam_lembur');
    }

    public function test_index_orders_pos_kerjas_by_urutan_and_shifts_by_jam_mulai(): void
    {
        $hrd = $this->karyawanUser('hrd');
        Shift::factory()->create(['nama_shift' => 'Malam', 'jam_mulai' => '23:00', 'jam_selesai' => '07:30']);
        Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);

        PosKerja::factory()->create(['nama_pos' => 'Z Machining', 'urutan' => 1]);
        PosKerja::factory()->create(['nama_pos' => 'A Cleaning', 'urutan' => 2]);

        $this->actingAs($hrd)
            ->get(route('jadwal-shift.index', [
                'bulan' => now()->month,
                'tahun' => now()->year,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('shifts.0.nama_shift', 'Pagi')
                ->where('shifts.1.nama_shift', 'Siang')
                ->where('shifts.2.nama_shift', 'Malam')
                ->where('posKerjas.0.nama_pos', 'Z Machining')
                ->where('posKerjas.1.nama_pos', 'A Cleaning')
            );
    }

    public function test_lembur_hari_kerja_di_atas_4_jam_tetap_disimpan_dengan_soft_warning_toast(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30', 'jam_selesai_jumat' => '16:30']);

        // 2030-01-04 = Jumat (hari kerja biasa)
        $jadwal = JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => '2030-01-04',
        ]);

        // 4.5 jam (> 4 jam batas harian hari kerja PP 35/2021)
        $response = $this->actingAs($koordinator)->patch(route('jadwal-shift.update-lembur', $jadwal), [
            'jam_lembur' => 4.5,
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();
        $response->assertInertiaFlash('toast.type', 'warning');
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwal->id, 'jam_lembur' => 4.5]);
    }

    public function test_lembur_hari_libur_di_atas_4_jam_tidak_memicu_warning_batas_hari_kerja(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();

        // 2030-01-05 = Sabtu (hari istirahat mingguan, maks 12 jam)
        $jadwal = JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => '2030-01-05',
        ]);

        $response = $this->actingAs($koordinator)->patch(route('jadwal-shift.update-lembur', $jadwal), [
            'jam_lembur' => 9,
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();
        $response->assertInertiaFlash('toast.type', 'success');
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwal->id, 'jam_lembur' => 9]);
    }

    public function test_lembur_mingguan_hari_kerja_di_atas_18_jam_memicu_soft_warning_toast(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawan = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();

        // Senin-Kamis 2030-01-07..10 masing-masing 3.75 jam = 15 jam
        foreach (['2030-01-07', '2030-01-08', '2030-01-09', '2030-01-10'] as $tgl) {
            JadwalShift::factory()->create([
                'karyawan_id' => $karyawan->karyawan->id,
                'shift_id' => $shift->id,
                'tanggal' => $tgl,
                'jam_lembur' => 3.75,
            ]);
        }

        // Jumat 2030-01-11 ditambah 3.75 jam -> total minggu 18.75 jam (> 18 jam/minggu), meski harian <= 4 jam
        $jadwalJumat = JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => '2030-01-11',
        ]);

        $response = $this->actingAs($koordinator)->patch(route('jadwal-shift.update-lembur', $jadwalJumat), [
            'jam_lembur' => 3.75,
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();
        $response->assertInertiaFlash('toast.type', 'warning');
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwalJumat->id, 'jam_lembur' => 3.75]);
    }

    public function test_master_shift_supports_jam_selesai_jumat_and_index_sends_hari_libur_dates(): void
    {
        $hrd = $this->karyawanUser('hrd');

        $this->actingAs($hrd)->post(route('master.shift.store'), [
            'nama_shift' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:30',
            'jam_selesai_jumat' => '16:30',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('shifts', [
            'nama_shift' => 'Pagi',
            'jam_mulai' => '07:00',
            'jam_selesai' => '15:30',
            'jam_selesai_jumat' => '16:30',
        ]);

        HariLibur::factory()->create(['tanggal' => '2030-05-01', 'keterangan' => 'Hari Buruh']);

        $this->actingAs($hrd)
            ->get(route('jadwal-shift.index', ['bulan' => 5, 'tahun' => 2030]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('shifts.0.jam_selesai_jumat', '16:30')
                ->where('hariLiburDates', ['2030-05-01'])
            );
    }

    public function test_index_excludes_nonaktif_karyawan_from_karyawan_options_but_keeps_existing_jadwals(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawanAktif = Karyawan::factory()->create(['status' => StatusKaryawan::Aktif]);
        $karyawanNonaktif = Karyawan::factory()->nonaktif()->create();
        $shift = Shift::factory()->create();
        $tanggal = now()->startOfMonth()->addDays(2)->toDateString();

        JadwalShift::factory()->create([
            'karyawan_id' => $karyawanNonaktif->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
        ]);

        $this->actingAs($koordinator)
            ->get(route('jadwal-shift.index', [
                'bulan' => now()->month,
                'tahun' => now()->year,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('jadwals', 1)
                ->where('jadwals.0.karyawan_id', $karyawanNonaktif->id)
                ->where('karyawans', fn ($karyawans) => collect($karyawans)->contains('id', $karyawanAktif->id)
                    && ! collect($karyawans)->contains('id', $karyawanNonaktif->id))
            );
    }

    public function test_store_rejects_nonaktif_karyawan(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawanAktif = Karyawan::factory()->create(['status' => StatusKaryawan::Aktif]);
        $karyawanNonaktif = Karyawan::factory()->nonaktif()->create();
        $shift = Shift::factory()->create();
        $tanggal = now()->addDay()->toDateString();

        $this->actingAs($koordinator)->post(route('jadwal-shift.store'), [
            'karyawan_ids' => [$karyawanAktif->id, $karyawanNonaktif->id],
            'shift_id' => $shift->id,
            'tanggal_mulai' => $tanggal,
            'tanggal_selesai' => $tanggal,
        ])->assertSessionHasErrors('karyawan_ids');

        $this->assertDatabaseCount('jadwal_shifts', 0);
    }
}
