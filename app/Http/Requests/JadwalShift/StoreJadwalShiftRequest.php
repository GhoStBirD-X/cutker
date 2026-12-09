<?php

namespace App\Http\Requests\JadwalShift;

use App\Enums\StatusKaryawan;
use App\Models\Karyawan;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class StoreJadwalShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermissionTo('jadwal-shift.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string|Closure>
     */
    public function rules(): array
    {
        return [
            'karyawan_ids' => [
                'required',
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
                        $fail('Karyawan yang berstatus nonaktif tidak dapat dimasukkan ke dalam jadwal shift.');
                    }
                },
            ],
            'karyawan_ids.*' => ['integer', 'exists:karyawans,id'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'pos_kerja_id' => ['nullable', 'integer', 'exists:pos_kerjas,id'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => [
                'required',
                'date',
                'after_or_equal:tanggal_mulai',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $mulai = Carbon::parse($this->input('tanggal_mulai'));
                    $selesai = Carbon::parse($value);

                    if ($mulai->diffInDays($selesai) > 31) {
                        $fail('Rentang tanggal maksimal 31 hari sekaligus.');
                    }
                },
            ],
        ];
    }
}
