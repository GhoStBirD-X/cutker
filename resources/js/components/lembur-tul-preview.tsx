import { AlertTriangle, Calculator, Clock, Utensils } from 'lucide-react';
import {
    BATAS_LEMBUR_HARIAN_HARI_KERJA,
    BATAS_LEMBUR_MINGGUAN_HARI_KERJA,
    formatAngkaId,
    formatPoinTul,
    hitungRentangLembur,
    hitungTul,
    isHariLibur,
    JAM_SHIFT_HARI_LIBUR,
    parseJamLembur,
} from '@/lib/lembur';
import type { Shift } from '@/types';

type Props = {
    jamLembur: string;
    tanggal: string;
    shift?: Pick<
        Shift,
        'nama_shift' | 'jam_mulai' | 'jam_selesai' | 'jam_selesai_jumat'
    > | null;
    hariLiburDates?: ReadonlySet<string> | readonly string[];
    jamKerjaMingguLain?: number;
    jamOtLainHariIni?: number;
    adaShiftRegulerHariIni?: boolean;
};

export function LemburTulPreview({
    jamLembur,
    tanggal,
    shift,
    hariLiburDates,
    jamKerjaMingguLain = 0,
    jamOtLainHariIni = 0,
    adaShiftRegulerHariIni = false,
}: Props) {
    const libur = isHariLibur(tanggal, hariLiburDates);
    const jamEntri = parseJamLembur(jamLembur);
    const baseLibur = libur && adaShiftRegulerHariIni ? JAM_SHIFT_HARI_LIBUR : 0;
    const totalJamHariIni =
        Math.round((baseLibur + jamOtLainHariIni + jamEntri) * 100) / 100;

    if (totalJamHariIni <= 0) {
        return null;
    }

    const hasil = hitungTul(totalJamHariIni, tanggal, hariLiburDates);
    const rentang =
        jamEntri > 0 ? hitungRentangLembur(shift, tanggal, jamEntri) : null;
    const totalMingguIni =
        hasil.jenisHari === 'hari_kerja'
            ? Math.round((jamKerjaMingguLain + jamEntri) * 100) / 100
            : jamKerjaMingguLain;
    const melebihiMingguan =
        hasil.jenisHari === 'hari_kerja' &&
        totalMingguIni > BATAS_LEMBUR_MINGGUAN_HARI_KERJA;

    return (
        <div className="space-y-1.5 rounded-md border border-orange-200/80 bg-orange-50/70 p-2.5 text-xs dark:border-orange-900/70 dark:bg-orange-950/30">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="inline-flex items-center gap-1 font-semibold text-orange-900 dark:text-orange-200">
                    <Calculator className="size-3.5" />
                    Perhitungan TUL Harian (PP 35/2021)
                </span>
                <span className="rounded bg-orange-200/80 px-1.5 py-0.5 font-semibold text-orange-950 dark:bg-orange-900/70 dark:text-orange-100">
                    {formatPoinTul(hasil.poinTul)}
                </span>
            </div>

            <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-muted-foreground">
                <span className="font-medium text-foreground">
                    {libur
                        ? baseLibur > 0
                            ? `Hari Libur (${JAM_SHIFT_HARI_LIBUR}j shift + ${formatAngkaId(jamOtLainHariIni + jamEntri, 2)}j OT = ${formatAngkaId(totalJamHariIni, 2)} jam)`
                            : `Hari Libur (${formatAngkaId(totalJamHariIni, 2)} jam)`
                        : jamOtLainHariIni > 0
                          ? `Hari Kerja (OT lain ${formatAngkaId(jamOtLainHariIni, 2)}j + ini ${formatAngkaId(jamEntri, 2)}j = ${formatAngkaId(totalJamHariIni, 2)} jam)`
                          : 'Hari Kerja Biasa'}
                </span>
                <span>&middot;</span>
                <span>
                    {hasil.rincian
                        .map(
                            (r) =>
                                `${formatAngkaId(r.jam, 2)} jam × ${formatAngkaId(r.pengali, 1)}`,
                        )
                        .join(' + ')}{' '}
                    = <strong>{formatAngkaId(hasil.poinTul)} TUL</strong>
                </span>
            </div>

            {rentang && (
                <div className="flex flex-wrap items-center gap-1 text-[11px] text-muted-foreground">
                    <Clock className="size-3 shrink-0" />
                    <span>
                        Istirahat {rentang.istirahatMenit} mnt (
                        {rentang.istirahatMulai}–{rentang.istirahatSelesai}
                        {rentang.pakaiJamJumat ? ", Jum'atan" : ''}) &rarr;{' '}
                        {baseLibur > 0 ? 'OT tambahan:' : 'OT:'}{' '}
                        <strong className="text-foreground">
                            {rentang.mulai} – {rentang.selesai}
                            {rentang.lewatHari ? ' (+1 hari)' : ''}
                        </strong>
                    </span>
                </div>
            )}

            {hasil.berhakMakan && (
                <div className="flex items-center gap-1 text-[11px] text-emerald-800 dark:text-emerald-300">
                    <Utensils className="size-3 shrink-0" />
                    <span>
                        Lembur &ge; 4 jam: berhak makan &amp; minum min. 1.400
                        kkal (PP 35/2021 Ps. 29).
                    </span>
                </div>
            )}

            {(hasil.melebihiBatasHarian || melebihiMingguan) && (
                <div className="flex items-start gap-1.5 rounded border border-amber-300 bg-amber-100/80 px-2 py-1 text-[11px] text-amber-950 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-200">
                    <AlertTriangle className="mt-0.5 size-3.5 shrink-0" />
                    <div className="space-y-0.5">
                        {hasil.melebihiBatasHarian && (
                            <div>
                                Total lembur hari kerja hari ini (
                                {formatAngkaId(totalJamHariIni, 2)} jam)
                                melebihi batas PP 35/2021 (maks.{' '}
                                {BATAS_LEMBUR_HARIAN_HARI_KERJA} jam/hari).
                                Tetap dapat disimpan.
                            </div>
                        )}
                        {melebihiMingguan && (
                            <div>
                                Total lembur hari kerja minggu ini (
                                {formatAngkaId(totalMingguIni, 2)} jam) melebihi
                                batas PP 35/2021 (maks.{' '}
                                {BATAS_LEMBUR_MINGGUAN_HARI_KERJA} jam/minggu).
                            </div>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
