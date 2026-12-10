<?php

namespace App\Http\Requests\Absensi;

class SimpanImportAbsensiRequest extends UlangPratinjauAbsensiRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'simpan_pemetaan' => ['nullable', 'boolean'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ];
    }
}
