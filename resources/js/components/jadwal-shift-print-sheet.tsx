import logoFull from '@/images/logo-kkp-full.png';
import {
    formatDurasiLembur,
    formatJamShift,
    formatPoinTul,
    hitungTul,
    isHariLibur,
    isJamJumatAktif,
    JAM_SHIFT_HARI_LIBUR,
} from '@/lib/lembur';
import { getPosKerjaStyle } from '@/lib/pos-kerja-style';
import { cn } from '@/lib/utils';
import type {
    Departemen,
    JadwalShift,
    Lembur,
    PosKerja,
    Shift,
} from '@/types';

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

export function JadwalShiftPrintSheet({
    selectedDate,
    tanggalLabel,
    departemen,
    shifts,
    rows,
    hariLiburDates,
}: Props) {
    const isLibur = isHariLibur(selectedDate, hariLiburDates);
    const nomorPerShift = new Map<number, number>();
    const nomorSlot = new Map<string, number>();

    // Hitung total jam & poin TUL kumulatif per karyawan pada hari ini
    const jamPerKaryawan = new Map<number, number>();
    const shiftRegulerKaryawan = new Set<number>();

    const slotsByRowShift = new Map<string, PrintSlot[]>();

    for (const row of rows) {
        for (const shift of shifts) {
            const jadwals = row.byShift.get(shift.id) ?? [];
            const lemburs = row.lemburByShift.get(shift.id) ?? [];
            const slots: PrintSlot[] = [
                ...jadwals.map(
                    (jadwal): PrintSlot => ({
                        kind: 'jadwal',
                        key: `j-${jadwal.id}`,
                        jadwal,
                    }),
                ),
                ...lemburs.map(
                    (lembur): PrintSlot => ({
                        kind: 'lembur',
                        key: `l-${lembur.id}`,
                        lembur,
                    }),
                ),
            ];

            slotsByRowShift.set(`${row.key}-${shift.id}`, slots);

            for (const slot of slots) {
                const nextNo = (nomorPerShift.get(shift.id) ?? 0) + 1;
                nomorPerShift.set(shift.id, nextNo);
                nomorSlot.set(slot.key, nextNo);

                if (slot.kind === 'jadwal') {
                    shiftRegulerKaryawan.add(slot.jadwal.karyawan_id);

                    if (isLibur) {
                        jamPerKaryawan.set(
                            slot.jadwal.karyawan_id,
                            (jamPerKaryawan.get(slot.jadwal.karyawan_id) ?? 0) +
                                JAM_SHIFT_HARI_LIBUR,
                        );
                    }
                } else {
                    jamPerKaryawan.set(
                        slot.lembur.karyawan_id,
                        (jamPerKaryawan.get(slot.lembur.karyawan_id) ?? 0) +
                            Number(slot.lembur.jam_lembur),
                    );
                }
            }
        }
    }

    let totalPersonelLembur = 0;
    let totalJamLembur = 0;
    let totalPoinTul = 0;

    for (const jam of jamPerKaryawan.values()) {
        if (jam > 0) {
            totalPersonelLembur += 1;
            totalJamLembur += jam;
            totalPoinTul += hitungTul(jam, selectedDate, hariLiburDates).poinTul;
        }
    }

    return (
        <div className="hidden text-black print:block">
            <div className="mb-2 flex items-center justify-between border-b-2 border-black pb-2">
                <div className="flex items-center gap-3">
                    <img
                        src={logoFull}
                        alt="PT Karya Komponen Presisi"
                        className="h-10 w-auto"
                    />
                    <div className="text-[11px] leading-tight">
                        <div className="font-semibold">
                            PT Karya Komponen Presisi
                        </div>
                        {departemen && (
                            <div>Departemen: {departemen.nama_departemen}</div>
                        )}
                    </div>
                </div>
                <div className="text-right">
                    <div className="text-base font-bold tracking-wide">
                        DAFTAR SHIFT
                    </div>
                    <div className="text-xs font-medium capitalize">
                        Tanggal: {tanggalLabel}
                    </div>
                </div>
            </div>

            <table className="w-full border-collapse border border-black text-[10px] leading-tight">
                <thead>
                    <tr className="bg-slate-100">
                        {shifts.map((shift, idx) => (
                            <th
                                key={shift.id}
                                colSpan={3}
                                className="border border-black px-1 py-1 text-center font-bold"
                            >
                                <div>
                                    Shift {idx + 1} ({shift.nama_shift})
                                </div>
                                <div className="text-[9px] font-normal">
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
                            className="w-44 border border-black px-1.5 py-1 text-center font-bold"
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
                                <div className="grid grid-cols-[24px_1fr_54px]">
                                    <span className="border-r border-black px-1 py-0.5 text-center font-semibold">
                                        No
                                    </span>
                                    <span className="border-r border-black px-1 py-0.5 text-center font-semibold">
                                        Nama
                                    </span>
                                    <span className="px-1 py-0.5 text-center font-semibold">
                                        NPK
                                    </span>
                                </div>
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => {
                        const maxSlots = Math.max(
                            1,
                            ...shifts.map(
                                (shift) =>
                                    (
                                        slotsByRowShift.get(
                                            `${row.key}-${shift.id}`,
                                        ) ?? []
                                    ).length,
                            ),
                        );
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
                                            slot?.kind === 'lembur' ||
                                            (slot?.kind === 'jadwal' &&
                                                isLibur);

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
                                                <div className="grid grid-cols-[24px_1fr_54px]">
                                                    <span className="border-r border-black px-1 py-0.5 text-center">
                                                        {slot
                                                            ? nomorSlot.get(
                                                                  slot.key,
                                                              )
                                                            : ''}
                                                    </span>
                                                    <span className="truncate border-r border-black px-1 py-0.5">
                                                        {karyawan?.nama ?? ''}
                                                        {karyawan?.simbol
                                                            ? ` ${karyawan.simbol}`
                                                            : ''}
                                                        {slot?.kind ===
                                                            'lembur' && (
                                                            <strong className="ml-1 rounded border border-amber-700/60 bg-amber-300/70 px-1 text-[8px]">
                                                                OT{' '}
                                                                {formatDurasiLembur(
                                                                    slot.lembur
                                                                        .jam_lembur,
                                                                    true,
                                                                )}
                                                            </strong>
                                                        )}
                                                        {slot?.kind ===
                                                            'jadwal' &&
                                                            isLibur && (
                                                                <strong className="ml-1 rounded border border-amber-700/60 bg-amber-300/70 px-1 text-[8px]">
                                                                    OT{' '}
                                                                    {
                                                                        JAM_SHIFT_HARI_LIBUR
                                                                    }
                                                                    j (17 TUL)
                                                                </strong>
                                                            )}
                                                        {slot?.kind ===
                                                            'jadwal' &&
                                                            slot.jadwal
                                                                .cuti_pending &&
                                                            ' [Cuti?]'}
                                                    </span>
                                                    <span className="px-1 py-0.5 text-center font-mono">
                                                        {karyawan?.nip ?? ''}
                                                    </span>
                                                </div>
                                            </td>
                                        );
                                    })}
                                    <td
                                        className={cn(
                                            'border border-black px-1.5 py-0.5 font-medium',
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

            <div className="mt-2 flex items-start justify-between gap-4 text-[10px]">
                <div className="space-y-1">
                    <div className="flex items-center gap-2">
                        <span className="inline-block h-3 w-5 border border-black bg-yellow-200/80" />
                        <span>
                            <strong>Tanda Lembur (OT):</strong>{' '}
                            {totalPersonelLembur} personel
                            {totalJamLembur > 0
                                ? ` (total ${formatDurasiLembur(totalJamLembur)} · ${formatPoinTul(totalPoinTul)})`
                                : ''}
                        </span>
                    </div>
                    <div className="text-[9px] text-neutral-700">
                        Penugasan OT tampil pada Pos Kerja tempat OT
                        dilaksanakan (terpisah dari pos shift reguler bila
                        berbeda).
                    </div>
                </div>
                <div className="grid grid-cols-3 gap-6 text-center text-[10px]">
                    <div>
                        <div>Dibuat</div>
                        <div className="mt-8 border-t border-black px-4 pt-0.5">
                            Koordinator Shift
                        </div>
                    </div>
                    <div>
                        <div>Disetujui</div>
                        <div className="mt-8 border-t border-black px-4 pt-0.5">
                            Section Head
                        </div>
                    </div>
                    <div>
                        <div>Mengetahui</div>
                        <div className="mt-8 border-t border-black px-4 pt-0.5">
                            HRD / Manager
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
