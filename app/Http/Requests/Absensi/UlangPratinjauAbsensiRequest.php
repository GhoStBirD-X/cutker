<?php

namespace App\Http\Requests\Absensi;

use App\Enums\FormatLaporanAbsensi;
use App\Enums\MerekMesinAbsensi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UlangPratinjauAbsensiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasAnyRole(['hrd', 'admin']);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $merekValid = array_merge(
            ['auto'],
            array_map(fn (MerekMesinAbsensi $m): string => $m->value, MerekMesinAbsensi::cases()),
        );
        $formatValid = array_merge(
            ['auto'],
            array_map(fn (FormatLaporanAbsensi $f): string => $f->value, FormatLaporanAbsensi::cases()),
        );

        return [
            'token' => ['required', 'uuid'],
            'sheet_index' => ['nullable', 'integer', 'min:0'],
            'header_row' => ['nullable', 'integer', 'min:1', 'max:50'],
            'merek_mesin' => ['nullable', 'string', Rule::in($merekValid)],
            'format_laporan' => ['nullable', 'string', Rule::in($formatValid)],
            'urutan_tanggal' => ['nullable', 'string', Rule::in(['dmy', 'mdy'])],
            'peta_kolom' => ['nullable', 'array'],
            'peta_kolom.*' => ['nullable', 'integer', 'min:0'],
            'toleransi_terlambat_menit' => ['nullable', 'integer', 'min:0', 'max:180'],
            'pemetaan_manual' => ['nullable', 'array'],
            'pemetaan_manual.*' => ['nullable', 'integer', 'exists:karyawans,id'],
            'sertakan_alpha_dan_cuti' => ['nullable', 'boolean'],
        ];
    }
}
