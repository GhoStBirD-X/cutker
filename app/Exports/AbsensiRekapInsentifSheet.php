<?php

namespace App\Exports;

use App\Support\ExcelStyler;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AbsensiRekapInsentifSheet implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    /**
     * @param  list<array<string, mixed>>  $rekapKaryawan
     */
    public function __construct(
        protected array $rekapKaryawan,
        protected bool $insentifBerlaku = true,
    ) {}

    public function title(): string
    {
        return 'Rekap Insentif';
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'NPK',
            'PIN Mesin',
            'Nama Karyawan',
            'Departemen',
            'Hadir',
            'Telat < 15 mnt',
            'Telat ≥ 15 mnt',
            'Total Menit Telat',
            'Plg Cepat < 4 jam',
            'Plg Cepat ≥ 4 jam',
            'Total Menit Plg Cepat',
            'Scan Kurang',
            'Cuti',
            'Sakit (SD)',
            'Sakit (ST)',
            'Libur',
            'Alpha',
            'Blank (Hari Kerja)',
            'Poin Insentif',
            'Insentif (Rp)',
            'Keterangan Insentif',
            'Potensi OT (Hari)',
        ];
    }

    /**
     * @return list<list<int|string>>
     */
    public function array(): array
    {
        $rows = [];

        foreach ($this->rekapKaryawan as $baris) {
            $rows[] = [
                (string) ($baris['nip'] ?? '-'),
                (string) ($baris['pin_absensi'] ?? '-'),
                (string) ($baris['nama'] ?? '-'),
                (string) ($baris['departemen'] ?? '-'),
                (int) ($baris['hadir'] ?? 0),
                (int) ($baris['terlambat_lt_15'] ?? 0),
                (int) ($baris['terlambat_gte_15'] ?? 0),
                (int) ($baris['total_menit_terlambat'] ?? 0),
                (int) ($baris['pulang_cepat_lt_4_jam'] ?? 0),
                (int) ($baris['pulang_cepat_gte_4_jam'] ?? 0),
                (int) ($baris['total_menit_pulang_cepat'] ?? 0),
                (int) ($baris['scan_tidak_lengkap'] ?? 0),
                (int) ($baris['cuti'] ?? 0),
                (int) ($baris['sakit_dengan_surat'] ?? 0),
                (int) ($baris['sakit_tanpa_surat'] ?? 0),
                (int) ($baris['libur'] ?? 0),
                (int) ($baris['alpha'] ?? 0),
                (int) ($baris['hari_kosong'] ?? 0),
                (int) ($baris['poin_insentif'] ?? 0),
                $this->insentifBerlaku ? (int) ($baris['insentif_nominal'] ?? 0) : '-',
                (string) ($baris['insentif_alasan'] ?? '-'),
                (int) ($baris['potensi_ot'] ?? 0),
            ];
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): ?array
    {
        $highestRow = max(1, $sheet->getHighestRow());

        ExcelStyler::header($sheet, 'A1:V1');
        ExcelStyler::border($sheet, "A1:V{$highestRow}");

        if ($highestRow >= 2) {
            $sheet->getStyle("E2:S{$highestRow}")
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("V2:V{$highestRow}")
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            if ($this->insentifBerlaku) {
                $sheet->getStyle("T2:T{$highestRow}")
                    ->getNumberFormat()->setFormatCode('#,##0');
            } else {
                $sheet->getStyle("T2:T{$highestRow}")
                    ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }

            foreach ($this->rekapKaryawan as $indeks => $baris) {
                $nomor = $indeks + 2;
                if (((int) ($baris['terlambat_gte_15'] ?? 0)) > 0) {
                    ExcelStyler::tandaiSel($sheet, "G{$nomor}", 'FFEDD5', '9A3412');
                }
                if (((int) ($baris['pulang_cepat_gte_4_jam'] ?? 0)) > 0) {
                    ExcelStyler::tandaiSel($sheet, "J{$nomor}", 'FEE2E2', '991B1B');
                }
                if (((int) ($baris['sakit_dengan_surat'] ?? 0)) > 0) {
                    ExcelStyler::tandaiSel($sheet, "N{$nomor}", 'F3E8FF', '6B21A8');
                }
                if (((int) ($baris['sakit_tanpa_surat'] ?? 0)) > 0) {
                    ExcelStyler::tandaiSel($sheet, "O{$nomor}", 'FCE7F3', '9D174D');
                }
                if (((int) ($baris['alpha'] ?? 0)) > 0) {
                    ExcelStyler::tandaiSel($sheet, "Q{$nomor}", 'FEE2E2', '991B1B');
                }
                if (((int) ($baris['hari_kosong'] ?? 0)) > 0) {
                    ExcelStyler::tandaiSel($sheet, "R{$nomor}", 'FEE2E2', '991B1B');
                }

                if ($this->insentifBerlaku) {
                    $statusInsentif = (string) ($baris['insentif_status'] ?? 'gugur');
                    if ($statusInsentif === 'penuh') {
                        ExcelStyler::tandaiSel($sheet, "T{$nomor}", 'D1FAE5', '065F46');
                    } elseif ($statusInsentif === 'setengah') {
                        ExcelStyler::tandaiSel($sheet, "T{$nomor}", 'FEF3C7', '92400E');
                    } else {
                        ExcelStyler::tandaiSel($sheet, "T{$nomor}", 'FEE2E2', '991B1B');
                    }
                }
            }
        }

        $sheet->setAutoFilter('A1:V1');
        $sheet->freezePane('E2');

        return null;
    }
}
