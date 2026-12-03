<?php

namespace App\Http\Requests\JadwalShift;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateLemburEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasRole(['hrd', 'admin', 'koordinator_shift']);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'pos_kerja_id' => ['nullable', 'integer', 'exists:pos_kerjas,id'],
            'jam_lembur' => ['required', 'numeric', 'gt:0', 'max:12'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }
}
