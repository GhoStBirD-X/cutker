<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lemburs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('karyawan_id')->constrained('karyawans')->cascadeOnDelete();
            $table->date('tanggal');
            $table->foreignId('shift_id')->constrained('shifts')->restrictOnDelete();
            $table->foreignId('pos_kerja_id')->nullable()->constrained('pos_kerjas')->nullOnDelete();
            $table->decimal('jam_lembur', 5, 2);
            $table->string('catatan')->nullable();
            $table->timestamps();

            $table->index(['tanggal', 'karyawan_id']);
            $table->index(['tanggal', 'shift_id', 'pos_kerja_id']);
        });

        // Pindahkan data lembur lama yang menempel pada jadwal_shifts ke tabel lemburs terpisah
        $lama = DB::table('jadwal_shifts')
            ->whereNotNull('jam_lembur')
            ->where('jam_lembur', '>', 0)
            ->get(['id', 'karyawan_id', 'tanggal', 'shift_id', 'pos_kerja_id', 'jam_lembur', 'catatan_lembur', 'created_at', 'updated_at']);

        if ($lama->isNotEmpty()) {
            $now = now();
            $rows = $lama->map(fn (object $item): array => [
                'karyawan_id' => $item->karyawan_id,
                'tanggal' => substr((string) $item->tanggal, 0, 10),
                'shift_id' => $item->shift_id,
                'pos_kerja_id' => $item->pos_kerja_id,
                'jam_lembur' => $item->jam_lembur,
                'catatan' => $item->catatan_lembur,
                'created_at' => $item->created_at ?? $now,
                'updated_at' => $item->updated_at ?? $now,
            ])->all();

            DB::table('lemburs')->insert($rows);

            DB::table('jadwal_shifts')
                ->whereIn('id', $lama->pluck('id'))
                ->update([
                    'jam_lembur' => null,
                    'catatan_lembur' => null,
                ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lemburs');
    }
};
