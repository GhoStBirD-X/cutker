import { useCallback, useEffect, useRef } from 'react';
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

type DensityPreset = {
    logoClass: string;
    headerClass: string;
    deptClass: string;
    titleClass: string;
    dateClass: string;
    tableClass: string;
    headCellClass: string;
    headSubClass: string;
    cellPadClass: string;
    posCellClass: string;
    otBadgeClass: string;
    footerClass: string;
    footerNoteClass: string;
    signatureGapClass: string;
};

// A4 landscape (297mm × 210mm) dengan margin cetak 5mm -> area cetak 287mm × 200mm.
// Sisakan buffer 3mm pada tinggi (197mm) agar pembulatan browser tidak membuat halaman ke-2 kosong.
const PRINT_PAGE_WIDTH_MM = 287;
const PRINT_TARGET_HEIGHT_MM = 197;
const CSS_PX_PER_MM = 96 / 25.4;

function pilihKepadatanCetak(totalBodyRows: number): DensityPreset {
    if (totalBodyRows <= 30) {
        return {
            logoClass: 'h-10',
            headerClass: 'mb-2 pb-1.5',
            deptClass: 'text-[11px]',
            titleClass: 'text-base',
            dateClass: 'text-xs',
            tableClass: 'text-[10.5px] leading-tight',
            headCellClass: 'px-1 py-1',
            headSubClass: 'text-[9px]',
            cellPadClass: 'px-1 py-0.5',
            posCellClass: 'px-1.5 py-0.5',
            otBadgeClass: 'px-1 text-[8px]',
            footerClass: 'mt-2 text-[10px]',
            footerNoteClass: 'text-[9px]',
            signatureGapClass: 'mt-8',
        };
    }

    if (totalBodyRows <= 45) {
        return {
            logoClass: 'h-9',
            headerClass: 'mb-1.5 pb-1',
            deptClass: 'text-[10.5px]',
            titleClass: 'text-sm',
            dateClass: 'text-[11px]',
            tableClass: 'text-[9.5px] leading-[1.15]',
            headCellClass: 'px-1 py-0.5',
            headSubClass: 'text-[8.5px]',
            cellPadClass: 'px-1 py-[1.5px]',
            posCellClass: 'px-1.5 py-[1.5px]',
            otBadgeClass: 'px-1 text-[7.5px]',
            footerClass: 'mt-1.5 text-[9.5px]',
            footerNoteClass: 'text-[8.5px]',
            signatureGapClass: 'mt-6',
        };
    }

    if (totalBodyRows <= 62) {
        return {
            logoClass: 'h-8',
            headerClass: 'mb-1 pb-1',
            deptClass: 'text-[10px]',
            titleClass: 'text-sm',
            dateClass: 'text-[10.5px]',
            tableClass: 'text-[8.5px] leading-[1.1]',
            headCellClass: 'px-1 py-0.5',
            headSubClass: 'text-[8px]',
            cellPadClass: 'px-1 py-px',
            posCellClass: 'px-1 py-px',
            otBadgeClass: 'px-0.5 text-[7px]',
            footerClass: 'mt-1.5 text-[9px]',
            footerNoteClass: 'text-[8px]',
            signatureGapClass: 'mt-5',
        };
    }

    return {
        logoClass: 'h-7',
        headerClass: 'mb-1 pb-0.5',
        deptClass: 'text-[9.5px]',
        titleClass: 'text-xs',
        dateClass: 'text-[10px]',
        tableClass: 'text-[8px] leading-[1.05]',
        headCellClass: 'px-0.5 py-0.5',
        headSubClass: 'text-[7.5px]',
        cellPadClass: 'px-1 py-[0.5px]',
        posCellClass: 'px-1 py-[0.5px]',
        otBadgeClass: 'px-0.5 text-[6.5px]',
        footerClass: 'mt-1 text-[8.5px]',
        footerNoteClass: 'text-[7.5px]',
        signatureGapClass: 'mt-4',
    };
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

    const density = pilihKepadatanCetak(totalBodyRows);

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
            root.style.width = `${PRINT_PAGE_WIDTH_MM}mm`;
            root.style.visibility = 'hidden';
            root.style.pointerEvents = 'none';
        }

        root.style.setProperty('--print-scale', '1');
        root.style.setProperty('--print-wrapper-height', 'auto');
        inner.style.width = '100%';
        inner.style.transform = 'none';

        const measuredWidthPx =
            root.getBoundingClientRect().width ||
            PRINT_PAGE_WIDTH_MM * CSS_PX_PER_MM;
        const pxPerMm = measuredWidthPx / PRINT_PAGE_WIDTH_MM;
        const targetHeightPx = PRINT_TARGET_HEIGHT_MM * pxPerMm;

        const naturalHeight = inner.scrollHeight;
        const naturalWidth = inner.scrollWidth;

        let finalScale = 1;
        let finalHeight = naturalHeight;

        if (
            naturalHeight > targetHeightPx ||
            naturalWidth > measuredWidthPx + 1
        ) {
            const scaleY =
                naturalHeight > targetHeightPx
                    ? targetHeightPx / naturalHeight
                    : 1;
            const scaleX =
                naturalWidth > measuredWidthPx
                    ? measuredWidthPx / naturalWidth
                    : 1;
            let candidateScale = Math.min(1, scaleY, scaleX);

            // Pelebaran inner = 100% / scale agar saat di-scale tetap memenuhi lebar penuh A4
            inner.style.width = `${100 / candidateScale}%`;
            let widenedHeight = inner.scrollHeight;

            if (widenedHeight * candidateScale > targetHeightPx) {
                candidateScale = Math.min(
                    candidateScale,
                    targetHeightPx / widenedHeight,
                );
                inner.style.width = `${100 / candidateScale}%`;
                widenedHeight = inner.scrollHeight;
            } else if (widenedHeight < naturalHeight) {
                // Jika baris yang tadinya wrap menjadi 1 baris setelah dilebarkan, coba skala sedikit lebih besar agar lebih jelas
                const refinedScale = Math.min(
                    1,
                    targetHeightPx / widenedHeight,
                );

                if (refinedScale > candidateScale + 0.01) {
                    inner.style.width = `${100 / refinedScale}%`;
                    const refinedHeight = inner.scrollHeight;
                    const refinedWidth = inner.scrollWidth;

                    if (
                        refinedHeight * refinedScale <= targetHeightPx &&
                        refinedWidth * refinedScale <= measuredWidthPx + 1
                    ) {
                        candidateScale = refinedScale;
                        widenedHeight = refinedHeight;
                    }
                }
            }

            finalScale = Math.max(0.1, candidateScale);
            finalHeight = widenedHeight;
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

        if (finalScale < 0.999) {
            root.style.setProperty('--print-scale', finalScale.toFixed(4));
            root.style.setProperty(
                '--print-wrapper-height',
                `${Math.ceil(finalHeight * finalScale)}px`,
            );
        } else {
            root.style.setProperty('--print-scale', '1');
            root.style.setProperty('--print-wrapper-height', 'auto');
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
                <div
                    className={cn(
                        'flex items-center justify-between border-b-2 border-black',
                        density.headerClass,
                    )}
                >
                    <div className="flex items-center gap-3">
                        <img
                            src={logoFull}
                            alt="PT Karya Komponen Presisi"
                            onLoad={sesuaikanSatuHalaman}
                            className={cn(density.logoClass, 'w-auto')}
                        />
                        {departemen && (
                            <div
                                className={cn(
                                    'border-l border-black/30 pl-3 leading-tight font-medium',
                                    density.deptClass,
                                )}
                            >
                                Departemen: {departemen.nama_departemen}
                            </div>
                        )}
                    </div>
                    <div className="text-right">
                        <div
                            className={cn(
                                'font-bold tracking-wide',
                                density.titleClass,
                            )}
                        >
                            DAFTAR SHIFT
                        </div>
                        <div
                            className={cn(
                                'font-medium capitalize',
                                density.dateClass,
                            )}
                        >
                            Tanggal: {tanggalLabel}
                        </div>
                    </div>
                </div>

                <table
                    className={cn(
                        'w-full border-collapse border border-black',
                        density.tableClass,
                    )}
                >
                    <thead>
                        <tr className="bg-slate-100">
                            {shifts.map((shift, idx) => (
                                <th
                                    key={shift.id}
                                    colSpan={3}
                                    className={cn(
                                        'border border-black text-center font-bold',
                                        density.headCellClass,
                                    )}
                                >
                                    <div>
                                        Shift {idx + 1} ({shift.nama_shift})
                                    </div>
                                    <div
                                        className={cn(
                                            'font-normal',
                                            density.headSubClass,
                                        )}
                                    >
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
                                className={cn(
                                    'w-48 border border-black text-center font-bold',
                                    density.headCellClass,
                                )}
                            >
                                Pos Kerja
                            </th>
                        </tr>
                        <tr className="bg-slate-50">
                            {shifts.map((shift) => (
                                <th
                                    key={`${shift.id}-sub`}
                                    colSpan={3}
                                    className="border border-black p-0"
                                >
                                    <div className="grid grid-cols-[24px_1fr_58px]">
                                        <span
                                            className={cn(
                                                'border-r border-black text-center font-semibold',
                                                density.cellPadClass,
                                            )}
                                        >
                                            No
                                        </span>
                                        <span
                                            className={cn(
                                                'border-r border-black text-center font-semibold',
                                                density.cellPadClass,
                                            )}
                                        >
                                            Nama
                                        </span>
                                        <span
                                            className={cn(
                                                'text-center font-semibold',
                                                density.cellPadClass,
                                            )}
                                        >
                                            NPK
                                        </span>
                                    </div>
                                </th>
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

                                            return (
                                                <td
                                                    key={`${row.key}-${slotIdx}-${shift.id}`}
                                                    colSpan={3}
                                                    className={cn(
                                                        'border border-black p-0 align-middle',
                                                        isOtSlot &&
                                                            'bg-yellow-200/80',
                                                    )}
                                                >
                                                    <div className="grid grid-cols-[24px_1fr_58px] items-stretch">
                                                        <span
                                                            className={cn(
                                                                'border-r border-black text-center',
                                                                density.cellPadClass,
                                                            )}
                                                        >
                                                            {slot
                                                                ? nomorSlot.get(
                                                                      slot.key,
                                                                  )
                                                                : ''}
                                                        </span>
                                                        <span
                                                            className={cn(
                                                                'border-r border-black break-words',
                                                                density.cellPadClass,
                                                            )}
                                                        >
                                                            {karyawan?.nama ??
                                                                ''}
                                                            {karyawan?.simbol
                                                                ? ` ${karyawan.simbol}`
                                                                : ''}
                                                            {slot?.kind ===
                                                                'lembur' && (
                                                                <strong
                                                                    className={cn(
                                                                        'ml-1 inline-block rounded border border-amber-700/60 bg-amber-300/70 whitespace-nowrap',
                                                                        density.otBadgeClass,
                                                                    )}
                                                                >
                                                                    OT{' '}
                                                                    {formatPoinTul(
                                                                        tulByLemburId.get(
                                                                            slot
                                                                                .lembur
                                                                                .id,
                                                                        ) ?? 0,
                                                                    )}
                                                                </strong>
                                                            )}
                                                            {slot?.kind ===
                                                                'jadwal' &&
                                                                slot.jadwal
                                                                    .cuti_pending &&
                                                                ' [Cuti?]'}
                                                        </span>
                                                        <span
                                                            className={cn(
                                                                'text-center font-mono whitespace-nowrap',
                                                                density.cellPadClass,
                                                            )}
                                                        >
                                                            {karyawan?.nip ??
                                                                ''}
                                                        </span>
                                                    </div>
                                                </td>
                                            );
                                        })}
                                        <td
                                            className={cn(
                                                'border border-black font-medium break-words',
                                                density.posCellClass,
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

                <div
                    className={cn(
                        'flex items-start justify-between gap-4',
                        density.footerClass,
                    )}
                >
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
                        <div
                            className={cn(
                                'text-neutral-700',
                                density.footerNoteClass,
                            )}
                        >
                            Penugasan OT tampil pada Pos Kerja tempat OT
                            dilaksanakan (terpisah dari pos shift reguler bila
                            berbeda).
                        </div>
                    </div>
                    <div className="grid shrink-0 grid-cols-3 gap-6 text-center">
                        <div>
                            <div>Dibuat</div>
                            <div
                                className={cn(
                                    'border-t border-black px-4 pt-0.5 whitespace-nowrap',
                                    density.signatureGapClass,
                                )}
                            >
                                Koordinator Shift
                            </div>
                        </div>
                        <div>
                            <div>Disetujui</div>
                            <div
                                className={cn(
                                    'border-t border-black px-4 pt-0.5 whitespace-nowrap',
                                    density.signatureGapClass,
                                )}
                            >
                                Section Head
                            </div>
                        </div>
                        <div>
                            <div>Mengetahui</div>
                            <div
                                className={cn(
                                    'border-t border-black px-4 pt-0.5 whitespace-nowrap',
                                    density.signatureGapClass,
                                )}
                            >
                                HRD / Manager
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
