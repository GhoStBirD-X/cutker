<?php

namespace App\Services\Absensi;

use PhpOffice\PhpSpreadsheet\Reader\Xls;
use Throwable;

/**
 * Pembaca .xls BIFF8 yang toleran terhadap stream metadata OLE2
 * (SummaryInformation / DocumentSummaryInformation) non-standar yang sering
 * dihasilkan firmware mesin sidik jari (mis. Fingerspot / ZKTeco USB export).
 */
class TolerantXlsReader extends Xls
{
    protected function readSummaryInformation(): void
    {
        try {
            parent::readSummaryInformation();
        } catch (Throwable) {
            // Abaikan metadata ringkasan yang cacat agar stream Workbook tetap terbaca.
        }
    }

    protected function readDocumentSummaryInformation(): void
    {
        try {
            parent::readDocumentSummaryInformation();
        } catch (Throwable) {
            // Abaikan metadata dokumen tambahan yang cacat.
        }
    }
}
