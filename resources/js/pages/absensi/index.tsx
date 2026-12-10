import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Download,
    Fingerprint,
    History,
    Link2,
    Pencil,
    RefreshCw,
    RotateCcw,
    Table2,
    TableProperties,
    Trash2,
    UserPen,
} from 'lucide-react';
import { useState } from 'react';
import AbsensiController from '@/actions/App/Http/Controllers/Absensi/AbsensiController';
import ImportAbsensiController from '@/actions/App/Http/Controllers/Absensi/ImportAbsensiController';
import PengajuanCutiController from '@/actions/App/Http/Controllers/Cuti/PengajuanCutiController';
import { AbsensiEditDialog } from '@/components/absensi-edit-dialog';
import type { EditableAbsensi } from '@/components/absensi-edit-dialog';
import { AbsensiImportDialog } from '@/components/absensi-import-dialog';
import { konfirmasi } from '@/components/confirm-dialog';
import { Pagination } from '@/components/pagination';
import { PeriodeSelector } from '@/components/periode-selector';
import type { PeriodeValue } from '@/components/periode-selector';
import { StatusAbsensiBadge } from '@/components/status-absensi-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as absensiIndex } from '@/routes/absensi';
import { create as inputCutiCreate } from '@/routes/cuti/input-karyawan';
import type {
    Absensi,
    BarisMatriksAbsensi,
    Departemen,
    ImportAbsensi,
    Karyawan,
    KolomTanggalPeriode,
    ModePeriode,
    Paginated,
    PemetaanAbsensiKaryawan,
    SelAbsensiMatriks,
    Shift,
    StatusAbsensi,
} from '@/types';

type Summary = {
    total: number;
    hadir: number;
    terlambat: number;
    pulang_cepat: number;
    terlambat_pulang_cepat: number;
    scan_tidak_lengkap: number;
    cuti: number;
    libur: number;
    alpha: number;
    konflik_cuti: number;
};

type Filters = {
    search: string;
    departemen_id: number | null;
    karyawan_id: number | null;
    status: string | null;
    merek_mesin: string | null;
    konflik_cuti: boolean;
    mode_periode: ModePeriode;
    periode_bulan: number;
    periode_tahun: number;
    dari: string | null;
    sampai: string | null;
};

type FilterForm = {
    search: string;
    departemen_id: string;
    karyawan_id: string;
    status: string;
    merek_mesin: string;
    konflik_cuti: boolean;
    mode_periode: ModePeriode;
    periode_bulan: number;
    periode_tahun: number;
    dari: string;
    sampai: string;
};

type OpsiItem = { value: string; label: string };

type PageProps = {
    absensis: Paginated<Absensi>;
    summary: Summary;
    daftarTanggal: KolomTanggalPeriode[];
    matriksAbsensi: BarisMatriksAbsensi[];
    riwayatImport: ImportAbsensi[];
    pemetaanTersimpan: PemetaanAbsensiKaryawan[];
    departemens: Departemen[];
    karyawans: Pick<
        Karyawan,
        'id' | 'nip' | 'pin_absensi' | 'nama' | 'departemen_id'
    >[];
    shifts: Shift[];
    filters: Filters;
    opsiMerek: OpsiItem[];
    opsiStatus: OpsiItem[];
    bisaKelola: boolean;
    departemenTerkunciId: number | null;
};

type ActiveTab = 'matriks' | 'harian' | 'riwayat';

const KODE_STATUS: Record<StatusAbsensi, string> = {
    hadir: 'H',
    terlambat: 'T',
    pulang_cepat: 'PC',
    terlambat_pulang_cepat: 'TP',
    scan_tidak_lengkap: 'SK',
    cuti: 'C',
    libur: 'L',
    alpha: 'A',
};

const WARNA_SEL_MATRIKS: Record<StatusAbsensi, string> = {
    hadir: 'bg-emerald-50 text-emerald-900 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-200 dark:border-emerald-900',
    terlambat:
        'bg-amber-50 text-amber-900 border-amber-200 dark:bg-amber-950/40 dark:text-amber-200 dark:border-amber-900',
    pulang_cepat:
        'bg-amber-50 text-amber-900 border-amber-200 dark:bg-amber-950/40 dark:text-amber-200 dark:border-amber-900',
    terlambat_pulang_cepat:
        'bg-orange-50 text-orange-900 border-orange-200 dark:bg-orange-950/40 dark:text-orange-200 dark:border-orange-900',
    scan_tidak_lengkap:
        'bg-yellow-50 text-yellow-900 border-yellow-200 dark:bg-yellow-950/40 dark:text-yellow-200 dark:border-yellow-900',
    cuti: 'bg-sky-50 text-sky-900 border-sky-200 dark:bg-sky-950/40 dark:text-sky-200 dark:border-sky-900',
    libur: 'bg-muted/60 text-muted-foreground border-transparent',
    alpha: 'bg-red-50 text-red-900 border-red-200 dark:bg-red-950/40 dark:text-red-200 dark:border-red-900',
};

const LABEL_MEREK: Record<string, string> = {
    zkteco: 'ZKTeco',
    fingerspot: 'Fingerspot',
    solution: 'Solution',
    hikvision: 'Hikvision',
    lainnya: 'Lainnya',
};

