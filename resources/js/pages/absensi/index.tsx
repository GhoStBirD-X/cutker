import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    CalendarOff,
    CheckCircle2,
    Clock,
    Download,
    Filter,
    Fingerprint,
    History,
    Link2,
    RefreshCw,
    RotateCcw,
    Trash2,
    UserPen,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import AbsensiController from '@/actions/App/Http/Controllers/Absensi/AbsensiController';
import ImportAbsensiController from '@/actions/App/Http/Controllers/Absensi/ImportAbsensiController';
import PengajuanCutiController from '@/actions/App/Http/Controllers/Cuti/PengajuanCutiController';
import { AbsensiImportDialog } from '@/components/absensi-import-dialog';
import { konfirmasi } from '@/components/confirm-dialog';
import { Pagination } from '@/components/pagination';
import { StatusAbsensiBadge } from '@/components/status-absensi-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as absensiIndex } from '@/routes/absensi';
import { create as inputCutiCreate } from '@/routes/cuti/input-karyawan';
import type {
    Absensi,
    Departemen,
    ImportAbsensi,
    Karyawan,
    Paginated,
    PemetaanAbsensiKaryawan,
    RekapAbsensiKaryawan,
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
    dari: string;
    sampai: string;
};

type OpsiItem = { value: string; label: string };

type PageProps = {
    absensis: Paginated<Absensi>;
    summary: Summary;
    rekapKaryawan: RekapAbsensiKaryawan[];
    riwayatImport: ImportAbsensi[];
    pemetaanTersimpan: PemetaanAbsensiKaryawan[];
    departemens: Departemen[];
    karyawans: Pick<
        Karyawan,
        'id' | 'nip' | 'pin_absensi' | 'nama' | 'departemen_id'
    >[];
    filters: Filters;
    opsiMerek: OpsiItem[];
    opsiStatus: OpsiItem[];
    bisaKelola: boolean;
    departemenTerkunciId: number | null;
};

