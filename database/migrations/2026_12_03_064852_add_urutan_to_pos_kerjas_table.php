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
        Schema::table('pos_kerjas', function (Blueprint $table) {
            $table->unsignedInteger('urutan')->default(0)->after('keterangan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pos_kerjas', function (Blueprint $table) {
            $table->dropColumn('urutan');
        });
    }
};
