<?php

namespace App\Exports;

use App\Enums\MerekMesinAbsensi;
use App\Support\ExcelStyler;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ContohFormatAbsensiExport implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    public function __construct(
        protected MerekMesinAbsensi $merek,
    ) {}

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return match ($this->merek) {
            MerekMesinAbsensi::Zkteco => ['AC-No.', 'Name', 'Date', 'Clock In', 'Clock Out', 'Department'],
            MerekMesinAbsensi::Fingerspot => ['PIN', 'NIK', 'Nama', 'Tanggal & Jam', 'IO', 'SN'],
            MerekMesinAbsensi::Solution => ['No. ID', 'Nama', 'Tanggal', 'Scan Masuk', 'Scan Pulang', 'Departemen'],
            MerekMesinAbsensi::Hikvision => ['Person ID', 'Name', 'Department', 'Attendance Time', 'Check-In/Check-Out Status', 'Authentication Result'],
            MerekMesinAbsensi::Lainnya => ['PIN', 'Nama', 'Tanggal', 'Jam Masuk', 'Jam Pulang'],
        };
    }

    /**
     * @return array<int, array<int, string>>
     */
    public function array(): array
    {
        $tanggal1 = now()->subDays(2)->toDateString();
        $tanggal2 = now()->subDay()->toDateString();
        $tglId1 = now()->subDays(2)->format('d/m/Y');
        $tglId2 = now()->subDay()->format('d/m/Y');

        return match ($this->merek) {
            MerekMesinAbsensi::Zkteco => [
                ['101', 'Budi Santoso', $tanggal1, '06:55', '15:35', 'Produksi'],
                ['101', 'Budi Santoso', $tanggal2, '07:12', '15:30', 'Produksi'],
                ['102', 'Siti Aminah', $tanggal1, '06:58', '15:40', 'Quality Control'],
            ],
            MerekMesinAbsensi::Fingerspot => [
                ['101', 'K-0101', 'Budi Santoso', "{$tglId1} 06:55:10", 'Masuk', 'FP-REVO-01'],
                ['101', 'K-0101', 'Budi Santoso', "{$tglId1} 15:35:42", 'Pulang', 'FP-REVO-01'],
                ['102', 'K-0102', 'Siti Aminah', "{$tglId1} 07:08:15", 'Masuk', 'FP-REVO-01'],
                ['102', 'K-0102', 'Siti Aminah', "{$tglId1} 15:31:00", 'Pulang', 'FP-REVO-01'],
            ],
            MerekMesinAbsensi::Solution => [
                ['101', 'Budi Santoso', $tglId1, '06:55', '15:35', 'Produksi'],
                ['101', 'Budi Santoso', $tglId2, '07:10', '15:32', 'Produksi'],
                ['102', 'Siti Aminah', $tglId1, '06:59', '15:30', 'Quality Control'],
            ],
            MerekMesinAbsensi::Hikvision => [
                ['101', 'Budi Santoso', 'Produksi', "{$tanggal1} 06:55:00", 'Check-in', 'Succeeded'],
                ['101', 'Budi Santoso', 'Produksi', "{$tanggal1} 15:35:00", 'Check-out', 'Succeeded'],
                ['102', 'Siti Aminah', 'Quality Control', "{$tanggal1} 07:05:00", 'Check-in', 'Succeeded'],
                ['102', 'Siti Aminah', 'Quality Control', "{$tanggal1} 15:30:00", 'Check-out', 'Succeeded'],
            ],
            MerekMesinAbsensi::Lainnya => [
                ['101', 'Budi Santoso', $tanggal1, '06:55', '15:35'],
                ['102', 'Siti Aminah', $tanggal1, '07:05', '15:30'],
            ],
        };
    }

    public function title(): string
    {
        return 'Contoh '.$this->merek->label();
    }

    public function styles(Worksheet $sheet): ?array
    {
        $lastCol = $sheet->getHighestColumn();
        $lastRow = $sheet->getHighestRow();
        ExcelStyler::header($sheet, "A1:{$lastCol}1");
        ExcelStyler::border($sheet, "A1:{$lastCol}{$lastRow}");
        $sheet->freezePane('A2');

        return null;
    }
}
