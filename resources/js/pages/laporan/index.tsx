import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    BarChart3,
    Calculator,
    CheckCircle2,
    Clock,
    Download,
    Eye,
    FileText,
    Filter,
    Info,
    Printer,
    RotateCcw,
    UserCheck,
    Utensils,
} from 'lucide-react';
import { useState } from 'react';
import PengajuanCutiController from '@/actions/App/Http/Controllers/Cuti/PengajuanCutiController';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import { TahapApprovalProgress } from '@/components/tahap-approval-progress';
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
import { formatDate } from '@/lib/format';
import { formatPoinTul } from '@/lib/lembur';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as laporanIndex } from '@/routes/laporan';
import {
    excel as exportExcel,
    pdf as exportPdf,
} from '@/routes/laporan/export';
import type {
    Departemen,
    JenisCuti,
    Karyawan,
    Paginated,
    PengajuanCuti,
} from '@/types';

type CutiSummary = {
    total: number;
    pending: number;
    non_pending: number;
    disetujui: number;
    ditolak: number;
    pending_per_level: {
        1: number;
        2: number;
        3: number;
    };
};

type LemburSummary = {
    karyawan_id: number;
    nama: string;
    departemen: string;
    total_jam_lembur: number;
    total_poin_tul: number;
    jam_hari_kerja: number;
    poin_tul_hari_kerja: number;
    jam_hari_libur: number;
    poin_tul_hari_libur: number;
    jumlah_hari_lembur: number;
    jumlah_berhak_makan: number;
    melebihi_batas_harian: boolean;
    melebihi_batas_mingguan: boolean;
};

type FilterForm = {
    departemen_id: string;
    karyawan_id: string;
    jenis_cuti_id: string;
    status: string;
    approval_level: string;
    dari: string;
    sampai: string;
};

type PageProps = {
    pengajuans: Paginated<PengajuanCuti>;
    cutiSummary: CutiSummary;
    lemburSummary: LemburSummary[];
    departemens: Departemen[];
    karyawans: Pick<Karyawan, 'id' | 'nama'>[];
    jenisCutis: Pick<JenisCuti, 'id' | 'nama_jenis'>[];
    filters: {
        departemen_id: number | null;
        karyawan_id: number | null;
        jenis_cuti_id: number | null;
        status: string | null;
        approval_level: number | null;
        dari: string | null;
        sampai: string | null;
    };
};

type ActiveTab = 'cuti' | 'lembur';

const EMPTY_FORM: FilterForm = {
    departemen_id: '',
    karyawan_id: '',
    jenis_cuti_id: '',
    status: '',
    approval_level: '',
    dari: '',
    sampai: '',
};

const PENDING_LEVELS: { level: 1 | 2 | 3; label: string }[] = [
    { level: 1, label: 'Kepala Bagian' },
    { level: 2, label: 'HRD' },
    { level: 3, label: 'Manager' },
];

function buildQueryParams(form: FilterForm): Record<string, string> {
    const query: Record<string, string> = {};

    for (const [key, value] of Object.entries(form)) {
        if (value !== '') {
            query[key] = value;
        }
    }

    return query;
}

