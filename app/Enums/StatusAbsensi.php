<?php

namespace App\Enums;

enum StatusAbsensi: string
{
    case Hadir = 'hadir';
    case Terlambat = 'terlambat';
    case PulangCepat = 'pulang_cepat';
    case TerlambatPulangCepat = 'terlambat_pulang_cepat';
    case ScanTidakLengkap = 'scan_tidak_lengkap';
    case Cuti = 'cuti';
    case SakitDenganSurat = 'sakit_dengan_surat';
    case SakitTanpaSurat = 'sakit_tanpa_surat';
    case Libur = 'libur';
    case Alpha = 'alpha';

    public function label(): string
    {
        return match ($this) {
            self::Hadir => 'Hadir',
            self::Terlambat => 'Terlambat',
            self::PulangCepat => 'Pulang Cepat',
            self::TerlambatPulangCepat => 'Terlambat & Pulang Cepat',
            self::ScanTidakLengkap => 'Scan Tidak Lengkap',
            self::Cuti => 'Cuti',
            self::SakitDenganSurat => 'Sakit (Surat Dokter)',
            self::SakitTanpaSurat => 'Sakit (Tanpa Surat Dokter)',
            self::Libur => 'Libur',
            self::Alpha => 'Alpha',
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
