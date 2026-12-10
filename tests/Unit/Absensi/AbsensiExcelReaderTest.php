<?php

namespace Tests\Unit\Absensi;

use App\Enums\FormatLaporanAbsensi;
use App\Enums\MerekMesinAbsensi;
use App\Services\Absensi\AbsensiExcelReader;
use App\Services\Absensi\DetektorFormatMesin;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class AbsensiExcelReaderTest extends TestCase
{
    private AbsensiExcelReader $reader;

    /** @var list<string> */
    private array $tmpFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->reader = new AbsensiExcelReader(new DetektorFormatMesin);
    }

    protected function tearDown(): void
    {
        foreach ($this->tmpFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        parent::tearDown();
    }

    public function test_baca_zkteco_rekap_harian_dengan_baris_judul_dan_tanggal_indonesia(): void
    {
        $path = $this->buatXlsx([
            ['ZKTeco Attendance Report'],
            ['Period: 2026-12-01 ~ 2026-12-31'],
            ['AC-No.', 'Name', 'Date', 'Clock In', 'Clock Out', 'Department'],
            ['101', 'Budi Santoso', '05/12/2026', '06:55', '15:35', 'Produksi'],
            ['102', 'Siti Aminah', '05 Des 2026', "07:05\n12:00\n15:40", '', 'QC'],
        ]);

        $hasil = $this->reader->baca($path);

        $this->assertSame(MerekMesinAbsensi::Zkteco, $hasil['merek_mesin']);
        $this->assertSame(FormatLaporanAbsensi::RekapHarian, $hasil['format_laporan']);
        $this->assertSame(3, $hasil['header_row']);
        $this->assertSame('dmy', $hasil['urutan_tanggal']);
        $this->assertCount(2, $hasil['records']);
        $this->assertSame([], $hasil['failures']);

        // 05/12/2026 harus 5 Desember (bukan 12 Mei!)
        $this->assertSame('2026-12-05', $hasil['records'][0]['tanggal']);
        $this->assertSame('2026-12-05 06:55:00', $hasil['records'][0]['jam_masuk']);
        $this->assertSame('2026-12-05 15:35:00', $hasil['records'][0]['jam_pulang']);

        // Multi-scan dalam 1 sel dan bulan Indonesia "Des"
        $this->assertSame('2026-12-05', $hasil['records'][1]['tanggal']);
        $this->assertSame('2026-12-05 07:05:00', $hasil['records'][1]['jam_masuk']);
        $this->assertSame('2026-12-05 15:40:00', $hasil['records'][1]['jam_pulang']);
        $this->assertCount(3, $hasil['records'][1]['semua_scan']);
    }

    public function test_baca_fingerspot_csv_delimiter_titik_koma_dan_utf8_bom(): void
    {
        $csv = "\xEF\xBB\xBFPIN;Nama;Tanggal & Jam;IO;SN\n"
            ."101;Budi Santoso;08/12/2026 06:50:00;Masuk;FP-01\n"
            ."101;Budi Santoso;08/12/2026 15:32:00;Pulang;FP-01\n"
            .";;;;\n"
            ."Total;2;;;\n";

        $path = $this->buatFileMentah($csv, 'csv');
        $hasil = $this->reader->baca($path);

        $this->assertSame(MerekMesinAbsensi::Fingerspot, $hasil['merek_mesin']);
        $this->assertSame(FormatLaporanAbsensi::LogScan, $hasil['format_laporan']);
        $this->assertCount(2, $hasil['records']);
        $this->assertSame('in', $hasil['records'][0]['status_io']);
        $this->assertSame('out', $hasil['records'][1]['status_io']);
        $this->assertSame('2026-12-08 06:50:00', $hasil['records'][0]['waktu_scan']);
        $this->assertSame([], $hasil['failures']);
    }

    public function test_baca_solution_xls_berisi_html_table_dengan_fill_down_dan_footer(): void
    {
        $html = <<<'HTML'
        <html><body>
        <table>
            <tr><td colspan="5">Laporan Kehadiran Solution</td></tr>
            <tr><th>No. ID</th><th>Nama</th><th>Tanggal</th><th>Scan Masuk</th><th>Scan Pulang</th></tr>
            <tr><td>205</td><td>Agus Setiawan</td><td>01/12/2026</td><td>07.02</td><td>15.35</td></tr>
            <tr><td></td><td></td><td>02/12/2026</td><td>06:58</td><td>15:30</td></tr>
            <tr><td>Total</td><td>2 hari</td><td></td><td></td><td></td></tr>
        </table>
        </body></html>
        HTML;

        $path = $this->buatFileMentah($html, 'xls');
        $hasil = $this->reader->baca($path);

        $this->assertSame(MerekMesinAbsensi::Solution, $hasil['merek_mesin']);
        $this->assertSame(FormatLaporanAbsensi::RekapHarian, $hasil['format_laporan']);
        $this->assertCount(2, $hasil['records']);
        // Baris ke-2 mewarisi PIN & Nama dari baris ke-1 (fill-down)
        $this->assertSame('205', $hasil['records'][1]['pin']);
        $this->assertSame('Agus Setiawan', $hasil['records'][1]['nama']);
        // Format jam dengan titik "07.02" terbaca normal
        $this->assertSame('2026-12-01 07:02:00', $hasil['records'][0]['jam_masuk']);
    }

    public function test_baca_hikvision_gabung_first_last_name_dan_abaikan_auth_failed(): void
    {
        $path = $this->buatXlsx([
            ['Person ID', 'First Name', 'Last Name', 'Attendance Time', 'Check-In/Check-Out Status', 'Authentication Result'],
            ['301', 'Rina', 'Wijaya', '2026-12-03 07:01:00', 'Check-in', 'Succeeded'],
            ['301', 'Rina', 'Wijaya', '2026-12-03 07:01:30', 'Check-in', 'Failed'],
            ['301', 'Rina', 'Wijaya', '2026-12-03 15:33:00', 'Check-out', 'Succeeded'],
        ]);

        $hasil = $this->reader->baca($path);

        $this->assertSame(MerekMesinAbsensi::Hikvision, $hasil['merek_mesin']);
        $this->assertSame(FormatLaporanAbsensi::LogScan, $hasil['format_laporan']);
        $this->assertCount(2, $hasil['records']);
        $this->assertSame('Rina Wijaya', $hasil['records'][0]['nama']);
        $this->assertSame('in', $hasil['records'][0]['status_io']);
        $this->assertSame('out', $hasil['records'][1]['status_io']);
    }

    public function test_baca_format_matriks_usb_zkteco_kalender_horizontal(): void
    {
        $barisHari = array_map('strval', range(1, 31));
        $barisScan = array_fill(0, 31, '');
        $barisScan[0] = "06:55\n15:35";
        $barisScan[1] = "07:10\n15:30";

        $path = $this->buatXlsx([
            ['Attendance Record Report', '', '2026-12-01 ~ 2026-12-31'],
            $barisHari,
            ['ID:', '12', '', 'Name:', 'Budi Santoso'],
            $barisScan,
        ]);

        $hasil = $this->reader->baca($path);

        $this->assertSame(FormatLaporanAbsensi::MatriksUsb, $hasil['format_laporan']);
        $this->assertCount(4, $hasil['records']);
        $this->assertSame('12', $hasil['records'][0]['pin']);
        $this->assertSame('Budi Santoso', $hasil['records'][0]['nama']);
        $this->assertSame('2026-12-01 06:55:00', $hasil['records'][0]['waktu_scan']);
        $this->assertSame('2026-12-02 15:30:00', $hasil['records'][3]['waktu_scan']);
    }

    public function test_baca_matriks_usb_fingerspot_multi_sheet_dengan_merged_cell_kosong(): void
    {
        $spreadsheet = new Spreadsheet;
        // Sheet 0: Rekap (bukan sheet Log)
        $rekap = $spreadsheet->getActiveSheet();
        $rekap->setTitle('Rekap');
        $rekap->fromArray([
            ['Rekap kehadiran'],
            ['Periode:', '01/12/2026 ~ 07/12 (PT KKP)'],
        ], null, 'A1');

        // Sheet 1: Log (format asli Fingerspot 12Statistik.xls dengan 1 kolom kosong setelah No: & Nama:)
        $log = $spreadsheet->createSheet();
        $log->setTitle('Log');
        $barisHari = range(1, 31);
        $barisHeaderKaryawan = array_fill(0, 20, null);
        $barisHeaderKaryawan[0] = 'No: ';
        $barisHeaderKaryawan[2] = '3';
        $barisHeaderKaryawan[8] = 'Nama:';
        $barisHeaderKaryawan[10] = 'USYANTO';
        $barisHeaderKaryawan[18] = 'Dept:';

        $barisScan = array_fill(0, 31, null);
        $barisScan[0] = "07:52\n17:04\n";
        $barisScan[1] = "08:01\n16:44\n";

        $log->fromArray([
            ['Data Log'],
            [],
            ['Periode:', null, '01/12/2026 ~ 07/12 (PT KKP)', null, null, null, null, null, null, null, 'Tgl Print:', null, '07/12/2026'],
            $barisHari,
            $barisHeaderKaryawan,
            $barisScan,
        ], null, 'A1');

        $path = sys_get_temp_dir().'/absensi_fingerspot_usb_'.uniqid('', true).'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
        $this->tmpFiles[] = $path;

        $hasil = $this->reader->baca($path);

        $this->assertSame(1, $hasil['sheet_index']);
        $this->assertSame(MerekMesinAbsensi::Fingerspot, $hasil['merek_mesin']);
        $this->assertSame(FormatLaporanAbsensi::MatriksUsb, $hasil['format_laporan']);
        $this->assertCount(4, $hasil['records']);
        $this->assertSame('3', $hasil['records'][0]['pin']);
        $this->assertSame('USYANTO', $hasil['records'][0]['nama']);
        $this->assertSame('2026-12-01 07:52:00', $hasil['records'][0]['waktu_scan']);
        $this->assertSame('2026-12-02 16:44:00', $hasil['records'][3]['waktu_scan']);
    }

    public function test_pemetaan_kolom_manual_dan_pencatatan_baris_rusak(): void
    {
        $path = $this->buatXlsx([
            ['Kode Karyawan', 'Pegawai', 'Tgl Kerja', 'Datang', 'Balik'],
            ['101', 'Budi', '2026-12-04', '07:00', '15:30'],
            ['102', 'Siti', 'bukan-tanggal', '07:00', '15:30'],
        ]);

        $hasil = $this->reader->baca($path, [
            'format_laporan' => 'rekap_harian',
            'peta_kolom' => [
                'pin' => 0,
                'nama' => 1,
                'tanggal' => 2,
                'jam_masuk' => 3,
                'jam_pulang' => 4,
            ],
        ]);

        $this->assertCount(1, $hasil['records']);
        $this->assertCount(1, $hasil['failures']);
        $this->assertSame(3, $hasil['failures'][0]['row']);
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    private function buatXlsx(array $rows): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($rows, null, 'A1');

        $path = sys_get_temp_dir().'/absensi_test_'.uniqid('', true).'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        $this->tmpFiles[] = $path;

        return $path;
    }

    private function buatFileMentah(string $konten, string $ext): string
    {
        $path = sys_get_temp_dir().'/absensi_test_'.uniqid('', true).'.'.$ext;
        file_put_contents($path, $konten);
        $this->tmpFiles[] = $path;

        return $path;
    }
}
