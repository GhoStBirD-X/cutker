<?php

namespace App\Enums;

enum MerekMesinAbsensi: string
{
    case Zkteco = 'zkteco';
    case Fingerspot = 'fingerspot';
    case Solution = 'solution';
    case Hikvision = 'hikvision';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Zkteco => 'ZKTeco',
            self::Fingerspot => 'Fingerspot',
            self::Solution => 'Solution',
            self::Hikvision => 'Hikvision',
            self::Lainnya => 'Lainnya / Custom',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function opsi(): array
    {
        return array_map(
            fn (self $case): array => ['value' => $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }
}
