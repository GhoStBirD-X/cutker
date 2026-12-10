<?php

namespace App\Enums;

enum FormatLaporanAbsensi: string
{
    case LogScan = 'log_scan';
    case RekapHarian = 'rekap_harian';
    case MatriksUsb = 'matriks_usb';

    public function label(): string
    {
        return match ($this) {
            self::LogScan => 'Log Scan (Raw Punch)',
            self::RekapHarian => 'Rekap Harian',
            self::MatriksUsb => 'Matriks Kalender USB',
        };
    }
}
