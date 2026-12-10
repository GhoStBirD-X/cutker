<?php

namespace App\Http\Requests\Master;

use App\Enums\JenisKelamin;
use App\Enums\StatusKaryawan;
use App\Enums\TipeKaryawan;
use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class KaryawanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermissionTo('master-data.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Karyawan|null $karyawan */
        $karyawan = $this->route('karyawan');

        return [
            'nip' => ['required', 'string', 'max:50', Rule::unique('karyawans', 'nip')->ignore($karyawan)],
            'pin_absensi' => ['nullable', 'string', 'max:50', Rule::unique('karyawans', 'pin_absensi')->ignore($karyawan)],
            'nama' => ['required', 'string', 'max:255'],
            'simbol' => ['nullable', 'string', 'max:30'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('karyawans', 'email')->ignore($karyawan),
                function ($attribute, $value, $fail) {
                    if ($this->boolean('buat_akun') && User::query()->where('email', $value)->exists()) {
                        $fail('Email ini sudah dipakai akun login lain.');
                    }
                },
            ],
            'no_hp' => ['nullable', 'string', 'max:20'],
            'jenis_kelamin' => ['required', Rule::enum(JenisKelamin::class)],
            'departemen_id' => ['required', 'integer', 'exists:departemens,id'],
            'jabatan_id' => ['required', 'integer', 'exists:jabatans,id'],
            'tanggal_masuk' => ['required', 'date'],
            'status' => ['required', Rule::enum(StatusKaryawan::class)],
            'tipe_karyawan' => ['required', Rule::enum(TipeKaryawan::class)],
            'tanggal_akhir_kontrak' => [
                Rule::requiredIf(fn () => $this->input('tipe_karyawan') === TipeKaryawan::Kontrak->value),
                'nullable',
                'date',
                'after:tanggal_masuk',
            ],
            'buat_akun' => ['nullable', 'boolean'],
            'akun_password' => [
                Rule::requiredIf(fn () => $this->boolean('buat_akun')),
                'nullable',
                Password::default(),
            ],
            'akun_role' => [
                Rule::requiredIf(fn () => $this->boolean('buat_akun')),
                'nullable',
                Rule::in(['karyawan', 'kepala_bagian', 'koordinator_shift', 'hrd', 'manager', 'admin']),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nip' => 'NPK',
            'pin_absensi' => 'PIN Mesin Absensi',
        ];
    }
}
