<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('template_jadwal_shifts', function (Blueprint $table) {
            $table->id();
            $table->string('nama')->unique();
            $table->string('keterangan')->nullable();
            $table->foreignId('dibuat_oleh_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('template_jadwal_shift_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_jadwal_shift_id')->constrained('template_jadwal_shifts')->cascadeOnDelete();
            $table->foreignId('karyawan_id')->constrained('karyawans')->cascadeOnDelete();
            $table->foreignId('shift_id')->constrained('shifts')->cascadeOnDelete();
            $table->foreignId('pos_kerja_id')->nullable()->constrained('pos_kerjas')->nullOnDelete();
            $table->timestamps();

            $table->unique(['template_jadwal_shift_id', 'karyawan_id'], 'template_jadwal_karyawan_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('template_jadwal_shift_items');
        Schema::dropIfExists('template_jadwal_shifts');
    }
};
