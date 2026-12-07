<?php

namespace App\Http\Requests\JadwalShift;

use App\Http\Controllers\JadwalShift\TemplateJadwalShiftController;
use App\Models\Shift;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class TerapkanTemplateJadwalShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermissionTo('jadwal-shift.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string|\Closure>
     */
    public function rules(): array
    {
        return [
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => [
                'required',
                'date',
                'after_or_equal:tanggal_mulai',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $mulai = Carbon::parse($this->input('tanggal_mulai'));
                    $selesai = Carbon::parse($value);

                    if ($mulai->diffInDays($selesai) > 31) {
                        $fail('Rentang tanggal maksimal 31 hari sekaligus.');
                    }
                },
            ],
            'rotasi_shift' => [
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    if ($value === TemplateJadwalShiftController::ROTASI_TUKAR_1_3_ACAK_2) {
                        if (Shift::query()->count() < 3) {
                            $fail('Rotasi ini membutuhkan minimal 3 shift aktif.');
                        }

                        return;
                    }

                    $validInt = is_int($value) || (is_string($value) && preg_match('/^\d+$/', $value) === 1);

                    if (! $validInt) {
                        $fail('Pilihan rotasi shift tidak valid.');

                        return;
                    }

                    $angka = (int) $value;

                    if ($angka < 0 || $angka > 10) {
                        $fail('Pilihan rotasi shift harus antara 0 sampai 10.');
                    }
                },
            ],
        ];
    }
}
