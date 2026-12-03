<?php

namespace Tests\Feature\JadwalShift;

use App\Enums\StatusIzinLembur;
use App\Models\IzinLembur;
use App\Models\JadwalShift;
use App\Models\PosKerja;
use App\Models\Shift;
use App\Notifications\IzinLemburDiajukan;
use App\Notifications\IzinLemburDiproses;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithKaryawan;
use Tests\TestCase;

class IzinLemburTest extends TestCase
{
    use InteractsWithKaryawan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_karyawan_can_submit_izin_tidak_masuk_lembur_and_notify_koordinator(): void
    {
        Notification::fake();

        $koordinator = $this->karyawanUser('koordinator_shift');
        $pengaju = $this->karyawanUser('karyawan');
        $usulanPengganti = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();
        $pos = PosKerja::factory()->create();

        $jadwal = JadwalShift::factory()->create([
            'karyawan_id' => $pengaju->karyawan->id,
            'shift_id' => $shift->id,
            'pos_kerja_id' => $pos->id,
            'tanggal' => now()->addDay()->toDateString(),
            'jam_lembur' => 1.5,
            'catatan_lembur' => 'Target harian',
        ]);

        $this->actingAs($pengaju)->post(route('izin-lembur.store'), [
            'jadwal_shift_id' => $jadwal->id,
            'alasan' => 'Ada hajat keluarga di rumah',
            'pengganti_usulan_id' => $usulanPengganti->karyawan->id,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('izin_lemburs', [
            'jadwal_shift_id' => $jadwal->id,
            'karyawan_id' => $pengaju->karyawan->id,
            'alasan' => 'Ada hajat keluarga di rumah',
            'pengganti_usulan_id' => $usulanPengganti->karyawan->id,
            'status' => StatusIzinLembur::Pending->value,
        ]);

        Notification::assertSentTo($koordinator, IzinLemburDiajukan::class);
    }

    public function test_koordinator_must_provide_pengganti_when_approving(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $pengaju = $this->karyawanUser('karyawan');

        $jadwal = JadwalShift::factory()->create([
            'karyawan_id' => $pengaju->karyawan->id,
            'jam_lembur' => 0.75,
        ]);

        $izin = IzinLembur::query()->create([
            'jadwal_shift_id' => $jadwal->id,
            'karyawan_id' => $pengaju->karyawan->id,
            'tanggal' => $jadwal->tanggal->toDateString(),
            'shift_id' => $jadwal->shift_id,
            'pos_kerja_id' => $jadwal->pos_kerja_id,
            'jam_lembur' => 0.75,
            'alasan' => 'Hajat pernikahan adik',
            'status' => StatusIzinLembur::Pending,
        ]);

        $this->actingAs($koordinator)
            ->post(route('izin-lembur.approve', $izin), ['pengganti_id' => null])
            ->assertSessionHasErrors('pengganti_id');

        $this->assertDatabaseHas('izin_lemburs', [
            'id' => $izin->id,
            'status' => StatusIzinLembur::Pending->value,
        ]);
    }

    public function test_approving_transfers_overtime_from_pengaju_to_pengganti_and_notifies_both(): void
    {
        Notification::fake();

        $koordinator = $this->karyawanUser('koordinator_shift');
        $pengaju = $this->karyawanUser('karyawan');
        $pengganti = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();
        $pos = PosKerja::factory()->create();
        $tanggal = now()->next('Monday')->toDateString();

        $jadwalPengaju = JadwalShift::factory()->create([
            'karyawan_id' => $pengaju->karyawan->id,
            'shift_id' => $shift->id,
            'pos_kerja_id' => $pos->id,
            'tanggal' => $tanggal,
            'jam_lembur' => 1.5,
            'catatan_lembur' => 'Kejar shipment',
        ]);

        $izin = IzinLembur::query()->create([
            'jadwal_shift_id' => $jadwalPengaju->id,
            'karyawan_id' => $pengaju->karyawan->id,
            'tanggal' => $tanggal,
            'shift_id' => $shift->id,
            'pos_kerja_id' => $pos->id,
            'jam_lembur' => 1.5,
            'catatan_lembur' => 'Kejar shipment',
            'alasan' => 'Ada kenduri keluarga',
            'status' => StatusIzinLembur::Pending,
        ]);

        $this->actingAs($koordinator)
            ->post(route('izin-lembur.approve', $izin), [
                'pengganti_id' => $pengganti->karyawan->id,
                'catatan_approval' => 'Sudah dikoordinasikan',
            ])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();

        // Status disetujui dengan pengganti tersimpan
        $this->assertDatabaseHas('izin_lemburs', [
            'id' => $izin->id,
            'status' => StatusIzinLembur::Disetujui->value,
            'pengganti_id' => $pengganti->karyawan->id,
            'diproses_oleh_id' => $koordinator->karyawan->id,
        ]);

        // Pengaju tetap punya jadwal shift reguler, tapi lemburnya dikosongkan
        $this->assertDatabaseHas('jadwal_shifts', [
            'id' => $jadwalPengaju->id,
            'jam_lembur' => null,
            'catatan_lembur' => null,
        ]);

        // Pengganti menerima lembur di tanggal, shift, dan pos kerja yang sama
        $this->assertDatabaseHas('jadwal_shifts', [
            'karyawan_id' => $pengganti->karyawan->id,
            'shift_id' => $shift->id,
            'pos_kerja_id' => $pos->id,
            'tanggal' => $tanggal,
            'jam_lembur' => 1.5,
        ]);

        Notification::assertSentTo($pengaju, IzinLemburDiproses::class);
        Notification::assertSentTo($pengganti, IzinLemburDiproses::class);
    }

    public function test_approving_adds_overtime_when_pengganti_already_has_shift_on_same_date(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $pengaju = $this->karyawanUser('karyawan');
        $pengganti = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();
        $tanggal = now()->next('Tuesday')->toDateString();

        $jadwalPengaju = JadwalShift::factory()->create([
            'karyawan_id' => $pengaju->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
            'jam_lembur' => 0.75,
        ]);

        $jadwalPengganti = JadwalShift::factory()->create([
            'karyawan_id' => $pengganti->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => $tanggal,
            'jam_lembur' => 0.75,
        ]);

        $izin = IzinLembur::query()->create([
            'jadwal_shift_id' => $jadwalPengaju->id,
            'karyawan_id' => $pengaju->karyawan->id,
            'tanggal' => $tanggal,
            'shift_id' => $shift->id,
            'jam_lembur' => 0.75,
            'alasan' => 'Berhalangan hadir lembur',
            'status' => StatusIzinLembur::Pending,
        ]);

        $this->actingAs($koordinator)
            ->post(route('izin-lembur.approve', $izin), ['pengganti_id' => $pengganti->karyawan->id])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();

        // 0.75 + 0.75 = 1.50 jam
        $this->assertDatabaseHas('jadwal_shifts', [
            'id' => $jadwalPengganti->id,
            'jam_lembur' => 1.5,
        ]);
    }

    public function test_rejecting_keeps_pengaju_overtime_intact(): void
    {
        $koordinator = $this->karyawanUser('koordinator_shift');
        $pengaju = $this->karyawanUser('karyawan');

        $jadwal = JadwalShift::factory()->create([
            'karyawan_id' => $pengaju->karyawan->id,
            'jam_lembur' => 1.5,
        ]);

        $izin = IzinLembur::query()->create([
            'jadwal_shift_id' => $jadwal->id,
            'karyawan_id' => $pengaju->karyawan->id,
            'tanggal' => $jadwal->tanggal->toDateString(),
            'shift_id' => $jadwal->shift_id,
            'jam_lembur' => 1.5,
            'alasan' => 'Keperluan pribadi',
            'status' => StatusIzinLembur::Pending,
        ]);

        $this->actingAs($koordinator)
            ->post(route('izin-lembur.reject', $izin), ['catatan_approval' => 'Tidak ada pengganti'])
            ->assertRedirect();

        $this->assertDatabaseHas('izin_lemburs', [
            'id' => $izin->id,
            'status' => StatusIzinLembur::Ditolak->value,
        ]);
        $this->assertDatabaseHas('jadwal_shifts', [
            'id' => $jadwal->id,
            'jam_lembur' => 1.5,
        ]);
    }

    public function test_karyawan_cannot_approve_or_reject_izin_lembur(): void
    {
        $karyawan = $this->karyawanUser('karyawan');
        $pengganti = $this->karyawanUser('karyawan');
        $jadwal = JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->karyawan->id,
            'jam_lembur' => 0.75,
        ]);
        $izin = IzinLembur::query()->create([
            'jadwal_shift_id' => $jadwal->id,
            'karyawan_id' => $karyawan->karyawan->id,
            'tanggal' => $jadwal->tanggal->toDateString(),
            'shift_id' => $jadwal->shift_id,
            'jam_lembur' => 0.75,
            'alasan' => 'Hajat',
            'status' => StatusIzinLembur::Pending,
        ]);

        $this->actingAs($karyawan)
            ->post(route('izin-lembur.approve', $izin), ['pengganti_id' => $pengganti->karyawan->id])
            ->assertForbidden();

        $this->actingAs($karyawan)
            ->post(route('izin-lembur.reject', $izin))
            ->assertForbidden();
    }

