import { Head, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    BarChart3,
    Calculator,
    Download,
    Printer,
    Utensils,
} from 'lucide-react';
import { useState } from 'react';
import PengajuanCutiController from '@/actions/App/Http/Controllers/Cuti/PengajuanCutiController';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { formatDate } from '@/lib/format';
import { formatPoinTul } from '@/lib/lembur';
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

type PageProps = {
    pengajuans: Paginated<PengajuanCuti>;
    lemburSummary: LemburSummary[];
    departemens: Departemen[];
    karyawans: Pick<Karyawan, 'id' | 'nama'>[];
    jenisCutis: Pick<JenisCuti, 'id' | 'nama_jenis'>[];
    filters: {
        departemen_id: number | null;
        karyawan_id: number | null;
        jenis_cuti_id: number | null;
        dari: string | null;
        sampai: string | null;
    };
};

export default function LaporanIndex() {
    const {
        pengajuans,
        lemburSummary,
        departemens,
        karyawans,
        jenisCutis,
        filters,
    } = usePage<PageProps>().props;
    const [form, setForm] = useState({
        departemen_id: filters.departemen_id
            ? String(filters.departemen_id)
            : '',
        karyawan_id: filters.karyawan_id ? String(filters.karyawan_id) : '',
        jenis_cuti_id: filters.jenis_cuti_id
            ? String(filters.jenis_cuti_id)
            : '',
        dari: filters.dari ?? '',
        sampai: filters.sampai ?? '',
    });

    const applyFilter = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(laporanIndex.url(), form, { preserveState: true });
    };

    return (
        <>
            <Head title="Laporan Cuti" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="flex items-center gap-2 text-xl font-semibold">
                    <BarChart3 className="size-5 text-primary" />
                    Laporan Cuti
                </h1>

                <Card>
                    <CardContent>
                        <form
                            onSubmit={applyFilter}
                            className="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 lg:grid-cols-3"
                        >
                            <div className="grid gap-2">
                                <Label htmlFor="departemen_id">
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
                                    <option value="">Semua Departemen</option>
                                    {departemens.map((d) => (
                                        <option key={d.id} value={d.id}>
                                            {d.nama_departemen}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="karyawan_id">Karyawan</Label>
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
                            <div className="grid gap-2">
                                <Label htmlFor="jenis_cuti_id">
                                    Jenis Cuti
                                </Label>
                                <NativeSelect
                                    id="jenis_cuti_id"

                                    value={form.jenis_cuti_id}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            jenis_cuti_id: e.target.value,
                                        })
                                    }
                                >
                                    <option value="">Semua Jenis Cuti</option>
                                    {jenisCutis.map((j) => (
                                        <option key={j.id} value={j.id}>
                                            {j.nama_jenis}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="dari">Dari Tanggal</Label>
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
                            <div className="grid gap-2">
                                <Label htmlFor="sampai">Sampai Tanggal</Label>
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
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit">Filter</Button>
                                <Button asChild variant="outline">
                                    <a
                                        href={exportExcel.url({ query: form })}
                                        className="gap-1.5"
                                    >
                                        <Download className="size-4" />
                                        Excel
                                    </a>
                                </Button>
                                <Button asChild variant="outline">
                                    <a
                                        href={exportPdf.url({ query: form })}
                                        className="gap-1.5"
                                    >
                                        <Download className="size-4" />
                                        PDF
                                    </a>
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card className="gap-0 overflow-hidden py-0">
                    <CardContent className="divide-y p-0">
                        {pengajuans.data.length === 0 && (
                            <p className="p-4 text-sm text-muted-foreground">
                                Tidak ada data pada filter ini.
                            </p>
                        )}
                        {pengajuans.data.map((pengajuan) => (
                            <div
                                key={pengajuan.id}
                                className="flex flex-col gap-2 p-4 text-sm sm:flex-row sm:items-start sm:justify-between"
                            >
                                <div className="min-w-0 flex-1">
                                    <div className="font-medium">
                                        {pengajuan.karyawan?.nama} &middot;{' '}
                                        {pengajuan.jenis_cuti?.nama_jenis}
                                    </div>
                                    <div className="text-muted-foreground">
                                        {
                                            pengajuan.karyawan?.departemen
                                                ?.nama_departemen
                                        }{' '}
                                        &middot;{' '}
                                        {formatDate(pengajuan.tanggal_mulai)}{' '}
                                        s/d{' '}
                                        {formatDate(pengajuan.tanggal_selesai)}{' '}
                                        ({pengajuan.jumlah_hari} hari)
                                    </div>
                                    <div className="mt-2 rounded-md bg-muted/50 px-3 py-2">
                                        <div className="text-xs font-medium text-muted-foreground">
                                            Alasan
                                            {pengajuan.alasan_cuti &&
                                                ` · ${pengajuan.alasan_cuti.nama_alasan}`}
                                        </div>
                                        <p className="break-words whitespace-pre-line">
                                            {pengajuan.alasan}
                                        </p>
                                    </div>
                                    {pengajuan.is_mendadak &&
                                        pengajuan.alasan_mendadak && (
                                            <div className="mt-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 dark:border-amber-900 dark:bg-amber-950/40">
                                                <div className="text-xs font-medium text-amber-800 dark:text-amber-300">
                                                    Alasan Mendadak
                                                </div>
                                                <p className="break-words whitespace-pre-line">
                                                    {pengajuan.alasan_mendadak}
                                                </p>
                                            </div>
                                        )}
                                </div>
                                <div className="flex shrink-0 flex-wrap items-center gap-2">
                                    {pengajuan.status === 'disetujui' && (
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
                                                Surat Cuti
                                            </a>
                                        </Button>
                                    )}
                                    {pengajuan.is_mendadak && (
                                        <Badge
                                            variant="outline"
                                            className="border-amber-200 bg-amber-100 text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300"
                                        >
                                            Mendadak
                                        </Badge>
                                    )}
                                    <StatusBadge status={pengajuan.status} />
                                </div>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <Pagination
                    links={pengajuans.links}
                    perPage={pengajuans.per_page}
                />

                <div className="space-y-2">
                    <h2 className="flex items-center gap-1.5 text-sm font-semibold text-muted-foreground">
                        <Calculator className="size-4" />
                        Ringkasan Lembur &amp; Poin TUL (PP No. 35 Tahun 2021)
                    </h2>
                    <div className="rounded-md border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
                        Acuan <strong>PP 35/2021</strong> (Ps. 26, 29, 31): Hari
                        kerja jam ke-1 = <strong>1,5&times;</strong>, jam ke-2
                        dst. = <strong>2&times;</strong> (batas 4 jam/hari &amp;
                        18 jam/minggu);{' '}
                        <strong>Sabtu, Minggu &amp; Tanggal Merah</strong>{' '}
                        (melalui penugasan OT): jam 1&ndash;7 ={' '}
                        <strong>2&times;</strong>, jam ke-8 ={' '}
                        <strong>3&times;</strong> (8 jam ={' '}
                        <strong>17 TUL</strong>), jam ke-9 dst. ={' '}
                        <strong>4&times;</strong>. Khusus Jum&apos;at Shift 1
                        selesai pukul <strong>16:30</strong> (Jum&apos;atan),
                        dan lembur dimulai setelah jeda istirahat{' '}
                        <strong>15 menit</strong> dari jam selesai shift.
                    </div>
                </div>

                <Card className="gap-0 overflow-hidden py-0">
                    <CardContent className="divide-y p-0">
                        {lemburSummary.length === 0 && (
                            <p className="p-4 text-sm text-muted-foreground">
                                Tidak ada data lembur pada filter ini.
                            </p>
                        )}
                        {lemburSummary.map((ringkasan) => (
                            <div
                                key={ringkasan.karyawan_id}
                                className="flex flex-col gap-2 p-4 text-sm sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div className="space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium">
                                            {ringkasan.nama}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            &middot; {ringkasan.departemen}
                                        </span>
                                        <Badge
                                            variant="secondary"
                                            className="text-[11px]"
                                        >
                                            {ringkasan.jumlah_hari_lembur} hari
                                            lembur
                                        </Badge>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                        {ringkasan.poin_tul_hari_kerja > 0 && (
                                            <span>
                                                Hari kerja:{' '}
                                                {formatPoinTul(
                                                    ringkasan.poin_tul_hari_kerja,
                                                )}
                                            </span>
                                        )}
                                        {ringkasan.poin_tul_hari_libur > 0 && (
                                            <span>
                                                Hari libur/akhir pekan:{' '}
                                                {formatPoinTul(
                                                    ringkasan.poin_tul_hari_libur,
                                                )}
                                            </span>
                                        )}
                                    </div>
                                    {(ringkasan.jumlah_berhak_makan > 0 ||
                                        ringkasan.melebihi_batas_harian ||
                                        ringkasan.melebihi_batas_mingguan) && (
                                        <div className="flex flex-wrap gap-1.5 pt-0.5">
                                            {ringkasan.jumlah_berhak_makan >
                                                0 && (
                                                <Badge
                                                    variant="outline"
                                                    className="gap-1 border-emerald-200 bg-emerald-50 text-[11px] text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-300"
                                                >
                                                    <Utensils className="size-3" />
                                                    Hak makan &ge; 4j:{' '}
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
                                                    Ada lembur &gt; 4 jam/hari
                                                </Badge>
                                            )}
                                            {ringkasan.melebihi_batas_mingguan && (
                                                <Badge
                                                    variant="outline"
                                                    className="gap-1 border-amber-300 bg-amber-100 text-[11px] text-amber-900 dark:border-amber-900 dark:bg-amber-950/60 dark:text-amber-300"
                                                >
                                                    <AlertTriangle className="size-3" />
                                                    Ada minggu &gt; 18
                                                    jam/minggu
                                                </Badge>
                                            )}
                                        </div>
                                    )}
                                </div>
                                <div className="flex shrink-0 items-center sm:items-end">
                                    <div className="text-base font-semibold text-orange-700 dark:text-orange-300">
                                        {formatPoinTul(
                                            ringkasan.total_poin_tul,
                                        )}
                                    </div>
                                </div>
                            </div>
                        ))}
                    </CardContent>
                </Card>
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
