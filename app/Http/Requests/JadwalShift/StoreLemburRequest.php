<?php

namespace App\Http\Requests\JadwalShift;

use App\Enums\StatusKaryawan;
use App\Models\Karyawan;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreLemburRequest extends FormRequest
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
        return [
            'karyawan_ids' => [
                'required_without:karyawan_id',
                'array',
                'min:1',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_array($value) || $value === []) {
                        return;
                    }

                    $adaNonaktif = Karyawan::query()
                        ->whereIn('id', $value)
                        ->where('status', '!=', StatusKaryawan::Aktif)
                        ->exists();

                    if ($adaNonaktif) {
                        $fail('Karyawan yang berstatus nonaktif tidak dapat dimasukkan ke dalam penugasan OT.');
                    }
                },
            ],
            'karyawan_ids.*' => ['integer', 'distinct', 'exists:karyawans,id'],
            'karyawan_id' => [
                'required_without:karyawan_ids',
                'integer',
                'exists:karyawans,id',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $nonaktif = Karyawan::query()
                        ->whereKey((int) $value)
                        ->where('status', '!=', StatusKaryawan::Aktif)
                        ->exists();

                    if ($nonaktif) {
                        $fail('Karyawan yang berstatus nonaktif tidak dapat dimasukkan ke dalam penugasan OT.');
                    }
                },
            ],
            'tanggal' => ['required', 'date'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'pos_kerja_id' => ['nullable', 'integer', 'exists:pos_kerjas,id'],
            'jam_lembur' => ['required', 'numeric', 'gt:0', 'max:12'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }
}
