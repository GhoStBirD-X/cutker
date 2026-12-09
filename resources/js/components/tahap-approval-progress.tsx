import {
    CheckCircle2,
    ChevronRight,
    Circle,
    Clock,
    MinusCircle,
    XCircle,
} from 'lucide-react';
import { Fragment } from 'react';
import {
    approvalLevelLabel,
    approverDisplayName,
    formatDateTime,
} from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Approval, PengajuanCuti } from '@/types';

const SHORT_LEVEL_LABELS: Record<number, string> = {
    1: 'Kabag',
    2: 'HRD',
    3: 'Manager',
};

function shortLevelLabel(level: number): string {
    return SHORT_LEVEL_LABELS[level] ?? `Lv.${level}`;
}

function stepTooltip(level: number, approval?: Approval): string {
    const label = approvalLevelLabel(level);

    if (!approval) {
        return `${label}: belum sampai tahap ini`;
    }

    const nama = approverDisplayName(approval);
    const waktu = approval.tanggal_approval
        ? ` (${formatDateTime(approval.tanggal_approval)})`
        : '';

    switch (approval.status) {
        case 'disetujui':
            return `${label}: Disetujui oleh ${nama}${waktu}`;
        case 'pending':
            return `${label}: Menunggu ${level === 1 ? nama : label}`;
        case 'ditolak':
            return `${label}: Ditolak oleh ${nama}${waktu}`;
        case 'dibatalkan':
            return `${label}: Dibatalkan`;
        default:
            return `${label}: ${approval.status}`;
    }
}

export function TahapApprovalProgress({
    pengajuan,
}: {
    pengajuan: PengajuanCuti;
}) {
    if (pengajuan.status === 'ditampung') {
        return (
            <p className="text-xs text-sky-700 dark:text-sky-300">
                Belum masuk alur approval (ditampung)
            </p>
        );
    }

    if (pengajuan.cuti_massal_id !== null) {
        return (
            <p className="text-xs text-muted-foreground">
                Cuti Massal &middot; otomatis disetujui
            </p>
        );
    }

    const approvals = [...(pengajuan.approvals ?? [])].sort(
        (a, b) => a.level - b.level,
    );

    if (approvals.length === 0) {
        if (pengajuan.status === 'disetujui') {
            return (
                <p className="text-xs text-muted-foreground">
                    Disetujui otomatis
                </p>
            );
        }

        if (pengajuan.status === 'dibatalkan') {
            return (
                <p className="text-xs text-muted-foreground">
                    Dibatalkan pengaju
                </p>
            );
        }

        return (
            <p className="text-xs text-muted-foreground">
                Belum ada data tahap approval
            </p>
        );
    }

    // Kasus khusus: dicatat langsung oleh HRD (1 baris approval level HRD langsung disetujui)
    if (
        pengajuan.status === 'disetujui' &&
        approvals.length === 1 &&
        approvals[0].level === 2 &&
        approvals[0].status === 'disetujui'
    ) {
        return (
            <div className="space-y-1">
                <div className="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-300">
                    <CheckCircle2 className="size-3" />
                    Dicatat langsung HRD
                </div>
                {approvals[0].approver?.nama && (
                    <p className="text-[11px] text-muted-foreground">
                        Oleh {approvals[0].approver.nama}
                    </p>
                )}
            </div>
        );
    }

    const approvalByLevel = new Map<number, Approval>(
        approvals.map((a) => [a.level, a]),
    );
    const minLevel = approvals[0].level;
    const levels = [1, 2, 3].filter((level) => level >= minLevel);

    const pendingApproval = approvals.find((a) => a.status === 'pending');
    const rejectedApproval = approvals.find((a) => a.status === 'ditolak');
    const lastApproved = [...approvals]
        .reverse()
        .find((a) => a.status === 'disetujui');

    return (
        <div className="space-y-1.5">
            <div className="flex flex-wrap items-center gap-1">
                {levels.map((level, index) => {
                    const approval = approvalByLevel.get(level);
                    const status = approval?.status;

                    return (
                        <Fragment key={level}>
                            {index > 0 && (
                                <ChevronRight className="size-3 shrink-0 text-muted-foreground/60" />
                            )}
                            <span
                                title={stepTooltip(level, approval)}
                                className={cn(
                                    'inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] leading-tight font-medium',
                                    status === 'disetujui' &&
                                        'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-300',
                                    status === 'pending' &&
                                        'border-amber-300 bg-amber-100 text-amber-900 dark:border-amber-800 dark:bg-amber-950/80 dark:text-amber-300',
                                    status === 'ditolak' &&
                                        'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950/60 dark:text-red-300',
                                    status === 'dibatalkan' &&
                                        'border-border bg-muted text-muted-foreground',
                                    !status &&
                                        'border-dashed border-border bg-transparent text-muted-foreground/70',
                                )}
                            >
                                {status === 'disetujui' && (
                                    <CheckCircle2 className="size-3 shrink-0" />
                                )}
                                {status === 'pending' && (
                                    <Clock className="size-3 shrink-0" />
                                )}
                                {status === 'ditolak' && (
                                    <XCircle className="size-3 shrink-0" />
                                )}
                                {status === 'dibatalkan' && (
                                    <MinusCircle className="size-3 shrink-0" />
                                )}
                                {!status && (
                                    <Circle className="size-2.5 shrink-0" />
                                )}
                                {shortLevelLabel(level)}
                            </span>
                        </Fragment>
                    );
                })}
            </div>

            {pengajuan.status === 'pending' && pendingApproval && (
                <p className="text-xs font-medium text-amber-700 dark:text-amber-300">
                    Perlu dicek: {approvalLevelLabel(pendingApproval.level)}
                    {pendingApproval.level === 1 &&
                        pendingApproval.approver?.nama &&
                        ` (${pendingApproval.approver.nama})`}
                </p>
            )}

            {pengajuan.status === 'ditolak' && rejectedApproval && (
                <p className="text-xs text-red-700 dark:text-red-300">
                    Ditolak {approvalLevelLabel(rejectedApproval.level)}
                    {rejectedApproval.approver?.nama &&
                        ` (${rejectedApproval.approver.nama})`}
                </p>
            )}

            {pengajuan.status === 'disetujui' && lastApproved && (
                <p className="text-[11px] text-muted-foreground">
                    Final: {approvalLevelLabel(lastApproved.level)}
                    {lastApproved.approver?.nama &&
                        ` (${lastApproved.approver.nama})`}
                </p>
            )}

            {pengajuan.status === 'dibatalkan' && (
                <p className="text-[11px] text-muted-foreground">
                    Dibatalkan pengaju
                </p>
            )}
        </div>
    );
}