type ActiveTab = 'harian' | 'rekap' | 'riwayat';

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
        rekapKaryawan,
        riwayatImport,
        pemetaanTersimpan,
        departemens,
        karyawans,
        filters,
        opsiMerek,
        opsiStatus,
        bisaKelola,
        departemenTerkunciId,
    } = usePage<PageProps>().props;

    const [activeTab, setActiveTab] = useState<ActiveTab>('harian');
    const [sinkronProcessing, setSinkronProcessing] = useState(false);

    const [form, setForm] = useState<FilterForm>({
        search: filters.search ?? '',
        departemen_id: filters.departemen_id
            ? String(filters.departemen_id)
            : '',
        karyawan_id: filters.karyawan_id ? String(filters.karyawan_id) : '',
        status: filters.status ?? '',
        merek_mesin: filters.merek_mesin ?? '',
        konflik_cuti: filters.konflik_cuti ?? false,
        dari: filters.dari ?? '',
        sampai: filters.sampai ?? '',
    });

    const buildQuery = (f: FilterForm): Record<string, string> => {
        const params: Record<string, string> = {};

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

        if (f.dari) {
            params.dari = f.dari;
        }

        if (f.sampai) {
            params.sampai = f.sampai;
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

    const submitFilter = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters(form);
    };

    const resetFilter = () => {
        applyFilters({
            search: '',
            departemen_id: departemenTerkunciId
                ? String(departemenTerkunciId)
                : '',
            karyawan_id: '',
            status: '',
            merek_mesin: '',
            konflik_cuti: false,
            dari: '',
            sampai: '',
        });
    };

    const toggleQuickStatus = (status: string) => {
        setActiveTab('harian');
        applyFilters({
            ...form,
            status: form.status === status ? '' : status,
            konflik_cuti: false,
        });
    };

    const toggleQuickKonflik = () => {
        setActiveTab('harian');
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
                dari: form.dari || null,
                sampai: form.sampai || null,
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
            <div className="flex flex-1 flex-col gap-4 p-4">
                {/* Header */}
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-xl font-semibold">
                            <Fingerprint className="size-5 text-primary" />
                            Absensi Karyawan
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Impor hasil export Excel mesin sidik jari (ZKTeco,
                            Fingerspot, Solution, Hikvision) &amp; rekonsiliasi
                            otomatis dengan Jadwal Shift dan Cuti.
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
                                    variant="outline"
                                    disabled={sinkronProcessing}
                                    onClick={handleSinkronkan}
                                    className="gap-1.5"
                                >
                                    {sinkronProcessing ? (
                                        <Spinner className="size-4" />
                                    ) : (
                                        <RefreshCw className="size-4" />
                                    )}
                                    Sinkronkan Ulang Cuti &amp; Shift
                                </Button>
                            </>
                        )}
                        <Button variant="outline" asChild className="gap-1.5">
                            <a href={exportUrl}>
                                <Download className="size-4" />
                                Export Excel
                            </a>
                        </Button>
                    </div>
                </div>

                {/* Summary Cards */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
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
                            'rounded-lg border bg-card p-3 text-left transition-colors hover:bg-muted/40',
                            !form.status &&
                                !form.konflik_cuti &&
                                'ring-2 ring-primary/40',
                        )}
                    >
                        <div className="text-xs text-muted-foreground">
                            Total Rekaman
                        </div>
                        <div className="mt-1 text-2xl font-bold tabular-nums">
                            {summary.total}
                        </div>
                    </button>

                    <button
                        type="button"
                        onClick={() => toggleQuickStatus('hadir')}
                        className={cn(
                            'rounded-lg border bg-card p-3 text-left transition-colors hover:bg-muted/40',
                            form.status === 'hadir' &&
                                'ring-2 ring-emerald-500/50',
                        )}
                    >
                        <div className="flex items-center gap-1 text-xs text-emerald-700 dark:text-emerald-400">
                            <CheckCircle2 className="size-3.5" />
                            Hadir Tepat Waktu
                        </div>
                        <div className="mt-1 text-2xl font-bold text-emerald-700 tabular-nums dark:text-emerald-400">
                            {summary.hadir}
                        </div>
                    </button>

                    <button
                        type="button"
                        onClick={() => toggleQuickStatus('terlambat')}
                        className={cn(
                            'rounded-lg border bg-card p-3 text-left transition-colors hover:bg-muted/40',
                            form.status === 'terlambat' &&
                                'ring-2 ring-amber-500/50',
                        )}
                    >
                        <div className="flex items-center gap-1 text-xs text-amber-700 dark:text-amber-400">
                            <Clock className="size-3.5" />
                            Terlambat
                        </div>
                        <div className="mt-1 text-2xl font-bold text-amber-700 tabular-nums dark:text-amber-400">
                            {totalTelatGabungan}
                        </div>
                    </button>

                    <button
                        type="button"
                        onClick={() => toggleQuickStatus('scan_tidak_lengkap')}
                        className={cn(
                            'rounded-lg border bg-card p-3 text-left transition-colors hover:bg-muted/40',
                            form.status === 'scan_tidak_lengkap' &&
                                'ring-2 ring-yellow-500/50',
                        )}
                    >
                        <div className="text-xs text-yellow-700 dark:text-yellow-400">
                            Scan Tidak Lengkap
                        </div>
                        <div className="mt-1 text-2xl font-bold text-yellow-700 tabular-nums dark:text-yellow-400">
                            {summary.scan_tidak_lengkap}
                        </div>
                    </button>

                    <button
                        type="button"
                        onClick={() => toggleQuickStatus('cuti')}
                        className={cn(
                            'rounded-lg border bg-card p-3 text-left transition-colors hover:bg-muted/40',
                            form.status === 'cuti' && 'ring-2 ring-sky-500/50',
                        )}
                    >
                        <div className="flex items-center gap-1 text-xs text-sky-700 dark:text-sky-400">
                            <CalendarOff className="size-3.5" />
                            Cuti Disetujui
                        </div>
                        <div className="mt-1 text-2xl font-bold text-sky-700 tabular-nums dark:text-sky-400">
                            {summary.cuti}
                        </div>
                    </button>

                    <button
                        type="button"
                        onClick={() => toggleQuickStatus('alpha')}
                        className={cn(
                            'rounded-lg border bg-card p-3 text-left transition-colors hover:bg-muted/40',
                            form.status === 'alpha' && 'ring-2 ring-red-500/50',
                        )}
                    >
                        <div className="text-xs text-red-700 dark:text-red-400">
                            Alpha
                        </div>
                        <div className="mt-1 text-2xl font-bold text-red-700 tabular-nums dark:text-red-400">
                            {summary.alpha}
                        </div>
                    </button>
                </div>

                {/* Banner Peringatan Konflik Cuti */}
                {summary.konflik_cuti > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-orange-300 bg-orange-50 px-4 py-2.5 text-sm text-orange-900 dark:border-orange-900 dark:bg-orange-950/40 dark:text-orange-200">
                        <div className="flex items-center gap-2">
                            <AlertTriangle className="size-4 shrink-0" />
                            <span>
                                Ditemukan{' '}
                                <strong>
                                    {summary.konflik_cuti} konflik absensi &amp;
                                    cuti
                                </strong>{' '}
                                (karyawan tercatat scan masuk pada tanggal cuti
                                yang sudah disetujui).
                            </span>
                        </div>
                        <Button
                            type="button"
                            size="sm"
                            variant={form.konflik_cuti ? 'default' : 'outline'}
                            onClick={toggleQuickKonflik}
                        >
                            {form.konflik_cuti
                                ? 'Tampilkan Semua'
                                : 'Lihat Konflik Saja'}
                        </Button>
                    </div>
                )}

                {/* Filter Card */}
                <Card>
                    <CardContent className="pt-4">
                        <form
                            onSubmit={submitFilter}
                            className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <div className="grid gap-1.5">
                                <Label htmlFor="filter-search">
                                    Cari Nama / NPK / PIN
                                </Label>
                                <Input
                                    id="filter-search"
                                    placeholder="Ketik nama, K-001, atau PIN..."
                                    value={form.search}
                                    onChange={(e) =>
                                        setForm((prev) => ({
                                            ...prev,
                                            search: e.target.value,
                                        }))
                                    }
                                />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="filter-departemen">
                                    Departemen
                                </Label>
                                <NativeSelect
                                    id="filter-departemen"
                                    disabled={departemenTerkunciId !== null}
                                    value={form.departemen_id}
                                    onChange={(e) =>
                                        setForm((prev) => ({
                                            ...prev,
                                            departemen_id: e.target.value,
                                        }))
                                    }
                                >
                                    {departemenTerkunciId === null && (
                                        <option value="">
                                            Semua Departemen
                                        </option>
                                    )}
                                    {departemens.map((d) => (
                                        <option key={d.id} value={String(d.id)}>
                                            {d.nama_departemen}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="filter-status">
                                    Status Kehadiran
                                </Label>
                                <NativeSelect
                                    id="filter-status"
                                    value={form.status}
                                    onChange={(e) =>
                                        setForm((prev) => ({
                                            ...prev,
                                            status: e.target.value,
                                        }))
                                    }
                                >
                                    <option value="">Semua Status</option>
                                    {opsiStatus.map((s) => (
                                        <option key={s.value} value={s.value}>
                                            {s.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="filter-merek">
                                    Merek Mesin
                                </Label>
                                <NativeSelect
                                    id="filter-merek"
                                    value={form.merek_mesin}
                                    onChange={(e) =>
                                        setForm((prev) => ({
                                            ...prev,
                                            merek_mesin: e.target.value,
                                        }))
                                    }
                                >
                                    <option value="">Semua Merek</option>
                                    {opsiMerek.map((m) => (
                                        <option key={m.value} value={m.value}>
                                            {m.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="filter-dari">
                                    Dari Tanggal
                                </Label>
                                <Input
                                    id="filter-dari"
                                    type="date"
                                    value={form.dari}
                                    onChange={(e) =>
                                        setForm((prev) => ({
                                            ...prev,
                                            dari: e.target.value,
                                        }))
                                    }
                                />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="filter-sampai">
                                    Sampai Tanggal
                                </Label>
                                <Input
                                    id="filter-sampai"
                                    type="date"
                                    value={form.sampai}
                                    onChange={(e) =>
                                        setForm((prev) => ({
                                            ...prev,
                                            sampai: e.target.value,
                                        }))
                                    }
                                />
                            </div>

                            <div className="flex items-end gap-2 sm:col-span-2">
                                <Button type="submit" className="gap-1.5">
                                    <Filter className="size-4" />
                                    Terapkan Filter
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={resetFilter}
                                    className="gap-1.5"
                                >
                                    <RotateCcw className="size-4" />
                                    Reset
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {/* Tabs */}
                <div className="flex flex-wrap gap-2 border-b pb-2">
                    <Button
                        type="button"
                        size="sm"
                        variant={activeTab === 'harian' ? 'default' : 'ghost'}
                        onClick={() => setActiveTab('harian')}
                        className="gap-1.5"
                    >
                        <Fingerprint className="size-4" />
                        Data Harian ({absensis.total})
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant={activeTab === 'rekap' ? 'default' : 'ghost'}
                        onClick={() => setActiveTab('rekap')}
                        className="gap-1.5"
                    >
                        <Users className="size-4" />
                        Rekap Karyawan ({rekapKaryawan.length})
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant={activeTab === 'riwayat' ? 'default' : 'ghost'}
                        onClick={() => setActiveTab('riwayat')}
                        className="gap-1.5"
                    >
                        <History className="size-4" />
                        Riwayat Import ({riwayatImport.length})
                    </Button>
                </div>

                {/* TAB 1: DATA HARIAN */}
                {activeTab === 'harian' && (
                    <div className="space-y-4">
                        <Card>
                            <CardContent className="p-0">
                                {absensis.data.length === 0 ? (
                                    <div className="p-10 text-center text-sm text-muted-foreground">
                                        Belum ada data absensi untuk filter ini.
                                        {bisaKelola &&
                                            ' Klik tombol "Import Excel Mesin" di kanan atas untuk mengunggah file hasil export mesin sidik jari.'}
                                    </div>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-sm">
                                            <thead>
                                                <tr className="border-b bg-muted/40 text-xs text-muted-foreground">
                                                    <th className="px-4 py-3 font-medium">
                                                        Tanggal
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Karyawan
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Shift
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Masuk / Pulang
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Durasi
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Status &amp;
                                                        Rekonsiliasi
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Mesin
                                                    </th>
                                                    {bisaKelola && (
                                                        <th className="px-4 py-3 text-right font-medium">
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
                                                            row.konflik_cuti &&
                                                                'bg-orange-50/60 dark:bg-orange-950/20',
                                                        )}
                                                    >
                                                        <td className="px-4 py-3 whitespace-nowrap tabular-nums">
                                                            {formatDate(
                                                                row.tanggal,
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            <div className="font-medium">
                                                                {row.karyawan
                                                                    ?.nama ??
                                                                    '-'}
                                                            </div>
                                                            <div className="text-xs text-muted-foreground">
                                                                {
                                                                    row.karyawan
                                                                        ?.nip
                                                                }
                                                                {row.pin_mesin && (
                                                                    <>
                                                                        {' '}
                                                                        &middot;
                                                                        PIN{' '}
                                                                        {
                                                                            row.pin_mesin
                                                                        }
                                                                    </>
                                                                )}{' '}
                                                                &middot;{' '}
                                                                {row.karyawan
                                                                    ?.departemen
                                                                    ?.nama_departemen ??
                                                                    '-'}
                                                            </div>
                                                        </td>
                                                        <td className="px-4 py-3 text-xs whitespace-nowrap">
                                                            {row.shift ? (
                                                                <div>
                                                                    <div className="font-medium">
                                                                        {
                                                                            row
                                                                                .shift
                                                                                .nama_shift
                                                                        }
                                                                    </div>
                                                                    <div className="text-muted-foreground tabular-nums">
                                                                        {row.shift.jam_mulai.slice(
                                                                            0,
                                                                            5,
                                                                        )}{' '}
                                                                        –{' '}
                                                                        {row.shift.jam_selesai.slice(
                                                                            0,
                                                                            5,
                                                                        )}
                                                                    </div>
                                                                </div>
                                                            ) : (
                                                                <span className="text-muted-foreground">
                                                                    —
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap tabular-nums">
                                                            <div>
                                                                {formatJam(
                                                                    row.jam_masuk,
                                                                )}{' '}
                                                                –{' '}
                                                                {formatJam(
                                                                    row.jam_pulang,
                                                                )}
                                                            </div>
                                                            {row.log_scan &&
                                                                row.log_scan
                                                                    .length >
                                                                    2 && (
                                                                    <div className="text-[11px] text-muted-foreground">
                                                                        {
                                                                            row
                                                                                .log_scan
                                                                                .length
                                                                        }{' '}
                                                                        kali
                                                                        scan
                                                                    </div>
                                                                )}
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap tabular-nums">
                                                            {formatDurasi(
                                                                row.durasi_kerja_menit,
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            <div className="flex flex-wrap items-center gap-1.5">
                                                                <StatusAbsensiBadge
                                                                    status={
                                                                        row.status
                                                                    }
                                                                />
                                                                {row.menit_terlambat >
                                                                    0 && (
                                                                    <span className="text-xs text-amber-700 dark:text-amber-400">
                                                                        +
                                                                        {
                                                                            row.menit_terlambat
                                                                        }
                                                                        m telat
                                                                    </span>
                                                                )}
                                                                {row.menit_pulang_cepat >
                                                                    0 && (
                                                                    <span className="text-xs text-orange-700 dark:text-orange-400">
                                                                        -
                                                                        {
                                                                            row.menit_pulang_cepat
                                                                        }
                                                                        m plg
                                                                        cepat
                                                                    </span>
                                                                )}
                                                                {row.konflik_cuti && (
                                                                    <Badge className="border-orange-300 bg-orange-100 text-orange-800 dark:border-orange-800 dark:bg-orange-950 dark:text-orange-300">
                                                                        Konflik
                                                                        Cuti
                                                                    </Badge>
                                                                )}
                                                            </div>
                                                            {(row.keterangan ||
                                                                row.pengajuan_cuti) && (
                                                                <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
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
                                                                            Detail
                                                                            Cuti
                                                                        </Link>
                                                                    )}
                                                                </div>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3 text-xs whitespace-nowrap text-muted-foreground">
                                                            {LABEL_MEREK[
                                                                row.merek_mesin
                                                            ] ??
                                                                row.merek_mesin}
                                                        </td>
                                                        {bisaKelola && (
                                                            <td className="px-4 py-3 text-right whitespace-nowrap">
                                                                {row.status ===
                                                                    'alpha' &&
                                                                    !row.pengajuan_cuti && (
                                                                        <Button
                                                                            size="sm"
                                                                            variant="outline"
                                                                            className="h-7 gap-1 text-xs"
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
                                                                                Catat
                                                                                Cuti
                                                                            </Link>
                                                                        </Button>
                                                                    )}
                                                            </td>
                                                        )}
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Pagination
                            links={absensis.links}
                            perPage={absensis.per_page}
                        />
                    </div>
                )}

                {/* TAB 2: REKAP KARYAWAN */}
                {activeTab === 'rekap' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Ringkasan Kehadiran per Karyawan
                            </CardTitle>
                            <CardDescription>
                                Agregasi berdasarkan filter periode, departemen,
                                dan merek mesin yang sedang aktif.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="p-0">
                            {rekapKaryawan.length === 0 ? (
                                <p className="p-8 text-center text-sm text-muted-foreground">
                                    Belum ada data rekap untuk filter ini.
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-sm">
                                        <thead>
                                            <tr className="border-b bg-muted/40 text-xs text-muted-foreground">
                                                <th className="px-4 py-3 font-medium">
                                                    Karyawan
                                                </th>
                                                <th className="px-4 py-3 font-medium">
                                                    Departemen
                                                </th>
                                                <th className="px-4 py-3 text-right font-medium">
                                                    Hadir
                                                </th>
                                                <th className="px-4 py-3 text-right font-medium">
                                                    Terlambat
                                                </th>
                                                <th className="px-4 py-3 text-right font-medium">
                                                    Plg. Cepat
                                                </th>
                                                <th className="px-4 py-3 text-right font-medium">
                                                    Scan Kurang
                                                </th>
                                                <th className="px-4 py-3 text-right font-medium">
                                                    Cuti
                                                </th>
                                                <th className="px-4 py-3 text-right font-medium">
                                                    Alpha
                                                </th>
                                                <th className="px-4 py-3 text-right font-medium">
                                                    Total Jam Kerja
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {rekapKaryawan.map((r) => (
                                                <tr key={r.karyawan_id}>
                                                    <td className="px-4 py-3">
                                                        <div className="font-medium">
                                                            {r.nama}
                                                        </div>
                                                        <div className="text-xs text-muted-foreground">
                                                            {r.nip}
                                                            {r.pin_absensi &&
                                                                ` · PIN ${r.pin_absensi}`}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3 text-muted-foreground">
                                                        {r.departemen}
                                                    </td>
                                                    <td className="px-4 py-3 text-right font-medium text-emerald-700 tabular-nums dark:text-emerald-400">
                                                        {r.hadir}
                                                    </td>
                                                    <td className="px-4 py-3 text-right tabular-nums">
                                                        {r.terlambat > 0 ? (
                                                            <span className="text-amber-700 dark:text-amber-400">
                                                                {r.terlambat}x (
                                                                {
                                                                    r.total_menit_terlambat
                                                                }
                                                                m)
                                                            </span>
                                                        ) : (
                                                            '0'
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3 text-right tabular-nums">
                                                        {r.pulang_cepat}
                                                    </td>
                                                    <td className="px-4 py-3 text-right tabular-nums">
                                                        {r.scan_tidak_lengkap}
                                                    </td>
                                                    <td className="px-4 py-3 text-right text-sky-700 tabular-nums dark:text-sky-400">
                                                        {r.cuti}
                                                    </td>
                                                    <td className="px-4 py-3 text-right font-medium text-red-700 tabular-nums dark:text-red-400">
                                                        {r.alpha}
                                                    </td>
                                                    <td className="px-4 py-3 text-right tabular-nums">
                                                        {formatDurasi(
                                                            r.total_menit_kerja,
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* TAB 3: RIWAYAT IMPORT & MEMORI PEMETAAN */}
                {activeTab === 'riwayat' && (
                    <div className="space-y-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Riwayat Batch Import Excel
                                </CardTitle>
                                <CardDescription>
                                    Catatan file mesin absensi yang pernah
                                    diimpor ke sistem.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="p-0">
                                {riwayatImport.length === 0 ? (
                                    <p className="p-8 text-center text-sm text-muted-foreground">
                                        Belum ada riwayat import.
                                    </p>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-sm">
                                            <thead>
                                                <tr className="border-b bg-muted/40 text-xs text-muted-foreground">
                                                    <th className="px-4 py-3 font-medium">
                                                        Waktu Import
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        File &amp; Catatan
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Merek / Format
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Periode
                                                    </th>
                                                    <th className="px-4 py-3 text-right font-medium">
                                                        Tersimpan
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Diimpor Oleh
                                                    </th>
                                                    {bisaKelola && (
                                                        <th className="px-4 py-3 text-right font-medium">
                                                            Aksi
                                                        </th>
                                                    )}
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {riwayatImport.map((batch) => (
                                                    <tr key={batch.id}>
                                                        <td className="px-4 py-3 text-xs whitespace-nowrap text-muted-foreground tabular-nums">
                                                            {formatDateTime(
                                                                batch.created_at,
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            <div className="font-medium">
                                                                {
                                                                    batch.nama_file
                                                                }
                                                            </div>
                                                            {batch.catatan && (
                                                                <div className="text-xs text-muted-foreground">
                                                                    {
                                                                        batch.catatan
                                                                    }
                                                                </div>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <div className="flex items-center gap-1.5">
                                                                <Badge variant="secondary">
                                                                    {LABEL_MEREK[
                                                                        batch
                                                                            .merek_mesin
                                                                    ] ??
                                                                        batch.merek_mesin}
                                                                </Badge>
                                                                <span className="text-xs text-muted-foreground">
                                                                    {LABEL_FORMAT[
                                                                        batch
                                                                            .format_laporan
                                                                    ] ??
                                                                        batch.format_laporan}
                                                                </span>
                                                            </div>
                                                        </td>
                                                        <td className="px-4 py-3 text-xs whitespace-nowrap tabular-nums">
                                                            {batch.periode_mulai &&
                                                            batch.periode_selesai
                                                                ? `${formatDate(batch.periode_mulai)} – ${formatDate(batch.periode_selesai)}`
                                                                : '—'}
                                                        </td>
                                                        <td className="px-4 py-3 text-right whitespace-nowrap tabular-nums">
                                                            <span className="font-medium text-emerald-700 dark:text-emerald-400">
                                                                {
                                                                    batch.jumlah_tersimpan
                                                                }
                                                            </span>
                                                            {(batch.jumlah_tidak_cocok >
                                                                0 ||
                                                                batch.jumlah_gagal >
                                                                    0) && (
                                                                <div className="text-[11px] text-muted-foreground">
                                                                    {batch.jumlah_tidak_cocok >
                                                                        0 &&
                                                                        `${batch.jumlah_tidak_cocok} tdk cocok`}
                                                                    {batch.jumlah_tidak_cocok >
                                                                        0 &&
                                                                        batch.jumlah_gagal >
                                                                            0 &&
                                                                        ' · '}
                                                                    {batch.jumlah_gagal >
                                                                        0 &&
                                                                        `${batch.jumlah_gagal} gagal`}
                                                                </div>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3 text-xs whitespace-nowrap text-muted-foreground">
                                                            {batch.diimpor_oleh
                                                                ?.name ?? '—'}
                                                        </td>
                                                        {bisaKelola && (
                                                            <td className="px-4 py-3 text-right whitespace-nowrap">
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    className="h-7 gap-1 text-xs text-destructive hover:bg-destructive/10 hover:text-destructive"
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
                            </CardContent>
                        </Card>

                        {bisaKelola && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Memori Pemetaan Nama / PIN Mesin
                                    </CardTitle>
                                    <CardDescription>
                                        Pasangan nama singkat atau PIN di mesin
                                        yang pernah Anda konfirmasi agar
                                        otomatis cocok pada import berikutnya.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="p-0">
                                    {pemetaanTersimpan.length === 0 ? (
                                        <p className="p-6 text-center text-sm text-muted-foreground">
                                            Belum ada memori pemetaan manual
                                            yang tersimpan.
                                        </p>
                                    ) : (
                                        <div className="overflow-x-auto">
                                            <table className="w-full text-left text-sm">
                                                <thead>
                                                    <tr className="border-b bg-muted/40 text-xs text-muted-foreground">
                                                        <th className="px-4 py-2.5 font-medium">
                                                            PIN di Mesin
                                                        </th>
                                                        <th className="px-4 py-2.5 font-medium">
                                                            Nama di Mesin
                                                        </th>
                                                        <th className="px-4 py-2.5 font-medium">
                                                            Karyawan di Website
                                                        </th>
                                                        <th className="px-4 py-2.5 text-right font-medium">
                                                            Aksi
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y">
                                                    {pemetaanTersimpan.map(
                                                        (p) => (
                                                            <tr key={p.id}>
                                                                <td className="px-4 py-2.5 font-mono text-xs">
                                                                    {p.pin_mesin ??
                                                                        '—'}
                                                                </td>
                                                                <td className="px-4 py-2.5">
                                                                    {p.nama_di_mesin ??
                                                                        '—'}
                                                                </td>
                                                                <td className="px-4 py-2.5">
                                                                    <span className="font-medium">
                                                                        {p
                                                                            .karyawan
                                                                            ?.nama ??
                                                                            '-'}
                                                                    </span>{' '}
                                                                    <span className="text-xs text-muted-foreground">
                                                                        (
                                                                        {
                                                                            p
                                                                                .karyawan
                                                                                ?.nip
                                                                        }
                                                                        )
                                                                    </span>
                                                                </td>
                                                                <td className="px-4 py-2.5 text-right">
                                                                    <Button
                                                                        size="sm"
                                                                        variant="ghost"
                                                                        className="h-7 text-xs text-destructive hover:bg-destructive/10 hover:text-destructive"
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
                                                        ),
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                    </div>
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
