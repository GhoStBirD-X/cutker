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
        Schema::table('konfirmasi_kontrak_cutis', function (Blueprint $table) {
            $table->date('tanggal_mulai_baru')->nullable()->after('tanggal_batas');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('konfirmasi_kontrak_cutis', function (Blueprint $table) {
            $table->dropColumn('tanggal_mulai_baru');
        });
    }
};
