import { Fragment, useCallback, useEffect, useRef } from 'react';
import type { MutableRefObject } from 'react';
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

export type PrintOrientasi = 'landscape' | 'portrait';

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

type FlatPrintRow = {
    key: string;
    namaPos: string;
    printBgClass: string;
    slotsByShift: Map<number, PrintSlot | undefined>;
};

type Props = {
    selectedDate: string;
    tanggalLabel: string;
    departemen: Departemen | null;
    shifts: Shift[];
    rows: PosRow[];
    hariLiburDates?: ReadonlySet<string> | readonly string[];
    orientasi?: PrintOrientasi;
    jumlahHalaman?: number;
    fitRef?: MutableRefObject<(() => void) | null>;
};

const CSS_PX_PER_MM = 96 / 25.4;
const MAX_FONT_PX = 10.5;
const MIN_NATIVE_FONT_PX = 4.5;
const FOOTER_ROW_WEIGHT = 4;

// Ukuran target konservatif A4 (297×210mm) agar muat penuh tanpa pecah halaman
// di Chrome, Edge, maupun Firefox (termasuk jika margin default 0.5in & header/footer aktif).
const PAGE_DIMENSIONS_MM: Record<
    PrintOrientasi,
    { measureWidth: number; maxWidth: number; targetHeight: number }
> = {
    landscape: {
        measureWidth: 272,
        maxWidth: 287,
        targetHeight: 180,
    },
    portrait: {
        measureWidth: 185,
        maxWidth: 200,
        targetHeight: 264,
    },
};

export function estimasiKeterbacaanCetak(
    totalBodyRows: number,
    orientasi: PrintOrientasi,
    jumlahHalaman: number,
): {
    halamanEfektif: number;
    barisPerHalaman: number;
    status: 'sangat_jelas' | 'jelas' | 'padat';
    label: string;
    saran: string | null;
} {
    const halamanEfektif = Math.max(
        1,
        Math.min(jumlahHalaman, Math.max(1, totalBodyRows)),
    );
    const barisPerHalaman = Math.ceil(
        (totalBodyRows + FOOTER_ROW_WEIGHT) / halamanEfektif,
    );

    const batasSangatJelas = orientasi === 'portrait' ? 52 : 34;
    const batasJelas = orientasi === 'portrait' ? 88 : 64;

    if (barisPerHalaman <= batasSangatJelas) {
        return {
            halamanEfektif,
            barisPerHalaman,
            status: 'sangat_jelas',
            label: 'Sangat Jelas',
            saran: null,
        };
    }

    if (barisPerHalaman <= batasJelas) {
        return {
            halamanEfektif,
            barisPerHalaman,
            status: 'jelas',
            label: 'Cukup Jelas',
            saran: null,
        };
    }

    return {
        halamanEfektif,
        barisPerHalaman,
        status: 'padat',
        label: 'Cukup Padat',
        saran:
            orientasi === 'landscape'
                ? `Dengan ${totalBodyRows} baris, Anda bisa menambah jumlah halaman atau mengganti ke orientasi Portrait agar huruf lebih besar.`
                : `Dengan ${totalBodyRows} baris, Anda bisa menambah jumlah halaman agar huruf lebih besar dan nyaman dibaca.`,
    };
}

