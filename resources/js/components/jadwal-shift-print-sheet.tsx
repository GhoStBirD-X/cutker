import { Fragment, useCallback, useEffect, useRef } from 'react';
import logoFull from '@/images/logo-kkp-full.png';
import {
    formatJamShift,
    formatPoinTul,
    hitungTul,
    hitungTulPerLembur,
    isJamJumatAktif,
} from '@/lib/lembur';
import { getPosKerjaStyle } from '@/lib/pos-kerja-style';
import { cn } from '@/lib/utils';
import type { Departemen, JadwalShift, Lembur, PosKerja, Shift } from '@/types';

type PosRow = {
    key: string;
    pos: PosKerja | null;
    namaPos: string;
    byShift: Map<number, JadwalShift[]>;
    lemburByShift: Map<number, Lembur[]>;
};

type PrintSlot =
    | { kind: 'jadwal'; key: string; jadwal: JadwalShift }
    | { kind: 'lembur'; key: string; lembur: Lembur };

type Props = {
    selectedDate: string;
    tanggalLabel: string;
    departemen: Departemen | null;
    shifts: Shift[];
    rows: PosRow[];
    hariLiburDates?: ReadonlySet<string> | readonly string[];
};

// A4 landscape (297mm × 210mm). Target konservatif 272mm × 180mm agar muat 1 halaman
// penuh baik di Chrome, Edge, maupun Firefox (termasuk jika margin default 0.5in & header/footer aktif).
const PRINT_MEASURE_WIDTH_MM = 272;
const PRINT_TARGET_HEIGHT_MM = 180;
const CSS_PX_PER_MM = 96 / 25.4;

const MAX_FONT_PX = 10.5;
const MIN_NATIVE_FONT_PX = 4.5;

function terapkanTipografiCetak(root: HTMLElement, fontPx: number): void {
    const t = Math.max(0, Math.min(1, (fontPx - 5.0) / (MAX_FONT_PX - 5.0)));

    const lineHeight = 1.02 + 0.18 * t;
    const padY = 2.2 * t * t;
    const logoH = Math.round(24 + 16 * t);
    const headerPb = 2 + 4 * t;
    const headerMb = 3 + 5 * t;
    const deptSize = 8 + 3 * t;
    const titleSize = 11 + 5 * t;
    const dateSize = 8.5 + 3.5 * t;
    const thSize = Math.max(fontPx, 6.5 + 3.5 * t);
    const thSubSize = Math.max(fontPx * 0.85, 5.5 + 3 * t);
    const thPadY = 1 + 2.5 * t;
    const otSize = Math.max(4.5, fontPx * 0.78);
    const footerMt = 3 + 5 * t;
    const footerSize = 7.5 + 2.5 * t;
    const footerNoteSize = 6.5 + 2.5 * t;
    const sigGap = Math.round(16 + 16 * t);

    root.style.setProperty('--print-font-size', `${fontPx.toFixed(2)}px`);
    root.style.setProperty('--print-line-height', lineHeight.toFixed(3));
    root.style.setProperty('--print-pad-y', `${padY.toFixed(2)}px`);
    root.style.setProperty('--print-logo-h', `${logoH}px`);
    root.style.setProperty('--print-header-pb', `${headerPb.toFixed(1)}px`);
    root.style.setProperty('--print-header-mb', `${headerMb.toFixed(1)}px`);
    root.style.setProperty('--print-dept-size', `${deptSize.toFixed(1)}px`);
    root.style.setProperty('--print-title-size', `${titleSize.toFixed(1)}px`);
    root.style.setProperty('--print-date-size', `${dateSize.toFixed(1)}px`);
    root.style.setProperty('--print-th-size', `${thSize.toFixed(2)}px`);
    root.style.setProperty('--print-th-sub-size', `${thSubSize.toFixed(2)}px`);
    root.style.setProperty('--print-th-pad-y', `${thPadY.toFixed(1)}px`);
    root.style.setProperty('--print-ot-size', `${otSize.toFixed(2)}px`);
    root.style.setProperty('--print-footer-mt', `${footerMt.toFixed(1)}px`);
    root.style.setProperty('--print-footer-size', `${footerSize.toFixed(1)}px`);
    root.style.setProperty(
        '--print-footer-note-size',
        `${footerNoteSize.toFixed(1)}px`,
    );
    root.style.setProperty('--print-sig-gap', `${sigGap}px`);
}