    public function test_karyawan_can_submit_and_transfer_izin_lembur_on_weekend_shift_without_manual_jam_lembur(): void
    {
        Notification::fake();

        $koordinator = $this->karyawanUser('koordinator_shift');
        $pengaju = $this->karyawanUser('karyawan');
        $pengganti = $this->karyawanUser('karyawan');
        $shift = Shift::factory()->create();

        // 2030-01-05 = Sabtu (otomatis 1 shift = 8 jam = 17 TUL meski jam_lembur null)
        $jadwalSabtu = JadwalShift::factory()->create([
            'karyawan_id' => $pengaju->karyawan->id,
            'shift_id' => $shift->id,
            'tanggal' => '2030-01-05',
            'jam_lembur' => null,
        ]);

        $this->actingAs($pengaju)->post(route('izin-lembur.store'), [
            'jadwal_shift_id' => $jadwalSabtu->id,
            'alasan' => 'Acara keluarga hari Sabtu',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $izin = IzinLembur::query()->where('jadwal_shift_id', $jadwalSabtu->id)->firstOrFail();
        $this->assertSame('8.00', (string) $izin->jam_lembur);

        $this->actingAs($koordinator)
            ->post(route('izin-lembur.approve', $izin), ['pengganti_id' => $pengganti->karyawan->id])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();

        // Jadwal shift Sabtu dipindahkan ke pengganti sehingga pengaju tidak lagi terhitung 17 TUL
        $this->assertDatabaseHas('jadwal_shifts', [
            'id' => $jadwalSabtu->id,
            'karyawan_id' => $pengganti->karyawan->id,
            'jam_lembur' => null,
        ]);
    }
}
