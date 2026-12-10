<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('absensis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('karyawan_id')->constrained('karyawans')->cascadeOnDelete();
            $table->foreignId('import_absensi_id')->nullable()->constrained('import_absensis')->nullOnDelete();
            $table->date('tanggal')->index();
            $table->string('pin_mesin', 50)->nullable();
            $table->string('nama_di_mesin')->nullable();
            $table->string('merek_mesin', 30);
            $table->dateTime('jam_masuk')->nullable();
            $table->dateTime('jam_pulang')->nullable();
            $table->unsignedInteger('durasi_kerja_menit')->nullable();
            $table->json('log_scan')->nullable();
            $table->foreignId('jadwal_shift_id')->nullable()->constrained('jadwal_shifts')->nullOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('shifts')->nullOnDelete();
            $table->foreignId('pengajuan_cuti_id')->nullable()->constrained('pengajuan_cutis')->nullOnDelete();
            $table->boolean('konflik_cuti')->default(false)->index();
            $table->string('status', 30)->index();
            $table->unsignedInteger('menit_terlambat')->default(0);
            $table->unsignedInteger('menit_pulang_cepat')->default(0);
            $table->text('keterangan')->nullable();
            $table->timestamps();

            $table->unique(['karyawan_id', 'tanggal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absensis');
    }
};
