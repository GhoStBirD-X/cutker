<?php

namespace App\Exports;

use App\Models\Absensi;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class AbsensiExport implements Export, WithMultipleSheets
{
    /**
     * @param  Builder<Absensi>  $query
     * @param  list<array<string, mixed>>  $rekapKaryawan
     * @param  array<int, array{potensi_ot: bool, menit_potensi_ot: int, tipe_potensi_ot: string|null, keterangan_ot: string|null, jam_lembur_terjadwal: float}>  $potensiOtMap
     */
    public function __construct(
        protected Builder $query,
        protected array $rekapKaryawan = [],
        protected bool $insentifBerlaku = true,
        protected array $potensiOtMap = [],
    ) {}

    /**
     * @return array<int, object>
     */
    public function sheets(): array
    {
        return [
            new AbsensiRekapInsentifSheet($this->rekapKaryawan, $this->insentifBerlaku),
            new AbsensiDetailHarianSheet($this->query, $this->potensiOtMap),
        ];
    }
}
