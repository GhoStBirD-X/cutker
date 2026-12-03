import logoFull from '@/images/logo-kkp-full.png';
import {
    formatDurasiLembur,
    formatJamShift,
    formatPoinTul,
    hitungTulJadwal,
    isJamJumatAktif,
    jamKeMenit,
} from '@/lib/lembur';
import { getPosKerjaStyle } from '@/lib/pos-kerja-style';
import { cn } from '@/lib/utils';
import type { Departemen, JadwalShift, PosKerja, Shift } from '@/types';

type PosRow = {
    key: string;
    pos: PosKerja | null;
    namaPos: string;
    byShift: Map<number, JadwalShift[]>;
};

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
    const nomorPerShift = new Map<number, number>();
    const nomorJadwal = new Map<number, number>();
    let totalPersonelLembur = 0;
    let totalMenitLembur = 0;
    let totalPoinTul = 0;

    for (const row of rows) {
        for (const shift of shifts) {
            const list = row.byShift.get(shift.id) ?? [];

            for (const jadwal of list) {
                const nextNo = (nomorPerShift.get(shift.id) ?? 0) + 1;
                nomorPerShift.set(shift.id, nextNo);
                nomorJadwal.set(jadwal.id, nextNo);

                const tul = hitungTulJadwal(
                    jadwal.jam_lembur,
                    jadwal.tanggal,
                    hariLiburDates,
                );
                const menit = jamKeMenit(tul.jamLembur);

                if (menit > 0) {
                    totalPersonelLembur += 1;
                    totalMenitLembur += menit;
                    totalPoinTul += tul.poinTul;
                }
            }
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
                                    (row.byShift.get(shift.id) ?? []).length,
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
                                        const jadwal = (row.byShift.get(
                                            shift.id,
                                        ) ?? [])[slotIdx];
                                        const tul = jadwal
                                            ? hitungTulJadwal(
                                                  jadwal.jam_lembur,
                                                  jadwal.tanggal,
                                                  hariLiburDates,
                                              )
                                            : null;
                                        const adaLembur =
                                            tul !== null && tul.jamLembur > 0;

                                        return (
                                            <td
                                                key={`${row.key}-${slotIdx}-${shift.id}`}
                                                colSpan={3}
                                                className={cn(
                                                    'border border-black p-0 align-middle',
                                                    adaLembur &&
                                                        'bg-yellow-200/80',
                                                )}
                                            >
                                                <div className="grid grid-cols-[24px_1fr_54px]">
                                                    <span className="border-r border-black px-1 py-0.5 text-center">
                                                        {jadwal
                                                            ? nomorJadwal.get(
                                                                  jadwal.id,
                                                              )
                                                            : ''}
                                                    </span>
                                                    <span className="truncate border-r border-black px-1 py-0.5">
                                                        {jadwal?.karyawan
                                                            ?.nama ?? ''}
                                                        {jadwal?.karyawan
                                                            ?.simbol
                                                            ? ` ${jadwal.karyawan.simbol}`
                                                            : ''}
                                                        {adaLembur && tul && (
                                                            <strong className="ml-1 rounded border border-amber-700/60 bg-amber-300/70 px-1 text-[8px]">
                                                                OT{' '}
                                                                {formatDurasiLembur(
                                                                    tul.jamLembur,
                                                                    true,
                                                                )}{' '}
                                                                (
                                                                {formatPoinTul(
                                                                    tul.poinTul,
                                                                )}
                                                                )
                                                            </strong>
                                                        )}
                                                        {jadwal?.cuti_pending
                                                            ? ' [Cuti?]'
                                                            : ''}
                                                    </span>
                                                    <span className="px-1 py-0.5 text-center font-mono">
                                                        {jadwal?.karyawan
                                                            ?.nip ?? ''}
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
                            {totalMenitLembur > 0
                                ? ` (total ${formatDurasiLembur(totalMenitLembur / 60)} · ${formatPoinTul(totalPoinTul)})`
                                : ''}
                        </span>
                    </div>
                    <div className="text-[9px] text-neutral-700">
                        Keterangan simbol di samping nama mengikuti tanda
                        pengenal karyawan (mis. * = Senior).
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
