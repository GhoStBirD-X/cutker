<?php

namespace App\Http\Requests\Absensi;

use Illuminate\Foundation\Http\FormRequest;

class TempelSelAbsensiRequest extends FormRequest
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
        return [
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.sumber_id' => ['required', 'integer', 'exists:absensis,id'],
            'items.*.karyawan_id' => ['required', 'integer', 'exists:karyawans,id'],
            'items.*.tanggal' => ['required', 'date'],
        ];
    }
}
