import logoFull from '@/images/logo-kkp-full.png';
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
    tanggalLabel: string;
    departemen: Departemen | null;
    shifts: Shift[];
    rows: PosRow[];
};

export function JadwalShiftPrintSheet({
    tanggalLabel,
    departemen,
    shifts,
    rows,
}: Props) {
    // Nomor urut per shift (1, 2, 3, ...) seperti kolom "No" pada daftar shift pabrik.
    const nomorPerShift = new Map<number, number>();
    const nomorJadwal = new Map<number, number>();

    for (const row of rows) {
        for (const shift of shifts) {
            const list = row.byShift.get(shift.id) ?? [];

            for (const jadwal of list) {
                const nextNo = (nomorPerShift.get(shift.id) ?? 0) + 1;
                nomorPerShift.set(shift.id, nextNo);
                nomorJadwal.set(jadwal.id, nextNo);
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
                                    ({shift.jam_mulai} - {shift.jam_selesai})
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

                                        return (
                                            <td
                                                key={`${row.key}-${slotIdx}-${shift.id}`}
                                                colSpan={3}
                                                className="border border-black p-0 align-middle"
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
                                                        {jadwal?.cuti_pending
                                                            ? ' [Cuti?]'
                                                            : ''}
                                                        {jadwal?.jam_lembur
                                                            ? ` (+${jadwal.jam_lembur}j)`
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
        </div>
    );
}
