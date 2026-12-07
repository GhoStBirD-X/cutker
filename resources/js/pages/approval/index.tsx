import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    ClipboardCheck,
    History,
    Printer,
    Zap,
} from 'lucide-react';
import { useState } from 'react';
import PengajuanCutiController from '@/actions/App/Http/Controllers/Cuti/PengajuanCutiController';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { approvalLevelLabel, formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import {
    index as approvalIndex,
    show as approvalShow,
} from '@/routes/approval';
import type { Approval, Paginated } from '@/types';

type ApprovalTab = 'pending' | 'riwayat';

type PageProps = {
    approvals: Paginated<Approval>;
    filters: { tab: ApprovalTab; search: string; mendadak: boolean };
    counts: { pending: number; riwayat: number };
};

export default function ApprovalIndex() {
    const { approvals, filters, counts } = usePage<PageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const isRiwayat = filters.tab === 'riwayat';
    const adaFilter = filters.search !== '' || filters.mendadak;

    const terapkanFilter = (perubahan: Partial<PageProps['filters']> = {}) => {
        const berikut = { ...filters, search, ...perubahan };

        router.get(
            approvalIndex.url(),
            {
                tab: berikut.tab === 'riwayat' ? 'riwayat' : undefined,
                search: berikut.search || undefined,
                mendadak: berikut.mendadak ? 1 : undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Approval Cuti" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-xl font-semibold">
                            {isRiwayat ? (
                                <History className="size-5 text-primary" />
                            ) : (
                                <ClipboardCheck className="size-5 text-amber-600 dark:text-amber-400" />
                            )}
                            {isRiwayat
                                ? 'Riwayat Approval Diproses'
                                : 'Approval Menunggu Tindakan'}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {isRiwayat
                                ? 'Daftar pengajuan yang sudah diproses. Cuti yang disetujui final dapat langsung dicetak Surat Cutinya.'
                                : 'Pengajuan mendadak ditandai khusus karena butuh keputusan lebih cepat.'}
                        </p>
                    </div>

                    <div className="inline-flex rounded-lg border bg-muted/40 p-1">
                        <Button
                            type="button"
                            size="sm"
                            variant={!isRiwayat ? 'default' : 'ghost'}
                            className="h-8 gap-1.5 px-3 text-xs"
                            onClick={() => terapkanFilter({ tab: 'pending' })}
                        >
                            <ClipboardCheck className="size-3.5" />
                            Menunggu
                            <Badge
                                variant={!isRiwayat ? 'secondary' : 'outline'}
                                className="h-4 min-w-5 px-1 text-[10px]"
                            >
                                {counts.pending}
                            </Badge>
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant={isRiwayat ? 'default' : 'ghost'}
                            className="h-8 gap-1.5 px-3 text-xs"
                            onClick={() => terapkanFilter({ tab: 'riwayat' })}
                        >
                            <History className="size-3.5" />
                            Riwayat
                            <Badge
                                variant={isRiwayat ? 'secondary' : 'outline'}
                                className="h-4 min-w-5 px-1 text-[10px]"
                            >
                                {counts.riwayat}
                            </Badge>
                        </Button>
                    </div>
                </div>

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        terapkanFilter();
                    }}
                    className="flex flex-wrap items-center gap-3"
                >
                    <Input
                        placeholder="Cari nama karyawan..."
                        aria-label="Cari nama karyawan"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="max-w-sm"
                    />
                    <Button type="submit" variant="outline">
                        Cari
                    </Button>
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="hanya-mendadak"
                            checked={filters.mendadak}
                            onCheckedChange={(checked) =>
                                terapkanFilter({ mendadak: checked === true })
                            }
                        />
                        <Label htmlFor="hanya-mendadak">
                            Hanya pengajuan mendadak
                        </Label>
                    </div>
                    {adaFilter && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => {
                                setSearch('');
                                terapkanFilter({
                                    search: '',
                                    mendadak: false,
                                });
                            }}
                        >
                            Hapus filter
                        </Button>
                    )}
                </form>

                <Card className="gap-0 overflow-hidden py-0">
                    <CardContent className="divide-y p-0">
                        {approvals.data.length === 0 && (
                            <p className="p-4 text-sm text-muted-foreground">
                                {adaFilter
                                    ? 'Tidak ada pengajuan yang cocok dengan filter.'
                                    : isRiwayat
                                      ? 'Belum ada riwayat approval yang pernah diproses.'
                                      : 'Tidak ada pengajuan yang menunggu persetujuan Anda.'}
                            </p>
                        )}
                        {approvals.data.map((approval) => {
                            const pengajuan = approval.pengajuan_cuti;
                            const mendadak = pengajuan?.is_mendadak;
                            const bisaCetakSurat =
                                pengajuan && pengajuan.status === 'disetujui';

                            return (
                                <div
                                    key={approval.id}
                                    className={cn(
                                        'flex flex-col gap-2 p-4 text-sm transition-colors hover:bg-accent sm:flex-row sm:items-center sm:justify-between',
                                        !isRiwayat &&
                                            mendadak &&
                                            'bg-amber-50/50 dark:bg-amber-950/10',
                                    )}
                                >
                                    <Link
                                        href={approvalShow(approval.id)}
                                        className="min-w-0 flex-1"
                                    >
                                        <div className="flex flex-wrap items-center gap-2 font-medium">
                                            {pengajuan?.karyawan?.nama} &middot;{' '}
                                            {pengajuan?.jenis_cuti?.nama_jenis}
                                            {mendadak && (
                                                <Badge className="gap-1 border-amber-200 bg-amber-100 text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-300">
                                                    <Zap className="size-3" />
                                                    Mendadak
                                                </Badge>
                                            )}
                                        </div>
                                        <div className="text-muted-foreground">
                                            {pengajuan?.tanggal_mulai &&
                                                formatDate(
                                                    pengajuan.tanggal_mulai,
                                                )}{' '}
                                            s/d{' '}
                                            {pengajuan?.tanggal_selesai &&
                                                formatDate(
                                                    pengajuan.tanggal_selesai,
                                                )}{' '}
                                            &middot; Level {approval.level} (
                                            {approvalLevelLabel(approval.level)}
                                            )
                                        </div>
                                        {isRiwayat &&
                                            approval.tanggal_approval && (
                                                <div className="mt-0.5 text-xs text-muted-foreground">
                                                    Diproses{' '}
                                                    {approval.approver?.nama
                                                        ? `oleh ${approval.approver.nama} · `
                                                        : ''}
                                                    {formatDateTime(
                                                        approval.tanggal_approval,
                                                    )}
                                                </div>
                                            )}
                                    </Link>
                                    <div className="flex shrink-0 flex-wrap items-center gap-2">
                                        {bisaCetakSurat && (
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
                                        {isRiwayat && pengajuan && (
                                            <StatusBadge
                                                status={pengajuan.status}
                                            />
                                        )}
                                        <Link
                                            href={approvalShow(approval.id)}
                                            aria-label="Lihat detail approval"
                                            className="text-muted-foreground hover:text-foreground"
                                        >
                                            <ArrowRight className="size-4" />
                                        </Link>
                                    </div>
                                </div>
                            );
                        })}
                    </CardContent>
                </Card>

                <Pagination
                    links={approvals.links}
                    perPage={approvals.per_page}
                />
            </div>
        </>
    );
}

ApprovalIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Approval', href: approvalIndex() },
    ],
};
