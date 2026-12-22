<?php

namespace Tests\Feature\Master;

use App\Enums\StatusAbsensi;
use App\Enums\SumberHariLibur;
use App\Models\Absensi;
use App\Models\HariLibur;
use App\Models\Karyawan;
use App\Services\HariLiburService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithKaryawan;
use Tests\TestCase;

class HariLiburManagementTest extends TestCase
{
    use InteractsWithKaryawan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_hrd_can_create_hari_libur_manually(): void
    {
        $hrd = $this->karyawanUser('hrd');

        $response = $this->actingAs($hrd)->post(route('master.hari-libur.store'), [
            'tanggal' => '2027-05-17',
            'keterangan' => 'Cuti Bersama Perusahaan',
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('hari_liburs', [
            'tanggal' => '2027-05-17',
            'keterangan' => 'Cuti Bersama Perusahaan',
            'sumber' => SumberHariLibur::Perusahaan->value,
        ]);
    }

    public function test_hari_libur_tanggal_must_be_unique(): void
    {
        $hrd = $this->karyawanUser('hrd');
        HariLibur::factory()->create(['tanggal' => '2027-08-17']);

        $response = $this->actingAs($hrd)->post(route('master.hari-libur.store'), [
            'tanggal' => '2027-08-17',
            'keterangan' => 'Duplikat',
        ]);

        $response->assertSessionHasErrors('tanggal');
    }

    public function test_karyawan_cannot_access_master_hari_libur_page(): void
    {
        $karyawan = $this->karyawanUser('karyawan');

        $response = $this->actingAs($karyawan)->get(route('master.hari-libur.index'));

        $response->assertForbidden();
    }

    public function test_sync_service_stores_only_actual_holidays_for_the_requested_year(): void
    {
        Http::fake([
            'raw.githubusercontent.com/*' => Http::response([
                '2027-01-01' => ['holiday' => true, 'summary' => ['Tahun Baru']],
                '2027-02-19' => ['holiday' => false, 'summary' => ['Bukan Libur']],
                '2028-01-01' => ['holiday' => true, 'summary' => ['Tahun Baru Lain']],
            ]),
        ]);

        $disinkron = app(HariLiburService::class)->sync(2027);

        $this->assertSame(1, $disinkron);
        $this->assertDatabaseHas('hari_liburs', [
            'tanggal' => '2027-01-01',
            'sumber' => SumberHariLibur::Nasional->value,
        ]);
        $this->assertDatabaseMissing('hari_liburs', ['tanggal' => '2028-01-01']);
    }

    public function test_sync_service_does_not_throw_when_request_fails(): void
    {
        Http::fake([
            'raw.githubusercontent.com/*' => Http::response(null, 500),
        ]);

        $disinkron = app(HariLiburService::class)->sync(2027);

        $this->assertSame(0, $disinkron);
    }

    public function test_hapus_hari_libur_membersihkan_duplikat_format_dan_menghapus_tanda_merah_di_absensi(): void
    {
        $hrd = $this->karyawanUser('hrd');
        $karyawan = Karyawan::factory()->create();

        // Simulasikan 2 format tanggal di SQLite: '2026-12-24' dan '2026-12-24 00:00:00'
        $hariLibur = HariLibur::query()->create([
            'tanggal' => '2026-12-24',
            'keterangan' => 'Cuti Bersama Natal',
            'sumber' => SumberHariLibur::Nasional,
        ]);
        DB::table('hari_liburs')->insert([
            'tanggal' => '2026-12-24 00:00:00',
            'keterangan' => 'Duplikat Format Lama',
            'sumber' => SumberHariLibur::Nasional->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Baris absensi yang tadinya bertanda 'Hadir di hari libur' pada 24 Des 2026
        $absensi = Absensi::factory()->create([
            'karyawan_id' => $karyawan->id,
            'tanggal' => '2026-12-24',
            'jam_masuk' => '2026-12-24 07:00:00',
            'jam_pulang' => '2026-12-24 15:30:00',
            'durasi_kerja_menit' => 510,
            'status' => StatusAbsensi::Hadir,
            'keterangan' => 'Hadir di hari libur: Cuti Bersama Natal',
        ]);

        // Hapus hari libur 24 Des 2026
        $this->actingAs($hrd)
            ->delete(route('master.hari-libur.destroy', $hariLibur))
            ->assertRedirect();

        // Kedua format pada 2026-12-24 terhapus bersih
        $this->assertSame(0, HariLibur::query()->whereDate('tanggal', '2026-12-24')->count());

        // Keterangan 'Hadir di hari libur' pada absensi otomatis disinkronkan ulang
        $absensi->refresh();
        $this->assertNull($absensi->keterangan);

        // Kolom tanggal 24 Des 2026 pada Absensi tidak lagi is_libur (tidak merah)
        $this->actingAs($hrd)
            ->get(route('absensi.index', [
                'mode_periode' => 'bulanan',
                'periode_bulan' => 12,
                'periode_tahun' => 2026,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('daftarTanggal.23.tanggal', '2026-12-24')
                ->where('daftarTanggal.23.is_weekend', false)
                ->where('daftarTanggal.23.is_libur', false)
            );
    }
}
