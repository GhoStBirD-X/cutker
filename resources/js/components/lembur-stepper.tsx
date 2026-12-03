import { Minus, Plus, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import {
    jamKeMenit,
    LEMBUR_MAX_MENIT,
    LEMBUR_STEP_MENIT,
    menitKeJamValue,
    OPSI_LEMBUR_45_MENIT,
} from '@/lib/lembur';

type Props = {
    id?: string;
    value: string;
    onChange: (value: string) => void;
    compact?: boolean;
};

export function LemburStepper({ id, value, onChange, compact = false }: Props) {
    const menitSaatIni = jamKeMenit(value);
    const normalizedValue = menitKeJamValue(menitSaatIni);
    const cocokOpsi =
        normalizedValue === '' ||
        OPSI_LEMBUR_45_MENIT.some((o) => o.jamValue === normalizedValue);

    const kurang = () => {
        const next = Math.max(0, menitSaatIni - LEMBUR_STEP_MENIT);
        onChange(menitKeJamValue(next));
    };

    const tambah = () => {
        const next = Math.min(
            LEMBUR_MAX_MENIT,
            menitSaatIni + LEMBUR_STEP_MENIT,
        );
        onChange(menitKeJamValue(next));
    };

    return (
        <div className="flex flex-wrap items-center gap-1.5">
            <Button
                type="button"
                variant="outline"
                size="sm"
                className={compact ? 'h-8 px-2 text-xs' : 'h-9 px-2.5 text-xs'}
                disabled={menitSaatIni <= 0}
                onClick={kurang}
                aria-label="Kurangi 45 menit"
            >
                <Minus className="size-3.5" />
                45m
            </Button>
            <NativeSelect
                id={id}
                wrapperClassName="min-w-40 flex-1"
                className={compact ? 'h-8 text-xs' : 'h-9 text-sm'}
                value={normalizedValue}
                onChange={(e) => onChange(e.target.value)}
            >
                <option value="">Tidak lembur</option>
                {!cocokOpsi && normalizedValue !== '' && (
                    <option value={normalizedValue}>
                        {menitSaatIni} menit ({normalizedValue} jam)
                    </option>
                )}
                {OPSI_LEMBUR_45_MENIT.map((opsi) => (
                    <option key={opsi.menit} value={opsi.jamValue}>
                        {opsi.label} ({opsi.menit} mnt)
                    </option>
                ))}
            </NativeSelect>
            <Button
                type="button"
                variant="outline"
                size="sm"
                className={compact ? 'h-8 px-2 text-xs' : 'h-9 px-2.5 text-xs'}
                disabled={menitSaatIni >= LEMBUR_MAX_MENIT}
                onClick={tambah}
                aria-label="Tambah 45 menit"
            >
                <Plus className="size-3.5" />
                45m
            </Button>
            {menitSaatIni > 0 && (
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
    );
}
