@php
    use App\Enums\StatusApproval;
    use App\Services\ApprovalService;

    $tanggalMulai = $pengajuan->tanggal_mulai->locale('id')->translatedFormat('l, d F Y');
    $tanggalSelesai = $pengajuan->tanggal_selesai->locale('id')->translatedFormat('l, d F Y');
    $rentangTanggal = $pengajuan->tanggal_mulai->isSameDay($pengajuan->tanggal_selesai)
        ? $tanggalMulai
        : "{$tanggalMulai} s/d {$tanggalSelesai}";
    $tanggalPengajuan = $pengajuan->tanggal_pengajuan->locale('id')->translatedFormat('d F Y, H:i').' WIB';
    $tanggalCetak = $dicetakPada->locale('id')->translatedFormat('d F Y, H:i').' WIB';

    $approvalsDisetujui = $pengajuan->approvals
        ->where('status', StatusApproval::Disetujui)
        ->sortBy('level')
        ->values();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Surat Izin Cuti - {{ $pengajuan->karyawan->nama }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 16mm 18mm;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            line-height: 1.45;
            color: #111827;
            margin: 0;
            padding: 0;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #111827;
            padding-bottom: 10px;
            margin-bottom: 16px;
        }

        .header-table td {
            vertical-align: middle;
            padding-bottom: 10px;
        }

        .logo {
            height: 44px;
            width: auto;
        }

        .doc-title-cell {
            text-align: right;
        }

        .doc-title {
            font-size: 16px;
            font-weight: bold;
            letter-spacing: 0.8px;
            color: #111827;
            margin: 0;
        }

        .doc-number {
            font-size: 10px;
            color: #374151;
            margin-top: 2px;
        }

        .status-pill {
            display: inline-block;
            margin-top: 4px;
            padding: 2px 8px;
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 0.5px;
            color: #065f46;
            background-color: #d1fae5;
            border: 1px solid #10b981;
            border-radius: 3px;
        }

        .intro {
            margin: 0 0 14px 0;
            text-align: justify;
        }

        .section-title {
            font-size: 10.5px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #1f2937;
            background-color: #f3f4f6;
            border: 1px solid #d1d5db;
            border-bottom: none;
            padding: 5px 10px;
            margin-top: 12px;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }

        .info-table td {
            border: 1px solid #d1d5db;
            padding: 6px 10px;
            vertical-align: top;
        }

        .info-table td.label {
            width: 32%;
            font-weight: bold;
            color: #374151;
            background-color: #f9fafb;
        }

        .tag-mendadak {
            display: inline-block;
            margin-left: 6px;
            padding: 1px 6px;
            font-size: 9px;
            font-weight: bold;
            color: #92400e;
            background-color: #fef3c7;
            border: 1px solid #f59e0b;
            border-radius: 3px;
        }

        .tag-massal {
            display: inline-block;
            margin-left: 6px;
            padding: 1px 6px;
            font-size: 9px;
            font-weight: bold;
            color: #1e40af;
            background-color: #dbeafe;
            border: 1px solid #60a5fa;
            border-radius: 3px;
        }

        .muted {
            color: #4b5563;
            font-size: 9.5px;
        }

        .closing {
            margin: 12px 0 16px 0;
            text-align: justify;
        }

        .approval-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }

        .approval-table td {
            border: 1px solid #d1d5db;
            padding: 8px 6px;
            text-align: center;
            vertical-align: top;
        }

        .approval-role {
            font-size: 9.5px;
            font-weight: bold;
            color: #374151;
            margin-bottom: 6px;
        }

        .stamp-box {
            margin: 6px auto 8px auto;
            padding: 5px 6px;
            border: 1px dashed #059669;
            background-color: #ecfdf5;
            border-radius: 3px;
            width: 88%;
        }

        .stamp-box-pemohon {
            border-color: #6b7280;
            background-color: #f9fafb;
        }

        .stamp-status {
            font-size: 9px;
            font-weight: bold;
            color: #065f46;
            letter-spacing: 0.4px;
        }

        .stamp-status-pemohon {
            color: #374151;
        }

        .stamp-sub {
            font-size: 8px;
            color: #4b5563;
            margin-top: 2px;
        }

        .approval-name {
            font-size: 10px;
            font-weight: bold;
            color: #111827;
        }

        .approval-note {
            font-size: 8.5px;
            color: #4b5563;
            font-style: italic;
            margin-top: 3px;
        }

        .system-notice {
            margin-top: 16px;
            padding: 8px 12px;
            border: 1px solid #d1d5db;
            border-left: 3px solid #1f2937;
            background-color: #f9fafb;
            font-size: 9px;
            color: #374151;
        }

        .system-notice-title {
            font-weight: bold;
            color: #111827;
            margin-bottom: 2px;
        }

        .system-notice-en {
            font-style: italic;
            color: #4b5563;
        }

        .footer-meta {
            margin-top: 10px;
            font-size: 8.5px;
            color: #6b7280;
            text-align: right;
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td style="width: 55%;">
                @if ($logoDataUri)
                    <img src="{{ $logoDataUri }}" alt="PT Karya Komponen Presisi" class="logo">
                @else
                    <div style="font-size: 14px; font-weight: bold;">PT KARYA KOMPONEN PRESISI</div>
                @endif
            </td>
            <td class="doc-title-cell" style="width: 45%;">
                <div class="doc-title">SURAT IZIN CUTI</div>
                <div class="doc-number">Nomor: {{ $nomorSurat }}</div>
                <div class="status-pill">DISETUJUI</div>
            </td>
        </tr>
    </table>

    <p class="intro">
        Dengan ini diterangkan bahwa permohonan cuti karyawan di bawah ini telah diajukan dan
        <strong>disetujui</strong> melalui sistem pengelolaan cuti PT Karya Komponen Presisi dengan rincian sebagai berikut:
    </p>

    <div class="section-title">I. Data Karyawan</div>
    <table class="info-table">
        <tr>
            <td class="label">Nama Karyawan</td>
            <td><strong>{{ $pengajuan->karyawan->nama }}</strong></td>
        </tr>
        <tr>
            <td class="label">NPK / NIP</td>
            <td>{{ $pengajuan->karyawan->nip }}</td>
        </tr>
        <tr>
            <td class="label">Departemen</td>
            <td>{{ $pengajuan->karyawan->departemen->nama_departemen ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Jabatan</td>
            <td>{{ $pengajuan->karyawan->jabatan->nama_jabatan ?? '-' }}</td>
        </tr>
    </table>

    <div class="section-title">II. Rincian Cuti</div>
    <table class="info-table">
        <tr>
            <td class="label">Jenis Cuti</td>
            <td>
                <strong>{{ $pengajuan->jenisCuti->nama_jenis }}</strong>
                @if ($pengajuan->is_mendadak)
                    <span class="tag-mendadak">MENDADAK</span>
                @endif
                @if ($pengajuan->cuti_massal_id)
                    <span class="tag-massal">CUTI MASSAL</span>
                @endif
            </td>
        </tr>
        <tr>
            <td class="label">Tanggal Cuti</td>
            <td>{{ $rentangTanggal }}</td>
        </tr>
        <tr>
            <td class="label">Lama Cuti</td>
            <td>
                <strong>{{ $pengajuan->jumlah_hari }} hari kerja</strong>
                @if ($pengajuan->jumlah_hari_kalender > $pengajuan->jumlah_hari)
                    <span class="muted">
                        (dari {{ $pengajuan->jumlah_hari_kalender }} hari kalender, tidak termasuk akhir pekan/hari libur)
                    </span>
                @endif
            </td>
        </tr>
        <tr>
            <td class="label">Tanggal Pengajuan</td>
            <td>{{ $tanggalPengajuan }}</td>
        </tr>
        @if ($pengajuan->alasanCuti)
            <tr>
                <td class="label">Kategori Alasan</td>
                <td>{{ $pengajuan->alasanCuti->nama_alasan }}</td>
            </tr>
        @endif
        <tr>
            <td class="label">Keterangan / Alasan</td>
            <td>{{ $pengajuan->alasan }}</td>
        </tr>
        @if ($pengajuan->is_mendadak && $pengajuan->alasan_mendadak)
            <tr>
                <td class="label">Alasan Pengajuan Mendadak</td>
                <td>{{ $pengajuan->alasan_mendadak }}</td>
            </tr>
        @endif
        @if ($saldoAktif && $saldoAktif->kuota !== null)
            <tr>
                <td class="label">Sisa Saldo {{ $pengajuan->jenisCuti->nama_jenis }}</td>
                <td>
                    {{ $saldoAktif->sisa }} hari
                    <span class="muted">(terpakai {{ $saldoAktif->terpakai }} dari kuota {{ $saldoAktif->kuota }} hari)</span>
                </td>
            </tr>
        @endif
    </table>

    <p class="closing">
        Demikian surat izin cuti ini diterbitkan untuk dipergunakan sebagaimana mestinya.
        Karyawan yang bersangkutan diharapkan kembali bekerja seperti biasa setelah masa cuti berakhir.
    </p>

    <div class="section-title">III. Persetujuan Elektronik</div>
    @php
        $totalKolom = 1 + max(1, $approvalsDisetujui->count());
        $lebarKolom = number_format(100 / $totalKolom, 2, '.', '').'%';
    @endphp
    <table class="approval-table">
        <tr>
            <td style="width: {{ $lebarKolom }};">
                <div class="approval-role">Pemohon</div>
                <div class="stamp-box stamp-box-pemohon">
                    <div class="stamp-status stamp-status-pemohon">DIAJUKAN</div>
                    <div class="stamp-sub">Submitted electronically</div>
                    <div class="stamp-sub">{{ $pengajuan->tanggal_pengajuan->locale('id')->translatedFormat('d M Y, H:i') }}</div>
                </div>
                <div class="approval-name">{{ $pengajuan->karyawan->nama }}</div>
                <div class="muted">{{ $pengajuan->karyawan->nip }}</div>
            </td>

            @forelse ($approvalsDisetujui as $approval)
                <td style="width: {{ $lebarKolom }};">
                    <div class="approval-role">{{ ApprovalService::namaLevel($approval->level) }}</div>
                    <div class="stamp-box">
                        <div class="stamp-status">DISETUJUI</div>
                        <div class="stamp-sub">Approved by system</div>
                        @if ($approval->tanggal_approval)
                            <div class="stamp-sub">{{ $approval->tanggal_approval->locale('id')->translatedFormat('d M Y, H:i') }}</div>
                        @endif
                    </div>
                    <div class="approval-name">{{ $approval->approver->nama ?? '-' }}</div>
                    @if ($approval->catatan)
                        <div class="approval-note">&ldquo;{{ $approval->catatan }}&rdquo;</div>
                    @endif
                </td>
            @empty
                <td style="width: {{ $lebarKolom }};">
                    <div class="approval-role">Persetujuan Sistem</div>
                    <div class="stamp-box">
                        <div class="stamp-status">DISETUJUI OTOMATIS</div>
                        <div class="stamp-sub">Auto-approved by system</div>
                        <div class="stamp-sub">{{ $pengajuan->tanggal_pengajuan->locale('id')->translatedFormat('d M Y, H:i') }}</div>
                    </div>
                    <div class="approval-name">Sistem CUTKER</div>
                </td>
            @endforelse
        </tr>
    </table>

    <div class="system-notice">
        <div class="system-notice-title">
            Dokumen ini sah dan tidak memerlukan tanda tangan basah.
        </div>
        <div class="system-notice-en">
            All approvals are electronically generated and verified by the system (CUTKER &mdash; PT Karya Komponen Presisi).
        </div>
    </div>

    <div class="footer-meta">
        Dicetak pada {{ $tanggalCetak }} &middot; Ref: {{ $nomorSurat }}
    </div>
</body>
</html>
