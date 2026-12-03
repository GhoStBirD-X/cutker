<?php

namespace App\Http\Requests\JadwalShift;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreLemburRequest extends FormRequest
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
            'karyawan_ids' => ['required_without:karyawan_id', 'array', 'min:1'],
            'karyawan_ids.*' => ['integer', 'distinct', 'exists:karyawans,id'],
            'karyawan_id' => ['required_without:karyawan_ids', 'integer', 'exists:karyawans,id'],
            'tanggal' => ['required', 'date'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'pos_kerja_id' => ['nullable', 'integer', 'exists:pos_kerjas,id'],
            'jam_lembur' => ['required', 'numeric', 'gt:0', 'max:12'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }
}
