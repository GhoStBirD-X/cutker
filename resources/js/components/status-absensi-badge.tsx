import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import type { StatusAbsensi } from '@/types';

const LABELS: Record<StatusAbsensi, string> = {
    hadir: 'Hadir',
    terlambat: 'Terlambat',
    pulang_cepat: 'Pulang Cepat',
    terlambat_pulang_cepat: 'Telat & Plg. Cepat',
    scan_tidak_lengkap: 'Scan Tidak Lengkap',
    cuti: 'Cuti',
    sakit_dengan_surat: 'Sakit (Surat Dokter)',
    sakit_tanpa_surat: 'Sakit (Tanpa Surat Dokter)',
    libur: 'Libur',
    alpha: 'Alpha',
};

const CLASSES: Record<StatusAbsensi, string> = {
    hadir: 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-950 dark:text-emerald-300 dark:border-emerald-900',
    terlambat:
        'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950 dark:text-amber-300 dark:border-amber-900',
    pulang_cepat:
        'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950 dark:text-amber-300 dark:border-amber-900',
    terlambat_pulang_cepat:
        'bg-orange-100 text-orange-800 border-orange-200 dark:bg-orange-950 dark:text-orange-300 dark:border-orange-900',
    scan_tidak_lengkap:
        'bg-yellow-100 text-yellow-800 border-yellow-200 dark:bg-yellow-950 dark:text-yellow-300 dark:border-yellow-900',
    cuti: 'bg-sky-100 text-sky-800 border-sky-200 dark:bg-sky-950 dark:text-sky-300 dark:border-sky-900',
    sakit_dengan_surat:
        'bg-purple-100 text-purple-800 border-purple-200 dark:bg-purple-950 dark:text-purple-300 dark:border-purple-900',
    sakit_tanpa_surat:
        'bg-pink-100 text-pink-800 border-pink-200 dark:bg-pink-950 dark:text-pink-300 dark:border-pink-900',
    libur: 'bg-muted text-muted-foreground border-transparent',
    alpha: 'bg-red-100 text-red-800 border-red-200 dark:bg-red-950 dark:text-red-300 dark:border-red-900',
};

export function StatusAbsensiBadge({ status }: { status: StatusAbsensi }) {
    return (
        <Badge className={cn('whitespace-nowrap', CLASSES[status])}>
            {LABELS[status] ?? status}
        </Badge>
    );
}
