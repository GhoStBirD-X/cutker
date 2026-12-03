<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class Kelipatan45Menit implements ValidationRule
{
    /**
     * Memastikan durasi lembur dalam satuan jam merupakan kelipatan 45 menit
     * (mis. 0.75 = 45 mnt, 1.5 = 90 mnt, 2.25 = 135 mnt, 3 = 180 mnt, dst.).
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '' || (float) $value === 0.0) {
            return;
        }

        $menit = ((float) $value) * 60;
        $menitBulat = (int) round($menit);

        if (abs($menit - $menitBulat) > 0.01 || $menitBulat % 45 !== 0) {
            $fail('Durasi lembur harus dimulai dari 45 menit dan merupakan kelipatan 45 menit.');
        }
    }
}
