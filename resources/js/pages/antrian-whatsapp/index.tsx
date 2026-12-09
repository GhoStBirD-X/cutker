import { Head, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    Clock,
    Eye,
    Filter,
    MessageSquareText,
    RefreshCw,
    RotateCcw,
    Send,
    Trash2,
    Wifi,
    WifiOff,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import AntrianWhatsappController from '@/actions/App/Http/Controllers/WhatsApp/AntrianWhatsappController';
import { konfirmasi } from '@/components/confirm-dialog';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as antrianWhatsappIndex } from '@/routes/antrian-whatsapp';
import type { Paginated } from '@/types';

type StatusAntrian = 'pending' | 'terkirim' | 'gagal';

type AntrianWhatsappRow = {
    id: number;
    nomor: string;
    pesan: string;
    status: StatusAntrian;
    status_label: string;
    percobaan: number;
    error_terakhir: string | null;
    terkirim_pada: string | null;
    created_at: string | null;
    updated_at: string | null;
    penerima: {
        nama: string;
        departemen: string | null;
    } | null;
};

type FilterForm = {
    status: string;
    search: string;
    dari: string;
    sampai: string;
};

type PageProps = {
    antrians: Paginated<AntrianWhatsappRow>;
    summary: {
        total: number;
        belum_terkirim: number;
        pending: number;
        gagal: number;
        terkirim: number;
    };
    whatsappStatus: {
        enabled: boolean;
        connected: boolean;
        instance: string;
        maksimal_percobaan: number;
    };
    filters: {
        status: string | null;
        search: string | null;
        dari: string | null;
        sampai: string | null;
    };
};

const EMPTY_FORM: FilterForm = {
    status: '',
    search: '',
    dari: '',
    sampai: '',
};

const STATUS_BADGE_CLASSES: Record<StatusAntrian, string> = {
    pending:
        'border-amber-200 bg-amber-100 text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300',
    gagal: 'border-red-200 bg-red-100 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300',
    terkirim:
        'border-emerald-200 bg-emerald-100 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300',
};

function buildQueryParams(form: FilterForm): Record<string, string> {
    const query: Record<string, string> = {};

    for (const [key, value] of Object.entries(form)) {
        if (value !== '') {
            query[key] = value;
        }
    }

    return query;
}

