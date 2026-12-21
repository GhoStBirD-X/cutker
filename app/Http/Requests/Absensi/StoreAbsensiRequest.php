<?php

namespace App\Http\Requests\Absensi;

use App\Enums\StatusAbsensi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAbsensiRequest extends FormRequest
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
            'karyawan_id' => ['required', 'integer', 'exists:karyawans,id'],
            'tanggal' => ['required', 'date'],
            'jam_masuk' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'jam_pulang' => ['nullable', 'string', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'shift_id' => ['nullable', 'integer', 'exists:shifts,id'],
            'status' => ['required', 'string', Rule::enum(StatusAbsensi::class)],
            'menit_terlambat' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'menit_pulang_cepat' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'konflik_cuti' => ['nullable', 'boolean'],
            'terkunci_manual' => ['nullable', 'boolean'],
            'hitung_otomatis' => ['nullable', 'boolean'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'karyawan_id.required' => 'Pilih karyawan terlebih dahulu.',
            'tanggal.required' => 'Tanggal absensi wajib diisi.',
            'jam_masuk.regex' => 'Format jam masuk harus HH:MM (contoh 07:00).',
            'jam_pulang.regex' => 'Format jam pulang harus HH:MM (contoh 15:30).',
        ];
    }
}
