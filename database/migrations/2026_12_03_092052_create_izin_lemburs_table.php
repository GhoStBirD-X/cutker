<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('izin_lemburs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jadwal_shift_id')->constrained('jadwal_shifts')->cascadeOnDelete();
            $table->foreignId('karyawan_id')->constrained('karyawans')->cascadeOnDelete();
            $table->date('tanggal')->index();
            $table->foreignId('shift_id')->constrained('shifts')->restrictOnDelete();
            $table->foreignId('pos_kerja_id')->nullable()->constrained('pos_kerjas')->nullOnDelete();
            $table->decimal('jam_lembur', 5, 2);
            $table->string('catatan_lembur')->nullable();
            $table->string('alasan', 500);
            $table->foreignId('pengganti_usulan_id')->nullable()->constrained('karyawans')->nullOnDelete();
            $table->foreignId('pengganti_id')->nullable()->constrained('karyawans')->nullOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('diproses_oleh_id')->nullable()->constrained('karyawans')->nullOnDelete();
            $table->timestamp('diproses_pada')->nullable();
            $table->string('catatan_approval')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('izin_lemburs');
    }
};