export default function AntrianWhatsappIndex() {
    const { antrians, summary, whatsappStatus, filters } =
        usePage<PageProps>().props;

    const [form, setForm] = useState<FilterForm>({
        status: filters.status ?? '',
        search: filters.search ?? '',
        dari: filters.dari ?? '',
        sampai: filters.sampai ?? '',
    });

    const [processingId, setProcessingId] = useState<number | null>(null);
    const [requeueingGagal, setRequeueingGagal] = useState(false);
    const [detailItem, setDetailItem] = useState<AntrianWhatsappRow | null>(
        null,
    );

    const hasActiveFilter = Object.values(form).some((v) => v !== '');

    const visitWithForm = (nextForm: FilterForm) => {
        setForm(nextForm);
        router.get(antrianWhatsappIndex.url(), buildQueryParams(nextForm), {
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
        visitWithForm({ ...form, status: nextStatus });
    };

    const kirimUlang = (item: AntrianWhatsappRow) => {
        setProcessingId(item.id);
        router.post(
            AntrianWhatsappController.kirimUlang.url(item.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setProcessingId(null),
            },
        );
    };

    const antrekanUlangGagal = async () => {
        const ok = await konfirmasi({
            title: `Antrekan ulang ${summary.gagal} pesan gagal?`,
            description:
                'Semua pesan berstatus Gagal akan dikembalikan ke status Menunggu Dikirim (percobaan direset ke 0) agar dikirim bertahap oleh scheduler.',
            confirmText: 'Antrekan Ulang',
        });

        if (!ok) {
            return;
        }

        setRequeueingGagal(true);
        router.post(
            AntrianWhatsappController.antrekanUlangGagal.url(),
            {},
            {
                preserveScroll: true,
                onFinish: () => setRequeueingGagal(false),
            },
        );
    };

    const hapusItem = async (item: AntrianWhatsappRow) => {
        const label = item.penerima
            ? `${item.penerima.nama} (${item.nomor})`
            : item.nomor;

        const ok = await konfirmasi({
            title: `Hapus pesan untuk ${label}?`,
            description:
                'Pesan akan dihapus permanen dari antrian WhatsApp dan tidak akan dikirim ulang.',
            confirmText: 'Hapus',
            destructive: true,
        });

        if (!ok) {
            return;
        }

        setProcessingId(item.id);
        router.delete(AntrianWhatsappController.destroy.url(item.id), {
            preserveScroll: true,
            onFinish: () => setProcessingId(null),
        });
    };

    return (
        <>
            <Head title="Antrean WhatsApp" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="flex items-center gap-2 text-xl font-semibold tracking-tight">
                            <MessageSquareText className="size-5 text-primary" />
                            Antrean WhatsApp
                        </h1>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            Pantau notifikasi WhatsApp yang belum terkirim,
                            gagal, atau sudah terkirim beserta penyebab
                            error-nya.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {!whatsappStatus.enabled ? (
                            <Badge
                                variant="outline"
                                className="gap-1.5 px-2.5 py-1 text-xs text-muted-foreground"
                            >
                                <WifiOff className="size-3.5" />
                                WA Dimatikan
                            </Badge>
                        ) : whatsappStatus.connected ? (
                            <Badge
                                variant="outline"
                                className="gap-1.5 border-emerald-200 bg-emerald-50 px-2.5 py-1 text-xs text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-300"
                            >
                                <Wifi className="size-3.5" />
                                Terhubung ({whatsappStatus.instance})
                            </Badge>
                        ) : (
                            <Badge
                                variant="outline"
                                className="gap-1.5 border-red-200 bg-red-50 px-2.5 py-1 text-xs text-red-800 dark:border-red-900 dark:bg-red-950/60 dark:text-red-300"
                            >
                                <WifiOff className="size-3.5" />
                                Terputus ({whatsappStatus.instance})
                            </Badge>
                        )}

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                router.reload({ preserveUrl: true })
                            }
                            className="gap-1.5"
                        >
                            <RefreshCw className="size-3.5" />
                            Segarkan
                        </Button>

                        {summary.gagal > 0 && (
                            <Button
                                type="button"
                                size="sm"
                                disabled={requeueingGagal}
                                onClick={antrekanUlangGagal}
                                className="gap-1.5"
                            >
                                <RotateCcw className="size-3.5" />
                                Antrekan Ulang Gagal ({summary.gagal})
                            </Button>
                        )}
                    </div>
                </div>

                {/* Status Alert Banner */}
                {!whatsappStatus.enabled && (
                    <div className="flex items-start gap-2.5 rounded-lg border border-amber-200 bg-amber-50/80 px-4 py-3 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        <AlertCircle className="mt-0.5 size-4 shrink-0" />
                        <div>
                            <div className="font-semibold">
                                Notifikasi WhatsApp sedang dimatikan
                            </div>
                            <p className="mt-0.5 text-amber-800/90 dark:text-amber-300/90">
                                Variabel <code>NOTIFIKASI_WHATSAPP</code>{' '}
                                bernilai <code>false</code>. Pesan tidak akan
                                dikirim sampai fitur ini diaktifkan kembali di{' '}
                                <code>.env</code>.
                            </p>
                        </div>
                    </div>
                )}

                {whatsappStatus.enabled && !whatsappStatus.connected && (
                    <div className="flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50/80 px-4 py-3 text-xs text-red-900 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">
                        <WifiOff className="mt-0.5 size-4 shrink-0" />
                        <div>
                            <div className="font-semibold">
                                Instance WhatsApp &ldquo;
                                {whatsappStatus.instance}&rdquo; belum tersambung
                            </div>
                            <p className="mt-0.5 text-red-800/90 dark:text-red-300/90">
                                Pesan berstatus <strong>Menunggu Dikirim</strong>{' '}
                                akan dikirim otomatis oleh scheduler setiap
                                menit begitu koneksi Evolution API tersambung
                                kembali.
                            </p>
                        </div>
                    </div>
                )}

                {/* Summary KPI Strip */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    <button
                        type="button"
                        onClick={() => selectQuickStatus('belum_terkirim')}
                        className={cn(
                            'rounded-xl border bg-card p-3.5 text-left transition-colors hover:bg-amber-50/60 dark:hover:bg-amber-950/20',
                            form.status === 'belum_terkirim' &&
                                'border-amber-500 ring-1 ring-amber-500/30',
                        )}
                    >
                        <div className="flex items-center justify-between text-xs font-medium text-amber-700 dark:text-amber-300">
                            <span>Belum Terkirim</span>
                            <AlertCircle className="size-3.5" />
                        </div>
                        <div className="mt-1 text-2xl font-bold text-amber-700 tabular-nums dark:text-amber-300">
                            {summary.belum_terkirim}
                        </div>
                    </button>

                    <button
                        type="button"
                        onClick={() => selectQuickStatus('pending')}
                        className={cn(
                            'rounded-xl border bg-card p-3.5 text-left transition-colors hover:bg-amber-50/60 dark:hover:bg-amber-950/20',
                            form.status === 'pending' &&
                                'border-amber-500 ring-1 ring-amber-500/30',
                        )}
                    >
                        <div className="flex items-center justify-between text-xs font-medium text-muted-foreground">
                            <span>Menunggu Dikirim</span>
                            <Clock className="size-3.5 text-amber-600" />
                        </div>
                        <div className="mt-1 text-2xl font-bold tabular-nums">
                            {summary.pending}
                        </div>
                    </button>

                    <button
                        type="button"
                        onClick={() => selectQuickStatus('gagal')}
                        className={cn(
                            'rounded-xl border bg-card p-3.5 text-left transition-colors hover:bg-red-50/60 dark:hover:bg-red-950/20',
                            form.status === 'gagal' &&
                                'border-red-500 ring-1 ring-red-500/30',
                        )}
                    >
                        <div className="flex items-center justify-between text-xs font-medium text-red-700 dark:text-red-300">
                            <span>Gagal</span>
                            <XCircle className="size-3.5" />
                        </div>
                        <div className="mt-1 text-2xl font-bold text-red-700 tabular-nums dark:text-red-300">
                            {summary.gagal}
                        </div>
                    </button>

                    <button
                        type="button"
                        onClick={() => selectQuickStatus('terkirim')}
                        className={cn(
                            'rounded-xl border bg-card p-3.5 text-left transition-colors hover:bg-emerald-50/60 dark:hover:bg-emerald-950/20',
                            form.status === 'terkirim' &&
                                'border-emerald-500 ring-1 ring-emerald-500/30',
                        )}
                    >
                        <div className="flex items-center justify-between text-xs font-medium text-emerald-700 dark:text-emerald-300">
                            <span>Terkirim</span>
                            <CheckCircle2 className="size-3.5" />
                        </div>
                        <div className="mt-1 text-2xl font-bold text-emerald-700 tabular-nums dark:text-emerald-300">
                            {summary.terkirim}
                        </div>
                    </button>

                    <button
                        type="button"
                        onClick={() => selectQuickStatus('')}
                        className={cn(
                            'col-span-2 rounded-xl border bg-card p-3.5 text-left transition-colors hover:bg-accent/50 sm:col-span-1',
                            form.status === '' &&
                                'border-primary ring-1 ring-primary/30',
                        )}
                    >
                        <div className="text-xs font-medium text-muted-foreground">
                            Total Pesan
                        </div>
                        <div className="mt-1 text-2xl font-bold tabular-nums">
                            {summary.total}
                        </div>
                    </button>
                </div>

                {/* Filter Card */}
                <Card className="py-4">
                    <CardContent className="px-4">
                        <form
                            onSubmit={applyFilter}
                            className="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 lg:grid-cols-5"
                        >
                            <div className="grid gap-1.5">
                                <Label htmlFor="search" className="text-xs">
                                    Cari Penerima / Nomor / Pesan
                                </Label>
                                <Input
                                    id="search"
                                    placeholder="Nama, 628xxx, atau teks..."
                                    value={form.search}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            search: e.target.value,
                                        })
                                    }
                                />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="status" className="text-xs">
                                    Status
                                </Label>
                                <NativeSelect
                                    id="status"
                                    value={form.status}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            status: e.target.value,
                                        })
                                    }
                                >
                                    <option value="">Semua Status</option>
                                    <option value="belum_terkirim">
                                        Belum Terkirim (Pending &amp; Gagal)
                                    </option>
                                    <option value="pending">
                                        Menunggu Dikirim (Pending)
                                    </option>
                                    <option value="gagal">Gagal</option>
                                    <option value="terkirim">Terkirim</option>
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

                            <div className="flex flex-wrap items-center gap-2 lg:justify-end">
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
                        </form>
                    </CardContent>
                </Card>

                {/* Data Table */}
                <Card className="gap-0 overflow-hidden py-0">
                    <CardContent className="p-0">
                        {antrians.data.length === 0 ? (
                            <div className="flex flex-col items-center justify-center gap-2 px-4 py-12 text-center">
                                <MessageSquareText className="size-8 text-muted-foreground/50" />
                                <p className="text-sm font-medium text-muted-foreground">
                                    Tidak ada pesan WhatsApp pada filter ini.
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
                                                    Waktu
                                                </th>
                                                <th className="px-4 py-3">
                                                    Penerima
                                                </th>
                                                <th className="px-4 py-3">
                                                    Isi Pesan
                                                </th>
                                                <th className="px-4 py-3">
                                                    Status &amp; Error
                                                </th>
                                                <th className="px-4 py-3 text-right">
                                                    Aksi
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {antrians.data.map((item) => {
                                                const isBusy =
                                                    processingId === item.id;
                                                const bisaKirimUlang =
                                                    item.status !== 'terkirim';

                                                return (
                                                    <tr
                                                        key={item.id}
                                                        className="align-top transition-colors hover:bg-muted/30"
                                                    >
                                                        <td className="px-4 py-3.5 text-xs whitespace-nowrap">
                                                            <div className="font-medium text-foreground">
                                                                {item.created_at
                                                                    ? formatDateTime(
                                                                          item.created_at,
                                                                      )
                                                                    : '—'}
                                                            </div>
                                                            {item.terkirim_pada && (
                                                                <div className="mt-0.5 text-[11px] text-emerald-700 dark:text-emerald-400">
                                                                    Terkirim:{' '}
                                                                    {formatDateTime(
                                                                        item.terkirim_pada,
                                                                    )}
                                                                </div>
                                                            )}
                                                        </td>

                                                        <td className="px-4 py-3.5 whitespace-nowrap">
                                                            {item.penerima ? (
                                                                <>
                                                                    <div className="font-medium text-foreground">
                                                                        {
                                                                            item
                                                                                .penerima
                                                                                .nama
                                                                        }
                                                                    </div>
                                                                    {item
                                                                        .penerima
                                                                        .departemen && (
                                                                        <div className="text-xs text-muted-foreground">
                                                                            {
                                                                                item
                                                                                    .penerima
                                                                                    .departemen
                                                                            }
                                                                        </div>
                                                                    )}
                                                                    <div className="mt-0.5 font-mono text-[11px] text-muted-foreground">
                                                                        {
                                                                            item.nomor
                                                                        }
                                                                    </div>
                                                                </>
                                                            ) : (
                                                                <div className="font-mono text-xs font-medium">
                                                                    {item.nomor}
                                                                </div>
                                                            )}
                                                        </td>

                                                        <td className="max-w-sm px-4 py-3.5">
                                                            <p className="line-clamp-3 text-xs break-words whitespace-pre-line text-foreground/90">
                                                                {item.pesan}
                                                            </p>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    setDetailItem(
                                                                        item,
                                                                    )
                                                                }
                                                                className="mt-1 inline-flex items-center gap-1 text-[11px] font-medium text-primary hover:underline"
                                                            >
                                                                <Eye className="size-3" />
                                                                Lihat pesan
                                                            </button>
                                                        </td>

                                                        <td className="max-w-xs px-4 py-3.5">
                                                            <div className="space-y-1.5">
                                                                <div className="flex flex-wrap items-center gap-1.5">
                                                                    <Badge
                                                                        className={cn(
                                                                            STATUS_BADGE_CLASSES[
                                                                                item
                                                                                    .status
                                                                            ],
                                                                        )}
                                                                    >
                                                                        {
                                                                            item.status_label
                                                                        }
                                                                    </Badge>
                                                                    <span className="text-[11px] text-muted-foreground tabular-nums">
                                                                        {
                                                                            item.percobaan
                                                                        }
                                                                        /
                                                                        {
                                                                            whatsappStatus.maksimal_percobaan
                                                                        }{' '}
                                                                        percobaan
                                                                    </span>
                                                                </div>
                                                                {item.error_terakhir && (
                                                                    <p className="line-clamp-2 rounded border border-red-200 bg-red-50/70 px-2 py-1 text-[11px] break-words text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                                                                        {
                                                                            item.error_terakhir
                                                                        }
                                                                    </p>
                                                                )}
                                                            </div>
                                                        </td>

                                                        <td className="px-4 py-3.5 text-right whitespace-nowrap">
                                                            {bisaKirimUlang ? (
                                                                <div className="inline-flex items-center gap-1.5">
                                                                    <Button
                                                                        type="button"
                                                                        variant="outline"
                                                                        size="sm"
                                                                        disabled={
                                                                            isBusy ||
                                                                            !whatsappStatus.enabled
                                                                        }
                                                                        onClick={() =>
                                                                            kirimUlang(
                                                                                item,
                                                                            )
                                                                        }
                                                                        className="h-7 gap-1 px-2 text-xs"
                                                                    >
                                                                        <Send className="size-3" />
                                                                        Kirim
                                                                        Ulang
                                                                    </Button>
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        disabled={
                                                                            isBusy
                                                                        }
                                                                        onClick={() =>
                                                                            hapusItem(
                                                                                item,
                                                                            )
                                                                        }
                                                                        aria-label="Hapus pesan antrian"
                                                                        className="size-7 text-muted-foreground hover:text-destructive"
                                                                    >
                                                                        <Trash2 className="size-3.5" />
                                                                    </Button>
                                                                </div>
                                                            ) : (
                                                                <span className="text-xs text-muted-foreground">
                                                                    —
                                                                </span>
                                                            )}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>

                                {/* Mobile Cards */}
                                <div className="divide-y md:hidden">
                                    {antrians.data.map((item) => {
                                        const isBusy = processingId === item.id;
                                        const bisaKirimUlang =
                                            item.status !== 'terkirim';

                                        return (
                                            <div
                                                key={item.id}
                                                className="space-y-2.5 p-4 text-sm"
                                            >
                                                <div className="flex items-start justify-between gap-2">
                                                    <div className="min-w-0">
                                                        <div className="font-medium">
                                                            {item.penerima
                                                                ?.nama ??
                                                                item.nomor}
                                                        </div>
                                                        <div className="font-mono text-xs text-muted-foreground">
                                                            {item.penerima
                                                                ? `${item.nomor}${item.penerima.departemen ? ` · ${item.penerima.departemen}` : ''}`
                                                                : item.created_at
                                                                  ? formatDateTime(
                                                                        item.created_at,
                                                                    )
                                                                  : ''}
                                                        </div>
                                                    </div>
                                                    <Badge
                                                        className={cn(
                                                            'shrink-0',
                                                            STATUS_BADGE_CLASSES[
                                                                item.status
                                                            ],
                                                        )}
                                                    >
                                                        {item.status_label}
                                                    </Badge>
                                                </div>

                                                <p className="line-clamp-3 rounded-md bg-muted/40 px-2.5 py-2 text-xs break-words whitespace-pre-line">
                                                    {item.pesan}
                                                </p>

                                                {item.error_terakhir && (
                                                    <p className="rounded border border-red-200 bg-red-50/70 px-2.5 py-1.5 text-xs break-words text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                                                        <strong>Error:</strong>{' '}
                                                        {item.error_terakhir}
                                                    </p>
                                                )}

                                                <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                                                    <span>
                                                        {item.created_at
                                                            ? formatDateTime(
                                                                  item.created_at,
                                                              )
                                                            : ''}{' '}
                                                        &middot;{' '}
                                                        {item.percobaan}/
                                                        {
                                                            whatsappStatus.maksimal_percobaan
                                                        }{' '}
                                                        percobaan
                                                    </span>
                                                    <div className="flex items-center gap-1.5">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                setDetailItem(
                                                                    item,
                                                                )
                                                            }
                                                            className="h-7 gap-1 px-2 text-xs"
                                                        >
                                                            <Eye className="size-3" />
                                                            Detail
                                                        </Button>
                                                        {bisaKirimUlang && (
                                                            <>
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    disabled={
                                                                        isBusy ||
                                                                        !whatsappStatus.enabled
                                                                    }
                                                                    onClick={() =>
                                                                        kirimUlang(
                                                                            item,
                                                                        )
                                                                    }
                                                                    className="h-7 gap-1 px-2 text-xs"
                                                                >
                                                                    <Send className="size-3" />
                                                                    Kirim Ulang
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    disabled={
                                                                        isBusy
                                                                    }
                                                                    onClick={() =>
                                                                        hapusItem(
                                                                            item,
                                                                        )
                                                                    }
                                                                    aria-label="Hapus pesan antrian"
                                                                    className="size-7 text-muted-foreground hover:text-destructive"
                                                                >
                                                                    <Trash2 className="size-3.5" />
                                                                </Button>
                                                            </>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            </>
                        )}
                    </CardContent>
                </Card>

                <Pagination
                    links={antrians.links}
                    perPage={antrians.per_page}
                />
            </div>

            {/* Detail Pesan Dialog */}
            <Dialog
                open={detailItem !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDetailItem(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Detail Pesan WhatsApp</DialogTitle>
                        <DialogDescription>
                            {detailItem?.penerima
                                ? `${detailItem.penerima.nama} (${detailItem.nomor})`
                                : detailItem?.nomor}
                        </DialogDescription>
                    </DialogHeader>

                    {detailItem && (
                        <div className="space-y-3 text-sm">
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge
                                    className={cn(
                                        STATUS_BADGE_CLASSES[detailItem.status],
                                    )}
                                >
                                    {detailItem.status_label}
                                </Badge>
                                <span className="text-xs text-muted-foreground">
                                    Percobaan: {detailItem.percobaan}/
                                    {whatsappStatus.maksimal_percobaan}
                                </span>
                                {detailItem.created_at && (
                                    <span className="text-xs text-muted-foreground">
                                        &middot; Dibuat{' '}
                                        {formatDateTime(detailItem.created_at)}
                                    </span>
                                )}
                            </div>

                            {detailItem.terkirim_pada && (
                                <p className="text-xs text-emerald-700 dark:text-emerald-400">
                                    Terkirim pada{' '}
                                    {formatDateTime(detailItem.terkirim_pada)}
                                </p>
                            )}

                            <div className="rounded-md border bg-muted/40 p-3 text-xs break-words whitespace-pre-line">
                                {detailItem.pesan}
                            </div>

                            {detailItem.error_terakhir && (
                                <div className="rounded-md border border-red-200 bg-red-50/70 p-3 text-xs break-words text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                                    <div className="mb-1 font-semibold">
                                        Error Terakhir:
                                    </div>
                                    {detailItem.error_terakhir}
                                </div>
                            )}
                        </div>
                    )}

                    <DialogFooter>
                        {detailItem && detailItem.status !== 'terkirim' && (
                            <Button
                                type="button"
                                disabled={
                                    processingId === detailItem.id ||
                                    !whatsappStatus.enabled
                                }
                                onClick={() => {
                                    const target = detailItem;
                                    setDetailItem(null);
                                    kirimUlang(target);
                                }}
                                className="gap-1.5"
                            >
                                <Send className="size-3.5" />
                                Kirim Ulang Sekarang
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDetailItem(null)}
                        >
                            Tutup
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

AntrianWhatsappIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Antrean WhatsApp', href: antrianWhatsappIndex() },
    ],
};