export function JadwalShiftPrintSheet({
    selectedDate,
    tanggalLabel,
    departemen,
    shifts,
    rows,
    hariLiburDates,
}: Props) {
    const rootRef = useRef<HTMLDivElement>(null);
    const innerRef = useRef<HTMLDivElement>(null);

    const nomorPerShift = new Map<number, number>();
    const nomorSlot = new Map<string, number>();

    // Hitung total jam & poin TUL kumulatif per karyawan pada hari ini
    const jamPerKaryawan = new Map<number, number>();
    const semuaLemburHariIni: Lembur[] = [];

    const slotsByRowShift = new Map<string, PrintSlot[]>();
    const maxSlotsByRow = new Map<string, number>();
    let totalBodyRows = 0;

    for (const row of rows) {
        let rowMaxSlots = 1;

        for (const shift of shifts) {
            const jadwals = row.byShift.get(shift.id) ?? [];
            const lemburs = row.lemburByShift.get(shift.id) ?? [];
            semuaLemburHariIni.push(...lemburs);
            const slots: PrintSlot[] = [
                ...jadwals.map((jadwal): PrintSlot => ({
                    kind: 'jadwal',
                    key: `j-${jadwal.id}`,
                    jadwal,
                })),
                ...lemburs.map((lembur): PrintSlot => ({
                    kind: 'lembur',
                    key: `l-${lembur.id}`,
                    lembur,
                })),
            ];

            slotsByRowShift.set(`${row.key}-${shift.id}`, slots);

            if (slots.length > rowMaxSlots) {
                rowMaxSlots = slots.length;
            }

            for (const slot of slots) {
                const nextNo = (nomorPerShift.get(shift.id) ?? 0) + 1;
                nomorPerShift.set(shift.id, nextNo);
                nomorSlot.set(slot.key, nextNo);

                if (slot.kind === 'lembur') {
                    jamPerKaryawan.set(
                        slot.lembur.karyawan_id,
                        (jamPerKaryawan.get(slot.lembur.karyawan_id) ?? 0) +
                            Number(slot.lembur.jam_lembur),
                    );
                }
            }
        }

        maxSlotsByRow.set(row.key, rowMaxSlots);
        totalBodyRows += rowMaxSlots;
    }

    const sesuaikanSatuHalaman = useCallback(() => {
        const root = rootRef.current;
        const inner = innerRef.current;

        if (!root || !inner) {
            return;
        }

        const wasHidden = window.getComputedStyle(root).display === 'none';

        if (wasHidden) {
            root.style.display = 'block';
            root.style.position = 'fixed';
            root.style.left = '-100000px';
            root.style.top = '0';
            root.style.width = `${PRINT_MEASURE_WIDTH_MM}mm`;
            root.style.visibility = 'hidden';
            root.style.pointerEvents = 'none';
        }

        root.style.setProperty('--print-inner-width', '100%');
        root.style.setProperty('--print-transform', 'none');
        root.style.setProperty('--print-wrapper-height', 'auto');
        root.style.setProperty('--print-wrapper-overflow', 'visible');
        inner.style.width = '100%';
        inner.style.transform = 'none';

        const measureWidthPx = PRINT_MEASURE_WIDTH_MM * CSS_PX_PER_MM;
        const targetHeightPx = PRINT_TARGET_HEIGHT_MM * CSS_PX_PER_MM;
        const measuredWidthPx = wasHidden
            ? measureWidthPx
            : Math.min(
                  root.getBoundingClientRect().width || measureWidthPx,
                  287 * CSS_PX_PER_MM,
              );

        // 1. Cari ukuran huruf native terbesar yang muat 1 halaman tanpa transform/scale
        //    agar semua garis tabel 1px tetap tajam dan tidak pecah halaman di Firefox/Chrome.
        terapkanTipografiCetak(root, MAX_FONT_PX);

        let fitsNatively =
            inner.scrollHeight <= targetHeightPx &&
            inner.scrollWidth <= measuredWidthPx + 1;

        if (!fitsNatively) {
            terapkanTipografiCetak(root, MIN_NATIVE_FONT_PX);

            const fitsAtMin =
                inner.scrollHeight <= targetHeightPx &&
                inner.scrollWidth <= measuredWidthPx + 1;

            if (fitsAtMin) {
                let low = MIN_NATIVE_FONT_PX;
                let high = MAX_FONT_PX;
                let best = MIN_NATIVE_FONT_PX;

                for (let iter = 0; iter < 8; iter++) {
                    const mid = (low + high) / 2;
                    terapkanTipografiCetak(root, mid);

                    if (
                        inner.scrollHeight <= targetHeightPx &&
                        inner.scrollWidth <= measuredWidthPx + 1
                    ) {
                        best = mid;
                        low = mid;
                    } else {
                        high = mid;
                    }
                }

                terapkanTipografiCetak(root, best);
                fitsNatively = true;
            }
        }

        // 2. Fallback skala proporsional hanya jika jumlah baris sangat ekstrem (> ~120 baris)
        let fallbackScale = 1;
        let scaledHeightPx = 0;

        if (!fitsNatively) {
            const naturalHeight = inner.scrollHeight;
            const naturalWidth = inner.scrollWidth;
            const scaleY =
                naturalHeight > targetHeightPx
                    ? targetHeightPx / naturalHeight
                    : 1;
            const scaleX =
                naturalWidth > measuredWidthPx
                    ? measuredWidthPx / naturalWidth
                    : 1;
            let candidateScale = Math.max(0.1, Math.min(1, scaleY, scaleX));

            inner.style.width = `${100 / candidateScale}%`;
            let widenedHeight = inner.scrollHeight;

            if (widenedHeight * candidateScale > targetHeightPx) {
                candidateScale = Math.max(
                    0.1,
                    Math.min(candidateScale, targetHeightPx / widenedHeight),
                );
                inner.style.width = `${100 / candidateScale}%`;
                widenedHeight = inner.scrollHeight;
            }

            fallbackScale = candidateScale;
            scaledHeightPx = Math.min(
                Math.floor(targetHeightPx),
                Math.ceil(widenedHeight * candidateScale),
            );
        }

        inner.style.width = '';
        inner.style.transform = '';

        if (wasHidden) {
            root.style.display = '';
            root.style.position = '';
            root.style.left = '';
            root.style.top = '';
            root.style.width = '';
            root.style.visibility = '';
            root.style.pointerEvents = '';
        }

        if (fallbackScale < 0.999) {
            const scaleStr = fallbackScale.toFixed(4);
            root.style.setProperty(
                '--print-inner-width',
                `${(100 / fallbackScale).toFixed(4)}%`,
            );
            root.style.setProperty('--print-transform', `scale(${scaleStr})`);
            root.style.setProperty(
                '--print-wrapper-height',
                `${scaledHeightPx}px`,
            );
            root.style.setProperty('--print-wrapper-overflow', 'hidden');
        } else {
            root.style.setProperty('--print-inner-width', '100%');
            root.style.setProperty('--print-transform', 'none');
            root.style.setProperty('--print-wrapper-height', 'auto');
            root.style.setProperty('--print-wrapper-overflow', 'visible');
        }
    }, []);

    useEffect(() => {
        sesuaikanSatuHalaman();

        window.addEventListener('beforeprint', sesuaikanSatuHalaman);

        return () => {
            window.removeEventListener('beforeprint', sesuaikanSatuHalaman);
        };
    }, [
        sesuaikanSatuHalaman,
        rows,
        shifts,
        selectedDate,
        departemen,
        totalBodyRows,
    ]);

    const tulByLemburId = hitungTulPerLembur(
        semuaLemburHariIni,
        selectedDate,
        hariLiburDates,
    );

    let totalPersonelLembur = 0;
    let totalPoinTul = 0;

    for (const jam of jamPerKaryawan.values()) {
        if (jam > 0) {
            totalPersonelLembur += 1;
            totalPoinTul += hitungTul(
                jam,
                selectedDate,
                hariLiburDates,
            ).poinTul;
        }
    }

    return (
        <div
            ref={rootRef}
            className="jadwal-print-sheet hidden text-black print:block"
        >
            <div ref={innerRef} className="jadwal-print-sheet-inner">
                <div className="jadwal-print-header flex items-center justify-between border-b-2 border-black">
                    <div className="flex items-center gap-3">
                        <img
                            src={logoFull}
                            alt="PT Karya Komponen Presisi"
                            onLoad={sesuaikanSatuHalaman}
                            className="jadwal-print-logo"
                        />
                        {departemen && (
                            <div className="jadwal-print-dept border-l border-black/30 pl-3 font-medium">
                                Departemen: {departemen.nama_departemen}
                            </div>
                        )}
                    </div>
                    <div className="text-right">
                        <div className="jadwal-print-title font-bold tracking-wide">
                            DAFTAR SHIFT
                        </div>
                        <div className="jadwal-print-date font-medium capitalize">
                            Tanggal: {tanggalLabel}
                        </div>
                    </div>
                </div>

                <table className="jadwal-print-table border border-black">
                    <colgroup>
                        {shifts.map((shift) => (
                            <Fragment key={`col-${shift.id}`}>
                                <col className="w-[24px]" />
                                <col />
                                <col className="w-[54px]" />
                            </Fragment>
                        ))}
                        <col className="w-[180px]" />
                    </colgroup>
                    <thead>
                        <tr className="bg-slate-100">
                            {shifts.map((shift, idx) => (
                                <th
                                    key={shift.id}
                                    colSpan={3}
                                    className="jadwal-print-th border border-black text-center font-bold"
                                >
                                    <div>
                                        Shift {idx + 1} ({shift.nama_shift})
                                    </div>
                                    <div className="jadwal-print-th-sub font-normal">
                                        (
                                        {formatJamShift(
                                            shift,
                                            selectedDate,
                                            ' - ',
                                        )}
                                        {isJamJumatAktif(shift, selectedDate)
                                            ? " · Jum'at"
                                            : ''}
                                        )
                                    </div>
                                </th>
                            ))}
                            <th
                                rowSpan={2}
                                className="jadwal-print-th border border-black text-center font-bold"
                            >
                                Pos Kerja
                            </th>
                        </tr>
                        <tr className="bg-slate-50">
                            {shifts.map((shift) => (
                                <Fragment key={`${shift.id}-sub`}>
                                    <th className="jadwal-print-td border border-black text-center font-semibold">
                                        No
                                    </th>
                                    <th className="jadwal-print-td border border-black text-center font-semibold">
                                        Nama
                                    </th>
                                    <th className="jadwal-print-td border border-black text-center font-semibold">
                                        NPK
                                    </th>
                                </Fragment>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => {
                            const maxSlots = maxSlotsByRow.get(row.key) ?? 1;
                            const style = row.pos
                                ? getPosKerjaStyle(row.pos.nama_pos)
                                : {
                                      borderClass: 'border-l-slate-400',
                                      printBgClass: 'bg-slate-50',
                                  };

                            return Array.from(
                                { length: maxSlots },
                                (_, slotIdx) => (
                                    <tr key={`${row.key}-${slotIdx}`}>
                                        {shifts.map((shift) => {
                                            const slot = (slotsByRowShift.get(
                                                `${row.key}-${shift.id}`,
                                            ) ?? [])[slotIdx];
                                            const isOtSlot =
                                                slot?.kind === 'lembur';

                                            const karyawan =
                                                slot?.kind === 'jadwal'
                                                    ? slot.jadwal.karyawan
                                                    : slot?.kind === 'lembur'
                                                      ? slot.lembur.karyawan
                                                      : undefined;

                                            const otBgClass = isOtSlot
                                                ? 'bg-yellow-200/80'
                                                : undefined;

                                            return (
                                                <Fragment
                                                    key={`${row.key}-${slotIdx}-${shift.id}`}
                                                >
                                                    <td
                                                        className={cn(
                                                            'jadwal-print-td border border-black text-center align-middle',
                                                            otBgClass,
                                                        )}
                                                    >
                                                        {slot
                                                            ? nomorSlot.get(
                                                                  slot.key,
                                                              )
                                                            : '\u00A0'}
                                                    </td>
                                                    <td
                                                        className={cn(
                                                            'jadwal-print-td border border-black align-middle break-words',
                                                            otBgClass,
                                                        )}
                                                    >
                                                        {karyawan ? (
                                                            <>
                                                                {karyawan.nama}
                                                                {karyawan.simbol
                                                                    ? ` ${karyawan.simbol}`
                                                                    : ''}
                                                                {slot?.kind ===
                                                                    'lembur' && (
                                                                    <strong className="jadwal-print-ot ml-1 inline-block rounded border border-amber-700/60 bg-amber-300/70 whitespace-nowrap">
                                                                        OT{' '}
                                                                        {formatPoinTul(
                                                                            tulByLemburId.get(
                                                                                slot
                                                                                    .lembur
                                                                                    .id,
                                                                            ) ??
                                                                                0,
                                                                        )}
                                                                    </strong>
                                                                )}
                                                                {slot?.kind ===
                                                                    'jadwal' &&
                                                                    slot.jadwal
                                                                        .cuti_pending &&
                                                                    ' [Cuti?]'}
                                                            </>
                                                        ) : (
                                                            '\u00A0'
                                                        )}
                                                    </td>
                                                    <td
                                                        className={cn(
                                                            'jadwal-print-td border border-black text-center align-middle font-mono whitespace-nowrap',
                                                            otBgClass,
                                                        )}
                                                    >
                                                        {karyawan?.nip ??
                                                            '\u00A0'}
                                                    </td>
                                                </Fragment>
                                            );
                                        })}
                                        <td
                                            className={cn(
                                                'jadwal-print-pos border border-black align-middle font-medium break-words',
                                                style.printBgClass,
                                            )}
                                        >
                                            {row.namaPos}
                                        </td>
                                    </tr>
                                ),
                            );
                        })}
                    </tbody>
                </table>

                <div className="jadwal-print-footer flex items-start justify-between gap-4">
                    <div className="space-y-0.5">
                        <div className="flex items-center gap-2">
                            <span className="inline-block h-2.5 w-4 border border-black bg-yellow-200/80" />
                            <span>
                                <strong>Tanda Lembur (OT):</strong>{' '}
                                {totalPersonelLembur} personel
                                {totalPoinTul > 0
                                    ? ` (total ${formatPoinTul(totalPoinTul)})`
                                    : ''}
                            </span>
                        </div>
                        <div className="jadwal-print-footer-note text-neutral-700">
                            Penugasan OT tampil pada Pos Kerja tempat OT
                            dilaksanakan (terpisah dari pos shift reguler bila
                            berbeda).
                        </div>
                    </div>
                    <div className="grid shrink-0 grid-cols-3 gap-6 text-center">
                        <div>
                            <div>Dibuat</div>
                            <div className="jadwal-print-sig-line border-t border-black px-4 pt-0.5 whitespace-nowrap">
                                Koordinator Shift
                            </div>
                        </div>
                        <div>
                            <div>Disetujui</div>
                            <div className="jadwal-print-sig-line border-t border-black px-4 pt-0.5 whitespace-nowrap">
                                Section Head
                            </div>
                        </div>
                        <div>
                            <div>Mengetahui</div>
                            <div className="jadwal-print-sig-line border-t border-black px-4 pt-0.5 whitespace-nowrap">
                                HRD / Manager
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
