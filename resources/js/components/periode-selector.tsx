import { CalendarRange, ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { ModePeriode } from '@/types';

const NAMA_BULAN = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

export type PeriodeValue = {
    mode_periode: ModePeriode;
    periode_bulan: number;
    periode_tahun: number;
    dari: string;
    sampai: string;
};

export function hitungRentangPeriode(
    mode: ModePeriode,
    bulan: number,
    tahun: number,
): { dari: string; sampai: string } {
    const pad = (n: number) => String(n).padStart(2, '0');

    if (mode === 'bulanan') {
        const akhirHari = new Date(tahun, bulan, 0).getDate();

        return {
            dari: `${tahun}-${pad(bulan)}-01`,
            sampai: `${tahun}-${pad(bulan)}-${pad(akhirHari)}`,
        };
    }

    if (mode === 'periode_21_20') {
        const bulanSebelumnya = bulan === 1 ? 12 : bulan - 1;
        const tahunSebelumnya = bulan === 1 ? tahun - 1 : tahun;

        return {
            dari: `${tahunSebelumnya}-${pad(bulanSebelumnya)}-21`,
            sampai: `${tahun}-${pad(bulan)}-20`,
        };
    }

    return { dari: '', sampai: '' };
}

export function PeriodeSelector({
    value,
    onChange,
    tampilkanKustom = true,
}: {
    value: PeriodeValue;
    onChange: (next: PeriodeValue) => void;
    tampilkanKustom?: boolean;
}) {
    const tahunSekarang = new Date().getFullYear();
    const opsiTahun = [
        tahunSekarang - 2,
        tahunSekarang - 1,
        tahunSekarang,
        tahunSekarang + 1,
    ];

    const gantiMode = (mode: ModePeriode) => {
        if (mode === 'custom') {
            onChange({ ...value, mode_periode: 'custom' });

            return;
        }

        const rentang = hitungRentangPeriode(
            mode,
            value.periode_bulan,
            value.periode_tahun,
        );

        onChange({
            ...value,
            mode_periode: mode,
            dari: rentang.dari,
            sampai: rentang.sampai,
        });
    };

    const geserBulan = (delta: number) => {
        let bulan = value.periode_bulan + delta;
        let tahun = value.periode_tahun;

        if (bulan < 1) {
            bulan = 12;
            tahun -= 1;
        } else if (bulan > 12) {
            bulan = 1;
            tahun += 1;
        }

        const rentang = hitungRentangPeriode(value.mode_periode, bulan, tahun);

        onChange({
            ...value,
            periode_bulan: bulan,
            periode_tahun: tahun,
            dari: rentang.dari,
            sampai: rentang.sampai,
        });
    };

    const pilihBulanTahun = (bulan: number, tahun: number) => {
        const rentang = hitungRentangPeriode(value.mode_periode, bulan, tahun);

        onChange({
            ...value,
            periode_bulan: bulan,
            periode_tahun: tahun,
            dari: rentang.dari,
            sampai: rentang.sampai,
        });
    };

    return (
        <div className="flex flex-wrap items-center gap-2">
            {/* Switcher Mode */}
            <div className="inline-flex rounded-md border bg-muted/50 p-0.5 text-xs">
                <button
                    type="button"
                    onClick={() => gantiMode('bulanan')}
                    className={cn(
                        'rounded-sm px-2.5 py-1 font-medium transition-colors',
                        value.mode_periode === 'bulanan'
                            ? 'bg-background text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    Per Bulan
                </button>
                <button
                    type="button"
                    onClick={() => gantiMode('periode_21_20')}
                    className={cn(
                        'rounded-sm px-2.5 py-1 font-medium transition-colors',
                        value.mode_periode === 'periode_21_20'
                            ? 'bg-background text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    Periode 21–20
                </button>
                {tampilkanKustom && (
                    <button
                        type="button"
                        onClick={() => gantiMode('custom')}
                        className={cn(
                            'rounded-sm px-2.5 py-1 font-medium transition-colors',
                            value.mode_periode === 'custom'
                                ? 'bg-background text-foreground shadow-xs'
                                : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        Kustom
                    </button>
                )}
            </div>

            {value.mode_periode !== 'custom' ? (
                <div className="flex flex-wrap items-center gap-1.5">
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        className="size-8"
                        onClick={() => geserBulan(-1)}
                        aria-label="Periode sebelumnya"
                    >
                        <ChevronLeft className="size-4" />
                    </Button>
                    <NativeSelect
                        value={String(value.periode_bulan)}
                        onChange={(e) =>
                            pilihBulanTahun(
                                Number(e.target.value),
                                value.periode_tahun,
                            )
                        }
                        className="h-8 w-32 text-xs"
                        aria-label="Pilih bulan periode"
                    >
                        {NAMA_BULAN.map((nama, idx) => (
                            <option key={nama} value={String(idx + 1)}>
                                {nama}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect
                        value={String(value.periode_tahun)}
                        onChange={(e) =>
                            pilihBulanTahun(
                                value.periode_bulan,
                                Number(e.target.value),
                            )
                        }
                        className="h-8 w-20 text-xs"
                        aria-label="Pilih tahun periode"
                    >
                        {opsiTahun.map((t) => (
                            <option key={t} value={String(t)}>
                                {t}
                            </option>
                        ))}
                    </NativeSelect>
                    <Button
                        type="button"
                        size="icon"
                        variant="outline"
                        className="size-8"
                        onClick={() => geserBulan(1)}
                        aria-label="Periode berikutnya"
                    >
                        <ChevronRight className="size-4" />
                    </Button>
                    {value.dari && value.sampai && (
                        <span className="inline-flex items-center gap-1 rounded-md bg-muted/60 px-2 py-1 text-xs text-muted-foreground tabular-nums">
                            <CalendarRange className="size-3.5" />
                            {formatDate(value.dari)} –{' '}
                            {formatDate(value.sampai)}
                        </span>
                    )}
                </div>
            ) : (
                <div className="flex flex-wrap items-center gap-1.5">
                    <Input
                        type="date"
                        value={value.dari}
                        onChange={(e) =>
                            onChange({ ...value, dari: e.target.value })
                        }
                        className="h-8 w-36 text-xs"
                        aria-label="Dari tanggal"
                    />
                    <span className="text-xs text-muted-foreground">s.d.</span>
                    <Input
                        type="date"
                        value={value.sampai}
                        onChange={(e) =>
                            onChange({ ...value, sampai: e.target.value })
                        }
                        className="h-8 w-36 text-xs"
                        aria-label="Sampai tanggal"
                    />
                </div>
            )}
        </div>
    );
}
