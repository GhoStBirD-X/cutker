import {
    FileText,
    Printer,
    RectangleHorizontal,
    RectangleVertical,
} from 'lucide-react';
import { estimasiKeterbacaanCetak } from '@/components/jadwal-shift-print-sheet';
import type { PrintOrientasi } from '@/components/jadwal-shift-print-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { cn } from '@/lib/utils';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    tanggalLabel: string;
    totalBodyRows: number;
    orientasi: PrintOrientasi;
    onOrientasiChange: (orientasi: PrintOrientasi) => void;
    jumlahHalaman: number;
    onJumlahHalamanChange: (jumlahHalaman: number) => void;
    onPrint: () => void;
};

const PILIHAN_HALAMAN_CEPAT = [1, 2, 3, 4] as const;

export function JadwalShiftPrintDialog({
    open,
    onOpenChange,
    tanggalLabel,
    totalBodyRows,
    orientasi,
    onOrientasiChange,
    jumlahHalaman,
    onJumlahHalamanChange,
    onPrint,
}: Props) {
    const maxHalaman = Math.max(1, Math.min(10, Math.max(1, totalBodyRows)));
    const estimasi = estimasiKeterbacaanCetak(
        totalBodyRows,
        orientasi,
        jumlahHalaman,
    );

    const statusBadgeClass =
        estimasi.status === 'sangat_jelas'
            ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
            : estimasi.status === 'jelas'
              ? 'border-sky-500/40 bg-sky-500/10 text-sky-700 dark:text-sky-300'
              : 'border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-300';

    const handleInputHalaman = (value: string) => {
        const parsed = Number.parseInt(value, 10);

        if (Number.isNaN(parsed)) {
            onJumlahHalamanChange(1);

            return;
        }

        onJumlahHalamanChange(Math.max(1, Math.min(maxHalaman, parsed)));
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-md print:hidden">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <Printer className="size-4 text-primary" />
                        Pengaturan Cetak Daftar Shift
                    </DialogTitle>
                    <DialogDescription className="capitalize">
                        {tanggalLabel} · Atur orientasi kertas dan jumlah
                        halaman cetak sebelum mencetak.
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-4">
                    <div className="space-y-2">
                        <Label className="text-xs font-semibold">
                            Model Layout (Orientasi Kertas A4)
                        </Label>
                        <div className="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                onClick={() => onOrientasiChange('landscape')}
                                className={cn(
                                    'flex flex-col items-start gap-1 rounded-lg border p-3 text-left transition-colors',
                                    orientasi === 'landscape'
                                        ? 'border-primary bg-primary/10 text-foreground'
                                        : 'border-border hover:bg-muted/50',
                                )}
                            >
                                <div className="flex items-center gap-1.5 text-sm font-semibold">
                                    <RectangleHorizontal className="size-4 text-primary" />
                                    Landscape
                                </div>
                                <span className="text-[11px] text-muted-foreground">
                                    Mendatar (297 × 210 mm). Kolom nama &amp;
                                    pos lebih lega.
                                </span>
                            </button>

                            <button
                                type="button"
                                onClick={() => onOrientasiChange('portrait')}
                                className={cn(
                                    'flex flex-col items-start gap-1 rounded-lg border p-3 text-left transition-colors',
                                    orientasi === 'portrait'
                                        ? 'border-primary bg-primary/10 text-foreground'
                                        : 'border-border hover:bg-muted/50',
                                )}
                            >
                                <div className="flex items-center gap-1.5 text-sm font-semibold">
                                    <RectangleVertical className="size-4 text-primary" />
                                    Portrait
                                </div>
                                <span className="text-[11px] text-muted-foreground">
                                    Tegak (210 × 297 mm). Muat lebih banyak
                                    baris ke bawah.
                                </span>
                            </button>
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label
                            htmlFor="cetak_jumlah_halaman"
                            className="text-xs font-semibold"
                        >
                            Jumlah Halaman Cetak
                        </Label>
                        <div className="flex flex-wrap items-center gap-1.5">
                            {PILIHAN_HALAMAN_CEPAT.map((hal) => {
                                const disabled = hal > maxHalaman;
                                const active = estimasi.halamanEfektif === hal;

                                return (
                                    <Button
                                        key={hal}
                                        type="button"
                                        size="sm"
                                        variant={active ? 'default' : 'outline'}
                                        disabled={disabled}
                                        onClick={() =>
                                            onJumlahHalamanChange(hal)
                                        }
                                        className="h-8 px-3 text-xs"
                                    >
                                        {hal} Hal
                                    </Button>
                                );
                            })}
                            <div className="ml-auto flex items-center gap-1.5">
                                <Label
                                    htmlFor="cetak_jumlah_halaman"
                                    className="text-xs text-muted-foreground"
                                >
                                    Lainnya:
                                </Label>
                                <Input
                                    id="cetak_jumlah_halaman"
                                    type="number"
                                    min={1}
                                    max={maxHalaman}
                                    value={estimasi.halamanEfektif}
                                    onChange={(e) =>
                                        handleInputHalaman(e.target.value)
                                    }
                                    className="h-8 w-16 text-center text-xs"
                                />
                            </div>
                        </div>
                        <p className="text-[11px] text-muted-foreground">
                            Jika lebih dari 1 halaman, sistem membagi baris
                            secara seimbang, mengulang header tabel di setiap
                            halaman, dan meletakkan tanda tangan di halaman
                            terakhir.
                        </p>
                    </div>

                    <div className="rounded-lg border bg-muted/40 p-3 text-xs">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-1.5 font-medium">
                                <FileText className="size-3.5 text-muted-foreground" />
                                <span>
                                    {totalBodyRows} baris →{' '}
                                    {estimasi.halamanEfektif} halaman (
                                    {orientasi === 'landscape'
                                        ? 'Landscape'
                                        : 'Portrait'}
                                    )
                                </span>
                            </div>
                            <Badge
                                variant="outline"
                                className={cn('text-[11px]', statusBadgeClass)}
                            >
                                {estimasi.label}
                            </Badge>
                        </div>
                        {estimasi.saran && (
                            <p className="mt-1.5 text-[11px] text-amber-700 dark:text-amber-300">
                                {estimasi.saran}
                            </p>
                        )}
                    </div>
                </div>

                <DialogFooter className="gap-2 sm:gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => onOpenChange(false)}
                    >
                        Batal
                    </Button>
                    <Button type="button" size="sm" onClick={onPrint}>
                        <Printer className="size-4" />
                        Cetak Sekarang
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