const LABEL_FORMAT: Record<string, string> = {
    log_scan: 'Log Scan',
    rekap_harian: 'Rekap Harian',
    matriks_usb: 'Matriks USB',
};

function formatJam(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    if (/^\d{2}:\d{2}/.test(iso)) {
        return iso.slice(0, 5);
    }

    const d = new Date(iso);

    if (Number.isNaN(d.getTime())) {
        return iso.slice(11, 16) || '—';
    }

    return d.toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    });
}

function apakahPulangLintasHari(
    tanggal: string,
    jamPulang: string | null,
): boolean {
    if (!jamPulang || /^\d{2}:\d{2}/.test(jamPulang)) {
        return false;
    }

    const d = new Date(jamPulang);

    if (Number.isNaN(d.getTime())) {
        return false;
    }

    const tglPulang = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

    return tglPulang > tanggal;
}

function formatDurasi(menit: number | null): string {
    if (menit === null) {
        return '—';
    }

    const jam = Math.floor(menit / 60);
    const sisa = menit % 60;

    return `${jam}j ${String(sisa).padStart(2, '0')}m`;
}

export default function AbsensiIndex() {
    const {
        absensis,
        summary,
        daftarTanggal,
        matriksAbsensi,
        riwayatImport,
        pemetaanTersimpan,
        departemens,
        karyawans,
        shifts,
        filters,
        opsiMerek,
        opsiStatus,
        bisaKelola,
        departemenTerkunciId,
    } = usePage<PageProps>().props;

    const [activeTab, setActiveTab] = useState<ActiveTab>('matriks');
    const [sinkronProcessing, setSinkronProcessing] = useState(false);
    const [editingItem, setEditingItem] = useState<EditableAbsensi | null>(
        null,
    );

    const [form, setForm] = useState<FilterForm>({
        search: filters.search ?? '',
        departemen_id: filters.departemen_id
            ? String(filters.departemen_id)
            : '',
        karyawan_id: filters.karyawan_id ? String(filters.karyawan_id) : '',
        status: filters.status ?? '',
        merek_mesin: filters.merek_mesin ?? '',
        konflik_cuti: filters.konflik_cuti ?? false,
        mode_periode: filters.mode_periode ?? 'bulanan',
        periode_bulan: filters.periode_bulan,
        periode_tahun: filters.periode_tahun,
        dari: filters.dari ?? '',
        sampai: filters.sampai ?? '',
    });

    const buildQuery = (f: FilterForm): Record<string, string> => {
        const params: Record<string, string> = {
            mode_periode: f.mode_periode,
        };

        if (f.mode_periode !== 'custom') {
            params.periode_bulan = String(f.periode_bulan);
            params.periode_tahun = String(f.periode_tahun);
        } else {
            if (f.dari) {
                params.dari = f.dari;
            }

            if (f.sampai) {
                params.sampai = f.sampai;
            }
        }

        if (f.search.trim()) {
            params.search = f.search.trim();
        }

        if (f.departemen_id) {
            params.departemen_id = f.departemen_id;
        }

        if (f.karyawan_id) {
            params.karyawan_id = f.karyawan_id;
        }

        if (f.status) {
            params.status = f.status;
        }

        if (f.merek_mesin) {
            params.merek_mesin = f.merek_mesin;
        }

        if (f.konflik_cuti) {
            params.konflik_cuti = '1';
        }

        return params;
    };

    const applyFilters = (nextForm: FilterForm) => {
        setForm(nextForm);
        router.get(absensiIndex.url(), buildQuery(nextForm), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handlePeriodeChange = (nextPeriode: PeriodeValue) => {
        const nextForm: FilterForm = {
            ...form,
            mode_periode: nextPeriode.mode_periode,
            periode_bulan: nextPeriode.periode_bulan,
            periode_tahun: nextPeriode.periode_tahun,
            dari: nextPeriode.dari,
            sampai: nextPeriode.sampai,
        };

        if (nextPeriode.mode_periode !== 'custom') {
            applyFilters(nextForm);
        } else {
            setForm(nextForm);

            if (nextPeriode.dari && nextPeriode.sampai) {
                applyFilters(nextForm);
            }
        }
    };

    const submitFilter = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters(form);
    };

    const resetFilter = () => {
        const now = new Date();
        const bulan = now.getMonth() + 1;
        const tahun = now.getFullYear();

        applyFilters({
            search: '',
            departemen_id: departemenTerkunciId
                ? String(departemenTerkunciId)
                : '',
            karyawan_id: '',
            status: '',
            merek_mesin: '',
            konflik_cuti: false,
            mode_periode: 'bulanan',
            periode_bulan: bulan,
            periode_tahun: tahun,
            dari: '',
            sampai: '',
        });
    };

    const toggleQuickStatus = (status: string) => {
        applyFilters({
            ...form,
            status: form.status === status ? '' : status,
            konflik_cuti: false,
        });
    };

    const toggleQuickKonflik = () => {
        applyFilters({
            ...form,
            status: '',
            konflik_cuti: !form.konflik_cuti,
        });
    };

    const handleSinkronkan = () => {
        setSinkronProcessing(true);
        router.post(
            AbsensiController.sinkronkan.url(),
            {
                dari: filters.dari || null,
                sampai: filters.sampai || null,
                departemen_id: form.departemen_id
                    ? Number(form.departemen_id)
                    : null,
            },
            {
                preserveScroll: true,
                onFinish: () => setSinkronProcessing(false),
            },
        );
    };

    const bukaEditDariHarian = (row: Absensi) => {
        setEditingItem({
            id: row.id,
            karyawan_nama: row.karyawan?.nama ?? '-',
            karyawan_nip: row.karyawan?.nip ?? '-',
            tanggal: row.tanggal,
            jam_masuk: row.jam_masuk,
            jam_pulang: row.jam_pulang,
            shift_id: row.shift_id,
            status: row.status,
            menit_terlambat: row.menit_terlambat,
            menit_pulang_cepat: row.menit_pulang_cepat,
            konflik_cuti: row.konflik_cuti,
            keterangan: row.keterangan,
            log_scan: row.log_scan,
        });
    };

    const bukaEditDariSel = (
        baris: BarisMatriksAbsensi,
        sel: SelAbsensiMatriks,
    ) => {
        if (!bisaKelola) {
            return;
        }

        setEditingItem({
            id: sel.id,
            karyawan_nama: baris.nama,
            karyawan_nip: baris.nip,
            tanggal: sel.tanggal,
            jam_masuk: sel.jam_masuk,
            jam_pulang: sel.jam_pulang,
            shift_id: sel.shift_id,
            status: sel.status,
            menit_terlambat: sel.menit_terlambat,
            menit_pulang_cepat: sel.menit_pulang_cepat,
            konflik_cuti: sel.konflik_cuti,
            keterangan: sel.keterangan,
            log_scan: sel.log_scan,
        });
    };

    const hapusBatch = async (batch: ImportAbsensi) => {
        if (
            await konfirmasi({
                title: `Hapus riwayat import "${batch.nama_file}"?`,
                description: `Seluruh ${batch.jumlah_tersimpan} baris absensi yang berasal dari batch import ini akan ikut dihapus permanen.`,
                confirmText: 'Hapus Batch',
                destructive: true,
            })
        ) {
            router.delete(ImportAbsensiController.destroy.url(batch.id), {
                preserveScroll: true,
            });
        }
    };

    const hapusPemetaan = async (item: PemetaanAbsensiKaryawan) => {
        if (
            await konfirmasi({
                title: 'Hapus memori pemetaan ini?',
                description: `Pemetaan "${item.nama_di_mesin ?? item.pin_mesin ?? '-'}" → ${item.karyawan?.nama ?? '-'} tidak lagi dipakai otomatis pada import berikutnya.`,
                confirmText: 'Hapus',
                destructive: true,
            })
        ) {
            router.delete(ImportAbsensiController.hapusPemetaan.url(item.id), {
                preserveScroll: true,
            });
        }
    };

    const exportUrl = AbsensiController.exportExcel.url({
        query: buildQuery(form),
    });

    const totalTelatGabungan =
        summary.terlambat + summary.terlambat_pulang_cepat;

    return (
        <>
            <Head title="Absensi Karyawan" />
            <div className="flex flex-1 flex-col gap-3 p-4">
                {/* Header */}
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="flex items-center gap-2 text-lg font-semibold">
                            <Fingerprint className="size-5 text-primary" />
                            Absensi Karyawan
                        </h1>
                        <p className="text-xs text-muted-foreground">
                            Pantau absensi dalam bentuk tabel periode (Per Bulan
                            atau Buka–Tutup 21–20).
                            {bisaKelola &&
                                ' Klik sel tanggal atau tombol Edit untuk koreksi hasil import.'}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {bisaKelola && (
                            <>
                                <AbsensiImportDialog
                                    karyawans={karyawans}
                                    opsiMerek={opsiMerek}
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={sinkronProcessing}
                                    onClick={handleSinkronkan}
                                    className="gap-1.5"
                                >
                                    {sinkronProcessing ? (
                                        <Spinner className="size-3.5" />
                                    ) : (
                                        <RefreshCw className="size-3.5" />
                                    )}
                                    Sinkronkan Cuti/Shift
                                </Button>
                            </>
                        )}
                        <Button
                            size="sm"
                            variant="outline"
                            asChild
                            className="gap-1.5"
                        >
                            <a href={exportUrl}>
                                <Download className="size-3.5" />
                                Export Excel
                            </a>
                        </Button>
                    </div>
                </div>

                {/* Toolbar Periode + Filter Ringkas */}
                <div className="flex flex-col gap-2.5 rounded-lg border bg-card p-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <PeriodeSelector
                            value={{
                                mode_periode: form.mode_periode,
                                periode_bulan: form.periode_bulan,
                                periode_tahun: form.periode_tahun,
                                dari: form.dari,
                                sampai: form.sampai,
                            }}
                            onChange={handlePeriodeChange}
                        />

                        {/* Tab Switcher Ringkas */}
                        <div className="inline-flex rounded-md border bg-muted/50 p-0.5 text-xs">
                            <button
                                type="button"
                                onClick={() => setActiveTab('matriks')}
                                className={cn(
                                    'inline-flex items-center gap-1 rounded-sm px-2.5 py-1 font-medium transition-colors',
                                    activeTab === 'matriks'
                                        ? 'bg-background text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <TableProperties className="size-3.5" />
                                Tabel Matriks ({matriksAbsensi.length})
                            </button>
                            <button
                                type="button"
                                onClick={() => setActiveTab('harian')}
                                className={cn(
                                    'inline-flex items-center gap-1 rounded-sm px-2.5 py-1 font-medium transition-colors',
                                    activeTab === 'harian'
                                        ? 'bg-background text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Table2 className="size-3.5" />
                                Tabel Harian ({absensis.total})
                            </button>
                            <button
                                type="button"
                                onClick={() => setActiveTab('riwayat')}
                                className={cn(
                                    'inline-flex items-center gap-1 rounded-sm px-2.5 py-1 font-medium transition-colors',
                                    activeTab === 'riwayat'
                                        ? 'bg-background text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <History className="size-3.5" />
                                Riwayat ({riwayatImport.length})
                            </button>
                        </div>
                    </div>

                    <form
                        onSubmit={submitFilter}
                        className="flex flex-wrap items-center gap-2 border-t pt-2.5"
                    >
                        <Input
                            placeholder="Cari nama, NPK, atau PIN..."
                            value={form.search}
                            onChange={(e) =>
                                setForm((prev) => ({
                                    ...prev,
                                    search: e.target.value,
                                }))
                            }
                            className="h-8 w-52 text-xs"
                        />

                        <NativeSelect
                            disabled={departemenTerkunciId !== null}
                            value={form.departemen_id}
                            onChange={(e) =>
                                applyFilters({
                                    ...form,
                                    departemen_id: e.target.value,
                                })
                            }
                            className="h-8 w-44 text-xs"
                            aria-label="Filter departemen"
                        >
                            {departemenTerkunciId === null && (
                                <option value="">Semua Departemen</option>
                            )}
                            {departemens.map((d) => (
                                <option key={d.id} value={String(d.id)}>
                                    {d.nama_departemen}
                                </option>
                            ))}
                        </NativeSelect>

                        <NativeSelect
                            value={form.status}
                            onChange={(e) =>
                                applyFilters({
                                    ...form,
                                    status: e.target.value,
                                    konflik_cuti: false,
                                })
                            }
                            className="h-8 w-40 text-xs"
                            aria-label="Filter status"
                        >
                            <option value="">Semua Status</option>
                            {opsiStatus.map((s) => (
                                <option key={s.value} value={s.value}>
                                    {s.label}
                                </option>
                            ))}
                        </NativeSelect>

                        <NativeSelect
                            value={form.merek_mesin}
                            onChange={(e) =>
                                applyFilters({
                                    ...form,
                                    merek_mesin: e.target.value,
                                })
                            }
                            className="h-8 w-36 text-xs"
                            aria-label="Filter merek mesin"
                        >
                            <option value="">Semua Merek</option>
                            {opsiMerek.map((m) => (
                                <option key={m.value} value={m.value}>
                                    {m.label}
                                </option>
                            ))}
                        </NativeSelect>

                        <Button type="submit" size="sm" className="h-8 text-xs">
                            Terapkan
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={resetFilter}
                            className="h-8 gap-1 text-xs text-muted-foreground"
                        >
                            <RotateCcw className="size-3.5" />
                            Reset
                        </Button>

                        {/* Ringkasan Cepat 1 Baris */}
                        <div className="ml-auto flex flex-wrap items-center gap-1.5 text-xs">
                            <button
                                type="button"
                                onClick={() =>
                                    applyFilters({
                                        ...form,
                                        status: '',
                                        konflik_cuti: false,
                                    })
                                }
                                className={cn(
                                    'rounded-md border px-2 py-0.5 tabular-nums',
                                    !form.status && !form.konflik_cuti
                                        ? 'border-primary bg-primary/10 font-semibold text-primary'
                                        : 'bg-muted/40 text-muted-foreground',
                                )}
                            >
                                Total: {summary.total}
                            </button>
                            <button
                                type="button"
                                onClick={() => toggleQuickStatus('hadir')}
                                className={cn(
                                    'rounded-md border px-2 py-0.5 tabular-nums',
                                    form.status === 'hadir'
                                        ? 'border-emerald-500 bg-emerald-100 font-semibold text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200'
                                        : 'border-emerald-200 bg-emerald-50/70 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300',
                                )}
                            >
                                H: {summary.hadir}
                            </button>
                            <button
                                type="button"
                                onClick={() => toggleQuickStatus('terlambat')}
                                className={cn(
                                    'rounded-md border px-2 py-0.5 tabular-nums',
                                    form.status === 'terlambat'
                                        ? 'border-amber-500 bg-amber-100 font-semibold text-amber-900 dark:bg-amber-950 dark:text-amber-200'
                                        : 'border-amber-200 bg-amber-50/70 text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-300',
                                )}
                            >
                                T: {totalTelatGabungan}
                            </button>
                            <button
                                type="button"
                                onClick={() =>
                                    toggleQuickStatus('scan_tidak_lengkap')
                                }
                                className={cn(
                                    'rounded-md border px-2 py-0.5 tabular-nums',
                                    form.status === 'scan_tidak_lengkap'
                                        ? 'border-yellow-500 bg-yellow-100 font-semibold text-yellow-900 dark:bg-yellow-950 dark:text-yellow-200'
                                        : 'border-yellow-200 bg-yellow-50/70 text-yellow-800 dark:border-yellow-900 dark:bg-yellow-950/30 dark:text-yellow-300',
                                )}
                            >
                                SK: {summary.scan_tidak_lengkap}
                            </button>
                            <button
                                type="button"
                                onClick={() => toggleQuickStatus('cuti')}
                                className={cn(
                                    'rounded-md border px-2 py-0.5 tabular-nums',
                                    form.status === 'cuti'
                                        ? 'border-sky-500 bg-sky-100 font-semibold text-sky-900 dark:bg-sky-950 dark:text-sky-200'
                                        : 'border-sky-200 bg-sky-50/70 text-sky-800 dark:border-sky-900 dark:bg-sky-950/30 dark:text-sky-300',
                                )}
                            >
                                C: {summary.cuti}
                            </button>
                            <button
                                type="button"
                                onClick={() => toggleQuickStatus('alpha')}
                                className={cn(
                                    'rounded-md border px-2 py-0.5 tabular-nums',
                                    form.status === 'alpha'
                                        ? 'border-red-500 bg-red-100 font-semibold text-red-900 dark:bg-red-950 dark:text-red-200'
                                        : 'border-red-200 bg-red-50/70 text-red-800 dark:border-red-900 dark:bg-red-950/30 dark:text-red-300',
                                )}
                            >
                                A: {summary.alpha}
                            </button>
                            {summary.konflik_cuti > 0 && (
                                <button
                                    type="button"
                                    onClick={toggleQuickKonflik}
                                    className={cn(
                                        'inline-flex items-center gap-1 rounded-md border px-2 py-0.5 tabular-nums',
                                        form.konflik_cuti
                                            ? 'border-orange-500 bg-orange-200 font-semibold text-orange-950'
                                            : 'border-orange-300 bg-orange-100 text-orange-900 dark:border-orange-800 dark:bg-orange-950/50 dark:text-orange-200',
                                    )}
                                >
                                    <AlertTriangle className="size-3" />
                                    Konflik: {summary.konflik_cuti}
                                </button>
                            )}
                        </div>
                    </form>
                </div>

                {/* TAB 1: TABEL MATRIKS MONITORING (KARYAWAN × TANGGAL) */}
                {activeTab === 'matriks' && (
                    <div className="overflow-hidden rounded-lg border bg-card">
                        {matriksAbsensi.length === 0 ? (
                            <div className="p-10 text-center text-sm text-muted-foreground">
                                Belum ada data absensi pada periode ini.
                                {bisaKelola &&
                                    ' Klik "Import Excel Mesin" untuk mengunggah file hasil export mesin sidik jari.'}
                            </div>
                        ) : (
                            <>
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b bg-muted/30 px-3 py-1.5 text-[11px] text-muted-foreground">
                                    <span>
                                        Legenda: <strong>H</strong>=Hadir,{' '}
                                        <strong>T</strong>=Terlambat,{' '}
                                        <strong>PC</strong>=Plg Cepat,{' '}
                                        <strong>SK</strong>=Scan Kurang,{' '}
                                        <strong>C</strong>=Cuti,{' '}
                                        <strong>L</strong>=Libur,{' '}
                                        <strong>A</strong>=Alpha
                                    </span>
                                    {bisaKelola && (
                                        <span>
                                            Klik sel tanggal untuk mengedit
                                            hasil absensi
                                        </span>
                                    )}
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full border-collapse text-left text-xs">
                                        <thead>
                                            <tr className="border-b bg-muted/50 text-[11px] text-muted-foreground">
                                                <th className="sticky left-0 z-10 min-w-48 border-r bg-muted/95 px-3 py-2 font-semibold backdrop-blur-xs">
                                                    Karyawan
                                                </th>
                                                {daftarTanggal.map((col) => (
                                                    <th
                                                        key={col.tanggal}
                                                        className={cn(
                                                            'min-w-12 border-r px-1 py-1.5 text-center font-medium tabular-nums',
                                                            (col.is_weekend ||
                                                                col.is_libur) &&
                                                                'bg-red-50/70 text-red-700 dark:bg-red-950/30 dark:text-red-300',
                                                        )}
                                                        title={col.tanggal}
                                                    >
                                                        <div className="text-[10px] leading-tight opacity-75">
                                                            {col.hari}
                                                        </div>
                                                        <div className="font-semibold">
                                                            {col.angka}
                                                        </div>
                                                        {col.angka === '01' ||
                                                        col.angka === '21' ? (
                                                            <div className="text-[9px] leading-none opacity-70">
                                                                {
                                                                    col.bulan_singkat
                                                                }
                                                            </div>
                                                        ) : null}
                                                    </th>
                                                ))}
                                                <th className="border-r px-2 py-2 text-center font-semibold text-emerald-700 dark:text-emerald-400">
                                                    H
                                                </th>
                                                <th className="border-r px-2 py-2 text-center font-semibold text-amber-700 dark:text-amber-400">
                                                    T
                                                </th>
                                                <th className="border-r px-2 py-2 text-center font-semibold text-sky-700 dark:text-sky-400">
                                                    C
                                                </th>
                                                <th className="px-2 py-2 text-center font-semibold text-red-700 dark:text-red-400">
                                                    A
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {matriksAbsensi.map((baris) => (
                                                <tr
                                                    key={baris.karyawan_id}
                                                    className="hover:bg-muted/20"
                                                >
                                                    <td className="sticky left-0 z-10 border-r bg-card px-3 py-1.5">
                                                        <div className="truncate font-medium">
                                                            {baris.nama}
                                                        </div>
                                                        <div className="truncate text-[10px] text-muted-foreground">
                                                            {baris.nip}
                                                            {baris.pin_absensi &&
                                                                ` · PIN ${baris.pin_absensi}`}{' '}
                                                            &middot;{' '}
                                                            {baris.departemen}
                                                        </div>
                                                    </td>
                                                    {daftarTanggal.map(
                                                        (col) => {
                                                            const sel =
                                                                baris.sel[
                                                                    col.tanggal
                                                                ];

                                                            if (!sel) {
                                                                return (
                                                                    <td
                                                                        key={
                                                                            col.tanggal
                                                                        }
                                                                        className={cn(
                                                                            'border-r px-1 py-1 text-center text-muted-foreground/40',
                                                                            (col.is_weekend ||
                                                                                col.is_libur) &&
                                                                                'bg-muted/30',
                                                                        )}
                                                                    >
                                                                        ·
                                                                    </td>
                                                                );
                                                            }

                                                            const kode =
                                                                KODE_STATUS[
                                                                    sel.status
                                                                ] ?? '?';

                                                            return (
                                                                <td
                                                                    key={
                                                                        col.tanggal
                                                                    }
                                                                    className="border-r p-0.5 text-center"
                                                                >
                                                                    <button
                                                                        type="button"
                                                                        disabled={
                                                                            !bisaKelola
                                                                        }
                                                                        onClick={() =>
                                                                            bukaEditDariSel(
                                                                                baris,
                                                                                sel,
                                                                            )
                                                                        }
                                                                        title={`${baris.nama} (${col.tanggal}) • ${sel.jam_masuk ?? '-'}–${sel.jam_pulang ?? '-'}${sel.lintas_hari ? ' (+1)' : ''}${sel.keterangan ? ` • ${sel.keterangan}` : ''}`}
                                                                        className={cn(
                                                                            'flex w-full flex-col items-center justify-center rounded border px-1 py-0.5 leading-tight tabular-nums',
                                                                            WARNA_SEL_MATRIKS[
                                                                                sel
                                                                                    .status
                                                                            ],
                                                                            bisaKelola &&
                                                                                'cursor-pointer hover:ring-1 hover:ring-primary',
                                                                            sel.konflik_cuti &&
                                                                                'ring-1 ring-orange-500',
                                                                        )}
                                                                    >
                                                                        <span className="text-[10px] font-bold">
                                                                            {
                                                                                kode
                                                                            }
                                                                            {sel.lintas_hari && (
                                                                                <span className="ml-0.5 text-[8px] font-normal">
                                                                                    +1
                                                                                </span>
                                                                            )}
                                                                        </span>
                                                                        {(sel.jam_masuk ||
                                                                            sel.jam_pulang) && (
                                                                            <span className="text-[9px] opacity-80">
                                                                                {sel.jam_masuk ??
                                                                                    sel.jam_pulang ??
                                                                                    '--'}
                                                                            </span>
                                                                        )}
                                                                    </button>
                                                                </td>
                                                            );
                                                        },
                                                    )}
                                                    <td className="border-r px-2 py-1.5 text-center font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                                                        {baris.hadir}
                                                    </td>
                                                    <td className="border-r px-2 py-1.5 text-center text-amber-700 tabular-nums dark:text-amber-400">
                                                        {baris.terlambat}
                                                    </td>
                                                    <td className="border-r px-2 py-1.5 text-center text-sky-700 tabular-nums dark:text-sky-400">
                                                        {baris.cuti}
                                                    </td>
                                                    <td className="px-2 py-1.5 text-center font-semibold text-red-700 tabular-nums dark:text-red-400">
                                                        {baris.alpha}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </>
                        )}
                    </div>
                )}

                {/* TAB 2: TABEL HARIAN DETAIL */}
                {activeTab === 'harian' && (
                    <div className="space-y-3">
                        <div className="overflow-hidden rounded-lg border bg-card">
                            {absensis.data.length === 0 ? (
                                <div className="p-10 text-center text-sm text-muted-foreground">
                                    Belum ada data absensi untuk filter ini.
                                </div>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-xs">
                                        <thead>
                                            <tr className="border-b bg-muted/40 text-muted-foreground">
                                                <th className="px-3 py-2.5 font-medium">
                                                    Tanggal
                                                </th>
                                                <th className="px-3 py-2.5 font-medium">
                                                    Karyawan
                                                </th>
                                                <th className="px-3 py-2.5 font-medium">
                                                    Shift
                                                </th>
                                                <th className="px-3 py-2.5 font-medium">
                                                    Masuk / Pulang
                                                </th>
                                                <th className="px-3 py-2.5 font-medium">
                                                    Durasi
                                                </th>
                                                <th className="px-3 py-2.5 font-medium">
                                                    Status &amp; Rekonsiliasi
                                                </th>
                                                <th className="px-3 py-2.5 font-medium">
                                                    Mesin
                                                </th>
                                                {bisaKelola && (
                                                    <th className="px-3 py-2.5 text-right font-medium">
                                                        Aksi
                                                    </th>
                                                )}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {absensis.data.map((row) => (
                                                <tr
                                                    key={row.id}
                                                    className={cn(
                                                        'hover:bg-muted/20',
                                                        row.konflik_cuti &&
                                                            'bg-orange-50/60 dark:bg-orange-950/20',
                                                    )}
                                                >
                                                    <td className="px-3 py-2 whitespace-nowrap tabular-nums">
                                                        {formatDate(
                                                            row.tanggal,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        <div className="font-medium">
                                                            {row.karyawan
                                                                ?.nama ?? '-'}
                                                        </div>
                                                        <div className="text-[11px] text-muted-foreground">
                                                            {row.karyawan?.nip}
                                                            {row.pin_mesin &&
                                                                ` · PIN ${row.pin_mesin}`}{' '}
                                                            &middot;{' '}
                                                            {row.karyawan
                                                                ?.departemen
                                                                ?.nama_departemen ??
                                                                '-'}
                                                        </div>
                                                    </td>
                                                    <td className="px-3 py-2 whitespace-nowrap">
                                                        {row.shift ? (
                                                            <span>
                                                                {
                                                                    row.shift
                                                                        .nama_shift
                                                                }
                                                            </span>
                                                        ) : (
                                                            <span className="text-muted-foreground">
                                                                —
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 whitespace-nowrap tabular-nums">
                                                        {formatJam(
                                                            row.jam_masuk,
                                                        )}{' '}
                                                        –{' '}
                                                        {formatJam(
                                                            row.jam_pulang,
                                                        )}
                                                        {apakahPulangLintasHari(
                                                            row.tanggal,
                                                            row.jam_pulang,
                                                        ) && (
                                                            <span className="ml-1 rounded bg-indigo-100 px-1 py-0.5 text-[10px] font-semibold text-indigo-800 dark:bg-indigo-950 dark:text-indigo-300">
                                                                +1
                                                            </span>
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
                                                            {row.menit_terlambat >
                                                                0 && (
                                                                <span className="text-[11px] text-amber-700 dark:text-amber-400">
                                                                    +
                                                                    {
                                                                        row.menit_terlambat
                                                                    }
                                                                    m
                                                                </span>
                                                            )}
                                                            {row.menit_pulang_cepat >
                                                                0 && (
                                                                <span className="text-[11px] text-orange-700 dark:text-orange-400">
                                                                    -
                                                                    {
                                                                        row.menit_pulang_cepat
                                                                    }
                                                                    m
                                                                </span>
                                                            )}
                                                            {row.konflik_cuti && (
                                                                <Badge className="border-orange-300 bg-orange-100 text-[10px] text-orange-800 dark:border-orange-800 dark:bg-orange-950 dark:text-orange-300">
                                                                    Konflik Cuti
                                                                </Badge>
                                                            )}
                                                        </div>
                                                        {(row.keterangan ||
                                                            row.pengajuan_cuti) && (
                                                            <div className="mt-0.5 flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground">
                                                                {row.keterangan && (
                                                                    <span>
                                                                        {
                                                                            row.keterangan
                                                                        }
                                                                    </span>
                                                                )}
                                                                {row.pengajuan_cuti && (
                                                                    <Link
                                                                        href={PengajuanCutiController.show.url(
                                                                            row
                                                                                .pengajuan_cuti
                                                                                .id,
                                                                        )}
                                                                        className="inline-flex items-center gap-1 text-primary hover:underline"
                                                                    >
                                                                        <Link2 className="size-3" />
                                                                        Cuti
                                                                    </Link>
                                                                )}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 whitespace-nowrap text-muted-foreground">
                                                        {LABEL_MEREK[
                                                            row.merek_mesin
                                                        ] ?? row.merek_mesin}
                                                    </td>
                                                    {bisaKelola && (
                                                        <td className="px-3 py-2 text-right whitespace-nowrap">
                                                            <div className="inline-flex items-center gap-1">
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    className="h-7 gap-1 px-2 text-xs"
                                                                    onClick={() =>
                                                                        bukaEditDariHarian(
                                                                            row,
                                                                        )
                                                                    }
                                                                >
                                                                    <Pencil className="size-3" />
                                                                    Edit
                                                                </Button>
                                                                {row.status ===
                                                                    'alpha' &&
                                                                    !row.pengajuan_cuti && (
                                                                        <Button
                                                                            size="sm"
                                                                            variant="ghost"
                                                                            className="h-7 gap-1 px-2 text-xs"
                                                                            asChild
                                                                        >
                                                                            <Link
                                                                                href={inputCutiCreate.url(
                                                                                    {
                                                                                        query: {
                                                                                            karyawan_id:
                                                                                                row.karyawan_id,
                                                                                            tanggal:
                                                                                                row.tanggal,
                                                                                        },
                                                                                    },
                                                                                )}
                                                                            >
                                                                                <UserPen className="size-3" />
                                                                                Cuti
                                                                            </Link>
                                                                        </Button>
                                                                    )}
                                                            </div>
                                                        </td>
                                                    )}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>

                        <Pagination
                            links={absensis.links}
                            perPage={absensis.per_page}
                        />
                    </div>
                )}

                {/* TAB 3: RIWAYAT IMPORT & MEMORI PEMETAAN */}
                {activeTab === 'riwayat' && (
                    <div className="space-y-3">
                        <div className="overflow-hidden rounded-lg border bg-card">
                            <div className="border-b bg-muted/40 px-3 py-2 text-xs font-semibold">
                                Riwayat Batch Import Excel
                            </div>
                            {riwayatImport.length === 0 ? (
                                <p className="p-6 text-center text-sm text-muted-foreground">
                                    Belum ada riwayat import.
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-xs">
                                        <thead>
                                            <tr className="border-b bg-muted/30 text-muted-foreground">
                                                <th className="px-3 py-2 font-medium">
                                                    Waktu Import
                                                </th>
                                                <th className="px-3 py-2 font-medium">
                                                    File &amp; Catatan
                                                </th>
                                                <th className="px-3 py-2 font-medium">
                                                    Merek / Format
                                                </th>
                                                <th className="px-3 py-2 font-medium">
                                                    Periode
                                                </th>
                                                <th className="px-3 py-2 text-right font-medium">
                                                    Tersimpan
                                                </th>
                                                <th className="px-3 py-2 font-medium">
                                                    Diimpor Oleh
                                                </th>
                                                {bisaKelola && (
                                                    <th className="px-3 py-2 text-right font-medium">
                                                        Aksi
                                                    </th>
                                                )}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {riwayatImport.map((batch) => (
                                                <tr key={batch.id}>
                                                    <td className="px-3 py-2 whitespace-nowrap text-muted-foreground tabular-nums">
                                                        {formatDateTime(
                                                            batch.created_at,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        <div className="font-medium">
                                                            {batch.nama_file}
                                                        </div>
                                                        {batch.catatan && (
                                                            <div className="text-[11px] text-muted-foreground">
                                                                {batch.catatan}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 whitespace-nowrap">
                                                        <Badge variant="secondary">
                                                            {LABEL_MEREK[
                                                                batch
                                                                    .merek_mesin
                                                            ] ??
                                                                batch.merek_mesin}
                                                        </Badge>{' '}
                                                        <span className="text-muted-foreground">
                                                            {LABEL_FORMAT[
                                                                batch
                                                                    .format_laporan
                                                            ] ??
                                                                batch.format_laporan}
                                                        </span>
                                                    </td>
                                                    <td className="px-3 py-2 whitespace-nowrap tabular-nums">
                                                        {batch.periode_mulai &&
                                                        batch.periode_selesai
                                                            ? `${formatDate(batch.periode_mulai)} – ${formatDate(batch.periode_selesai)}`
                                                            : '—'}
                                                    </td>
                                                    <td className="px-3 py-2 text-right font-medium text-emerald-700 tabular-nums dark:text-emerald-400">
                                                        {batch.jumlah_tersimpan}
                                                    </td>
                                                    <td className="px-3 py-2 whitespace-nowrap text-muted-foreground">
                                                        {batch.diimpor_oleh
                                                            ?.name ?? '—'}
                                                    </td>
                                                    {bisaKelola && (
                                                        <td className="px-3 py-2 text-right">
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-7 gap-1 px-2 text-xs text-destructive hover:bg-destructive/10 hover:text-destructive"
                                                                onClick={() =>
                                                                    void hapusBatch(
                                                                        batch,
                                                                    )
                                                                }
                                                            >
                                                                <Trash2 className="size-3" />
                                                                Hapus
                                                            </Button>
                                                        </td>
                                                    )}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>

                        {bisaKelola && (
                            <div className="overflow-hidden rounded-lg border bg-card">
                                <div className="border-b bg-muted/40 px-3 py-2 text-xs font-semibold">
                                    Memori Pemetaan Nama / PIN Mesin
                                </div>
                                {pemetaanTersimpan.length === 0 ? (
                                    <p className="p-6 text-center text-sm text-muted-foreground">
                                        Belum ada memori pemetaan manual.
                                    </p>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-xs">
                                            <thead>
                                                <tr className="border-b bg-muted/30 text-muted-foreground">
                                                    <th className="px-3 py-2 font-medium">
                                                        PIN di Mesin
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        Nama di Mesin
                                                    </th>
                                                    <th className="px-3 py-2 font-medium">
                                                        Karyawan di Website
                                                    </th>
                                                    <th className="px-3 py-2 text-right font-medium">
                                                        Aksi
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {pemetaanTersimpan.map((p) => (
                                                    <tr key={p.id}>
                                                        <td className="px-3 py-2 font-mono">
                                                            {p.pin_mesin ?? '—'}
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            {p.nama_di_mesin ??
                                                                '—'}
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            <span className="font-medium">
                                                                {p.karyawan
                                                                    ?.nama ??
                                                                    '-'}
                                                            </span>{' '}
                                                            <span className="text-muted-foreground">
                                                                (
                                                                {
                                                                    p.karyawan
                                                                        ?.nip
                                                                }
                                                                )
                                                            </span>
                                                        </td>
                                                        <td className="px-3 py-2 text-right">
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                className="h-7 px-2 text-xs text-destructive hover:bg-destructive/10 hover:text-destructive"
                                                                onClick={() =>
                                                                    void hapusPemetaan(
                                                                        p,
                                                                    )
                                                                }
                                                            >
                                                                Hapus
                                                            </Button>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                )}

                {bisaKelola && (
                    <AbsensiEditDialog
                        item={editingItem}
                        shifts={shifts}
                        opsiStatus={opsiStatus}
                        onClose={() => setEditingItem(null)}
                    />
                )}
            </div>
        </>
    );
}

AbsensiIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Absensi', href: absensiIndex() },
    ],
};
