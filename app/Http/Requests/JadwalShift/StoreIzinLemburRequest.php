<?php

namespace App\Http\Requests\JadwalShift;

use App\Enums\StatusIzinLembur;
use App\Models\IzinLembur;
use App\Models\JadwalShift;
use App\Models\Lembur;
use App\Services\LemburService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreIzinLemburRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->karyawan !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string|Closure>
     */
    public function rules(): array
    {
        $karyawanId = $this->user()->karyawan->id;

        return [
            'lembur_id' => [
                'nullable',
                'required_without:jadwal_shift_id',
                'integer',
                'exists:lemburs,id',
                function (string $attribute, mixed $value, Closure $fail) use ($karyawanId): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $lembur = Lembur::query()->whereKey((int) $value)->first();

                    if (! $lembur || $lembur->karyawan_id !== $karyawanId) {
                        $fail('Penugasan OT yang dipilih bukan milik Anda.');

                        return;
                    }

                    $sudahAda = IzinLembur::query()
                        ->where('lembur_id', $lembur->id)
                        ->whereIn('status', [StatusIzinLembur::Pending, StatusIzinLembur::Disetujui])
                        ->exists();

                    if ($sudahAda) {
                        $fail('Izin tidak masuk lembur untuk penugasan OT ini sudah pernah diajukan.');
                    }
                },
            ],
            'jadwal_shift_id' => [
                'nullable',
                'required_without:lembur_id',
                'integer',
                'exists:jadwal_shifts,id',
                function (string $attribute, mixed $value, Closure $fail) use ($karyawanId): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $jadwal = JadwalShift::query()->whereKey((int) $value)->first();

                    if (! $jadwal || $jadwal->karyawan_id !== $karyawanId) {
                        $fail('Jadwal shift yang dipilih bukan milik Anda.');

                        return;
                    }

                    $lemburService = app(LemburService::class);
                    $isLibur = $lemburService->isHariLibur($jadwal->tanggal);
                    $jamEfektif = $lemburService->jamLemburEfektif((float) ($jadwal->jam_lembur ?? 0), $isLibur);

                    if ($jamEfektif <= 0.0) {
                        $fail('Jadwal shift ini tidak memiliki perintah lembur.');

                        return;
                    }

                    $sudahAda = IzinLembur::query()
                        ->where('jadwal_shift_id', $jadwal->id)
                        ->whereIn('status', [StatusIzinLembur::Pending, StatusIzinLembur::Disetujui])
                        ->exists();

                    if ($sudahAda) {
                        $fail('Izin tidak masuk lembur untuk jadwal ini sudah pernah diajukan.');
                    }
                },
            ],
            'alasan' => ['required', 'string', 'max:500'],
            'pengganti_usulan_id' => [
                'nullable',
                'integer',
                'exists:karyawans,id',
                function (string $attribute, mixed $value, Closure $fail) use ($karyawanId): void {
                    if ($value !== null && (int) $value === $karyawanId) {
                        $fail('Pengganti tidak boleh diri Anda sendiri.');
                    }
                },
            ],
        ];
    }
}
