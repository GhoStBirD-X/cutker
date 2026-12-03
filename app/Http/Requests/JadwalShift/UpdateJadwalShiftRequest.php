<?php

namespace App\Http\Requests\JadwalShift;

use App\Rules\Kelipatan45Menit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateJadwalShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermissionTo('jadwal-shift.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'pos_kerja_id' => ['nullable', 'integer', 'exists:pos_kerjas,id'],
            'jam_lembur' => ['nullable', 'numeric', 'min:0', 'max:12', new Kelipatan45Menit],
            'catatan_lembur' => ['nullable', 'string', 'max:255'],
            'simbol' => ['sometimes', 'nullable', 'string', 'max:30'],
        ];
    }
}
