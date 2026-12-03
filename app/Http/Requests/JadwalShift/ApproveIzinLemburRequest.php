<?php

namespace App\Http\Requests\JadwalShift;

use App\Models\IzinLembur;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ApproveIzinLemburRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasRole(['hrd', 'admin', 'koordinator_shift']);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string|Closure>
     */
    public function rules(): array
    {
        /** @var IzinLembur|null $izinLembur */
        $izinLembur = $this->route('izinLembur');

        return [
            'pengganti_id' => [
                'required',
                'integer',
                'exists:karyawans,id',
                function (string $attribute, mixed $value, Closure $fail) use ($izinLembur): void {
                    if ($izinLembur && (int) $value === $izinLembur->karyawan_id) {
                        $fail('Pengganti tidak boleh sama dengan pengaju.');
                    }
                },
            ],
            'catatan_approval' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pengganti_id.required' => 'Koordinator shift wajib menentukan karyawan pengganti sebelum menyetujui.',
        ];
    }
}
