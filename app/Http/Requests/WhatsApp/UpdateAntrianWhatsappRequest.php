<?php

namespace App\Http\Requests\WhatsApp;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAntrianWhatsappRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasRole(['hrd', 'admin']);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nomor' => ['sometimes', 'required', 'string', 'regex:/^[0-9+\-\s()]{8,25}$/'],
            'pesan' => ['required', 'string', 'max:4096'],
            'kirim_sekarang' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nomor.regex' => 'Format nomor WhatsApp tidak valid (gunakan angka 08xxx atau 628xxx).',
            'pesan.required' => 'Isi pesan WhatsApp tidak boleh kosong.',
            'pesan.max' => 'Isi pesan WhatsApp maksimal 4096 karakter.',
        ];
    }
}
