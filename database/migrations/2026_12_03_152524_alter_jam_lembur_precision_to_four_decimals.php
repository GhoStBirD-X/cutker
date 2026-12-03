<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('lemburs', function (Blueprint $table) {
            $table->decimal('jam_lembur', 6, 4)->change();
        });

        Schema::table('jadwal_shifts', function (Blueprint $table) {
            $table->decimal('jam_lembur', 6, 4)->nullable()->change();
        });

        Schema::table('izin_lemburs', function (Blueprint $table) {
            $table->decimal('jam_lembur', 6, 4)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lemburs', function (Blueprint $table) {
            $table->decimal('jam_lembur', 5, 2)->change();
        });

        Schema::table('jadwal_shifts', function (Blueprint $table) {
            $table->decimal('jam_lembur', 5, 2)->nullable()->change();
        });

        Schema::table('izin_lemburs', function (Blueprint $table) {
            $table->decimal('jam_lembur', 5, 2)->change();
        });
    }
};
