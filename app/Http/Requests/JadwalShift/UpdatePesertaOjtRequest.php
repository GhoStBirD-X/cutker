<?php

namespace App\Http\Requests\JadwalShift;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePesertaOjtRequest extends FormRequest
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
            'nama' => ['sometimes', 'required', 'string', 'max:150'],
            'simbol' => ['sometimes', 'nullable', 'string', 'max:30'],
            'departemen_id' => ['sometimes', 'nullable', 'integer', 'exists:departemens,id'],
            'tanggal_mulai' => ['sometimes', 'required', 'date'],
            'tanggal_selesai' => ['sometimes', 'required', 'date', 'after_or_equal:tanggal_mulai'],
            'aktif' => ['sometimes', 'boolean'],
            'catatan' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
