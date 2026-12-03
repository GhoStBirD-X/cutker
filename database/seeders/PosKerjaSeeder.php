<?php

namespace Database\Seeders;

use App\Models\PosKerja;
use Illuminate\Database\Seeder;

class PosKerjaSeeder extends Seeder
{
    /**
     * Daftar pos kerja standar pabrik sesuai file Daftar Shift (Book2.xlsx)
     * PT Karya Komponen Presisi, mencakup kedua periode tabel beserta jumlah
     * slot per shift untuk pos yang membutuhkan lebih dari 1 personel.
     *
     * @var list<array{nama_pos: string, keterangan: string|null}>
     */
    public const DAFTAR_POS_KERJA = [
        ['nama_pos' => 'Machining CG line BYW', 'keterangan' => null],
        ['nama_pos' => 'Machining UB B3M', 'keterangan' => null],
        ['nama_pos' => 'Machining CG line 63', 'keterangan' => null],
        ['nama_pos' => 'Machining B5L', 'keterangan' => null],
        ['nama_pos' => 'Machining UB B74', 'keterangan' => '2 slot/shift'],
        ['nama_pos' => 'Machining CG line 01', 'keterangan' => '2 slot/shift'],
        ['nama_pos' => 'Machining UB BJM', 'keterangan' => '2 slot/shift'],
        ['nama_pos' => 'Final UB BJM', 'keterangan' => null],
        ['nama_pos' => 'Cleaning CG 2DP', 'keterangan' => '3 slot/shift'],
        ['nama_pos' => 'Cleaning CG 063', 'keterangan' => null],
        ['nama_pos' => 'Cleaning CG BYW', 'keterangan' => null],
        ['nama_pos' => 'Final CG 2DP', 'keterangan' => '2 slot/shift'],
        ['nama_pos' => 'Final CG 63', 'keterangan' => null],
        ['nama_pos' => 'Final CG 063 after paint', 'keterangan' => null],
        ['nama_pos' => 'Final CG BYW', 'keterangan' => null],
        ['nama_pos' => 'Buf.1 CG 2DP (Before Mach)', 'keterangan' => '4 slot/shift'],
        ['nama_pos' => 'Buf.1 CG 63 (Sander)', 'keterangan' => '2 slot/shift'],
        ['nama_pos' => 'Buf.1 CG 63/OG (Sander)', 'keterangan' => '2 slot/shift'],
        ['nama_pos' => 'Buf.1 CG BYW (After Mach)', 'keterangan' => '2 slot/shift'],
        ['nama_pos' => 'Buffing 2 CG 54(pos 1)', 'keterangan' => '2 slot/shift'],
        ['nama_pos' => 'Buffing 2 CG 54(pos 2)', 'keterangan' => '2 slot/shift'],
        ['nama_pos' => 'Buffing 2 CG 54(pos 3)', 'keterangan' => '2 slot/shift'],
        ['nama_pos' => 'Buffing 2 CG 63/OG(pos 3)', 'keterangan' => '3 slot/shift'],
        ['nama_pos' => 'Buffing 2 CG BYW(pos 1)', 'keterangan' => null],
        ['nama_pos' => 'Buffing 2 CG BYW(pos 2)', 'keterangan' => null],
        ['nama_pos' => 'Buffing 2 CG BYW(pos 3)', 'keterangan' => null],
        ['nama_pos' => 'Buffing Outer Tube', 'keterangan' => '3 slot/shift'],
        ['nama_pos' => 'Buffing Axle Bracket', 'keterangan' => null],
        ['nama_pos' => 'Repair part NG Painting', 'keterangan' => null],
        ['nama_pos' => 'Repair paint', 'keterangan' => null],
        ['nama_pos' => 'Check material CG 054', 'keterangan' => null],
        ['nama_pos' => 'Check material CG 063', 'keterangan' => null],
        ['nama_pos' => 'Leakage test Axle Bracket', 'keterangan' => null],
        ['nama_pos' => 'QC/PATROL', 'keterangan' => null],
        ['nama_pos' => 'Leader', 'keterangan' => null],
        ['nama_pos' => 'Admin', 'keterangan' => null],
        ['nama_pos' => '5k & WorkShop', 'keterangan' => null],
        ['nama_pos' => 'TIM ISO/SYSTEM', 'keterangan' => null],
        ['nama_pos' => 'Section Head PPC/HRD', 'keterangan' => null],
        ['nama_pos' => 'Section Head QA/MTC', 'keterangan' => null],
        ['nama_pos' => 'Section Head Prod/ENG', 'keterangan' => null],
    ];

    public function run(): void
    {
        collect(self::DAFTAR_POS_KERJA)
            ->values()
            ->each(fn (array $item, int $index) => PosKerja::query()->updateOrCreate(
                ['nama_pos' => $item['nama_pos']],
                [
                    'keterangan' => $item['keterangan'],
                    'urutan' => $index + 1,
                ],
            ));
    }
}
