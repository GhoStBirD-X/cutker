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
     */
    public function __construct(
        protected Builder $query,
        protected array $rekapKaryawan = [],
    ) {}

    /**
     * @return array<int, object>
     */
    public function sheets(): array
    {
        return [
            new AbsensiRekapInsentifSheet($this->rekapKaryawan),
            new AbsensiDetailHarianSheet($this->query),
        ];
    }
}
