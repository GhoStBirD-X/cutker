<?php

namespace App\Http\Requests\Absensi;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PindahKepingAbsensiRequest extends FormRequest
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
            'sumber_id' => ['required', 'integer', 'exists:absensis,id'],
            'sumber_slot' => ['required', 'string', Rule::in(['masuk', 'pulang'])],
            'target_tanggal' => ['required', 'date'],
            'target_slot' => ['required', 'string', Rule::in(['masuk', 'pulang'])],
        ];
    }
}
