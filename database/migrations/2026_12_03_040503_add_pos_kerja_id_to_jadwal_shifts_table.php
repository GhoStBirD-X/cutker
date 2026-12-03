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
        Schema::table('jadwal_shifts', function (Blueprint $table) {
            $table->foreignId('pos_kerja_id')->nullable()->after('shift_id')->constrained('pos_kerjas')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('jadwal_shifts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pos_kerja_id');
        });
    }
};
