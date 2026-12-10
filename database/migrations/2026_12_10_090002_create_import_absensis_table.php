<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_absensis', function (Blueprint $table) {
            $table->id();
            $table->string('nama_file');
            $table->string('merek_mesin', 30);
            $table->string('format_laporan', 30);
            $table->date('periode_mulai')->nullable();
            $table->date('periode_selesai')->nullable();
            $table->unsignedSmallInteger('toleransi_terlambat_menit')->default(0);
            $table->unsignedInteger('total_baris_mentah')->default(0);
            $table->unsignedInteger('jumlah_tersimpan')->default(0);
            $table->unsignedInteger('jumlah_tidak_cocok')->default(0);
            $table->unsignedInteger('jumlah_gagal')->default(0);
            $table->foreignId('diimpor_oleh_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('catatan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_absensis');
    }
};
