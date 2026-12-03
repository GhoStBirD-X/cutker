<?php

namespace Database\Seeders;

use App\Models\PosKerja;
use Illuminate\Database\Seeder;

class PosKerjaSeeder extends Seeder
{
    /**
     * Daftar pos kerja standar pabrik sesuai Daftar Shift PT Karya Komponen Presisi.
     *
     * @var list<string>
     */
    public const DAFTAR_POS_KERJA = [
        'Machining CG line BYW',
        'Machining UB B3M',
        'Machining CG line 63',
        'Machining B5L',
        'Machining UB B74',
        'Machining CG line 01',
        'Machining UB BJM',
        'Final UB BJM',
        'Cleaning CG 2DP',
        'Cleaning CG 063',
        'Cleaning CG BYW',
        'Final CG 2DP',
        'Final CG 63',
        'Final CG 063 after paint',
        'Final CG BYW',
        'Buf.1 CG 2DP (Before Mach)',
        'Buf.1 CG 63 (Sander)',
        'Buf.1 CG BYW (After Mach)',
        'Buffing 2 CG 54(pos 1)',
        'Buffing 2 CG 54(pos 2)',
        'Buffing 2 CG 54(pos 3)',
        'Buffing 2 CG 63/OG(pos 3)',
        'Buffing 2 CG BYW(pos 1)',
        'Buffing 2 CG BYW(pos 2)',
        'Buffing 2 CG BYW(pos 3)',
        'Buffing Outer Tube',
        'Buffing Axle Bracket',
        'Repair part NG Painting',
        'Check material CG 054',
        'Check material CG 063',
        'Leakage test Axle Bracket',
        'QC/PATROL',
        'Leader',
        'Admin',
        '5k & WorkShop',
        'TIM ISO/SYSTEM',
        'Section Head PPC/HRD',
        'Section Head QA/MTC',
        'Section Head Prod/ENG',
    ];

    public function run(): void
    {
        collect(self::DAFTAR_POS_KERJA)
            ->values()
            ->each(fn (string $namaPos, int $index) => PosKerja::query()->updateOrCreate(
                ['nama_pos' => $namaPos],
                ['urutan' => $index + 1],
            ));
    }
}
