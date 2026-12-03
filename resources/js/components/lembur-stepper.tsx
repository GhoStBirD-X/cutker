import { Calculator, Clock, Minus, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    formatAngkaId,
    formatJamValue,
    hitungTul,
    isHariLibur,
    jamKeJamMenit,
    jamMenitKeJam,
    LEMBUR_MAX_JAM,
    maxTulEntri,
    parseJamLembur,
    PRESET_DURASI_HARI_KERJA,
    PRESET_DURASI_HARI_LIBUR,
    PRESET_MENIT_LEMBUR,
    PRESET_TUL_HARI_KERJA,
    PRESET_TUL_HARI_LIBUR,
    tulKeJam,
} from '@/lib/lembur';

type InputMode = 'tul' | 'jam_menit';

type Props = {
    id?: string;
    value: string;
    onChange: (value: string) => void;
    tanggal: string;
    hariLiburDates?: ReadonlySet<string> | readonly string[];
    jamOtLainHariIni?: number;
    compact?: boolean;
};

const TUL_STEP = 0.5;

function round3(val: number): number {
    return Math.round(val * 1000) / 1000;
}

function formatInputNumber(val: number): string {
    if (val <= 0) {
        return '';
    }

    return Number(val.toFixed(3)).toString();
}

export function LemburStepper({
    id,
    value,
    onChange,
    tanggal,
    hariLiburDates,
    jamOtLainHariIni = 0,
    compact = false,
}: Props) {
    const [mode, setMode] = useState<InputMode>('tul');
    const [tulDraft, setTulDraft] = useState<string | null>(null);

    const libur = isHariLibur(tanggal, hariLiburDates);
    const jamSaatIni = parseJamLembur(value);
    const tulSebelumnya =
        jamOtLainHariIni > 0
            ? hitungTul(jamOtLainHariIni, tanggal, hariLiburDates).poinTul
            : 0;
    const tulSaatIni =
        jamSaatIni > 0
            ? round3(
                  Math.max(
                      0,
                      hitungTul(
                          jamOtLainHariIni + jamSaatIni,
                          tanggal,
                          hariLiburDates,
                      ).poinTul - tulSebelumnya,
                  ),
              )
            : 0;
    const maxTul = maxTulEntri(tanggal, hariLiburDates, jamOtLainHariIni);

    const { jam: jamBagian, menit: menitBagian } = jamKeJamMenit(jamSaatIni);

    const setDariTul = (tulTarget: number) => {
        const clamped = Math.max(0, Math.min(maxTul, round3(tulTarget)));
        setTulDraft(null);

        if (clamped <= 0) {
            onChange('');

            return;
        }

        const jamBaru = tulKeJam(
            clamped,
            tanggal,
            hariLiburDates,
            jamOtLainHariIni,
        );
        onChange(formatJamValue(jamBaru));
    };

    const handleTulInputChange = (raw: string) => {
        setTulDraft(raw);

        if (raw.trim() === '') {
            onChange('');

            return;
        }

        const normalized = raw.trim().replace(',', '.');
        const num = Number(normalized);

        if (Number.isNaN(num) || num <= 0) {
            onChange('');

            return;
        }

        const clamped = Math.min(maxTul, num);
        const jamBaru = tulKeJam(
            clamped,
            tanggal,
            hariLiburDates,
            jamOtLainHariIni,
        );
        onChange(formatJamValue(jamBaru));
    };

    const setDariJamMenit = (nextJam: number, nextMenit: number) => {
        const jamAman = Math.max(
            0,
            Math.min(LEMBUR_MAX_JAM, Math.floor(nextJam || 0)),
        );
        const menitAman =
            jamAman >= LEMBUR_MAX_JAM
                ? 0
                : Math.max(0, Math.min(59, Math.floor(nextMenit || 0)));

        setTulDraft(null);
        const totalJam = jamMenitKeJam(jamAman, menitAman);
        onChange(formatJamValue(totalJam));
    };

    const gantiMode = (nextMode: InputMode) => {
        setTulDraft(null);
        setMode(nextMode);
    };

    const presetTul = libur ? PRESET_TUL_HARI_LIBUR : PRESET_TUL_HARI_KERJA;
    const presetDurasi = libur
        ? PRESET_DURASI_HARI_LIBUR
        : PRESET_DURASI_HARI_KERJA;

    const displayedTul =
        tulDraft !== null ? tulDraft : formatInputNumber(tulSaatIni);

    return (
        <div className="space-y-2">
            <div className="inline-flex rounded-md border bg-muted/40 p-0.5">
                <Button
                    type="button"
                    size="sm"
                    variant={mode === 'tul' ? 'default' : 'ghost'}
                    className="h-7 gap-1 px-2.5 text-xs"
                    onClick={() => gantiMode('tul')}
                >
                    <Calculator className="size-3.5" />
                    Input TUL
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant={mode === 'jam_menit' ? 'default' : 'ghost'}
                    className="h-7 gap-1 px-2.5 text-xs"
                    onClick={() => gantiMode('jam_menit')}
                >
                    <Clock className="size-3.5" />
                    Jam &amp; Menit
                </Button>
            </div>

            {mode === 'tul' ? (
                <div className="space-y-1.5">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className={
                                compact
                                    ? 'h-8 px-2 text-xs'
                                    : 'h-9 px-2.5 text-xs'
                            }
                            disabled={tulSaatIni <= 0}
                            onClick={() => setDariTul(tulSaatIni - TUL_STEP)}
                            aria-label="Kurangi 0,5 TUL"
                        >
                            <Minus className="size-3.5" />
                            0,5
                        </Button>
                        <div className="relative flex min-w-28 flex-1 items-center">
                            <Input
                                id={id}
                                type="number"
                                inputMode="decimal"
                                min={0}
                                max={maxTul}
                                step="any"
                                placeholder="0"
                                className={
                                    compact
                                        ? 'h-8 pr-11 text-xs'
                                        : 'h-9 pr-11 text-sm'
                                }
                                value={displayedTul}
                                onChange={(e) =>
                                    handleTulInputChange(e.target.value)
                                }
                                onBlur={() => setTulDraft(null)}
                            />
                            <span className="pointer-events-none absolute right-2.5 text-xs font-medium text-muted-foreground">
                                TUL
                            </span>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className={
                                compact
                                    ? 'h-8 px-2 text-xs'
                                    : 'h-9 px-2.5 text-xs'
                            }
                            disabled={tulSaatIni >= maxTul}
                            onClick={() => setDariTul(tulSaatIni + TUL_STEP)}
                            aria-label="Tambah 0,5 TUL"
                        >
                            <Plus className="size-3.5" />
                            0,5
                        </Button>
                        {value !== '' && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className={compact ? 'size-8' : 'size-9'}
                                onClick={() => {
                                    setTulDraft(null);
                                    onChange('');
                                }}
                                aria-label="Kosongkan OT"
                                title="Kosongkan OT"
                            >
                                <X className="size-3.5" />
                            </Button>
                        )}
                    </div>
                    <div className="flex flex-wrap gap-1">
                        {presetTul
                            .filter((t) => t <= maxTul)
                            .map((tulPreset) => {
                                const aktif =
                                    Math.abs(tulSaatIni - tulPreset) < 0.005;

                                return (
                                    <Button
                                        key={tulPreset}
                                        type="button"
                                        size="sm"
                                        variant={aktif ? 'default' : 'outline'}
                                        className="h-6 px-2 text-[11px]"
                                        onClick={() => setDariTul(tulPreset)}
                                    >
                                        {formatAngkaId(tulPreset, 2)} TUL
                                    </Button>
                                );
                            })}
                    </div>
                </div>
            ) : (
                <div className="space-y-1.5">
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="relative flex min-w-24 flex-1 items-center">
                            <Input
                                id={id}
                                type="number"
                                inputMode="numeric"
                                min={0}
                                max={LEMBUR_MAX_JAM}
                                step={1}
                                placeholder="0"
                                aria-label="Jam lembur"
                                className={
                                    compact
                                        ? 'h-8 pr-10 text-xs'
                                        : 'h-9 pr-10 text-sm'
                                }
                                value={jamSaatIni > 0 ? String(jamBagian) : ''}
                                onChange={(e) => {
                                    const raw = e.target.value;

                                    if (raw === '') {
                                        setDariJamMenit(0, menitBagian);

                                        return;
                                    }

                                    setDariJamMenit(Number(raw), menitBagian);
                                }}
                            />
                            <span className="pointer-events-none absolute right-2.5 text-xs text-muted-foreground">
                                jam
                            </span>
                        </div>
                        <div className="relative flex min-w-24 flex-1 items-center">
                            <Input
                                id={id ? `${id}_menit` : undefined}
                                type="number"
                                inputMode="numeric"
                                min={0}
                                max={59}
                                step={1}
                                placeholder="0"
                                aria-label="Menit lembur"
                                disabled={jamBagian >= LEMBUR_MAX_JAM}
                                className={
                                    compact
                                        ? 'h-8 pr-12 text-xs'
                                        : 'h-9 pr-12 text-sm'
                                }
                                value={
                                    jamSaatIni > 0 ? String(menitBagian) : ''
                                }
                                onChange={(e) => {
                                    const raw = e.target.value;

                                    if (raw === '') {
                                        setDariJamMenit(jamBagian, 0);

                                        return;
                                    }

                                    setDariJamMenit(jamBagian, Number(raw));
                                }}
                            />
                            <span className="pointer-events-none absolute right-2.5 text-xs text-muted-foreground">
                                menit
                            </span>
                        </div>
                        {value !== '' && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className={compact ? 'size-8' : 'size-9'}
                                onClick={() => onChange('')}
                                aria-label="Kosongkan OT"
                                title="Kosongkan OT"
                            >
                                <X className="size-3.5" />
                            </Button>
                        )}
                    </div>
                    <div className="flex flex-wrap items-center gap-1">
                        <span className="mr-0.5 text-[10px] text-muted-foreground">
                            Menit:
                        </span>
                        {PRESET_MENIT_LEMBUR.map((mnt) => {
                            const aktif =
                                jamSaatIni > 0 && menitBagian === mnt;

                            return (
                                <Button
                                    key={mnt}
                                    type="button"
                                    size="sm"
                                    variant={aktif ? 'default' : 'outline'}
                                    disabled={
                                        jamBagian >= LEMBUR_MAX_JAM && mnt > 0
                                    }
                                    className="h-6 px-2 text-[11px]"
                                    onClick={() =>
                                        setDariJamMenit(jamBagian, mnt)
                                    }
                                >
                                    {mnt} mnt
                                </Button>
                            );
                        })}
                    </div>
                    <div className="flex flex-wrap items-center gap-1">
                        <span className="mr-0.5 text-[10px] text-muted-foreground">
                            Cepat:
                        </span>
                        {presetDurasi.map((preset) => {
                            const aktif =
                                jamSaatIni > 0 &&
                                jamBagian === preset.jam &&
                                menitBagian === preset.menit;

                            return (
                                <Button
                                    key={`${preset.jam}-${preset.menit}`}
                                    type="button"
                                    size="sm"
                                    variant={aktif ? 'default' : 'outline'}
                                    className="h-6 px-2 text-[11px]"
                                    onClick={() =>
                                        setDariJamMenit(
                                            preset.jam,
                                            preset.menit,
                                        )
                                    }
                                >
                                    {preset.jam}j {preset.menit}m
                                </Button>
                            );
                        })}
                    </div>
                </div>
            )}
        </div>
    );
}