function bagiBarisKeHalaman(
    flatRows: FlatPrintRow[],
    jumlahHalaman: number,
): FlatPrintRow[][] {
    const total = flatRows.length;
    const halamanEfektif = Math.max(
        1,
        Math.min(jumlahHalaman, Math.max(1, total)),
    );

    if (halamanEfektif === 1 || total === 0) {
        return [flatRows];
    }

    const idealUnitsPerPage = (total + FOOTER_ROW_WEIGHT) / halamanEfektif;
    const maxLastPageRows = total - (halamanEfektif - 1);
    const lastPageRows = Math.max(
        1,
        Math.min(
            maxLastPageRows,
            Math.round(idealUnitsPerPage - FOOTER_ROW_WEIGHT),
        ),
    );

    const remainingRows = total - lastPageRows;
    const nonLastPages = halamanEfektif - 1;
    const baseCount = Math.floor(remainingRows / nonLastPages);
    const extraCount = remainingRows % nonLastPages;

    const pages: FlatPrintRow[][] = [];
    let cursor = 0;

    for (let i = 0; i < nonLastPages; i++) {
        const count = baseCount + (i < extraCount ? 1 : 0);
        pages.push(flatRows.slice(cursor, cursor + count));
        cursor += count;
    }

    pages.push(flatRows.slice(cursor));

    return pages;
}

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
    orientasi = 'landscape',
    jumlahHalaman = 1,
    fitRef,
}: Props) {
    const rootRef = useRef<HTMLDivElement>(null);

    const nomorPerShift = new Map<number, number>();
    const nomorSlot = new Map<string, number>();

    // Hitung total jam & poin TUL kumulatif per karyawan pada hari ini
    const jamPerKaryawan = new Map<number, number>();
    const semuaLemburHariIni: Lembur[] = [];

    const flatRows: FlatPrintRow[] = [];

    for (const row of rows) {
        let rowMaxSlots = 1;
        const rowSlotsByShift = new Map<number, PrintSlot[]>();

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

            rowSlotsByShift.set(shift.id, slots);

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

        const style = row.pos
            ? getPosKerjaStyle(row.pos.nama_pos)
            : {
                  borderClass: 'border-l-slate-400',
                  printBgClass: 'bg-slate-50',
              };

        for (let slotIdx = 0; slotIdx < rowMaxSlots; slotIdx++) {
            const slotsByShift = new Map<number, PrintSlot | undefined>();

            for (const shift of shifts) {
                const list = rowSlotsByShift.get(shift.id) ?? [];
                slotsByShift.set(shift.id, list[slotIdx]);
            }

            flatRows.push({
                key: `${row.key}-${slotIdx}`,
                namaPos: row.namaPos,
                printBgClass: style.printBgClass,
                slotsByShift,
            });
        }
    }

    const pages = bagiBarisKeHalaman(flatRows, jumlahHalaman);
    const totalPages = pages.length;
    const totalBodyRows = flatRows.length;

    // Sinkronkan aturan @page (A4 landscape / portrait) secara dinamis di document.head
    useEffect(() => {
        const styleId = 'jadwal-shift-print-page-rule';
        let styleEl = document.getElementById(
            styleId,
        ) as HTMLStyleElement | null;

        if (!styleEl) {
            styleEl = document.createElement('style');
            styleEl.id = styleId;
            document.head.appendChild(styleEl);
        }

        styleEl.textContent = `@media print { @page { size: A4 ${orientasi}; margin: 5mm; } }`;

        return () => {
            styleEl?.remove();
        };
    }, [orientasi]);

    const sesuaikanHalaman = useCallback(() => {
        const root = rootRef.current;

        if (!root) {
            return;
        }

        const pageNodes = Array.from(
            root.querySelectorAll<HTMLElement>('.jadwal-print-page'),
        );

        if (pageNodes.length === 0) {
            return;
        }

        const dim = PAGE_DIMENSIONS_MM[orientasi];
        const wasHidden = window.getComputedStyle(root).display === 'none';

        if (wasHidden) {
            root.style.display = 'block';
            root.style.position = 'fixed';
            root.style.left = '-100000px';
            root.style.top = '0';
            root.style.width = `${dim.measureWidth}mm`;
            root.style.visibility = 'hidden';
            root.style.pointerEvents = 'none';
        }

        const measureWidthPx = dim.measureWidth * CSS_PX_PER_MM;
        const targetHeightPx = dim.targetHeight * CSS_PX_PER_MM;
        const measuredWidthPx = wasHidden
            ? measureWidthPx
            : Math.min(
                  root.getBoundingClientRect().width || measureWidthPx,
                  dim.maxWidth * CSS_PX_PER_MM,
              );

        const pagePairs = pageNodes
            .map((page) => ({
                page,
                inner: page.querySelector<HTMLElement>(
                    '.jadwal-print-page-inner',
                ),
            }))
            .filter(
                (pair): pair is { page: HTMLElement; inner: HTMLElement } =>
                    pair.inner !== null,
            );

        for (const { page, inner } of pagePairs) {
            page.style.setProperty('--print-inner-width', '100%');
            page.style.setProperty('--print-transform', 'none');
            page.style.setProperty('--print-page-height', 'auto');
            page.style.setProperty('--print-page-overflow', 'visible');
            inner.style.width = '100%';
            inner.style.transform = 'none';
        }

        const semuaHalamanMuat = (): boolean =>
            pagePairs.every(
                ({ inner }) =>
                    inner.scrollHeight <= targetHeightPx &&
                    inner.scrollWidth <= measuredWidthPx + 1,
            );

        // 1. Cari ukuran huruf native terbesar yang membuat SEMUA halaman (1..N) muat seragam
        terapkanTipografiCetak(root, MAX_FONT_PX);

        let fitsNatively = semuaHalamanMuat();

        if (!fitsNatively) {
            terapkanTipografiCetak(root, MIN_NATIVE_FONT_PX);

            if (semuaHalamanMuat()) {
                let low = MIN_NATIVE_FONT_PX;
                let high = MAX_FONT_PX;
                let best = MIN_NATIVE_FONT_PX;

                for (let iter = 0; iter < 8; iter++) {
                    const mid = (low + high) / 2;
                    terapkanTipografiCetak(root, mid);

                    if (semuaHalamanMuat()) {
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

        // 2. Fallback skala proporsional per halaman hanya jika ada halaman yang masih > target di font minimum
        for (const { page, inner } of pagePairs) {
            let fallbackScale = 1;
            let scaledHeightPx = 0;

            if (
                !fitsNatively &&
                (inner.scrollHeight > targetHeightPx ||
                    inner.scrollWidth > measuredWidthPx + 1)
            ) {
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
                        Math.min(
                            candidateScale,
                            targetHeightPx / widenedHeight,
                        ),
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

            if (fallbackScale < 0.999) {
                const scaleStr = fallbackScale.toFixed(4);
                page.style.setProperty(
                    '--print-inner-width',
                    `${(100 / fallbackScale).toFixed(4)}%`,
                );
                page.style.setProperty(
                    '--print-transform',
                    `scale(${scaleStr})`,
                );
                page.style.setProperty(
                    '--print-page-height',
                    `${scaledHeightPx}px`,
                );
                page.style.setProperty('--print-page-overflow', 'hidden');
            } else {
                page.style.setProperty('--print-inner-width', '100%');
                page.style.setProperty('--print-transform', 'none');
                page.style.setProperty('--print-page-height', 'auto');
                page.style.setProperty('--print-page-overflow', 'visible');
            }
        }

        if (wasHidden) {
            root.style.display = '';
            root.style.position = '';
            root.style.left = '';
            root.style.top = '';
            root.style.width = '';
            root.style.visibility = '';
            root.style.pointerEvents = '';
        }
    }, [orientasi]);

    useEffect(() => {
        if (fitRef) {
            fitRef.current = sesuaikanHalaman;
        }

        return () => {
            if (fitRef) {
                fitRef.current = null;
            }
        };
    }, [fitRef, sesuaikanHalaman]);

    useEffect(() => {
        sesuaikanHalaman();

        window.addEventListener('beforeprint', sesuaikanHalaman);

        return () => {
            window.removeEventListener('beforeprint', sesuaikanHalaman);
        };
    }, [
        sesuaikanHalaman,
        rows,
        shifts,
        selectedDate,
        departemen,
        orientasi,
        jumlahHalaman,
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
            data-orientasi={orientasi}
            className="jadwal-print-sheet hidden text-black print:block"
        >
            {pages.map((pageRows, pageIndex) => {
                const isLastPage = pageIndex === totalPages - 1;

                return (
                    <section
                        key={`print-page-${pageIndex + 1}`}
                        className={cn(
                            'jadwal-print-page',
                            !isLastPage && 'jadwal-print-page-break',
                        )}
                    >
                        <div className="jadwal-print-page-inner">
                            <div className="jadwal-print-header flex items-center justify-between border-b-2 border-black">
                                <div className="flex items-center gap-3">
                                    <img
                                        src={logoFull}
                                        alt="PT Karya Komponen Presisi"
                                        onLoad={sesuaikanHalaman}
                                        className="jadwal-print-logo"
                                    />
                                    {departemen && (
                                        <div className="jadwal-print-dept border-l border-black/30 pl-3 font-medium">
                                            Departemen:{' '}
                                            {departemen.nama_departemen}
                                        </div>
                                    )}
                                </div>
                                <div className="text-right">
                                    <div className="jadwal-print-title font-bold tracking-wide">
                                        DAFTAR SHIFT
                                    </div>
                                    <div className="jadwal-print-date font-medium capitalize">
                                        Tanggal: {tanggalLabel}
                                        {totalPages > 1 && (
                                            <span className="ml-2 font-semibold normal-case">
                                                (Hal. {pageIndex + 1}/
                                                {totalPages})
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </div>

                            <table className="jadwal-print-table border border-black">
                                <colgroup>
                                    {shifts.map((shift) => (
                                        <Fragment
                                            key={`col-${pageIndex}-${shift.id}`}
                                        >
                                            <col className="jadwal-print-col-no" />
                                            <col />
                                            <col className="jadwal-print-col-npk" />
                                        </Fragment>
                                    ))}
                                    <col className="jadwal-print-col-pos" />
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
                                                    Shift {idx + 1} (
                                                    {shift.nama_shift})
                                                </div>
                                                <div className="jadwal-print-th-sub font-normal">
                                                    (
                                                    {formatJamShift(
                                                        shift,
                                                        selectedDate,
                                                        ' - ',
                                                    )}
                                                    {isJamJumatAktif(
                                                        shift,
                                                        selectedDate,
                                                    )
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
                                    {pageRows.map((flatRow) => (
                                        <tr key={flatRow.key}>
                                            {shifts.map((shift) => {
                                                const slot =
                                                    flatRow.slotsByShift.get(
                                                        shift.id,
                                                    );
                                                const isOtSlot =
                                                    slot?.kind === 'lembur';

                                                const karyawan =
                                                    slot?.kind === 'jadwal'
                                                        ? (slot.jadwal
                                                              .karyawan ??
                                                          slot.jadwal
                                                              .peserta_ojt)
                                                        : slot?.kind ===
                                                            'lembur'
                                                          ? slot.lembur.karyawan
                                                          : undefined;

                                                const otBgClass = isOtSlot
                                                    ? 'bg-yellow-200/80'
                                                    : undefined;

                                                return (
                                                    <Fragment
                                                        key={`${flatRow.key}-${shift.id}`}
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
                                                                    {
                                                                        karyawan.nama
                                                                    }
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
                                                                        slot
                                                                            .jadwal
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
                                                            {karyawan
                                                                ? 'nip' in
                                                                  karyawan
                                                                    ? karyawan.nip
                                                                    : 'OJT'
                                                                : '\u00A0'}
                                                        </td>
                                                    </Fragment>
                                                );
                                            })}
                                            <td
                                                className={cn(
                                                    'jadwal-print-pos border border-black align-middle font-medium break-words',
                                                    flatRow.printBgClass,
                                                )}
                                            >
                                                {flatRow.namaPos}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>

                            {isLastPage && (
                                <div className="jadwal-print-footer flex items-start justify-between gap-4">
                                    <div className="space-y-0.5">
                                        <div className="flex items-center gap-2">
                                            <span className="inline-block h-2.5 w-4 border border-black bg-yellow-200/80" />
                                            <span>
                                                <strong>
                                                    Tanda Lembur (OT):
                                                </strong>{' '}
                                                {totalPersonelLembur} personel
                                                {totalPoinTul > 0
                                                    ? ` (total ${formatPoinTul(totalPoinTul)})`
                                                    : ''}
                                            </span>
                                        </div>
                                        <div className="jadwal-print-footer-note text-neutral-700">
                                            Penugasan OT tampil pada Pos Kerja
                                            tempat OT dilaksanakan (terpisah
                                            dari pos shift reguler bila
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
                            )}
                        </div>
                    </section>
                );
            })}
        </div>
    );
}