export default function LaporanIndex() {
    const {
        pengajuans,
        cutiSummary,
        lemburSummary,
        departemens,
        karyawans,
        jenisCutis,
        filters,
    } = usePage<PageProps>().props;

    const [activeTab, setActiveTab] = useState<ActiveTab>('cuti');
    const [showAturanLembur, setShowAturanLembur] = useState(false);

    const [form, setForm] = useState<FilterForm>({
        departemen_id: filters.departemen_id
            ? String(filters.departemen_id)
            : '',
        karyawan_id: filters.karyawan_id ? String(filters.karyawan_id) : '',
        jenis_cuti_id: filters.jenis_cuti_id
            ? String(filters.jenis_cuti_id)
            : '',
        status: filters.status ?? '',
        approval_level: filters.approval_level
            ? String(filters.approval_level)
            : '',
        dari: filters.dari ?? '',
        sampai: filters.sampai ?? '',
    });

    const hasActiveFilter = Object.values(form).some((value) => value !== '');
    const exportQuery = buildQueryParams(form);

    const visitWithForm = (nextForm: FilterForm) => {
        setForm(nextForm);
        router.get(laporanIndex.url(), buildQueryParams(nextForm), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const applyFilter = (e: React.FormEvent) => {
        e.preventDefault();
        visitWithForm(form);
    };

    const resetFilter = () => {
        visitWithForm(EMPTY_FORM);
    };

    const selectQuickStatus = (nextStatus: string) => {
        const nextForm: FilterForm = {
            ...form,
            status: nextStatus,
            approval_level:
                nextStatus === '' || nextStatus === 'pending'
                    ? form.approval_level
                    : '',
        };

        if (nextStatus === '') {
            nextForm.approval_level = '';
        }

        visitWithForm(nextForm);
    };

    const toggleQuickLevel = (level: 1 | 2 | 3) => {
        const levelStr = String(level);
        const isSame = form.approval_level === levelStr;

        visitWithForm({
            ...form,
            status: isSame ? form.status : 'pending',
            approval_level: isSame ? '' : levelStr,
        });
    };

    return (
        <>
            <Head title="Laporan Cuti & Lembur" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="flex items-center gap-2 text-xl font-semibold tracking-tight">
                            <BarChart3 className="size-5 text-primary" />
                            Laporan Cuti &amp; Lembur
                        </h1>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            Pantau status pengajuan cuti, progres tahap
                            approval, serta rekap lembur &amp; poin TUL.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button asChild variant="outline" size="sm">
                            <a
                                href={exportExcel.url({ query: exportQuery })}
                                className="gap-1.5"
                            >
                                <Download className="size-4" />
                                Export Excel
                            </a>
                        </Button>
                        <Button asChild variant="outline" size="sm">
                            <a
                                href={exportPdf.url({ query: exportQuery })}
                                className="gap-1.5"
                            >
                                <Download className="size-4" />
                                Export PDF
                            </a>
                        </Button>
                    </div>
                </div>

                {/* Tab Switcher */}
                <div className="flex flex-wrap items-center justify-between gap-3 border-b pb-3">
                    <div
                        role="tablist"
                        aria-label="Bagian Laporan"
                        className="inline-flex rounded-lg bg-muted p-1"
                    >
                        <button
                            type="button"
                            role="tab"
                            aria-selected={activeTab === 'cuti'}
                            onClick={() => setActiveTab('cuti')}
                            className={cn(
                                'inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium transition-all',
                                activeTab === 'cuti'
                                    ? 'bg-background text-foreground shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <FileText className="size-4" />
                            Laporan Cuti
                            <Badge
                                variant={
                                    activeTab === 'cuti'
                                        ? 'secondary'
                                        : 'outline'
                                }
                                className="h-5 px-1.5 text-[11px]"
                            >
                                {pengajuans.total}
                            </Badge>
                        </button>
                        <button
                            type="button"
                            role="tab"
                            aria-selected={activeTab === 'lembur'}
                            onClick={() => setActiveTab('lembur')}
                            className={cn(
                                'inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium transition-all',
                                activeTab === 'lembur'
                                    ? 'bg-background text-foreground shadow-xs'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <Calculator className="size-4" />
                            Ringkasan Lembur &amp; TUL
                            <Badge
                                variant={
                                    activeTab === 'lembur'
                                        ? 'secondary'
                                        : 'outline'
                                }
                                className="h-5 px-1.5 text-[11px]"
                            >
                                {lemburSummary.length}
                            </Badge>
                        </button>
                    </div>
                </div>

                {/* Filter Card */}
                <Card className="py-4">
                    <CardContent className="px-4">
                        <form onSubmit={applyFilter} className="space-y-3">
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div className="grid gap-1.5">
                                    <Label
                                        htmlFor="departemen_id"
                                        className="text-xs"
                                    >
                                        Departemen
                                    </Label>
                                    <NativeSelect
                                        id="departemen_id"
                                        value={form.departemen_id}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                departemen_id: e.target.value,
                                            })
                                        }
                                    >
                                        <option value="">
                                            Semua Departemen
                                        </option>
                                        {departemens.map((d) => (
                                            <option key={d.id} value={d.id}>
                                                {d.nama_departemen}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>

                                <div className="grid gap-1.5">
                                    <Label
                                        htmlFor="karyawan_id"
                                        className="text-xs"
                                    >
                                        Karyawan
                                    </Label>
                                    <NativeSelect
                                        id="karyawan_id"
                                        value={form.karyawan_id}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                karyawan_id: e.target.value,
                                            })
                                        }
                                    >
                                        <option value="">Semua Karyawan</option>
                                        {karyawans.map((k) => (
                                            <option key={k.id} value={k.id}>
                                                {k.nama}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="dari" className="text-xs">
                                        Dari Tanggal
                                    </Label>
                                    <Input
                                        id="dari"
                                        type="date"
                                        value={form.dari}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                dari: e.target.value,
                                            })
                                        }
                                    />
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="sampai" className="text-xs">
                                        Sampai Tanggal
                                    </Label>
                                    <Input
                                        id="sampai"
                                        type="date"
                                        value={form.sampai}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                sampai: e.target.value,
                                            })
                                        }
                                    />
                                </div>
                            </div>

                            {activeTab === 'cuti' && (
                                <div className="grid grid-cols-1 items-end gap-3 border-t pt-3 sm:grid-cols-2 lg:grid-cols-4">
                                    <div className="grid gap-1.5">
                                        <Label
                                            htmlFor="jenis_cuti_id"
                                            className="text-xs"
                                        >
                                            Jenis Cuti
                                        </Label>
                                        <NativeSelect
                                            id="jenis_cuti_id"
                                            value={form.jenis_cuti_id}
                                            onChange={(e) =>
                                                setForm({
                                                    ...form,
                                                    jenis_cuti_id:
                                                        e.target.value,
                                                })
                                            }
                                        >
                                            <option value="">
                                                Semua Jenis Cuti
                                            </option>
                                            {jenisCutis.map((j) => (
                                                <option key={j.id} value={j.id}>
                                                    {j.nama_jenis}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label
                                            htmlFor="status"
                                            className="text-xs"
                                        >
                                            Status Pengajuan
                                        </Label>
                                        <NativeSelect
                                            id="status"
                                            value={form.status}
                                            onChange={(e) => {
                                                const nextStatus =
                                                    e.target.value;
                                                setForm({
                                                    ...form,
                                                    status: nextStatus,
                                                    approval_level:
                                                        nextStatus === '' ||
                                                        nextStatus === 'pending'
                                                            ? form.approval_level
                                                            : '',
                                                });
                                            }}
                                        >
                                            <option value="">
                                                Semua Status
                                            </option>
                                            <option value="pending">
                                                Masih Pending (Menunggu
                                                Approval)
                                            </option>
                                            <option value="non_pending">
                                                Tidak Pending (Sudah Diproses)
                                            </option>
                                            <option value="disetujui">
                                                Disetujui
                                            </option>
                                            <option value="ditolak">
                                                Ditolak
                                            </option>
                                            <option value="dibatalkan">
                                                Dibatalkan
                                            </option>
                                            <option value="ditampung">
                                                Ditampung
                                            </option>
                                        </NativeSelect>
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label
                                            htmlFor="approval_level"
                                            className="text-xs"
                                        >
                                            Tahap Approval (Menunggu)
                                        </Label>
                                        <NativeSelect
                                            id="approval_level"
                                            value={form.approval_level}
                                            onChange={(e) => {
                                                const nextLevel =
                                                    e.target.value;
                                                setForm({
                                                    ...form,
                                                    approval_level: nextLevel,
                                                    status:
                                                        nextLevel !== ''
                                                            ? 'pending'
                                                            : form.status,
                                                });
                                            }}
                                        >
                                            <option value="">
                                                Semua Tahap
                                            </option>
                                            <option value="1">
                                                Menunggu Kepala Bagian
                                            </option>
                                            <option value="2">
                                                Menunggu HRD
                                            </option>
                                            <option value="3">
                                                Menunggu Manager
                                            </option>
                                        </NativeSelect>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2 lg:justify-end">
                                        <Button
                                            type="submit"
                                            className="gap-1.5"
                                        >
                                            <Filter className="size-3.5" />
                                            Terapkan
                                        </Button>
                                        {hasActiveFilter && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                onClick={resetFilter}
                                                className="gap-1.5"
                                            >
                                                <RotateCcw className="size-3.5" />
                                                Reset
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            )}

                            {activeTab === 'lembur' && (
                                <div className="flex flex-wrap items-center justify-end gap-2 border-t pt-3">
                                    <Button type="submit" className="gap-1.5">
                                        <Filter className="size-3.5" />
                                        Terapkan
                                    </Button>
                                    {hasActiveFilter && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={resetFilter}
                                            className="gap-1.5"
                                        >
                                            <RotateCcw className="size-3.5" />
                                            Reset
                                        </Button>
                                    )}
                                </div>
                            )}
                        </form>
                    </CardContent>
                </Card>

                {/* TAB 1: LAPORAN CUTI */}
                {activeTab === 'cuti' && (
                    <div className="space-y-4">
                        {/* Summary KPI Strip */}
                        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                            <button
                                type="button"
                                onClick={() => selectQuickStatus('')}
                                className={cn(
                                    'rounded-xl border bg-card p-3.5 text-left transition-colors hover:bg-accent/50',
                                    form.status === '' &&
                                        form.approval_level === '' &&
                                        'border-primary ring-1 ring-primary/30',
                                )}
                            >
                                <div className="text-xs font-medium text-muted-foreground">
                                    Total Pengajuan
                                </div>
                                <div className="mt-1 text-2xl font-bold tabular-nums">
                                    {cutiSummary.total}
                                </div>
                            </button>

                            <button
                                type="button"
                                onClick={() => selectQuickStatus('pending')}
                                className={cn(
                                    'rounded-xl border bg-card p-3.5 text-left transition-colors hover:bg-amber-50/60 dark:hover:bg-amber-950/20',
                                    form.status === 'pending' &&
                                        form.approval_level === '' &&
                                        'border-amber-500 ring-1 ring-amber-500/30',
                                )}
                            >
                                <div className="flex items-center justify-between text-xs font-medium text-amber-700 dark:text-amber-300">
                                    <span>Menunggu Approval</span>
                                    <Clock className="size-3.5" />
                                </div>
                                <div className="mt-1 text-2xl font-bold text-amber-700 tabular-nums dark:text-amber-300">
                                    {cutiSummary.pending}
                                </div>
                            </button>

                            <button
                                type="button"
                                onClick={() => selectQuickStatus('disetujui')}
                                className={cn(
                                    'rounded-xl border bg-card p-3.5 text-left transition-colors hover:bg-emerald-50/60 dark:hover:bg-emerald-950/20',
                                    form.status === 'disetujui' &&
                                        'border-emerald-500 ring-1 ring-emerald-500/30',
                                )}
                            >
                                <div className="flex items-center justify-between text-xs font-medium text-emerald-700 dark:text-emerald-300">
                                    <span>Disetujui</span>
                                    <CheckCircle2 className="size-3.5" />
                                </div>
                                <div className="mt-1 text-2xl font-bold text-emerald-700 tabular-nums dark:text-emerald-300">
                                    {cutiSummary.disetujui}
                                </div>
                            </button>

                            <button
                                type="button"
                                onClick={() => selectQuickStatus('non_pending')}
                                className={cn(
                                    'rounded-xl border bg-card p-3.5 text-left transition-colors hover:bg-accent/50',
                                    form.status === 'non_pending' &&
                                        'border-primary ring-1 ring-primary/30',
                                )}
                            >
                                <div className="flex items-center justify-between text-xs font-medium text-muted-foreground">
                                    <span>Tidak Pending</span>
                                    {cutiSummary.ditolak > 0 && (
                                        <span className="text-[11px] text-red-600 dark:text-red-400">
                                            {cutiSummary.ditolak} ditolak
                                        </span>
                                    )}
                                </div>
                                <div className="mt-1 text-2xl font-bold tabular-nums">
                                    {cutiSummary.non_pending}
                                </div>
                            </button>
                        </div>

                        {/* Antrean Perlu Dicek per Tahap */}
                        {cutiSummary.pending > 0 && (
                            <div className="flex flex-wrap items-center gap-2 rounded-lg border border-amber-200 bg-amber-50/70 px-3.5 py-2.5 text-xs dark:border-amber-900/70 dark:bg-amber-950/30">
                                <span className="inline-flex items-center gap-1.5 font-semibold text-amber-900 dark:text-amber-200">
                                    <UserCheck className="size-4" />
                                    Antrean perlu dicek:
                                </span>
                                {PENDING_LEVELS.map(({ level, label }) => {
                                    const count =
                                        cutiSummary.pending_per_level[level];
                                    const isActive =
                                        form.approval_level === String(level);

                                    return (
                                        <button
                                            key={level}
                                            type="button"
                                            onClick={() =>
                                                toggleQuickLevel(level)
                                            }
                                            className={cn(
                                                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 font-medium transition-colors',
                                                isActive
                                                    ? 'border-amber-600 bg-amber-600 text-white dark:border-amber-500 dark:bg-amber-500 dark:text-amber-950'
                                                    : 'border-amber-300 bg-background text-amber-900 hover:bg-amber-100 dark:border-amber-800 dark:bg-background/80 dark:text-amber-200 dark:hover:bg-amber-950',
                                            )}
                                        >
                                            <span>{label}</span>
                                            <span
                                                className={cn(
                                                    'rounded-full px-1.5 py-0.2 text-[11px] font-bold tabular-nums',
                                                    isActive
                                                        ? 'bg-white/20 text-white dark:bg-black/20 dark:text-amber-950'
                                                        : 'bg-amber-100 text-amber-900 dark:bg-amber-900/60 dark:text-amber-200',
                                                )}
                                            >
                                                {count}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        )}

                        {/* Tabel Data Pengajuan Cuti */}
                        <Card className="gap-0 overflow-hidden py-0">
                            <CardContent className="p-0">
                                {pengajuans.data.length === 0 ? (
                                    <div className="flex flex-col items-center justify-center gap-2 px-4 py-12 text-center">
                                        <FileText className="size-8 text-muted-foreground/50" />
                                        <p className="text-sm font-medium text-muted-foreground">
                                            Tidak ada data pengajuan cuti pada
                                            filter ini.
                                        </p>
                                        {hasActiveFilter && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={resetFilter}
                                            >
                                                Reset Filter
                                            </Button>
                                        )}
                                    </div>
                                ) : (
                                    <>
                                        {/* Desktop Table */}
                                        <div className="hidden overflow-x-auto md:block">
                                            <table className="w-full text-left text-sm">
                                                <thead className="border-b bg-muted/40 text-xs font-semibold text-muted-foreground uppercase">
                                                    <tr>
                                                        <th className="px-4 py-3">
                                                            Karyawan
                                                        </th>
                                                        <th className="px-4 py-3">
                                                            Cuti &amp; Tanggal
                                                        </th>
                                                        <th className="px-4 py-3">
                                                            Alasan
                                                        </th>
                                                        <th className="px-4 py-3">
                                                            Status &amp; Tahap
                                                            Approval
                                                        </th>
                                                        <th className="px-4 py-3 text-right">
                                                            Aksi
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y">
                                                    {pengajuans.data.map(
                                                        (pengajuan) => (
                                                            <tr
                                                                key={
                                                                    pengajuan.id
                                                                }
                                                                className="align-top transition-colors hover:bg-muted/30"
                                                            >
                                                                <td className="px-4 py-3.5 whitespace-nowrap">
                                                                    <div className="font-medium text-foreground">
                                                                        {
                                                                            pengajuan
                                                                                .karyawan
                                                                                ?.nama
                                                                        }
                                                                    </div>
                                                                    <div className="text-xs text-muted-foreground">
                                                                        {
                                                                            pengajuan
                                                                                .karyawan
                                                                                ?.departemen
                                                                                ?.nama_departemen
                                                                        }
                                                                    </div>
                                                                    <div className="mt-0.5 text-[11px] text-muted-foreground/80">
                                                                        Diajukan{' '}
                                                                        {formatDate(
                                                                            pengajuan.tanggal_pengajuan,
                                                                        )}
                                                                    </div>
                                                                </td>

                                                                <td className="px-4 py-3.5 whitespace-nowrap">
                                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                                        <span className="font-medium">
                                                                            {
                                                                                pengajuan
                                                                                    .jenis_cuti
                                                                                    ?.nama_jenis
                                                                            }
                                                                        </span>
                                                                        {pengajuan.is_mendadak && (
                                                                            <Badge
                                                                                variant="outline"
                                                                                className="h-5 border-amber-200 bg-amber-100 px-1.5 text-[10px] text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300"
                                                                            >
                                                                                Mendadak
                                                                            </Badge>
                                                                        )}
                                                                    </div>
                                                                    <div className="mt-0.5 text-xs text-muted-foreground">
                                                                        {formatDate(
                                                                            pengajuan.tanggal_mulai,
                                                                        )}{' '}
                                                                        &ndash;{' '}
                                                                        {formatDate(
                                                                            pengajuan.tanggal_selesai,
                                                                        )}
                                                                    </div>
                                                                    <div className="mt-0.5 text-xs font-medium text-foreground/80">
                                                                        {
                                                                            pengajuan.jumlah_hari
                                                                        }{' '}
                                                                        hari
                                                                    </div>
                                                                </td>

                                                                <td className="max-w-xs px-4 py-3.5">
                                                                    {pengajuan.alasan_cuti && (
                                                                        <div className="mb-0.5 text-xs font-medium text-foreground">
                                                                            {
                                                                                pengajuan
                                                                                    .alasan_cuti
                                                                                    .nama_alasan
                                                                            }
                                                                        </div>
                                                                    )}
                                                                    <p className="text-xs break-words whitespace-pre-line text-muted-foreground">
                                                                        {
                                                                            pengajuan.alasan
                                                                        }
                                                                    </p>
                                                                    {pengajuan.is_mendadak &&
                                                                        pengajuan.alasan_mendadak && (
                                                                            <div className="mt-1.5 rounded border border-amber-200 bg-amber-50/80 px-2 py-1 text-[11px] text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                                                                                <span className="font-semibold">
                                                                                    Mendadak:{' '}
                                                                                </span>
                                                                                {
                                                                                    pengajuan.alasan_mendadak
                                                                                }
                                                                            </div>
                                                                        )}
                                                                </td>

                                                                <td className="px-4 py-3.5">
                                                                    <div className="space-y-2">
                                                                        <StatusBadge
                                                                            status={
                                                                                pengajuan.status
                                                                            }
                                                                        />
                                                                        <TahapApprovalProgress
                                                                            pengajuan={
                                                                                pengajuan
                                                                            }
                                                                        />
                                                                    </div>
                                                                </td>

                                                                <td className="px-4 py-3.5 text-right whitespace-nowrap">
                                                                    <div className="inline-flex items-center gap-1.5">
                                                                        <Button
                                                                            asChild
                                                                            variant="ghost"
                                                                            size="sm"
                                                                            className="h-7 gap-1 px-2 text-xs"
                                                                        >
                                                                            <Link
                                                                                href={PengajuanCutiController.show.url(
                                                                                    pengajuan.id,
                                                                                )}
                                                                            >
                                                                                <Eye className="size-3.5" />
                                                                                Detail
                                                                            </Link>
                                                                        </Button>
                                                                        {pengajuan.status ===
                                                                            'disetujui' && (
                                                                            <Button
                                                                                asChild
                                                                                variant="outline"
                                                                                size="sm"
                                                                                className="h-7 gap-1 px-2 text-xs"
                                                                            >
                                                                                <a
                                                                                    href={PengajuanCutiController.surat.url(
                                                                                        pengajuan.id,
                                                                                    )}
                                                                                    target="_blank"
                                                                                    rel="noopener noreferrer"
                                                                                >
                                                                                    <Printer className="size-3.5" />
                                                                                    Surat
                                                                                </a>
                                                                            </Button>
                                                                        )}
                                                                    </div>
                                                                </td>
                                                            </tr>
                                                        ),
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>

                                        {/* Mobile Card List */}
                                        <div className="divide-y md:hidden">
                                            {pengajuans.data.map(
                                                (pengajuan) => (
                                                    <div
                                                        key={pengajuan.id}
                                                        className="space-y-2.5 p-4 text-sm"
                                                    >
                                                        <div className="flex items-start justify-between gap-2">
                                                            <div className="min-w-0">
                                                                <div className="font-medium">
                                                                    {
                                                                        pengajuan
                                                                            .karyawan
                                                                            ?.nama
                                                                    }
                                                                </div>
                                                                <div className="text-xs text-muted-foreground">
                                                                    {
                                                                        pengajuan
                                                                            .karyawan
                                                                            ?.departemen
                                                                            ?.nama_departemen
                                                                    }{' '}
                                                                    &middot;{' '}
                                                                    {
                                                                        pengajuan
                                                                            .jenis_cuti
                                                                            ?.nama_jenis
                                                                    }
                                                                </div>
                                                            </div>
                                                            <div className="flex shrink-0 items-center gap-1.5">
                                                                {pengajuan.is_mendadak && (
                                                                    <Badge
                                                                        variant="outline"
                                                                        className="border-amber-200 bg-amber-100 text-[10px] text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300"
                                                                    >
                                                                        Mendadak
                                                                    </Badge>
                                                                )}
                                                                <StatusBadge
                                                                    status={
                                                                        pengajuan.status
                                                                    }
                                                                />
                                                            </div>
                                                        </div>

                                                        <div className="text-xs text-muted-foreground">
                                                            {formatDate(
                                                                pengajuan.tanggal_mulai,
                                                            )}{' '}
                                                            &ndash;{' '}
                                                            {formatDate(
                                                                pengajuan.tanggal_selesai,
                                                            )}{' '}
                                                            (
                                                            <span className="font-medium text-foreground">
                                                                {
                                                                    pengajuan.jumlah_hari
                                                                }{' '}
                                                                hari
                                                            </span>
                                                            )
                                                        </div>

                                                        <div className="rounded-md bg-muted/40 px-2.5 py-2 text-xs">
                                                            {pengajuan.alasan_cuti && (
                                                                <div className="font-medium text-foreground">
                                                                    {
                                                                        pengajuan
                                                                            .alasan_cuti
                                                                            .nama_alasan
                                                                    }
                                                                </div>
                                                            )}
                                                            <p className="break-words whitespace-pre-line text-muted-foreground">
                                                                {
                                                                    pengajuan.alasan
                                                                }
                                                            </p>
                                                            {pengajuan.is_mendadak &&
                                                                pengajuan.alasan_mendadak && (
                                                                    <p className="mt-1 text-amber-800 dark:text-amber-300">
                                                                        <strong>
                                                                            Mendadak:{' '}
                                                                        </strong>
                                                                        {
                                                                            pengajuan.alasan_mendadak
                                                                        }
                                                                    </p>
                                                                )}
                                                        </div>

                                                        <div className="rounded-md border bg-background px-2.5 py-2">
                                                            <TahapApprovalProgress
                                                                pengajuan={
                                                                    pengajuan
                                                                }
                                                            />
                                                        </div>

                                                        <div className="flex items-center justify-between pt-0.5 text-xs text-muted-foreground">
                                                            <span>
                                                                Diajukan{' '}
                                                                {formatDate(
                                                                    pengajuan.tanggal_pengajuan,
                                                                )}
                                                            </span>
                                                            <div className="flex items-center gap-1.5">
                                                                <Button
                                                                    asChild
                                                                    variant="ghost"
                                                                    size="sm"
                                                                    className="h-7 gap-1 px-2 text-xs"
                                                                >
                                                                    <Link
                                                                        href={PengajuanCutiController.show.url(
                                                                            pengajuan.id,
                                                                        )}
                                                                    >
                                                                        <Eye className="size-3.5" />
                                                                        Detail
                                                                    </Link>
                                                                </Button>
                                                                {pengajuan.status ===
                                                                    'disetujui' && (
                                                                    <Button
                                                                        asChild
                                                                        variant="outline"
                                                                        size="sm"
                                                                        className="h-7 gap-1 px-2 text-xs"
                                                                    >
                                                                        <a
                                                                            href={PengajuanCutiController.surat.url(
                                                                                pengajuan.id,
                                                                            )}
                                                                            target="_blank"
                                                                            rel="noopener noreferrer"
                                                                        >
                                                                            <Printer className="size-3.5" />
                                                                            Surat
                                                                        </a>
                                                                    </Button>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    </>
                                )}
                            </CardContent>
                        </Card>

                        <Pagination
                            links={pengajuans.links}
                            perPage={pengajuans.per_page}
                        />
                    </div>
                )}

                {/* TAB 2: RINGKASAN LEMBUR & POIN TUL */}
                {activeTab === 'lembur' && (
                    <div className="space-y-4">
                        <Card className="gap-0 overflow-hidden py-0">
                            <CardHeader className="flex flex-col gap-2 border-b px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <Calculator className="size-4 text-primary" />
                                        Ringkasan Lembur &amp; Poin TUL
                                    </CardTitle>
                                    <CardDescription className="text-xs">
                                        Perhitungan mengikuti PP No. 35 Tahun
                                        2021 pada rentang &amp; departemen yang
                                        difilter.
                                    </CardDescription>
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        setShowAturanLembur((prev) => !prev)
                                    }
                                    className="h-7 gap-1.5 text-xs text-muted-foreground"
                                >
                                    <Info className="size-3.5" />
                                    {showAturanLembur
                                        ? 'Sembunyikan Rumus PP 35'
                                        : 'Lihat Rumus PP 35'}
                                </Button>
                            </CardHeader>

                            {showAturanLembur && (
                                <div className="border-b bg-muted/40 px-4 py-3 text-xs text-muted-foreground">
                                    Acuan <strong>PP 35/2021</strong> (Ps. 26,
                                    29, 31): Hari kerja jam ke-1 ={' '}
                                    <strong>1,5&times;</strong>, jam ke-2 dst. ={' '}
                                    <strong>2&times;</strong> (batas 4 jam/hari
                                    &amp; 18 jam/minggu);{' '}
                                    <strong>
                                        Sabtu, Minggu &amp; Tanggal Merah
                                    </strong>{' '}
                                    (melalui penugasan OT): jam 1&ndash;7 ={' '}
                                    <strong>2&times;</strong>, jam ke-8 ={' '}
                                    <strong>3&times;</strong> (8 jam ={' '}
                                    <strong>17 TUL</strong>), jam ke-9 dst. ={' '}
                                    <strong>4&times;</strong>. Khusus
                                    Jum&apos;at Shift 1 selesai pukul{' '}
                                    <strong>16:30</strong> (Jum&apos;atan), dan
                                    lembur dimulai setelah jeda istirahat{' '}
                                    <strong>15 menit</strong> dari jam selesai
                                    shift.
                                </div>
                            )}

                            <CardContent className="p-0">
                                {lemburSummary.length === 0 ? (
                                    <div className="flex flex-col items-center justify-center gap-2 px-4 py-12 text-center">
                                        <Calculator className="size-8 text-muted-foreground/50" />
                                        <p className="text-sm font-medium text-muted-foreground">
                                            Tidak ada data lembur pada filter
                                            ini.
                                        </p>
                                    </div>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-sm">
                                            <thead className="border-b bg-muted/40 text-xs font-semibold text-muted-foreground uppercase">
                                                <tr>
                                                    <th className="px-4 py-3">
                                                        Karyawan
                                                    </th>
                                                    <th className="px-4 py-3 text-center">
                                                        Hari Lembur
                                                    </th>
                                                    <th className="px-4 py-3">
                                                        Hari Kerja
                                                    </th>
                                                    <th className="px-4 py-3">
                                                        Hari Libur / Akhir Pekan
                                                    </th>
                                                    <th className="px-4 py-3">
                                                        Keterangan
                                                    </th>
                                                    <th className="px-4 py-3 text-right">
                                                        Total TUL
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {lemburSummary.map(
                                                    (ringkasan) => (
                                                        <tr
                                                            key={
                                                                ringkasan.karyawan_id
                                                            }
                                                            className="transition-colors hover:bg-muted/30"
                                                        >
                                                            <td className="px-4 py-3 whitespace-nowrap">
                                                                <div className="font-medium">
                                                                    {
                                                                        ringkasan.nama
                                                                    }
                                                                </div>
                                                                <div className="text-xs text-muted-foreground">
                                                                    {
                                                                        ringkasan.departemen
                                                                    }
                                                                </div>
                                                            </td>
                                                            <td className="px-4 py-3 text-center whitespace-nowrap">
                                                                <Badge
                                                                    variant="secondary"
                                                                    className="text-xs tabular-nums"
                                                                >
                                                                    {
                                                                        ringkasan.jumlah_hari_lembur
                                                                    }{' '}
                                                                    hari
                                                                </Badge>
                                                            </td>
                                                            <td className="px-4 py-3 text-xs whitespace-nowrap text-muted-foreground tabular-nums">
                                                                {ringkasan.poin_tul_hari_kerja >
                                                                0
                                                                    ? formatPoinTul(
                                                                          ringkasan.poin_tul_hari_kerja,
                                                                      )
                                                                    : '—'}
                                                            </td>
                                                            <td className="px-4 py-3 text-xs whitespace-nowrap text-muted-foreground tabular-nums">
                                                                {ringkasan.poin_tul_hari_libur >
                                                                0
                                                                    ? formatPoinTul(
                                                                          ringkasan.poin_tul_hari_libur,
                                                                      )
                                                                    : '—'}
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <div className="flex flex-wrap gap-1.5">
                                                                    {ringkasan.jumlah_berhak_makan >
                                                                        0 && (
                                                                        <Badge
                                                                            variant="outline"
                                                                            className="gap-1 border-emerald-200 bg-emerald-50 text-[11px] text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-300"
                                                                        >
                                                                            <Utensils className="size-3" />
                                                                            Makan{' '}
                                                                            {
                                                                                ringkasan.jumlah_berhak_makan
                                                                            }
                                                                            &times;
                                                                        </Badge>
                                                                    )}
                                                                    {ringkasan.melebihi_batas_harian && (
                                                                        <Badge
                                                                            variant="outline"
                                                                            className="gap-1 border-amber-300 bg-amber-100 text-[11px] text-amber-900 dark:border-amber-900 dark:bg-amber-950/60 dark:text-amber-300"
                                                                        >
                                                                            <AlertTriangle className="size-3" />
                                                                            &gt;
                                                                            4j/hari
                                                                        </Badge>
                                                                    )}
                                                                    {ringkasan.melebihi_batas_mingguan && (
                                                                        <Badge
                                                                            variant="outline"
                                                                            className="gap-1 border-amber-300 bg-amber-100 text-[11px] text-amber-900 dark:border-amber-900 dark:bg-amber-950/60 dark:text-amber-300"
                                                                        >
                                                                            <AlertTriangle className="size-3" />
                                                                            &gt;
                                                                            18j/minggu
                                                                        </Badge>
                                                                    )}
                                                                    {ringkasan.jumlah_berhak_makan ===
                                                                        0 &&
                                                                        !ringkasan.melebihi_batas_harian &&
                                                                        !ringkasan.melebihi_batas_mingguan && (
                                                                            <span className="text-xs text-muted-foreground">
                                                                                —
                                                                            </span>
                                                                        )}
                                                                </div>
                                                            </td>
                                                            <td className="px-4 py-3 text-right font-semibold whitespace-nowrap text-orange-700 tabular-nums dark:text-orange-300">
                                                                {formatPoinTul(
                                                                    ringkasan.total_poin_tul,
                                                                )}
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
                    </div>
                )}
            </div>
        </>
    );
}

LaporanIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Laporan', href: laporanIndex() },
    ],
};
