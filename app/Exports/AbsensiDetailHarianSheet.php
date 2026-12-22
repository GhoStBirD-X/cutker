<?php

namespace App\Exports;

use App\Enums\StatusAbsensi;
use App\Models\Absensi;
use App\Support\ExcelStyler;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * @implements WithMapping<Absensi>
 */
class AbsensiDetailHarianSheet implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles, WithTitle
{
    private const KOLOM_STATUS = 'L';

    /**
     * @var list<array{fill: string, teks: string}>
     */
    private array $warnaStatus = [];

    /**
     * @param  Builder<Absensi>  $query
     * @param  array<int, array{potensi_ot: bool, menit_potensi_ot: int, tipe_potensi_ot: string|null, keterangan_ot: string|null, jam_lembur_terjadwal: float}>  $potensiOtMap
     */
    public function __construct(
        protected Builder $query,
        protected array $potensiOtMap = [],
    ) {}

    public function title(): string
    {
        return 'Detail Harian';
    }

    public function query(): Builder
    {
        return $this->query;
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'Tanggal',
            'NPK',
            'PIN Mesin',
            'Nama Karyawan',
            'Departemen',
            'Shift Jadwal',
            'Jam Masuk',
            'Jam Pulang',
            'Durasi Kerja',
            'Telat / Plg. Cepat (Menit)',
            'Kategori Insentif',
            'Status',
            'Merek Mesin',
            'Keterangan',
            'Potensi OT',
        ];
    }

    /**
     * @param  Absensi  $absensi
     * @return array<int, string>
     */
    public function map($absensi): array
    {
        $this->warnaStatus[] = $this->warnaUntuk($absensi->status);

        $durasi = '-';
        if ($absensi->durasi_kerja_menit !== null) {
            $jam = intdiv($absensi->durasi_kerja_menit, 60);
            $menit = $absensi->durasi_kerja_menit % 60;
            $durasi = sprintf('%dj %02dm', $jam, $menit);
        }

        $selisih = [];
        if ($absensi->menit_terlambat > 0) {
            $selisih[] = "Telat {$absensi->menit_terlambat}m";
        }
        if ($absensi->menit_pulang_cepat > 0) {
            $selisih[] = "Plg cepat {$absensi->menit_pulang_cepat}m";
        }

        $kategoriInsentif = $absensi->labelKategoriInsentif();

        $infoOt = $this->potensiOtMap[$absensi->id] ?? null;
        $labelOt = ($infoOt !== null && $infoOt['potensi_ot'])
            ? (string) ($infoOt['keterangan_ot'] ?? 'Berkemungkinan OT')
            : '-';

        return [
            $absensi->tanggal->toDateString(),
            $absensi->karyawan->nip,
            $absensi->pin_mesin ?? '-',
            $absensi->karyawan->nama,
            $absensi->karyawan->departemen->nama_departemen ?? '-',
            $absensi->shift->nama_shift ?? '-',
            $absensi->jam_masuk?->format('H:i:s') ?? '-',
            $absensi->jam_pulang?->format('H:i:s') ?? '-',
            $durasi,
            $selisih !== [] ? implode(' / ', $selisih) : '-',
            $kategoriInsentif !== [] ? implode(' · ', $kategoriInsentif) : '-',
            $absensi->status->label(),
            $absensi->merek_mesin->label(),
            $absensi->keterangan ?? '-',
            $labelOt,
        ];
    }

    public function styles(Worksheet $sheet): ?array
    {
        $highestRow = $sheet->getHighestRow();

        ExcelStyler::header($sheet, 'A1:O1');
        ExcelStyler::border($sheet, "A1:O{$highestRow}");

        $sheet->getStyle("G2:I{$highestRow}")
            ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        foreach ($this->warnaStatus as $indeks => $warna) {
            $baris = $indeks + 2;
            ExcelStyler::tandaiSel($sheet, self::KOLOM_STATUS.$baris, $warna['fill'], $warna['teks']);
        }

        $sheet->setAutoFilter('A1:O1');
        $sheet->freezePane('A2');

        return null;
    }

    /**
     * @return array{fill: string, teks: string}
     */
    private function warnaUntuk(StatusAbsensi $status): array
    {
        return match ($status) {
            StatusAbsensi::Hadir => ['fill' => 'D1FAE5', 'teks' => '065F46'],
            StatusAbsensi::Terlambat, StatusAbsensi::PulangCepat => ['fill' => 'FEF3C7', 'teks' => '92400E'],
            StatusAbsensi::TerlambatPulangCepat => ['fill' => 'FFEDD5', 'teks' => '9A3412'],
            StatusAbsensi::ScanTidakLengkap => ['fill' => 'FEF9C3', 'teks' => '854D0E'],
            StatusAbsensi::Cuti => ['fill' => 'E0F2FE', 'teks' => '075985'],
            StatusAbsensi::SakitDenganSurat => ['fill' => 'F3E8FF', 'teks' => '6B21A8'],
            StatusAbsensi::SakitTanpaSurat => ['fill' => 'FCE7F3', 'teks' => '9D174D'],
            StatusAbsensi::Libur => ['fill' => 'F3F4F6', 'teks' => '4B5563'],
            StatusAbsensi::Alpha => ['fill' => 'FEE2E2', 'teks' => '991B1B'],
        };
    }
}
