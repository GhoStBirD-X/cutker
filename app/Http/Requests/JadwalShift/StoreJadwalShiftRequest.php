<?php

namespace App\Http\Requests\JadwalShift;

use App\Enums\StatusKaryawan;
use App\Models\Karyawan;
use App\Models\PesertaOjt;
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
                'nullable',
                'array',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $karyawanIds = is_array($value) ? $value : [];
                    $ojtIds = is_array($this->input('peserta_ojt_ids')) ? $this->input('peserta_ojt_ids') : [];

                    if ($karyawanIds === [] && $ojtIds === []) {
                        $fail('Pilih minimal satu karyawan atau peserta OJT.');

                        return;
                    }

                    if ($karyawanIds === []) {
                        return;
                    }

                    $adaNonaktif = Karyawan::query()
                        ->whereIn('id', $karyawanIds)
                        ->where('status', '!=', StatusKaryawan::Aktif)
                        ->exists();

                    if ($adaNonaktif) {
                        $fail('Karyawan yang berstatus nonaktif tidak dapat dimasukkan ke dalam jadwal shift.');
                    }
                },
            ],
            'karyawan_ids.*' => ['integer', 'exists:karyawans,id'],
            'peserta_ojt_ids' => [
                'nullable',
                'array',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_array($value) || $value === []) {
                        return;
                    }

                    $jumlahAktif = PesertaOjt::query()
                        ->whereIn('id', $value)
                        ->aktif()
                        ->count();

                    $jumlahUnik = count(array_unique(array_map('intval', $value)));

                    if ($jumlahAktif < $jumlahUnik) {
                        $fail('Peserta OJT yang sudah selesai atau nonaktif tidak dapat dimasukkan ke dalam jadwal shift.');
                    }
                },
            ],
            'peserta_ojt_ids.*' => ['integer', 'exists:peserta_ojts,id'],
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

    /**
     * Pastikan `karyawan_ids` selalu melewati validasi minimal satu peserta
     * meskipun field tidak dikirim sama sekali (mis. hanya mengirim peserta_ojt_ids
     * atau tidak mengirim keduanya).
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('karyawan_ids')) {
            $this->merge(['karyawan_ids' => []]);
        }
    }
}
