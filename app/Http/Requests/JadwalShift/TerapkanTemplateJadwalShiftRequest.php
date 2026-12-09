<?php

namespace App\Http\Requests\JadwalShift;

use App\Http\Controllers\JadwalShift\TemplateJadwalShiftController;
use App\Models\Shift;
use App\Models\TemplateJadwalShift;
use Closure;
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
     * @return array<string, ValidationRule|array<mixed>|string|Closure>
     */
    public function rules(): array
    {
        /** @var TemplateJadwalShift|null $template */
        $template = $this->route('templateJadwalShift');

        return [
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
            'rotasi_shift' => [
                'nullable',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    if (in_array($value, [
                        TemplateJadwalShiftController::ROTASI_TUKAR_1_3_PILIH_2,
                        TemplateJadwalShiftController::ROTASI_TUKAR_1_3_ACAK_2,
                    ], true)) {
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
            'shift_2_item_ids' => [
                'nullable',
                'array',
                function (string $attribute, mixed $value, Closure $fail) use ($template): void {
                    if (! is_array($value) || $value === [] || ! $template) {
                        return;
                    }

                    $shift1Id = Shift::query()->orderBy('jam_mulai')->value('id');

                    if ($shift1Id === null) {
                        return;
                    }

                    $ids = array_values(array_unique(array_map('intval', $value)));
                    $validCount = $template->items()
                        ->whereIn('id', $ids)
                        ->where('shift_id', $shift1Id)
                        ->count();

                    if ($validCount < count($ids)) {
                        $fail('Hanya peserta dari Shift 1 pada template ini yang dapat dipilih untuk pindah ke Shift 2.');
                    }
                },
            ],
            'shift_2_item_ids.*' => ['integer', 'distinct'],
        ];
    }
}
