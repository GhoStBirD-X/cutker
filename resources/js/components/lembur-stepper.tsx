import { Minus, Plus, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    formatAngkaId,
    formatJamValue,
    LEMBUR_MAX_JAM,
    LEMBUR_STEP_JAM,
    parseJamLembur,
    PRESET_JAM_LEMBUR,
} from '@/lib/lembur';

type Props = {
    id?: string;
    value: string;
    onChange: (value: string) => void;
    compact?: boolean;
};

export function LemburStepper({ id, value, onChange, compact = false }: Props) {
    const jamSaatIni = parseJamLembur(value);

    const kurang = () => {
        const next = Math.max(
            0,
            Math.round((jamSaatIni - LEMBUR_STEP_JAM) * 100) / 100,
        );
        onChange(formatJamValue(next));
    };

    const tambah = () => {
        const next = Math.min(
            LEMBUR_MAX_JAM,
            Math.round((jamSaatIni + LEMBUR_STEP_JAM) * 100) / 100,
        );
        onChange(formatJamValue(next));
    };

    return (
        <div className="space-y-1.5">
            <div className="flex flex-wrap items-center gap-1.5">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className={
                        compact ? 'h-8 px-2 text-xs' : 'h-9 px-2.5 text-xs'
                    }
                    disabled={jamSaatIni <= 0}
                    onClick={kurang}
                    aria-label="Kurangi 0,5 jam"
                >
                    <Minus className="size-3.5" />
                    0,5j
                </Button>
                <div className="relative flex min-w-28 flex-1 items-center">
                    <Input
                        id={id}
                        type="number"
                        inputMode="decimal"
                        min={0}
                        max={LEMBUR_MAX_JAM}
                        step="any"
                        placeholder="0"
                        className={
                            compact
                                ? 'h-8 pr-10 text-xs'
                                : 'h-9 pr-10 text-sm'
                        }
                        value={value}
                        onChange={(e) => onChange(e.target.value)}
                    />
                    <span className="pointer-events-none absolute right-2.5 text-xs text-muted-foreground">
                        jam
                    </span>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className={
                        compact ? 'h-8 px-2 text-xs' : 'h-9 px-2.5 text-xs'
                    }
                    disabled={jamSaatIni >= LEMBUR_MAX_JAM}
                    onClick={tambah}
                    aria-label="Tambah 0,5 jam"
                >
                    <Plus className="size-3.5" />
                    0,5j
                </Button>
                {value !== '' && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className={compact ? 'size-8' : 'size-9'}
                        onClick={() => onChange('')}
                        aria-label="Hapus lembur"
                        title="Hapus lembur"
                    >
                        <X className="size-3.5" />
                    </Button>
                )}
            </div>
            <div className="flex flex-wrap gap-1">
                {PRESET_JAM_LEMBUR.map((jam) => {
                    const aktif = jamSaatIni === jam;

                    return (
                        <Button
                            key={jam}
                            type="button"
                            size="sm"
                            variant={aktif ? 'default' : 'outline'}
                            className="h-6 px-2 text-[11px]"
                            onClick={() => onChange(formatJamValue(jam))}
                        >
                            {formatAngkaId(jam, 2)} jam
                        </Button>
                    );
                })}
            </div>
        </div>
    );
}
