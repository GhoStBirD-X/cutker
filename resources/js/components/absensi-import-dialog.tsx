import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    ChevronDown,
    Download,
    FileSpreadsheet,
    Fingerprint,
    RefreshCw,
    Settings2,
    Sparkles,
    Upload,
    UserCheck,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import ImportAbsensiController from '@/actions/App/Http/Controllers/Absensi/ImportAbsensiController';
import { StatusAbsensiBadge } from '@/components/status-absensi-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { AbsensiPratinjau, Karyawan } from '@/types';

type KaryawanOption = Pick<
    Karyawan,
    'id' | 'nip' | 'pin_absensi' | 'nama' | 'departemen_id'
>;

type OpsiItem = { value: string; label: string };

const LABEL_SUMBER_COCOK: Record<string, string> = {
    pin: 'PIN',
    alias: 'Memori Alias',
    npk: 'NPK',
    npk_angka: 'NPK (Angka)',
    nama: 'Nama Persis',
    manual: 'Manual',
    jadwal_shift: 'Jadwal Shift',
};

const FIELD_PETA_KOLOM: { key: string; label: string }[] = [
    { key: 'pin', label: 'PIN / ID Mesin / NPK' },
    { key: 'nama', label: 'Nama Karyawan' },
    { key: 'tanggal', label: 'Tanggal' },
    { key: 'waktu', label: 'Tanggal & Jam (Log Scan)' },
    { key: 'jam', label: 'Jam Scan (terpisah)' },
    { key: 'jam_masuk', label: 'Jam Masuk / Scan 1' },
    { key: 'jam_pulang', label: 'Jam Pulang / Scan 2' },
    { key: 'status_io', label: 'Status IO (Masuk/Pulang)' },
];

function getXsrfToken(): string {
    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.split('=')[1] ?? '') : '';
}

function formatJamRingkas(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    const bagian = iso.split(' ')[1] ?? iso.slice(11, 19);

    return bagian.slice(0, 5);
}

function formatDurasi(menit: number | null): string {
    if (menit === null) {
        return '—';
    }

    const jam = Math.floor(menit / 60);
    const sisa = menit % 60;

    return `${jam}j ${String(sisa).padStart(2, '0')}m`;
}

