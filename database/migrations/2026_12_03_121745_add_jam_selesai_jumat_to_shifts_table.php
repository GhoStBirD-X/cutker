<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->time('jam_selesai_jumat')->nullable()->after('jam_selesai');
        });

        // Khusus hari Jum'at, Shift 1 (Pagi) berakhir pukul 16:30 karena Jum'atan.
        DB::table('shifts')
            ->where('nama_shift', 'Pagi')
            ->whereNull('jam_selesai_jumat')
            ->update(['jam_selesai_jumat' => '16:30']);
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn('jam_selesai_jumat');
        });
    }
};
