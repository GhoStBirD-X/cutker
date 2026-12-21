<?php

namespace App\Http\Requests\Absensi;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AksiPuzzleAbsensiRequest extends FormRequest
{
    /**
     * Daftar aksi puzzle 1-klik yang didukung pada baris absensi.
     *
     * @var list<string>
     */
    public const AKSI_VALID = [
        'tukar_masuk_pulang',
        'geser_ke_pulang_kemarin',
        'pisah_ke_dua_hari',
        'gabung_dengan_besok',
    ];

    public function authorize(): bool
    {
        return $this->user()->hasAnyRole(['hrd', 'admin']);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'aksi' => ['required', 'string', Rule::in(self::AKSI_VALID)],
        ];
    }
}
