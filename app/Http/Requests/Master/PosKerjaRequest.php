<?php

namespace App\Http\Requests\Master;

use App\Models\PosKerja;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PosKerjaRequest extends FormRequest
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
        /** @var PosKerja|null $posKerja */
        $posKerja = $this->route('pos_kerja');

        return [
            'nama_pos' => ['required', 'string', 'max:255', Rule::unique('pos_kerjas', 'nama_pos')->ignore($posKerja)],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