export function AbsensiImportDialog({
    karyawans,
    opsiMerek,
}: {
    karyawans: KaryawanOption[];
    opsiMerek: OpsiItem[];
}) {
    const [open, setOpen] = useState(false);
    const [file, setFile] = useState<File | null>(null);
    const [merekUpload, setMerekUpload] = useState('auto');
    const [catatan, setCatatan] = useState('');
    const [pratinjau, setPratinjau] = useState<AbsensiPratinjau | null>(null);
    const [pemetaanManual, setPemetaanManual] = useState<
        Record<string, string>
    >({});
    const [simpanPemetaan, setSimpanPemetaan] = useState(true);
    const [sertakanAlpha, setSertakanAlpha] = useState(true);
    const [toleransi, setToleransi] = useState(0);
    const [pengaturanTerbuka, setPengaturanTerbuka] = useState(false);

    // State override pembacaan pada panel Pengaturan
    const [sheetIndex, setSheetIndex] = useState<number>(0);
    const [headerRow, setHeaderRow] = useState<number>(1);
    const [merekOverride, setMerekOverride] = useState<string>('auto');
    const [formatOverride, setFormatOverride] = useState<string>('auto');
    const [urutanTanggal, setUrutanTanggal] = useState<'dmy' | 'mdy'>('dmy');
    const [petaKolom, setPetaKolom] = useState<Record<string, number | null>>(
        {},
    );

    const [memuat, setMemuat] = useState(false);
    const [menyimpan, setMenyimpan] = useState(false);
    const [errorPesan, setErrorPesan] = useState<string | null>(null);

    const sinkronkanStateDariPratinjau = (data: AbsensiPratinjau) => {
        setPratinjau(data);
        setSheetIndex(data.sheet_index);
        setHeaderRow(data.header_row);
        setMerekOverride(data.merek_mesin);
        setFormatOverride(data.format_laporan);
        setUrutanTanggal(data.urutan_tanggal);
        setPetaKolom(data.peta_kolom);
        setToleransi(data.toleransi_terlambat_menit);
        setSertakanAlpha(data.sertakan_alpha_dan_cuti);
    };

    const resetDialog = () => {
        setFile(null);
        setMerekUpload('auto');
        setCatatan('');
        setPratinjau(null);
        setPemetaanManual({});
        setSimpanPemetaan(true);
        setSertakanAlpha(true);
        setToleransi(0);
        setPengaturanTerbuka(false);
        setErrorPesan(null);
        setMemuat(false);
        setMenyimpan(false);
    };

    const handleOpenChange = (nextOpen: boolean) => {
        setOpen(nextOpen);

        if (!nextOpen) {
            resetDialog();
        }
    };

    const unggahPratinjau = async (e: React.FormEvent) => {
        e.preventDefault();

        if (!file) {
            return;
        }

        setMemuat(true);
        setErrorPesan(null);

        try {
            const formData = new FormData();
            formData.append('file', file);
            formData.append('merek_mesin', merekUpload);

            const res = await fetch(ImportAbsensiController.pratinjau.url(), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getXsrfToken(),
                },
                body: formData,
            });

            const json = (await res.json()) as AbsensiPratinjau & {
                message?: string;
                errors?: Record<string, string[]>;
            };

            if (!res.ok) {
                const detail = json.errors
                    ? Object.values(json.errors).flat().join(' ')
                    : json.message;
                setErrorPesan(detail ?? 'Gagal membaca file Excel.');

                return;
            }

            setPemetaanManual({});
            sinkronkanStateDariPratinjau(json);

            // Buka panel pengaturan otomatis bila tidak ada baris yang siap simpan
            if (json.total_siap_simpan === 0 && json.jumlah_tidak_cocok === 0) {
                setPengaturanTerbuka(true);
            }
        } catch {
            setErrorPesan(
                'Terjadi gangguan jaringan saat membaca file. Coba lagi.',
            );
        } finally {
            setMemuat(false);
        }
    };

    const payloadOpsi = (
        overridePemetaan?: Record<string, string>,
        overrideSertakanAlpha?: boolean,
        resetPetaKolom?: boolean,
    ) => {
        const petaAktif = overridePemetaan ?? pemetaanManual;
        const pemetaanNumerik: Record<string, number> = {};

        for (const [kunci, val] of Object.entries(petaAktif)) {
            if (val !== '') {
                pemetaanNumerik[kunci] = Number(val);
            }
        }

        return {
            token: pratinjau?.token ?? '',
            sheet_index: sheetIndex,
            header_row: headerRow,
            merek_mesin: merekOverride,
            format_laporan: formatOverride,
            urutan_tanggal: urutanTanggal,
            peta_kolom: resetPetaKolom ? null : petaKolom,
            toleransi_terlambat_menit: toleransi,
            pemetaan_manual: pemetaanNumerik,
            sertakan_alpha_dan_cuti: overrideSertakanAlpha ?? sertakanAlpha,
        };
    };

    const bacaUlangPratinjau = async (
        overridePemetaan?: Record<string, string>,
        overrideSertakanAlpha?: boolean,
        resetPetaKolom = false,
    ) => {
        if (!pratinjau) {
            return;
        }

        setMemuat(true);
        setErrorPesan(null);

        try {
            const res = await fetch(
                ImportAbsensiController.ulangPratinjau.url(),
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': getXsrfToken(),
                    },
                    body: JSON.stringify(
                        payloadOpsi(
                            overridePemetaan,
                            overrideSertakanAlpha,
                            resetPetaKolom,
                        ),
                    ),
                },
            );

            const json = (await res.json()) as AbsensiPratinjau & {
                message?: string;
                errors?: Record<string, string[]>;
            };

            if (!res.ok) {
                const detail = json.errors
                    ? Object.values(json.errors).flat().join(' ')
                    : json.message;
                setErrorPesan(detail ?? 'Gagal membaca ulang pratinjau.');

                return;
            }

            sinkronkanStateDariPratinjau(json);
        } catch {
            setErrorPesan('Terjadi gangguan jaringan saat membaca ulang file.');
        } finally {
            setMemuat(false);
        }
    };

    const pilihKaryawanUnmatched = (kunci: string, karyawanId: string) => {
        const next = { ...pemetaanManual, [kunci]: karyawanId };
        setPemetaanManual(next);
        void bacaUlangPratinjau(next);
    };

    const simpanKeDatabase = () => {
        if (!pratinjau) {
            return;
        }

        setMenyimpan(true);
        setErrorPesan(null);

        router.post(
            ImportAbsensiController.simpan.url(),
            {
                ...payloadOpsi(),
                simpan_pemetaan: simpanPemetaan,
                catatan: catatan.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    handleOpenChange(false);
                },
                onError: (errs) => {
                    setErrorPesan(
                        errs.import ??
                            Object.values(errs).join(' ') ??
                            'Gagal menyimpan data absensi.',
                    );
                },
                onFinish: () => {
                    setMenyimpan(false);
                },
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogTrigger asChild>
                <Button className="gap-1.5">
                    <Upload className="size-4" />
                    Import Excel Mesin
                </Button>
            </DialogTrigger>

            <DialogContent className="flex max-h-[92vh] max-w-4xl flex-col overflow-hidden sm:max-w-4xl">
                <div className="space-y-1">
                    <DialogTitle className="flex items-center gap-2">
                        <Fingerprint className="size-5 text-primary" />
                        Import Absensi dari Mesin Sidik Jari
                    </DialogTitle>
                    <DialogDescription>
                        Mendukung file export Excel (<code>.xlsx</code>,{' '}
                        <code>.xls</code>, <code>.csv</code>) dari{' '}
                        <strong>ZKTeco</strong>, <strong>Fingerspot</strong>,{' '}
                        <strong>Solution</strong>, dan{' '}
                        <strong>Hikvision</strong> — termasuk format Log Scan,
                        Rekap Harian, maupun Matriks USB.
                    </DialogDescription>
                </div>

                {errorPesan && (
                    <div className="flex items-start gap-2 rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2.5 text-sm text-destructive">
                        <XCircle className="mt-0.5 size-4 shrink-0" />
                        <span>{errorPesan}</span>
                    </div>
                )}

                <div className="flex-1 space-y-4 overflow-y-auto pr-1">
                    {/* LANGKAH 1: UNGGAH FILE */}
                    {!pratinjau && (
                        <form onSubmit={unggahPratinjau} className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="absensi-file">
                                        File Export Excel / CSV (maks. 10 MB)
                                    </Label>
                                    <Input
                                        id="absensi-file"
                                        type="file"
                                        accept=".xlsx,.xls,.csv,.txt"
                                        onChange={(e) =>
                                            setFile(e.target.files?.[0] ?? null)
                                        }
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="absensi-merek">
                                        Merek Mesin Absensi
                                    </Label>
                                    <NativeSelect
                                        id="absensi-merek"
                                        value={merekUpload}
                                        onChange={(e) =>
                                            setMerekUpload(e.target.value)
                                        }
                                    >
                                        <option value="auto">
                                            Deteksi Otomatis (Disarankan)
                                        </option>
                                        {opsiMerek.map((item) => (
                                            <option
                                                key={item.value}
                                                value={item.value}
                                            >
                                                {item.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="absensi-catatan">
                                    Catatan Import (opsional)
                                </Label>
                                <Input
                                    id="absensi-catatan"
                                    placeholder="Mis. Tarikan mesin gedung produksi periode Desember 2026"
                                    value={catatan}
                                    onChange={(e) => setCatatan(e.target.value)}
                                />
                            </div>

                            <div className="rounded-md border bg-muted/30 p-3">
                                <p className="mb-2 flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                    <FileSpreadsheet className="size-3.5" />
                                    Unduh contoh format Excel yang didukung:
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    {(
                                        [
                                            ['zkteco', 'ZKTeco'],
                                            ['fingerspot', 'Fingerspot'],
                                            ['solution', 'Solution'],
                                            ['hikvision', 'Hikvision'],
                                        ] as const
                                    ).map(([kode, label]) => (
                                        <Button
                                            key={kode}
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="h-7 gap-1 text-xs"
                                            asChild
                                        >
                                            <a
                                                href={ImportAbsensiController.contohTemplate.url(
                                                    kode,
                                                )}
                                            >
                                                <Download className="size-3" />
                                                {label}
                                            </a>
                                        </Button>
                                    ))}
                                </div>
                            </div>

                            <div className="flex justify-end">
                                <Button
                                    type="submit"
                                    disabled={!file || memuat}
                                    className="gap-1.5"
                                >
                                    {memuat ? (
                                        <Spinner className="size-4" />
                                    ) : (
                                        <Sparkles className="size-4" />
                                    )}
                                    Baca & Pratinjau File
                                </Button>
                            </div>
                        </form>
                    )}

                    {/* LANGKAH 2: PRATINJAU & PEMETAAN */}
                    {pratinjau && (
                        <div className="space-y-4">
                            {/* Banner Deteksi */}
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border bg-muted/40 p-3 text-sm">
                                <div className="space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-semibold">
                                            {pratinjau.nama_file}
                                        </span>
                                        <Badge variant="secondary">
                                            {pratinjau.merek_label}
                                        </Badge>
                                        <Badge variant="outline">
                                            {pratinjau.format_label}
                                        </Badge>
                                        <Badge variant="outline">
                                            Format Tgl:{' '}
                                            {pratinjau.urutan_tanggal.toUpperCase()}
                                        </Badge>
                                    </div>
                                    <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                        <span>
                                            Periode:{' '}
                                            <strong className="text-foreground">
                                                {pratinjau.periode_mulai &&
                                                pratinjau.periode_selesai
                                                    ? `${formatDate(pratinjau.periode_mulai)} – ${formatDate(pratinjau.periode_selesai)}`
                                                    : 'Belum terdeteksi'}
                                            </strong>
                                        </span>
                                        <span>
                                            Siap disimpan:{' '}
                                            <strong className="text-emerald-700 dark:text-emerald-400">
                                                {pratinjau.total_siap_simpan}{' '}
                                                baris harian
                                            </strong>
                                        </span>
                                        {pratinjau.jumlah_tidak_cocok > 0 && (
                                            <span>
                                                Belum cocok:{' '}
                                                <strong className="text-amber-700 dark:text-amber-400">
                                                    {
                                                        pratinjau.jumlah_tidak_cocok
                                                    }{' '}
                                                    nama/PIN
                                                </strong>
                                            </span>
                                        )}
                                        {pratinjau.jumlah_gagal > 0 && (
                                            <span>
                                                Gagal parse:{' '}
                                                <strong className="text-destructive">
                                                    {pratinjau.jumlah_gagal}{' '}
                                                    baris
                                                </strong>
                                            </span>
                                        )}
                                        {pratinjau.jumlah_konflik_cuti > 0 && (
                                            <span>
                                                Konflik cuti:{' '}
                                                <strong className="text-orange-700 dark:text-orange-400">
                                                    {
                                                        pratinjau.jumlah_konflik_cuti
                                                    }
                                                </strong>
                                            </span>
                                        )}
                                    </div>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => {
                                        setPratinjau(null);
                                        setErrorPesan(null);
                                    }}
                                >
                                    Ganti File
                                </Button>
                            </div>

                            {/* Panel Collapsible: Pengaturan Pembacaan & Pemetaan Kolom Manual */}
                            <Collapsible
                                open={pengaturanTerbuka}
                                onOpenChange={setPengaturanTerbuka}
                            >
                                <div className="rounded-lg border">
                                    <CollapsibleTrigger className="flex w-full items-center justify-between px-3 py-2.5 text-left text-sm font-medium hover:bg-muted/40">
                                        <span className="flex items-center gap-2">
                                            <Settings2 className="size-4 text-muted-foreground" />
                                            Pengaturan Pembacaan, Toleransi, &
                                            Pemetaan Kolom Manual
                                        </span>
                                        <ChevronDown
                                            className={cn(
                                                'size-4 transition-transform',
                                                pengaturanTerbuka &&
                                                    'rotate-180',
                                            )}
                                        />
                                    </CollapsibleTrigger>
                                    <CollapsibleContent className="space-y-4 border-t p-3">
                                        <div className="grid gap-3 sm:grid-cols-3">
                                            <div className="grid gap-1.5">
                                                <Label className="text-xs">
                                                    Sheet Excel
                                                </Label>
                                                <NativeSelect
                                                    value={String(sheetIndex)}
                                                    onChange={(e) =>
                                                        setSheetIndex(
                                                            Number(
                                                                e.target.value,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    {pratinjau.sheets.map(
                                                        (s) => (
                                                            <option
                                                                key={s.index}
                                                                value={s.index}
                                                            >
                                                                {s.title} (
                                                                {s.row_count}{' '}
                                                                baris)
                                                            </option>
                                                        ),
                                                    )}
                                                </NativeSelect>
                                            </div>

                                            <div className="grid gap-1.5">
                                                <Label className="text-xs">
                                                    Baris Header
                                                </Label>
                                                <Input
                                                    type="number"
                                                    min={1}
                                                    max={50}
                                                    value={headerRow}
                                                    onChange={(e) =>
                                                        setHeaderRow(
                                                            Math.max(
                                                                1,
                                                                Number(
                                                                    e.target
                                                                        .value,
                                                                ) || 1,
                                                            ),
                                                        )
                                                    }
                                                />
                                            </div>

                                            <div className="grid gap-1.5">
                                                <Label className="text-xs">
                                                    Merek Mesin
                                                </Label>
                                                <NativeSelect
                                                    value={merekOverride}
                                                    onChange={(e) =>
                                                        setMerekOverride(
                                                            e.target.value,
                                                        )
                                                    }
                                                >
                                                    {opsiMerek.map((item) => (
                                                        <option
                                                            key={item.value}
                                                            value={item.value}
                                                        >
                                                            {item.label}
                                                        </option>
                                                    ))}
                                                </NativeSelect>
                                            </div>

                                            <div className="grid gap-1.5">
                                                <Label className="text-xs">
                                                    Format Laporan
                                                </Label>
                                                <NativeSelect
                                                    value={formatOverride}
                                                    onChange={(e) =>
                                                        setFormatOverride(
                                                            e.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="log_scan">
                                                        Log Scan (Raw Punch)
                                                    </option>
                                                    <option value="rekap_harian">
                                                        Rekap Harian
                                                    </option>
                                                    <option value="matriks_usb">
                                                        Matriks Kalender USB
                                                    </option>
                                                </NativeSelect>
                                            </div>

                                            <div className="grid gap-1.5">
                                                <Label className="text-xs">
                                                    Urutan Tanggal
                                                </Label>
                                                <NativeSelect
                                                    value={urutanTanggal}
                                                    onChange={(e) =>
                                                        setUrutanTanggal(
                                                            e.target.value as
                                                                'dmy' | 'mdy',
                                                        )
                                                    }
                                                >
                                                    <option value="dmy">
                                                        DD/MM/YYYY (Indonesia)
                                                    </option>
                                                    <option value="mdy">
                                                        MM/DD/YYYY (US)
                                                    </option>
                                                </NativeSelect>
                                            </div>

                                            <div className="grid gap-1.5">
                                                <Label className="text-xs">
                                                    Toleransi Terlambat (menit)
                                                </Label>
                                                <Input
                                                    type="number"
                                                    min={0}
                                                    max={180}
                                                    value={toleransi}
                                                    onChange={(e) =>
                                                        setToleransi(
                                                            Math.max(
                                                                0,
                                                                Number(
                                                                    e.target
                                                                        .value,
                                                                ) || 0,
                                                            ),
                                                        )
                                                    }
                                                />
                                            </div>
                                        </div>

                                        {pratinjau.headers.length > 0 &&
                                            formatOverride !==
                                                'matriks_usb' && (
                                                <div className="space-y-2 border-t pt-3">
                                                    <p className="text-xs font-medium text-muted-foreground">
                                                        Pemetaan Kolom (ubah
                                                        bila nama kolom file
                                                        custom):
                                                    </p>
                                                    <div className="grid gap-2.5 sm:grid-cols-2 md:grid-cols-4">
                                                        {FIELD_PETA_KOLOM.map(
                                                            (f) => (
                                                                <div
                                                                    key={f.key}
                                                                    className="grid gap-1"
                                                                >
                                                                    <Label className="text-xs">
                                                                        {
                                                                            f.label
                                                                        }
                                                                    </Label>
                                                                    <NativeSelect
                                                                        value={
                                                                            petaKolom[
                                                                                f
                                                                                    .key
                                                                            ] !==
                                                                                null &&
                                                                            petaKolom[
                                                                                f
                                                                                    .key
                                                                            ] !==
                                                                                undefined
                                                                                ? String(
                                                                                      petaKolom[
                                                                                          f
                                                                                              .key
                                                                                      ],
                                                                                  )
                                                                                : ''
                                                                        }
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            setPetaKolom(
                                                                                (
                                                                                    prev,
                                                                                ) => ({
                                                                                    ...prev,
                                                                                    [f.key]:
                                                                                        e
                                                                                            .target
                                                                                            .value ===
                                                                                        ''
                                                                                            ? null
                                                                                            : Number(
                                                                                                  e
                                                                                                      .target
                                                                                                      .value,
                                                                                              ),
                                                                                }),
                                                                            )
                                                                        }
                                                                    >
                                                                        <option value="">
                                                                            —
                                                                            Tidak
                                                                            dipakai
                                                                            —
                                                                        </option>
                                                                        {pratinjau.headers.map(
                                                                            (
                                                                                h,
                                                                            ) => (
                                                                                <option
                                                                                    key={
                                                                                        h.index
                                                                                    }
                                                                                    value={
                                                                                        h.index
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        h.label
                                                                                    }
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                    </NativeSelect>
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                </div>
                                            )}

                                        <div className="flex flex-wrap justify-end gap-2">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={memuat}
                                                onClick={() =>
                                                    void bacaUlangPratinjau(
                                                        undefined,
                                                        undefined,
                                                        true,
                                                    )
                                                }
                                            >
                                                Deteksi Ulang Sheet/Header
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                disabled={memuat}
                                                className="gap-1.5"
                                                onClick={() =>
                                                    void bacaUlangPratinjau()
                                                }
                                            >
                                                {memuat ? (
                                                    <Spinner className="size-3.5" />
                                                ) : (
                                                    <RefreshCw className="size-3.5" />
                                                )}
                                                Terapkan & Baca Ulang
                                            </Button>
                                        </div>
                                    </CollapsibleContent>
                                </div>
                            </Collapsible>

                            {/* Panel Karyawan Belum Cocok / Nama Berbeda */}
                            {pratinjau.unmatched.length > 0 && (
                                <div className="overflow-hidden rounded-lg border border-amber-300 dark:border-amber-900">
                                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-amber-200 bg-amber-50 px-3 py-2.5 dark:border-amber-900 dark:bg-amber-950/40">
                                        <div className="flex items-center gap-2 text-sm font-semibold text-amber-900 dark:text-amber-200">
                                            <AlertTriangle className="size-4 shrink-0" />
                                            {pratinjau.unmatched.length}{' '}
                                            identitas di mesin belum cocok
                                            otomatis (beda ejaan nama / PIN baru
                                            / peserta OJT)
                                        </div>
                                    </div>
                                    <div className="divide-y">
                                        {pratinjau.unmatched.map((item) => (
                                            <div
                                                key={item.kunci}
                                                className="space-y-2 p-3 text-sm"
                                            >
                                                <div className="flex flex-wrap items-start justify-between gap-3">
                                                    <div className="space-y-0.5">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <span className="font-medium">
                                                                {item.nama_mesin ??
                                                                    '(Tanpa Nama)'}
                                                            </span>
                                                            {item.pin && (
                                                                <Badge variant="outline">
                                                                    PIN:{' '}
                                                                    {item.pin}
                                                                </Badge>
                                                            )}
                                                            <span className="text-xs text-muted-foreground">
                                                                (
                                                                {
                                                                    item.jumlah_baris
                                                                }{' '}
                                                                baris)
                                                            </span>
                                                        </div>
                                                        {item.peringatan && (
                                                            <p className="text-xs text-amber-800 dark:text-amber-300">
                                                                {
                                                                    item.peringatan
                                                                }
                                                            </p>
                                                        )}
                                                    </div>

                                                    <div className="w-full sm:w-64">
                                                        <NativeSelect
                                                            value={
                                                                pemetaanManual[
                                                                    item.kunci
                                                                ] ?? ''
                                                            }
                                                            onChange={(e) =>
                                                                pilihKaryawanUnmatched(
                                                                    item.kunci,
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                        >
                                                            <option value="">
                                                                — Lewati baris
                                                                ini —
                                                            </option>
                                                            {karyawans.map(
                                                                (k) => (
                                                                    <option
                                                                        key={
                                                                            k.id
                                                                        }
                                                                        value={String(
                                                                            k.id,
                                                                        )}
                                                                    >
                                                                        {k.nama}{' '}
                                                                        ({k.nip}
                                                                        )
                                                                    </option>
                                                                ),
                                                            )}
                                                        </NativeSelect>
                                                    </div>
                                                </div>

                                                {item.saran.length > 0 && (
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <span className="text-xs text-muted-foreground">
                                                            Saran mirip:
                                                        </span>
                                                        {item.saran.map((s) => (
                                                            <Button
                                                                key={
                                                                    s.karyawan_id
                                                                }
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-7 gap-1 border-amber-300 bg-amber-50/70 text-xs hover:bg-amber-100 dark:border-amber-800 dark:bg-amber-950/30"
                                                                onClick={() =>
                                                                    pilihKaryawanUnmatched(
                                                                        item.kunci,
                                                                        String(
                                                                            s.karyawan_id,
                                                                        ),
                                                                    )
                                                                }
                                                            >
                                                                <UserCheck className="size-3 text-emerald-600" />
                                                                {s.nama} (
                                                                {s.nip})
                                                                &middot;{' '}
                                                                <strong>
                                                                    {s.skor}%
                                                                </strong>
                                                            </Button>
                                                        ))}
                                                    </div>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {/* Opsi Rekonsiliasi & Memori Pemetaan */}
                            <div className="flex flex-col gap-2.5 rounded-lg border bg-muted/20 p-3 text-sm">
                                <label className="flex cursor-pointer items-center gap-2">
                                    <Checkbox
                                        checked={sertakanAlpha}
                                        onCheckedChange={(checked) => {
                                            const val = Boolean(checked);
                                            setSertakanAlpha(val);
                                            void bacaUlangPratinjau(
                                                undefined,
                                                val,
                                            );
                                        }}
                                    />
                                    <span>
                                        Otomatis tandai <strong>Cuti</strong> /{' '}
                                        <strong>Libur</strong> /{' '}
                                        <strong>Alpha</strong> untuk karyawan
                                        terjadwal shift pada periode ini yang
                                        tidak memiliki scan
                                    </span>
                                </label>
                                <label className="flex cursor-pointer items-center gap-2">
                                    <Checkbox
                                        checked={simpanPemetaan}
                                        onCheckedChange={(checked) =>
                                            setSimpanPemetaan(Boolean(checked))
                                        }
                                    />
                                    <span>
                                        Ingat pemetaan manual untuk import
                                        berikutnya (simpan PIN & alias nama
                                        mesin)
                                    </span>
                                </label>
                            </div>

                            {/* Daftar Error Baris */}
                            {pratinjau.failures.length > 0 && (
                                <div className="overflow-hidden rounded-lg border border-destructive/40">
                                    <div className="flex items-center gap-2 border-b border-destructive/30 bg-destructive/10 px-3 py-2 text-xs font-semibold text-destructive">
                                        <XCircle className="size-4" />
                                        {pratinjau.jumlah_gagal} baris gagal
                                        dibaca (dilewati otomatis)
                                    </div>
                                    <ul className="max-h-32 divide-y overflow-y-auto text-xs">
                                        {pratinjau.failures.map((f) => (
                                            <li
                                                key={`${f.row}-${f.errors.join(',')}`}
                                                className="flex gap-2 px-3 py-1.5"
                                            >
                                                <Badge
                                                    variant="outline"
                                                    className="shrink-0 border-destructive/40 text-destructive"
                                                >
                                                    Baris {f.row}
                                                </Badge>
                                                <span className="text-muted-foreground">
                                                    {f.errors.join(' ')}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}

                            {/* Tabel Sampel Pratinjau */}
                            <div className="overflow-hidden rounded-lg border">
                                <div className="flex items-center justify-between border-b bg-muted/40 px-3 py-2 text-xs font-medium text-muted-foreground">
                                    <span>
                                        Pratinjau Hasil Rekonsiliasi (
                                        {pratinjau.sampel.length} dari{' '}
                                        {pratinjau.total_siap_simpan} baris)
                                    </span>
                                    <span>
                                        Import ulang tanggal sama otomatis
                                        memperbarui data lama
                                    </span>
                                </div>
                                {pratinjau.sampel.length === 0 ? (
                                    <p className="p-6 text-center text-sm text-muted-foreground">
                                        Belum ada data yang cocok untuk
                                        disimpan. Periksa panel{' '}
                                        <strong>Pengaturan Pembacaan</strong>{' '}
                                        atau petakan karyawan yang belum cocok
                                        di atas.
                                    </p>
                                ) : (
                                    <div className="max-h-64 overflow-auto">
                                        <table className="w-full text-left text-xs">
                                            <thead className="sticky top-0 bg-muted/90 backdrop-blur-xs">
                                                <tr className="border-b text-muted-foreground">
                                                    <th className="px-3 py-2 font-medium">
                                                        Tanggal
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        Karyawan
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        Cocok Via
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        Shift
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        Masuk / Pulang
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        Durasi
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        Status
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {pratinjau.sampel.map((row) => (
                                                    <tr
                                                        key={`${row.karyawan_id}-${row.tanggal}`}
                                                        className={cn(
                                                            row.konflik_cuti &&
                                                                'bg-orange-50/70 dark:bg-orange-950/20',
                                                        )}
                                                    >
                                                        <td className="px-3 py-2 whitespace-nowrap tabular-nums">
                                                            {formatDate(
                                                                row.tanggal,
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            <div className="font-medium">
                                                                {
                                                                    row.karyawan_nama
                                                                }
                                                            </div>
                                                            <div className="text-[11px] text-muted-foreground">
                                                                {
                                                                    row.karyawan_nip
                                                                }
                                                                {row.nama_di_mesin &&
                                                                    row.nama_di_mesin !==
                                                                        row.karyawan_nama && (
                                                                        <>
                                                                            {' '}
                                                                            &middot;
                                                                            Mesin:{' '}
                                                                            {
                                                                                row.nama_di_mesin
                                                                            }
                                                                        </>
                                                                    )}
                                                            </div>
                                                        </td>
                                                        <td className="px-3 py-2 whitespace-nowrap">
                                                            <Badge
                                                                variant="outline"
                                                                className="text-[10px]"
                                                            >
                                                                {LABEL_SUMBER_COCOK[
                                                                    row
                                                                        .sumber_cocok
                                                                ] ??
                                                                    row.sumber_cocok}
                                                            </Badge>
                                                        </td>
                                                        <td className="px-3 py-2 whitespace-nowrap text-muted-foreground">
                                                            {row.shift_nama ??
                                                                '—'}
                                                        </td>
                                                        <td className="px-3 py-2 whitespace-nowrap tabular-nums">
                                                            {formatJamRingkas(
                                                                row.jam_masuk,
                                                            )}{' '}
                                                            –{' '}
                                                            {formatJamRingkas(
                                                                row.jam_pulang,
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2 whitespace-nowrap tabular-nums">
                                                            {formatDurasi(
                                                                row.durasi_kerja_menit,
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            <div className="flex flex-wrap items-center gap-1">
                                                                <StatusAbsensiBadge
                                                                    status={
                                                                        row.status
                                                                    }
                                                                />
                                                                {row.konflik_cuti && (
                                                                    <Badge className="border-orange-300 bg-orange-100 text-[10px] text-orange-800 dark:border-orange-800 dark:bg-orange-950 dark:text-orange-300">
                                                                        Konflik
                                                                        Cuti
                                                                    </Badge>
                                                                )}
                                                            </div>
                                                            {row.keterangan && (
                                                                <div className="mt-0.5 text-[11px] text-muted-foreground">
                                                                    {
                                                                        row.keterangan
                                                                    }
                                                                </div>
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>
                        </div>
                    )}
                </div>

                {pratinjau && (
                    <DialogFooter className="border-t pt-3">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => handleOpenChange(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            disabled={
                                pratinjau.total_siap_simpan === 0 ||
                                menyimpan ||
                                memuat
                            }
                            onClick={simpanKeDatabase}
                            className="gap-1.5"
                        >
                            {menyimpan ? (
                                <Spinner className="size-4" />
                            ) : (
                                <CheckCircle2 className="size-4" />
                            )}
                            Simpan {pratinjau.total_siap_simpan} Baris ke
                            Database
                        </Button>
                    </DialogFooter>
                )}
            </DialogContent>
        </Dialog>
    );
}
