<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('izin_lemburs', function (Blueprint $table) {
            $table->unsignedBigInteger('jadwal_shift_id')->nullable()->change();
            $table->foreignId('lembur_id')->nullable()->after('jadwal_shift_id')->constrained('lemburs')->nullOnDelete();
        });

        // Tautkan pengajuan izin lembur yang sudah ada ke record lemburs hasil migrasi
        $izins = DB::table('izin_lemburs')->get(['id', 'karyawan_id', 'tanggal', 'shift_id']);

        foreach ($izins as $izin) {
            $lemburId = DB::table('lemburs')
                ->where('karyawan_id', $izin->karyawan_id)
                ->where('tanggal', substr((string) $izin->tanggal, 0, 10))
                ->where('shift_id', $izin->shift_id)
                ->value('id');

            if ($lemburId !== null) {
                DB::table('izin_lemburs')
                    ->where('id', $izin->id)
                    ->update(['lembur_id' => $lemburId]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('izin_lemburs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lembur_id');
        });
    }
};
