<?php

namespace Tests\Feature\JadwalShift;

use App\Models\JadwalShift;
use App\Models\Karyawan;
use App\Models\PesertaOjt;
use App\Models\PosKerja;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithKaryawan;
use Tests\TestCase;

class PesertaOjtManagementTest extends TestCase
{
    use InteractsWithKaryawan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_koordinator_can_crud_peserta_ojt_without_creating_karyawan_or_user(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $karyawanCountSebelum = Karyawan::query()->count();
        $userCountSebelum = User::query()->count();

        $this->actingAs($koordinator)->post(route('jadwal-shift.ojt.store'), [
            'nama' => 'Andi OJT',
            'simbol' => '(OJT)',
            'departemen_id' => $koordinator->karyawan->departemen_id,
            'tanggal_mulai' => today()->toDateString(),
            'tanggal_selesai' => today()->addDays(13)->toDateString(),
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $ojt = PesertaOjt::query()->where('nama', 'Andi OJT')->firstOrFail();
        $this->assertTrue($ojt->aktif);
        $this->assertSame('(OJT)', $ojt->simbol);
        $this->assertSame($karyawanCountSebelum, Karyawan::query()->count());
        $this->assertSame($userCountSebelum, User::query()->count());

        // Update / nonaktifkan
        $this->actingAs($koordinator)->patch(route('jadwal-shift.ojt.update', $ojt), [
            'nama' => 'Andi Pratama',
            'aktif' => false,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('peserta_ojts', [
            'id' => $ojt->id,
            'nama' => 'Andi Pratama',
            'aktif' => false,
        ]);

        // Hapus
        $this->actingAs($koordinator)
            ->delete(route('jadwal-shift.ojt.destroy', $ojt))
            ->assertRedirect();

        $this->assertDatabaseMissing('peserta_ojts', ['id' => $ojt->id]);
    }

    public function test_karyawan_cannot_manage_peserta_ojt(): void
    {
        $karyawan = $this->karyawanUser('karyawan');
        $ojt = PesertaOjt::factory()->create();

        $this->actingAs($karyawan)->post(route('jadwal-shift.ojt.store'), [
            'nama' => 'Coba Tambah',
            'tanggal_mulai' => today()->toDateString(),
            'tanggal_selesai' => today()->addDays(9)->toDateString(),
        ])->assertForbidden();

        $this->actingAs($karyawan)->patch(route('jadwal-shift.ojt.update', $ojt), [
            'aktif' => false,
        ])->assertForbidden();

        $this->actingAs($karyawan)
            ->delete(route('jadwal-shift.ojt.destroy', $ojt))
            ->assertForbidden();
    }

    public function test_koordinator_can_schedule_active_peserta_ojt_and_update_their_schedule(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $ojt = PesertaOjt::factory()->create(['nama' => 'Budi OJT', 'simbol' => '(OJT)']);
        $shiftA = Shift::factory()->create(['nama_shift' => 'Pagi', 'jam_mulai' => '07:00', 'jam_selesai' => '15:30']);
        $shiftB = Shift::factory()->create(['nama_shift' => 'Siang', 'jam_mulai' => '15:00', 'jam_selesai' => '23:30']);
        $pos = PosKerja::factory()->create(['nama_pos' => 'Buffing 1']);

        $mulai = today()->addDay()->toDateString();
        $selesai = today()->addDays(3)->toDateString();

        $this->actingAs($koordinator)->post(route('jadwal-shift.store'), [
            'peserta_ojt_ids' => [$ojt->id],
            'shift_id' => $shiftA->id,
            'pos_kerja_id' => $pos->id,
            'tanggal_mulai' => $mulai,
            'tanggal_selesai' => $selesai,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseCount('jadwal_shifts', 3);
        $jadwal = JadwalShift::query()->where('peserta_ojt_id', $ojt->id)->firstOrFail();
        $this->assertNull($jadwal->karyawan_id);

        // Update shift & simbol OJT
        $this->actingAs($koordinator)->patch(route('jadwal-shift.update', $jadwal), [
            'shift_id' => $shiftB->id,
            'pos_kerja_id' => $pos->id,
            'simbol' => '(OJT-1)',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('jadwal_shifts', [
            'id' => $jadwal->id,
            'shift_id' => $shiftB->id,
        ]);
        $this->assertDatabaseHas('peserta_ojts', [
            'id' => $ojt->id,
            'simbol' => '(OJT-1)',
        ]);

        // Halaman index memuat jadwal OJT dan daftar pesertaOjts
        $this->actingAs($koordinator)
            ->get(route('jadwal-shift.index', [
                'bulan' => today()->addDay()->month,
                'tahun' => today()->addDay()->year,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('pesertaOjts', 1)
                ->where('pesertaOjts.0.masih_aktif', true)
                ->where('jadwals', fn ($jadwals) => collect($jadwals)->contains(
                    fn ($j) => $j['peserta_ojt_id'] === $ojt->id && $j['peserta_ojt']['nama'] === 'Budi OJT',
                ))
            );
    }

    public function test_store_rejects_expired_or_nonaktif_peserta_ojt(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $ojtSelesai = PesertaOjt::factory()->selesai()->create();
        $ojtNonaktif = PesertaOjt::factory()->nonaktif()->create();
        $shift = Shift::factory()->create();
        $tanggal = today()->addDay()->toDateString();

        $this->actingAs($koordinator)->post(route('jadwal-shift.store'), [
            'peserta_ojt_ids' => [$ojtSelesai->id],
            'shift_id' => $shift->id,
            'tanggal_mulai' => $tanggal,
            'tanggal_selesai' => $tanggal,
        ])->assertSessionHasErrors('peserta_ojt_ids');

        $this->actingAs($koordinator)->post(route('jadwal-shift.store'), [
            'peserta_ojt_ids' => [$ojtNonaktif->id],
            'shift_id' => $shift->id,
            'tanggal_mulai' => $tanggal,
            'tanggal_selesai' => $tanggal,
        ])->assertSessionHasErrors('peserta_ojt_ids');

        $this->assertDatabaseCount('jadwal_shifts', 0);
    }
}
