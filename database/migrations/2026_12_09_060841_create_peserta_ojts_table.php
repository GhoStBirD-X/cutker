<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('peserta_ojts', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 150);
            $table->string('simbol', 30)->nullable()->default('(OJT)');
            $table->foreignId('departemen_id')->nullable()->constrained('departemens')->nullOnDelete();
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai')->index();
            $table->boolean('aktif')->default(true)->index();
            $table->string('catatan', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('peserta_ojts');
    }
};
