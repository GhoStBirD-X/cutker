<?php

namespace App\Http\Requests\Absensi;

use App\Enums\MerekMesinAbsensi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class PratinjauAbsensiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasAnyRole(['hrd', 'admin']);
    }

    /**
     * Validasi ekstensi file secara eksplisit (tidak memakai `mimes:` ketat)
     * agar file `.xls` hasil ekspor software mesin lama yang isinya berupa
     * HTML table atau XML Spreadsheet tetap lolos lalu dibaca lewat sniffing.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $merekValid = array_merge(
            ['auto'],
            array_map(fn (MerekMesinAbsensi $m): string => $m->value, MerekMesinAbsensi::cases()),
        );

        return [
            'file' => [
                'required',
                'file',
                'max:10240',
                function (string $attribute, mixed $value, callable $fail): void {
                    if (! $value instanceof UploadedFile) {
                        $fail('File tidak valid.');

                        return;
                    }

                    $ext = strtolower($value->getClientOriginalExtension());
                    if (! in_array($ext, ['xlsx', 'xls', 'csv', 'txt'], true)) {
                        $fail('Format file harus berupa .xlsx, .xls, .csv, atau .txt.');
                    }
                },
            ],
            'merek_mesin' => ['nullable', 'string', Rule::in($merekValid)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Pilih file Excel/CSV hasil export mesin absensi terlebih dahulu.',
            'file.max' => 'Ukuran file maksimal 10 MB.',
        ];
    }
}
