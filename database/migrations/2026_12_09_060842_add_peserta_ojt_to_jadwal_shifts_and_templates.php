<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jadwal_shifts', function (Blueprint $table) {
            $table->foreignId('karyawan_id')->nullable()->change();
            $table->foreignId('peserta_ojt_id')
                ->nullable()
                ->after('karyawan_id')
                ->constrained('peserta_ojts')
                ->cascadeOnDelete();

            $table->unique(['peserta_ojt_id', 'tanggal'], 'jadwal_shifts_peserta_ojt_tanggal_unique');
        });

        Schema::table('template_jadwal_shift_items', function (Blueprint $table) {
            $table->foreignId('karyawan_id')->nullable()->change();
            $table->foreignId('peserta_ojt_id')
                ->nullable()
                ->after('karyawan_id')
                ->constrained('peserta_ojts')
                ->cascadeOnDelete();

            $table->unique(['template_jadwal_shift_id', 'peserta_ojt_id'], 'template_jadwal_peserta_ojt_unique');
        });
    }

    public function down(): void
    {
        Schema::table('template_jadwal_shift_items', function (Blueprint $table) {
            $table->dropUnique('template_jadwal_peserta_ojt_unique');
            $table->dropConstrainedForeignId('peserta_ojt_id');
            $table->foreignId('karyawan_id')->nullable(false)->change();
        });

        Schema::table('jadwal_shifts', function (Blueprint $table) {
            $table->dropUnique('jadwal_shifts_peserta_ojt_tanggal_unique');
            $table->dropConstrainedForeignId('peserta_ojt_id');
            $table->foreignId('karyawan_id')->nullable(false)->change();
        });
    }
};
