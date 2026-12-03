<?php

namespace Tests\Feature\Cuti;

use App\Enums\JenisKelamin;
use App\Enums\StatusApproval;
use App\Models\AlasanCuti;
use App\Models\Approval;
use App\Models\HariLibur;
use App\Models\JadwalShift;
use App\Models\JenisCuti;
use App\Models\Karyawan;
use App\Models\PengajuanCuti;
use App\Models\SaldoCuti;
use App\Models\Shift;
use App\Notifications\PengajuanCutiDibatalkan;
use Carbon\CarbonInterface;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\InteractsWithKaryawan;
use Tests\TestCase;

class PengajuanCutiTest extends TestCase
{
    use InteractsWithKaryawan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        // Dikunci ke hari Senin supaya semua rentang now()->addDays(...) di
        // test ini jatuh pada hari kerja yang bisa diprediksi (kecuali test
        // yang memang sengaja menguji akhir pekan/hari libur).
        $this->travelTo(Carbon::parse('2026-10-05'));
    }

    public function test_guest_is_redirected_to_login_when_submitting_leave_request(): void
    {
        $response = $this->post(route('cuti.store'), []);

        $response->assertRedirect(route('login'));
    }

    public function test_validation_errors_use_indonesian_messages_and_field_names(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), []);

        $response->assertSessionHasErrors([
            'jenis_cuti_id' => 'Jenis cuti wajib diisi.',
            'tanggal_mulai' => 'Tanggal mulai wajib diisi.',
        ]);
    }

    public function test_regular_request_starting_today_and_end_before_start_are_rejected_with_clear_messages(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->subDay()->toDateString(),
        ]);

        $response->assertSessionHasErrors([
            'tanggal_mulai' => 'Tanggal mulai paling cepat besok (H+1).',
            'tanggal_selesai' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);
    }

    public function test_start_date_messages_stay_indonesian_when_app_locale_is_english(): void
    {
        $this->app->setLocale('en');
        $karyawan = $this->karyawanUser('karyawan')->karyawan;

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'tanggal_mulai' => now()->toDateString(),
        ]);
        $response->assertSessionHasErrors(['tanggal_mulai' => 'Tanggal mulai paling cepat besok (H+1).']);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'tanggal_mulai' => now()->addDay()->toDateString(),
            'mendadak' => true,
        ]);
        $response->assertSessionHasErrors(['tanggal_mulai' => 'Cuti mendadak hanya boleh dimulai kemarin (H-1) atau hari ini (H).']);
    }

    public function test_regular_request_may_start_tomorrow(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDay()->toDateString(),
            'tanggal_selesai' => now()->addDay()->toDateString(),
            'alasan' => 'Acara keluarga',
        ]);

        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('pengajuan_cutis', [
            'karyawan_id' => $karyawan->id,
            'tanggal_mulai' => now()->addDay()->startOfDay(),
            'is_mendadak' => false,
        ]);
    }

    public function test_riwayat_cuti_can_be_filtered_by_status_and_year(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $jenisCuti = JenisCuti::factory()->create();
        $cocok = PengajuanCuti::factory()->disetujui()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => '2025-03-10',
            'tanggal_selesai' => '2025-03-11',
        ]);
        PengajuanCuti::factory()->ditolak()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => '2025-04-10',
            'tanggal_selesai' => '2025-04-10',
        ]);
        PengajuanCuti::factory()->disetujui()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => '2026-03-10',
            'tanggal_selesai' => '2026-03-10',
        ]);

        $response = $this->actingAs($karyawan->user)->get(route('cuti.index', ['status' => 'disetujui', 'tahun' => 2025]));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('pengajuans.data', 1)
            ->where('pengajuans.data.0.id', $cocok->id)
            ->where('filters', ['status' => 'disetujui', 'tahun' => 2025])
            ->where('tahunTersedia', [2026, 2025]));
    }

    public function test_karyawan_can_submit_leave_request_when_balance_is_sufficient(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(8)->toDateString(),
            'alasan' => 'Acara keluarga',
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('pengajuan_cutis', [
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'jumlah_hari' => 2,
            'status' => 'pending',
        ]);

        $pengajuan = PengajuanCuti::query()->where('karyawan_id', $karyawan->id)->firstOrFail();

        $this->assertDatabaseHas('approvals', [
            'pengajuan_cuti_id' => $pengajuan->id,
            'level' => 1,
            'status' => 'pending',
        ]);
    }

    public function test_leave_request_is_rejected_when_balance_is_insufficient(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 11,
            'sisa' => 1,
        ]);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(9)->toDateString(),
            'alasan' => 'Liburan',
        ]);

        $response->assertSessionHasErrors('tanggal_selesai');
        $this->assertDatabaseCount('pengajuan_cutis', 0);
    }

    public function test_hrd_own_leave_request_skips_kepala_bagian_and_hrd_levels(): void
    {
        $hrd = $this->karyawanUser('hrd')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $hrd->departemen_id]);
        $this->karyawanUser('manager');

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $hrd->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $response = $this->actingAs($hrd->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(8)->toDateString(),
            'alasan' => 'Cuti HRD',
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();

        $pengajuan = PengajuanCuti::query()->where('karyawan_id', $hrd->id)->firstOrFail();

        $this->assertSame('pending', $pengajuan->status->value);
        $this->assertDatabaseCount('approvals', 1);
        $this->assertDatabaseHas('approvals', [
            'pengajuan_cuti_id' => $pengajuan->id,
            'level' => 3,
            'status' => 'pending',
        ]);
    }

    public function test_manager_own_leave_request_is_auto_approved_without_human_approval(): void
    {
        $manager = $this->karyawanUser('manager')->karyawan;

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $manager->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $response = $this->actingAs($manager->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(8)->toDateString(),
            'alasan' => 'Cuti Manager',
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('pengajuan_cutis', [
            'karyawan_id' => $manager->id,
            'status' => 'disetujui',
        ]);
        $this->assertDatabaseCount('approvals', 0);
        $this->assertDatabaseHas('saldo_cutis', [
            'karyawan_id' => $manager->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'terpakai' => 2,
            'sisa' => 10,
        ]);
    }

    public function test_leave_request_skips_kepala_bagian_level_when_department_has_none(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        // Sengaja tidak membuat kepala_bagian untuk departemen ini.

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(8)->toDateString(),
            'alasan' => 'Departemen belum ada kepala bagian',
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();

        $pengajuan = PengajuanCuti::query()->where('karyawan_id', $karyawan->id)->firstOrFail();

        $this->assertDatabaseCount('approvals', 1);
        $this->assertDatabaseHas('approvals', [
            'pengajuan_cuti_id' => $pengajuan->id,
            'level' => 2,
            'status' => 'pending',
        ]);
    }

    public function test_hrd_own_leave_request_does_not_crash_when_no_manager_exists(): void
    {
        $hrd = $this->karyawanUser('hrd')->karyawan;
        // Sengaja tidak membuat Manager sama sekali di sistem.

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $hrd->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $response = $this->actingAs($hrd->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(8)->toDateString(),
            'alasan' => 'HRD tanpa manager di sistem',
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();

        $pengajuan = PengajuanCuti::query()->where('karyawan_id', $hrd->id)->firstOrFail();

        $this->assertDatabaseHas('approvals', [
            'pengajuan_cuti_id' => $pengajuan->id,
            'level' => 3,
            'approver_id' => null,
            'status' => 'pending',
        ]);
    }

    public function test_leave_request_is_rejected_when_it_overlaps_an_active_request(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        PengajuanCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(5),
            'tanggal_selesai' => now()->addDays(10),
            'status' => 'pending',
        ]);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(9)->toDateString(),
            'alasan' => 'Acara lain',
        ]);

        $response->assertSessionHasErrors('tanggal_selesai');
        $this->assertDatabaseCount('pengajuan_cutis', 1);
    }

    public function test_leave_request_is_rejected_when_masa_kerja_is_not_enough(): void
    {
        $karyawan = $this->karyawanUser('karyawan', ['tanggal_masuk' => now()->subMonths(3)])->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create(['masa_kerja_minimal_bulan' => 12]);
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(8)->toDateString(),
            'alasan' => 'Liburan',
        ]);

        $response->assertSessionHasErrors('jenis_cuti_id');
        $this->assertDatabaseCount('pengajuan_cutis', 0);
    }

    public function test_leave_request_is_accepted_regardless_of_days_when_saldo_is_unlimited(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create(['kuota_default' => null]);
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => null,
            'terpakai' => 0,
            'sisa' => null,
        ]);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(37)->toDateString(),
            'alasan' => 'Bencana alam',
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('pengajuan_cutis', [
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'jumlah_hari' => 23,
            'jumlah_hari_kalender' => 31,
            'status' => 'pending',
        ]);
    }

    public function test_alasan_cuti_id_is_required_when_jenis_cuti_has_sub_reasons_and_caps_jumlah_hari(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create();
        $alasanCuti = AlasanCuti::factory()->create([
            'jenis_cuti_id' => $jenisCuti->id,
            'nama_alasan' => 'Pekerja yang bersangkutan menikah',
            'jumlah_hari' => 3,
        ]);
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        // Tanpa alasan_cuti_id -> ditolak karena wajib diisi.
        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(9)->toDateString(),
            'alasan' => 'Menikah',
        ]);
        $response->assertSessionHasErrors('alasan_cuti_id');

        // Melebihi jumlah_hari maksimal alasan -> ditolak.
        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'alasan_cuti_id' => $alasanCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(11)->toDateString(),
            'alasan' => 'Menikah',
        ]);
        $response->assertSessionHasErrors('tanggal_selesai');

        // Sesuai jumlah_hari maksimal alasan -> diterima.
        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'alasan_cuti_id' => $alasanCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(9)->toDateString(),
            'alasan' => 'Menikah',
        ]);
        $response->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('pengajuan_cutis', [
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'alasan_cuti_id' => $alasanCuti->id,
            'jumlah_hari' => 3,
        ]);
    }

    public function test_alasan_cuti_jumlah_hari_cap_counts_working_days_only(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create();
        $alasanCuti = AlasanCuti::factory()->create([
            'jenis_cuti_id' => $jenisCuti->id,
            'nama_alasan' => 'Khitanan anak pekerja',
            'jumlah_hari' => 2,
        ]);
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => null,
            'terpakai' => 0,
            'sisa' => null,
        ]);

        // Jumat s/d Senin: 4 hari kalender, tapi hanya 2 hari kerja.
        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'alasan_cuti_id' => $alasanCuti->id,
            'tanggal_mulai' => now()->addDays(11)->toDateString(),
            'tanggal_selesai' => now()->addDays(14)->toDateString(),
            'alasan' => 'Khitanan anak',
        ]);

        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('pengajuan_cutis', [
            'karyawan_id' => $karyawan->id,
            'alasan_cuti_id' => $alasanCuti->id,
            'jumlah_hari' => 2,
            'jumlah_hari_kalender' => 4,
        ]);
    }

    public function test_jumlah_hari_is_reduced_by_overlapping_hari_libur(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        HariLibur::factory()->create(['tanggal' => now()->addDays(8)->toDateString()]);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(9)->toDateString(),
            'alasan' => 'Liburan',
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('pengajuan_cutis', [
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'jumlah_hari' => 2,
            'jumlah_hari_kalender' => 3,
        ]);
    }

    public function test_jumlah_hari_excludes_saturday_and_sunday(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        // Kamis s/d Minggu: 4 hari kalender, 2 di antaranya akhir pekan.
        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(10)->toDateString(),
            'tanggal_selesai' => now()->addDays(13)->toDateString(),
            'alasan' => 'Liburan',
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('pengajuan_cutis', [
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'jumlah_hari' => 2,
            'jumlah_hari_kalender' => 4,
        ]);
    }

    public function test_male_karyawan_cannot_submit_gender_restricted_jenis_cuti(): void
    {
        $karyawan = $this->karyawanUser('karyawan', ['jenis_kelamin' => JenisKelamin::LakiLaki])->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create(['khusus_gender' => JenisKelamin::Perempuan]);
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(8)->toDateString(),
            'alasan' => 'Cuti',
        ]);

        $response->assertSessionHasErrors('jenis_cuti_id');
        $this->assertDatabaseCount('pengajuan_cutis', 0);
    }

    /**
     * @return array{0: Karyawan, 1: JenisCuti, 2: TestResponse}
     */
    protected function ajukanCutiBesarDenganSisaCutiTahunan(int $sisaCutiTahunan): array
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $cutiTahunan = JenisCuti::factory()->create(['nama_jenis' => JenisCuti::NAMA_CUTI_TAHUNAN]);
        $cutiBesar = JenisCuti::factory()->create(['nama_jenis' => JenisCuti::NAMA_CUTI_BESAR]);
        foreach ([[$cutiTahunan, $sisaCutiTahunan], [$cutiBesar, 21]] as [$jenisCuti, $sisa]) {
            SaldoCuti::factory()->create([
                'karyawan_id' => $karyawan->id,
                'jenis_cuti_id' => $jenisCuti->id,
                'tahun' => now()->year,
                'kuota' => $sisa,
                'terpakai' => 0,
                'sisa' => $sisa,
            ]);
        }

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $cutiBesar->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(8)->toDateString(),
            'alasan' => 'Umrah bersama keluarga',
        ]);

        return [$karyawan, $cutiBesar, $response];
    }

    public function test_cuti_besar_is_rejected_while_cuti_tahunan_saldo_remains(): void
    {
        [, , $response] = $this->ajukanCutiBesarDenganSisaCutiTahunan(1);

        $response->assertSessionHasErrors(['jenis_cuti_id' => 'Cuti Besar baru bisa diajukan setelah saldo Cuti Tahunan Anda habis.']);
        $this->assertDatabaseCount('pengajuan_cutis', 0);
    }

    public function test_cuti_besar_can_be_submitted_once_cuti_tahunan_saldo_is_used_up(): void
    {
        [$karyawan, $cutiBesar] = $this->ajukanCutiBesarDenganSisaCutiTahunan(0);

        $this->assertDatabaseHas('pengajuan_cutis', ['karyawan_id' => $karyawan->id, 'jenis_cuti_id' => $cutiBesar->id]);
    }

    public function test_karyawan_can_cancel_own_pending_leave_request_and_its_pending_approval_is_cancelled_too(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $kepalaBagian = $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id])->karyawan;

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(8)->toDateString(),
            'alasan' => 'Acara keluarga',
        ]);

        $pengajuan = PengajuanCuti::query()->where('karyawan_id', $karyawan->id)->firstOrFail();

        $response = $this->actingAs($karyawan->user)->patch(route('cuti.batalkan', $pengajuan));

        $response->assertRedirect();

        $this->assertDatabaseHas('pengajuan_cutis', [
            'id' => $pengajuan->id,
            'status' => 'dibatalkan',
        ]);

        $this->assertDatabaseHas('approvals', [
            'pengajuan_cuti_id' => $pengajuan->id,
            'level' => 1,
            'status' => 'dibatalkan',
        ]);

        // Approver tidak lagi bisa memproses approval yang sudah dibatalkan.
        $approval = $pengajuan->approvals()->firstOrFail();
        $approveResponse = $this->actingAs($kepalaBagian->user)->post(route('approval.approve', $approval), [
            'catatan' => null,
        ]);
        $approveResponse->assertInertiaFlash('toast.message', 'Pengajuan ini sudah dibatalkan oleh pengaju.');
        $this->assertSame(StatusApproval::Dibatalkan, $approval->fresh()->status);
    }

    public function test_cancelling_pending_leave_request_notifies_the_pending_kepala_bagian(): void
    {
        Notification::fake();

        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $kepalaBagian = $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id])->karyawan;
        $hrd = $this->karyawanUser('hrd');
        $pengajuan = $this->ajukanCutiDuaHari($karyawan);

        $this->actingAs($karyawan->user)->patch(route('cuti.batalkan', $pengajuan))->assertRedirect();

        Notification::assertSentTo($kepalaBagian->user, PengajuanCutiDibatalkan::class);
        Notification::assertNotSentTo([$karyawan->user, $hrd], PengajuanCutiDibatalkan::class);
    }

    public function test_cancelling_leave_request_pending_at_hrd_notifies_all_hrd_and_the_kepala_bagian_who_approved(): void
    {
        Notification::fake();

        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $kepalaBagian = $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id])->karyawan;
        $hrdPertama = $this->karyawanUser('hrd');
        $hrdKedua = $this->karyawanUser('hrd');
        $manager = $this->karyawanUser('manager');
        $pengajuan = $this->ajukanCutiDuaHari($karyawan);

        $this->actingAs($kepalaBagian->user)->post(route('approval.approve', $pengajuan->approvals()->firstOrFail()), ['catatan' => null]);
        $this->actingAs($karyawan->user)->patch(route('cuti.batalkan', $pengajuan))->assertRedirect();

        Notification::assertSentTo([$hrdPertama, $hrdKedua, $kepalaBagian->user], PengajuanCutiDibatalkan::class);
        Notification::assertNotSentTo([$manager, $karyawan->user], PengajuanCutiDibatalkan::class);
    }

    private function ajukanCutiDuaHari(Karyawan $karyawan): PengajuanCuti
    {
        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(8)->toDateString(),
            'alasan' => 'Acara keluarga',
        ]);

        return PengajuanCuti::query()->where('karyawan_id', $karyawan->id)->firstOrFail();
    }

    public function test_leave_request_is_allowed_with_shift_and_shift_stays_if_rejected_or_pending(): void
    {
        $this->travelTo(now()->next('Monday'));

        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $kepalaBagian = $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $tanggalCuti = now()->addDays(1);
        $jadwal = JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->id,
            'shift_id' => Shift::factory(),
            'tanggal' => $tanggalCuti,
        ]);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => $tanggalCuti->toDateString(),
            'tanggal_selesai' => $tanggalCuti->copy()->addDay()->toDateString(),
            'alasan' => 'Acara keluarga',
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseCount('pengajuan_cutis', 1);
        // Selama masih pending, jadwal shift tetap ada
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwal->id]);

        // Halaman jadwal shift menampilkan indikator cuti_pending
        $this->actingAs($karyawan->user)
            ->get(route('jadwal-shift.index', [
                'bulan' => $tanggalCuti->month,
                'tahun' => $tanggalCuti->year,
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('jadwals.0.id', $jadwal->id)
                ->where('jadwals.0.cuti_pending', true)
            );

        // Jika ditolak, jadwal shift tetap bertahan
        $approval = Approval::query()->firstOrFail();
        $this->actingAs($kepalaBagian)
            ->post(route('approval.reject', $approval), ['catatan' => 'Sedang padat produksi'])
            ->assertRedirect();

        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwal->id]);
    }

    public function test_conflicting_shift_schedules_are_removed_only_upon_final_approval(): void
    {
        $this->travelTo(now()->next('Monday'));

        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $kepalaBagian = $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);
        $hrd = $this->karyawanUser('hrd');
        $manager = $this->karyawanUser('manager');

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $hariPertama = now()->addDays(1);
        $hariKedua = now()->addDays(2);
        $hariDiluar = now()->addDays(3);

        $jadwalHari1 = JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->id,
            'shift_id' => Shift::factory(),
            'tanggal' => $hariPertama,
        ]);
        $jadwalHari2 = JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->id,
            'shift_id' => Shift::factory(),
            'tanggal' => $hariKedua,
        ]);
        $jadwalDiluar = JadwalShift::factory()->create([
            'karyawan_id' => $karyawan->id,
            'shift_id' => Shift::factory(),
            'tanggal' => $hariDiluar,
        ]);

        $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => $hariPertama->toDateString(),
            'tanggal_selesai' => $hariKedua->toDateString(),
            'alasan' => 'Urusan keluarga',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        // Approve level 1 (Kepala Bagian) -> jadwal belum dihapus
        $approvalKb = Approval::query()->where('level', 1)->firstOrFail();
        $this->actingAs($kepalaBagian)->post(route('approval.approve', $approvalKb))->assertRedirect();
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwalHari1->id]);
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwalHari2->id]);

        // Approve level 2 (HRD) -> jadwal belum dihapus
        $approvalHrd = Approval::query()->where('level', 2)->firstOrFail();
        $this->actingAs($hrd)->post(route('approval.approve', $approvalHrd))->assertRedirect();
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwalHari1->id]);
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwalHari2->id]);

        // Approve level 3 (Manager, final) -> jadwal pada rentang cuti otomatis terhapus, di luar rentang tetap ada
        $approvalManager = Approval::query()->where('level', 3)->firstOrFail();
        $this->actingAs($manager)->post(route('approval.approve', $approvalManager))->assertRedirect();

        $this->assertDatabaseMissing('jadwal_shifts', ['id' => $jadwalHari1->id]);
        $this->assertDatabaseMissing('jadwal_shifts', ['id' => $jadwalHari2->id]);
        $this->assertDatabaseHas('jadwal_shifts', ['id' => $jadwalDiluar->id]);
    }

    public function test_mendadak_request_is_stored_with_its_justification(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->toDateString(),
            'alasan' => 'Sakit mendadak',
            'mendadak' => true,
            'alasan_mendadak' => 'Orang tua masuk rumah sakit tiba-tiba.',
        ]);

        $response->assertRedirect();
        $response->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('pengajuan_cutis', [
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'is_mendadak' => true,
            'alasan_mendadak' => 'Orang tua masuk rumah sakit tiba-tiba.',
        ]);
    }

    public function test_mendadak_request_may_only_start_yesterday_or_today(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);
        $mendadak = fn (CarbonInterface $tanggal): array => [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => $tanggal->toDateString(),
            'tanggal_selesai' => now()->addDay()->toDateString(),
            'alasan' => 'Sakit mendadak',
            'mendadak' => true,
            'alasan_mendadak' => 'Demam tinggi, baru sempat mengajukan hari ini.',
        ];

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), $mendadak(now()->subDays(2)));
        $response->assertSessionHasErrors(['tanggal_mulai' => 'Cuti mendadak hanya boleh dimulai kemarin (H-1) atau hari ini (H).']);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), $mendadak(now()->addDay()));
        $response->assertSessionHasErrors(['tanggal_mulai' => 'Cuti mendadak hanya boleh dimulai kemarin (H-1) atau hari ini (H).']);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), $mendadak(now()->subDay()));
        $response->assertSessionDoesntHaveErrors();
        $this->assertDatabaseHas('pengajuan_cutis', [
            'karyawan_id' => $karyawan->id,
            'tanggal_mulai' => now()->subDay()->startOfDay(),
            'is_mendadak' => true,
        ]);
    }

    public function test_mendadak_request_requires_a_justification(): void
    {
        $karyawan = $this->karyawanUser('karyawan')->karyawan;
        $this->karyawanUser('kepala_bagian', ['departemen_id' => $karyawan->departemen_id]);

        $jenisCuti = JenisCuti::factory()->create();
        SaldoCuti::factory()->create([
            'karyawan_id' => $karyawan->id,
            'jenis_cuti_id' => $jenisCuti->id,
            'tahun' => now()->year,
            'kuota' => 12,
            'terpakai' => 0,
            'sisa' => 12,
        ]);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $jenisCuti->id,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->toDateString(),
            'alasan' => 'Sakit mendadak',
            'mendadak' => true,
        ]);

        $response->assertSessionHasErrors('alasan_mendadak');
        $this->assertDatabaseCount('pengajuan_cutis', 0);
    }

    public function test_kontrak_karyawan_cannot_submit_cuti_besar(): void
    {
        $karyawan = $this->karyawanUser('karyawan', ['tipe_karyawan' => 'kontrak', 'tanggal_akhir_kontrak' => now()->addYear()])->karyawan;
        $cutiBesar = JenisCuti::factory()->create(['nama_jenis' => JenisCuti::NAMA_CUTI_BESAR, 'masa_kerja_minimal_bulan' => null]);

        $response = $this->actingAs($karyawan->user)->post(route('cuti.store'), [
            'jenis_cuti_id' => $cutiBesar->id,
            'tanggal_mulai' => now()->addDays(7)->toDateString(),
            'tanggal_selesai' => now()->addDays(8)->toDateString(),
            'alasan' => 'Istirahat',
        ]);

        $response->assertSessionHasErrors(['jenis_cuti_id' => 'Cuti Besar hanya berlaku untuk karyawan tetap.']);
        $this->assertDatabaseMissing('pengajuan_cutis', ['karyawan_id' => $karyawan->id]);
    }
}
