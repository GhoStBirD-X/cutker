import {
    ArrowDown,
    ArrowUp,
    ChevronDown,
    ChevronUp,
    Clock,
    GripVertical,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { useCallback, useMemo, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { useMatriksDrag } from '@/hooks/use-matriks-drag';
import { formatDate } from '@/lib/format';
import { jadwalPesertaInfo } from '@/lib/jadwal-peserta';
import {
    formatJamShift,
    formatPoinTul,
    isJamJumatAktif,
} from '@/lib/lembur';
import { getPosKerjaStyle } from '@/lib/pos-kerja-style';
import { cn } from '@/lib/utils';
import type {
    Departemen,
    JadwalShift,
    Karyawan,
    Lembur,
    PesertaOjt,
    PosKerja,
    Shift,
} from '@/types';

export type PosRow = {
    key: string;
    pos: PosKerja | null;
    namaPos: string;
    byShift: Map<number, JadwalShift[]>;
    lemburByShift: Map<number, Lembur[]>;
    total: number;
};

type KaryawanOption = Pick<
    Karyawan,
    'id' | 'nip' | 'nama' | 'simbol' | 'departemen_id'
>;

type DragPayload =
    | { type: 'jadwal'; jadwalId: number }
    | { type: 'lembur'; lemburId: number }
    | { type: 'karyawan'; karyawanId: number }
    | { type: 'peserta_ojt'; pesertaOjtId: number };

const SHIFT_HEADER_CLASS: Record<string, string> = {
    Pagi: 'bg-amber-50/90 text-amber-950 dark:bg-amber-950/50 dark:text-amber-200',
    Siang: 'bg-sky-50/90 text-sky-950 dark:bg-sky-950/50 dark:text-sky-200',
    Malam: 'bg-indigo-50/90 text-indigo-950 dark:bg-indigo-950/50 dark:text-indigo-200',
};

type Props = {
    shifts: Shift[];
    rows: PosRow[];
    selectedDate: string;
    jumlahPerShift: Map<number, number>;
    jadwalHariIniByKaryawan: Map<number, JadwalShift>;
    tulByLemburId: Map<number, number>;
    hanyaPosTerisi: boolean;
    adaJadwalHariIni: boolean;
    bisaKelola: boolean;
    bisaUrutkanPos: boolean;
    bisaPilihDepartemen: boolean;
    panelTarikTerbuka: boolean;
    karyawanBelumDijadwalkan: KaryawanOption[];
    ojtBelumDijadwalkan?: PesertaOjt[];
    departemens: Departemen[];
    onTambahSel: (shift: Shift, posKerja: PosKerja | null) => void;
    onTambahOtSel: (shift: Shift, posKerja: PosKerja | null) => void;
    onEditJadwal: (jadwal: JadwalShift) => void;
    onHapusJadwal: (jadwal: JadwalShift) => void;
    onEditLembur: (lembur: Lembur) => void;
    onHapusLembur: (lembur: Lembur) => void;
    onDropJadwal: (
        jadwalId: number,
        targetShift: Shift,
        targetPos: PosKerja | null,
    ) => void;
    onDropLembur: (
        lemburId: number,
        targetShift: Shift,
        targetPos: PosKerja | null,
    ) => void;
    onDropKaryawan: (
        karyawanId: number,
        targetShift: Shift,
        targetPos: PosKerja | null,
    ) => void;
    onDropPesertaOjt?: (
        pesertaOjtId: number,
        targetShift: Shift,
        targetPos: PosKerja | null,
    ) => void;
    onReorderPosKerja: (orderedIds: number[]) => void;
};

export function JadwalShiftMatriks({
    shifts,
    rows,
    selectedDate,
    jumlahPerShift,
    jadwalHariIniByKaryawan,
    tulByLemburId,
    hanyaPosTerisi,
    adaJadwalHariIni,
    bisaKelola,
    bisaUrutkanPos,
    bisaPilihDepartemen,
    panelTarikTerbuka,
    karyawanBelumDijadwalkan,
    ojtBelumDijadwalkan = [],
    departemens,
    onTambahSel,
    onTambahOtSel,
    onEditJadwal,
    onHapusJadwal,
    onEditLembur,
    onHapusLembur,
    onDropJadwal,
    onDropLembur,
    onDropKaryawan,
    onDropPesertaOjt,
    onReorderPosKerja,
}: Props) {
    const [cariBelumDijadwalkan, setCariBelumDijadwalkan] = useState('');
    const [deptBelumDijadwalkan, setDeptBelumDijadwalkan] = useState('');
    const [mobileShiftFilter, setMobileShiftFilter] = useState<number | 'all'>(
        'all',
    );
    const [draggedPosId, setDraggedPosId] = useState<number | null>(null);
    const [dragOverPosId, setDragOverPosId] = useState<number | null>(null);
    const tableScrollRef = useRef<HTMLDivElement | null>(null);

    const departemenById = useMemo(
        () => new Map(departemens.map((d) => [d.id, d])),
        [departemens],
    );

    const posRowsTerurut = useMemo(
        () => rows.filter((r): r is PosRow & { pos: PosKerja } => r.pos !== null),
        [rows],
    );

    const cellMetaMap = useMemo(() => {
        const map = new Map<
            string,
            { shift: Shift; pos: PosKerja | null }
        >();

        for (const row of rows) {
            for (const shift of shifts) {
                map.set(`${row.key}-${shift.id}`, { shift, pos: row.pos });
            }
        }

        return map;
    }, [rows, shifts]);

    const handleDropCell = useCallback(
        (payload: DragPayload, cellKey: string) => {
            const target = cellMetaMap.get(cellKey);

            if (!target) {
                return;
            }

            if (payload.type === 'jadwal') {
                onDropJadwal(payload.jadwalId, target.shift, target.pos);

                return;
            }

            if (payload.type === 'lembur') {
                onDropLembur(payload.lemburId, target.shift, target.pos);

                return;
            }

            if (payload.type === 'peserta_ojt') {
                onDropPesertaOjt?.(
                    payload.pesertaOjtId,
                    target.shift,
                    target.pos,
                );

                return;
            }

            onDropKaryawan(payload.karyawanId, target.shift, target.pos);
        },
        [
            cellMetaMap,
            onDropJadwal,
            onDropLembur,
            onDropKaryawan,
            onDropPesertaOjt,
        ],
    );

    const {
        activeItem,
        dropTargetKey,
        scrollDirection,
        ghostRef,
        handleDragPointerDown,
    } = useMatriksDrag<DragPayload>({
        enabled: bisaKelola,
        tableScrollRef,
        onDropCell: handleDropCell,
    });

    const dragPayload = activeItem?.payload ?? null;

    const belumDijadwalkanTersaring = useMemo(() => {
        const kata = cariBelumDijadwalkan.trim().toLowerCase();

        return karyawanBelumDijadwalkan.filter(
            (k) =>
                (deptBelumDijadwalkan === '' ||
                    String(k.departemen_id) === deptBelumDijadwalkan) &&
                (kata === '' ||
                    k.nama.toLowerCase().includes(kata) ||
                    k.nip.toLowerCase().includes(kata)),
        );
    }, [karyawanBelumDijadwalkan, cariBelumDijadwalkan, deptBelumDijadwalkan]);

    const ojtBelumDijadwalkanTersaring = useMemo(() => {
        const kata = cariBelumDijadwalkan.trim().toLowerCase();

        return ojtBelumDijadwalkan.filter(
            (o) =>
                (deptBelumDijadwalkan === '' ||
                    o.departemen_id === null ||
                    String(o.departemen_id) === deptBelumDijadwalkan) &&
                (kata === '' ||
                    o.nama.toLowerCase().includes(kata) ||
                    'ojt'.includes(kata)),
        );
    }, [ojtBelumDijadwalkan, cariBelumDijadwalkan, deptBelumDijadwalkan]);

    const geserPos = (posId: number, arah: -1 | 1) => {
        if (!bisaUrutkanPos) {
            return;
        }

        const ids = posRowsTerurut.map((r) => r.pos.id);
        const idx = ids.indexOf(posId);
        const targetIdx = idx + arah;

        if (idx === -1 || targetIdx < 0 || targetIdx >= ids.length) {
            return;
        }

        const [moved] = ids.splice(idx, 1);
        ids.splice(targetIdx, 0, moved);
        onReorderPosKerja(ids);
    };

    const dropPosRow = (targetPosId: number) => {
        const sourceId = draggedPosId;
        setDraggedPosId(null);
        setDragOverPosId(null);

        if (!bisaUrutkanPos || sourceId === null || sourceId === targetPosId) {
            return;
        }

        const ids = posRowsTerurut.map((r) => r.pos.id);
        const fromIdx = ids.indexOf(sourceId);
        const toIdx = ids.indexOf(targetPosId);

        if (fromIdx === -1 || toIdx === -1) {
            return;
        }

        const [moved] = ids.splice(fromIdx, 1);
        ids.splice(toIdx, 0, moved);
        onReorderPosKerja(ids);
    };

    return (
        <div
            className={cn(
                panelTarikTerbuka &&
                    bisaKelola &&
                    'grid grid-cols-1 lg:grid-cols-[260px_1fr]',
            )}
        >
            {panelTarikTerbuka && bisaKelola && (
                <aside className="flex flex-col gap-2 border-b bg-muted/20 p-3 lg:sticky lg:top-2 lg:self-start lg:border-r lg:border-b-0">
                    <div>
                        <div className="text-xs font-semibold">
                            Belum Dijadwalkan (
                            {karyawanBelumDijadwalkan.length +
                                ojtBelumDijadwalkan.length}
                            )
                        </div>
                        <p className="text-[11px] text-muted-foreground">
                            Tarik karyawan atau OJT langsung ke sel Shift &times;
                            Pos Kerja.
                        </p>
                    </div>
                    <Input
                        placeholder="Cari nama atau NPK..."
                        value={cariBelumDijadwalkan}
                        onChange={(e) =>
                            setCariBelumDijadwalkan(e.target.value)
                        }
                        className="h-8 text-xs"
                    />
                    {bisaPilihDepartemen && (
                        <NativeSelect
                            className="h-8 text-xs"
                            value={deptBelumDijadwalkan}
                            onChange={(e) =>
                                setDeptBelumDijadwalkan(e.target.value)
                            }
                            aria-label="Filter departemen belum dijadwalkan"
                        >
                            <option value="">Semua departemen</option>
                            {departemens.map((d) => (
                                <option key={d.id} value={d.id}>
                                    {d.nama_departemen}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                    <div className="max-h-64 space-y-1.5 overflow-y-auto pr-0.5 lg:max-h-[68vh]">
                        {belumDijadwalkanTersaring.length === 0 &&
                            ojtBelumDijadwalkanTersaring.length === 0 && (
                                <p className="py-2 text-xs text-muted-foreground">
                                    {karyawanBelumDijadwalkan.length +
                                        ojtBelumDijadwalkan.length ===
                                    0
                                        ? 'Semua peserta sudah dijadwalkan hari ini.'
                                        : 'Tidak ada yang cocok.'}
                                </p>
                            )}
                        {ojtBelumDijadwalkanTersaring.map((ojt) => {
                            const dept = ojt.departemen_id
                                ? departemenById.get(ojt.departemen_id)
                                : undefined;
                            const isDragging =
                                dragPayload?.type === 'peserta_ojt' &&
                                dragPayload.pesertaOjtId === ojt.id;

                            return (
                                <div
                                    key={`ojt-${ojt.id}`}
                                    onPointerDown={(e) =>
                                        handleDragPointerDown(e, {
                                            payload: {
                                                type: 'peserta_ojt',
                                                pesertaOjtId: ojt.id,
                                            },
                                            label: ojt.simbol
                                                ? `${ojt.nama} ${ojt.simbol}`
                                                : ojt.nama,
                                            sublabel: `OJT · s/d ${formatDate(ojt.tanggal_selesai)}`,
                                        })
                                    }
                                    className={cn(
                                        'flex cursor-grab items-start gap-1.5 rounded-md border border-teal-200 bg-teal-50/50 px-2 py-1.5 text-xs shadow-2xs select-none active:cursor-grabbing dark:border-teal-900 dark:bg-teal-950/30',
                                        isDragging &&
                                            'border-primary/40 opacity-40',
                                    )}
                                >
                                    <GripVertical className="mt-0.5 size-3.5 shrink-0 text-muted-foreground/60" />
                                    <div className="min-w-0 leading-tight">
                                        <div className="flex flex-wrap items-center gap-1 font-medium">
                                            <span className="truncate">
                                                {ojt.nama}
                                            </span>
                                            <Badge
                                                variant="outline"
                                                className="h-4 border-teal-300 bg-teal-100/70 px-1 text-[9px] text-teal-900 dark:border-teal-800 dark:bg-teal-950 dark:text-teal-300"
                                            >
                                                OJT
                                            </Badge>
                                        </div>
                                        <div className="truncate text-[11px] text-muted-foreground">
                                            s/d{' '}
                                            {formatDate(ojt.tanggal_selesai)}
                                            {dept
                                                ? ` · ${dept.nama_departemen}`
                                                : ''}
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                        {belumDijadwalkanTersaring.map((k) => {
                            const dept = departemenById.get(k.departemen_id);
                            const isDragging =
                                dragPayload?.type === 'karyawan' &&
                                dragPayload.karyawanId === k.id;

                            return (
                                <div
                                    key={k.id}
                                    onPointerDown={(e) =>
                                        handleDragPointerDown(e, {
                                            payload: {
                                                type: 'karyawan',
                                                karyawanId: k.id,
                                            },
                                            label: k.simbol
                                                ? `${k.nama} ${k.simbol}`
                                                : k.nama,
                                            sublabel: dept
                                                ? `${k.nip} · ${dept.nama_departemen}`
                                                : k.nip,
                                        })
                                    }
                                    className={cn(
                                        'flex cursor-grab items-start gap-1.5 rounded-md border bg-background px-2 py-1.5 text-xs shadow-2xs select-none active:cursor-grabbing',
                                        isDragging &&
                                            'border-primary/40 opacity-40',
                                    )}
                                >
                                    <GripVertical className="mt-0.5 size-3.5 shrink-0 text-muted-foreground/60" />
                                    <div className="min-w-0 leading-tight">
                                        <div className="truncate font-medium">
                                            {k.nama}
                                            {k.simbol && (
                                                <span className="ml-1 font-semibold text-primary">
                                                    {k.simbol}
                                                </span>
                                            )}
                                        </div>
                                        <div className="truncate font-mono text-[11px] text-muted-foreground">
                                            {k.nip}
                                            {dept
                                                ? ` · ${dept.nama_departemen}`
                                                : ''}
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </aside>
            )}

            <div className="min-w-0">
                {rows.length === 0 ? (
                    <p className="p-4 text-sm text-muted-foreground">
                        {hanyaPosTerisi && !adaJadwalHariIni
                            ? 'Belum ada jadwal shift atau OT pada tanggal ini.'
                            : 'Tidak ada pos kerja atau karyawan yang cocok dengan pencarian.'}
                    </p>
                ) : (
                    <>
                        {/* Mobile View: Pos Kerja Cards + Shift Filter Pills */}
                        <div className="space-y-3 p-3 md:hidden">
                            <div className="flex gap-1.5 overflow-x-auto pb-1">
                                <button
                                    type="button"
                                    onClick={() => setMobileShiftFilter('all')}
                                    className={cn(
                                        'shrink-0 rounded-full border px-3 py-1 text-xs font-medium transition-colors',
                                        mobileShiftFilter === 'all'
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'bg-background text-muted-foreground hover:bg-accent',
                                    )}
                                >
                                    Semua Shift
                                </button>
                                {shifts.map((shift, idx) => {
                                    const active =
                                        mobileShiftFilter === shift.id;

                                    return (
                                        <button
                                            key={shift.id}
                                            type="button"
                                            onClick={() =>
                                                setMobileShiftFilter(shift.id)
                                            }
                                            className={cn(
                                                'inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition-colors',
                                                active
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'bg-background text-foreground hover:bg-accent',
                                            )}
                                        >
                                            <span>
                                                S{idx + 1} · {shift.nama_shift}
                                            </span>
                                            <span
                                                className={cn(
                                                    'rounded-full px-1.5 text-[10px] font-bold tabular-nums',
                                                    active
                                                        ? 'bg-primary-foreground/20 text-primary-foreground'
                                                        : 'bg-muted text-muted-foreground',
                                                )}
                                            >
                                                {jumlahPerShift.get(shift.id) ??
                                                    0}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>

                            <div className="space-y-3">
                                {rows.map((row) => {
                                    const style = row.pos
                                        ? getPosKerjaStyle(row.pos.nama_pos)
                                        : {
                                              borderClass: 'border-l-amber-400',
                                              printBgClass: 'bg-amber-50/40',
                                              rowClass:
                                                  'bg-amber-50/40 dark:bg-amber-950/20',
                                          };
                                    const visibleShifts =
                                        mobileShiftFilter === 'all'
                                            ? shifts
                                            : shifts.filter(
                                                  (s) =>
                                                      s.id ===
                                                      mobileShiftFilter,
                                              );

                                    return (
                                        <div
                                            key={`m-${row.key}`}
                                            className={cn(
                                                'overflow-hidden rounded-lg border border-l-4 bg-card',
                                                style.borderClass,
                                            )}
                                        >
                                            <div className="flex items-center justify-between gap-2 border-b bg-muted/30 px-3 py-2">
                                                <div className="min-w-0">
                                                    <div className="truncate text-sm font-semibold">
                                                        {row.namaPos}
                                                    </div>
                                                    {row.pos?.keterangan && (
                                                        <div className="truncate text-[11px] text-muted-foreground">
                                                            {row.pos.keterangan}
                                                        </div>
                                                    )}
                                                </div>
                                                <Badge
                                                    variant="secondary"
                                                    className="shrink-0 text-[11px] tabular-nums"
                                                >
                                                    {row.total} org
                                                </Badge>
                                            </div>

                                            <div className="divide-y">
                                                {visibleShifts.map(
                                                    (shift, sIdx) => {
                                                        const shiftIndex =
                                                            shifts.findIndex(
                                                                (s) =>
                                                                    s.id ===
                                                                    shift.id,
                                                            );
                                                        const items =
                                                            row.byShift.get(
                                                                shift.id,
                                                            ) ?? [];
                                                        const otItems =
                                                            row.lemburByShift.get(
                                                                shift.id,
                                                            ) ?? [];

                                                        return (
                                                            <div
                                                                key={`m-${row.key}-${shift.id}`}
                                                                className="p-2.5"
                                                            >
                                                                <div className="mb-2 flex items-center justify-between gap-2">
                                                                    <div className="min-w-0">
                                                                        <span
                                                                            className={cn(
                                                                                'inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[11px] font-semibold',
                                                                                SHIFT_HEADER_CLASS[
                                                                                    shift
                                                                                        .nama_shift
                                                                                ] ??
                                                                                    'bg-muted text-foreground',
                                                                            )}
                                                                        >
                                                                            Shift{' '}
                                                                            {(shiftIndex >=
                                                                            0
                                                                                ? shiftIndex
                                                                                : sIdx) +
                                                                                1}{' '}
                                                                            &middot;{' '}
                                                                            {
                                                                                shift.nama_shift
                                                                            }
                                                                        </span>
                                                                        <span className="ml-1.5 text-[11px] text-muted-foreground">
                                                                            {formatJamShift(
                                                                                shift,
                                                                                selectedDate,
                                                                                '-',
                                                                            )}
                                                                        </span>
                                                                    </div>
                                                                    {bisaKelola && (
                                                                        <div className="flex shrink-0 items-center gap-1">
                                                                            <Button
                                                                                type="button"
                                                                                size="sm"
                                                                                variant="outline"
                                                                                className="h-6 gap-0.5 px-2 text-[11px]"
                                                                                onClick={() =>
                                                                                    onTambahSel(
                                                                                        shift,
                                                                                        row.pos,
                                                                                    )
                                                                                }
                                                                            >
                                                                                <Plus className="size-3" />
                                                                                Tambah
                                                                            </Button>
                                                                            <Button
                                                                                type="button"
                                                                                size="sm"
                                                                                variant="outline"
                                                                                className="h-6 gap-0.5 border-orange-300 bg-orange-50/70 px-1.5 text-[11px] text-orange-900 dark:border-orange-800 dark:bg-orange-950/40 dark:text-orange-200"
                                                                                onClick={() =>
                                                                                    onTambahOtSel(
                                                                                        shift,
                                                                                        row.pos,
                                                                                    )
                                                                                }
                                                                            >
                                                                                <Clock className="size-3" />
                                                                                OT
                                                                            </Button>
                                                                        </div>
                                                                    )}
                                                                </div>

                                                                {items.length ===
                                                                    0 &&
                                                                otItems.length ===
                                                                    0 ? (
                                                                    <p className="py-1 text-xs text-muted-foreground/70">
                                                                        Belum
                                                                        ada
                                                                        personel.
                                                                    </p>
                                                                ) : (
                                                                    <div className="space-y-1.5">
                                                                        {items.map(
                                                                            (
                                                                                jadwal,
                                                                            ) => {
                                                                                const info =
                                                                                    jadwalPesertaInfo(
                                                                                        jadwal,
                                                                                    );

                                                                                return (
                                                                                    <div
                                                                                        key={`m-j-${jadwal.id}`}
                                                                                        className={cn(
                                                                                            'flex items-center justify-between gap-2 rounded-md border bg-background px-2.5 py-2 text-xs',
                                                                                            info.isOjt &&
                                                                                                'border-teal-200 bg-teal-50/40 dark:border-teal-900 dark:bg-teal-950/20',
                                                                                        )}
                                                                                    >
                                                                                        <div className="min-w-0 flex-1">
                                                                                            <div className="flex flex-wrap items-center gap-1 font-medium">
                                                                                                <span className="truncate">
                                                                                                    {
                                                                                                        info.nama
                                                                                                    }
                                                                                                </span>
                                                                                                {info.simbol && (
                                                                                                    <span className="font-semibold text-primary">
                                                                                                        {
                                                                                                            info.simbol
                                                                                                        }
                                                                                                    </span>
                                                                                                )}
                                                                                                {info.isOjt && (
                                                                                                    <Badge
                                                                                                        variant="outline"
                                                                                                        className="h-4 border-teal-300 bg-teal-50 px-1 text-[9px] text-teal-800 dark:border-teal-800 dark:bg-teal-950/60 dark:text-teal-300"
                                                                                                    >
                                                                                                        OJT
                                                                                                    </Badge>
                                                                                                )}
                                                                                                {jadwal.cuti_pending && (
                                                                                                    <Badge
                                                                                                        variant="outline"
                                                                                                        className="h-4 border-yellow-300 bg-yellow-100 px-1 text-[9px] text-yellow-900 dark:border-yellow-900 dark:bg-yellow-950 dark:text-yellow-300"
                                                                                                    >
                                                                                                        Cuti
                                                                                                        pending
                                                                                                    </Badge>
                                                                                                )}
                                                                                            </div>
                                                                                            {info.nip && (
                                                                                                <div className="font-mono text-[11px] text-muted-foreground">
                                                                                                    {
                                                                                                        info.nip
                                                                                                    }
                                                                                                </div>
                                                                                            )}
                                                                                        </div>
                                                                                        {bisaKelola && (
                                                                                            <div className="flex shrink-0 items-center gap-0.5">
                                                                                                <Button
                                                                                                    type="button"
                                                                                                    size="icon"
                                                                                                    variant="ghost"
                                                                                                    className="size-7 text-muted-foreground hover:text-foreground"
                                                                                                    onClick={() =>
                                                                                                        onEditJadwal(
                                                                                                            jadwal,
                                                                                                        )
                                                                                                    }
                                                                                                    aria-label={`Edit jadwal ${info.nama}`}
                                                                                                >
                                                                                                    <Pencil className="size-3.5" />
                                                                                                </Button>
                                                                                                <Button
                                                                                                    type="button"
                                                                                                    size="icon"
                                                                                                    variant="ghost"
                                                                                                    className="size-7 text-muted-foreground hover:text-destructive"
                                                                                                    onClick={() =>
                                                                                                        onHapusJadwal(
                                                                                                            jadwal,
                                                                                                        )
                                                                                                    }
                                                                                                    aria-label={`Hapus jadwal ${info.nama}`}
                                                                                                >
                                                                                                    <Trash2 className="size-3.5" />
                                                                                                </Button>
                                                                                            </div>
                                                                                        )}
                                                                                    </div>
                                                                                );
                                                                            },
                                                                        )}

                                                                        {otItems.map(
                                                                            (
                                                                                lembur,
                                                                            ) => {
                                                                                const poinTul =
                                                                                    tulByLemburId.get(
                                                                                        lembur.id,
                                                                                    ) ??
                                                                                    0;

                                                                                return (
                                                                                    <div
                                                                                        key={`m-ot-${lembur.id}`}
                                                                                        className="flex items-center justify-between gap-2 rounded-md border border-orange-300 bg-orange-50/90 px-2.5 py-2 text-xs dark:border-orange-800 dark:bg-orange-950/50"
                                                                                    >
                                                                                        <div className="min-w-0 flex-1">
                                                                                            <div className="flex flex-wrap items-center gap-1 font-medium">
                                                                                                <Badge
                                                                                                    variant="outline"
                                                                                                    className="h-4 border-orange-400 bg-orange-200/80 px-1 text-[9px] text-orange-950 dark:border-orange-700 dark:bg-orange-900 dark:text-orange-100"
                                                                                                >
                                                                                                    OT{' '}
                                                                                                    {formatPoinTul(
                                                                                                        poinTul,
                                                                                                    )}
                                                                                                </Badge>
                                                                                                <span className="truncate">
                                                                                                    {
                                                                                                        lembur
                                                                                                            .karyawan
                                                                                                            ?.nama
                                                                                                    }
                                                                                                </span>
                                                                                            </div>
                                                                                            {lembur.catatan && (
                                                                                                <div className="mt-0.5 truncate text-[11px] text-muted-foreground">
                                                                                                    {
                                                                                                        lembur.catatan
                                                                                                    }
                                                                                                </div>
                                                                                            )}
                                                                                        </div>
                                                                                        {bisaKelola && (
                                                                                            <div className="flex shrink-0 items-center gap-0.5">
                                                                                                <Button
                                                                                                    type="button"
                                                                                                    size="icon"
                                                                                                    variant="ghost"
                                                                                                    className="size-7 text-muted-foreground hover:text-foreground"
                                                                                                    onClick={() =>
                                                                                                        onEditLembur(
                                                                                                            lembur,
                                                                                                        )
                                                                                                    }
                                                                                                    aria-label={`Edit OT ${lembur.karyawan?.nama}`}
                                                                                                >
                                                                                                    <Pencil className="size-3.5" />
                                                                                                </Button>
                                                                                                <Button
                                                                                                    type="button"
                                                                                                    size="icon"
                                                                                                    variant="ghost"
                                                                                                    className="size-7 text-muted-foreground hover:text-destructive"
                                                                                                    onClick={() =>
                                                                                                        onHapusLembur(
                                                                                                            lembur,
                                                                                                        )
                                                                                                    }
                                                                                                    aria-label={`Hapus OT ${lembur.karyawan?.nama}`}
                                                                                                >
                                                                                                    <Trash2 className="size-3.5" />
                                                                                                </Button>
                                                                                            </div>
                                                                                        )}
                                                                                    </div>
                                                                                );
                                                                            },
                                                                        )}
                                                                    </div>
                                                                )}
                                                            </div>
                                                        );
                                                    },
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        {/* Desktop View: Full Interactive Matrix Table */}
                        <div
                            ref={tableScrollRef}
                            className="hidden overflow-x-auto md:block"
                        >
                        <table className="w-full border-collapse text-sm">
                            <thead>
                                <tr className="border-b bg-muted/40">
                                    <th className="sticky left-0 z-10 min-w-56 border-r bg-muted/95 px-3 py-2.5 text-left text-xs font-semibold uppercase backdrop-blur">
                                        Pos Kerja
                                    </th>
                                    {shifts.map((shift, idx) => (
                                        <th
                                            key={shift.id}
                                            className={cn(
                                                'min-w-60 border-r px-3 py-2 text-left last:border-r-0',
                                                SHIFT_HEADER_CLASS[
                                                    shift.nama_shift
                                                ],
                                            )}
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <div>
                                                    <div className="text-xs font-semibold">
                                                        Shift {idx + 1} &middot;{' '}
                                                        {shift.nama_shift}
                                                    </div>
                                                    <div className="text-[11px] font-normal opacity-80">
                                                        {formatJamShift(
                                                            shift,
                                                            selectedDate,
                                                            ' - ',
                                                        )}
                                                        {isJamJumatAktif(
                                                            shift,
                                                            selectedDate,
                                                        ) && (
                                                            <span className="ml-1 font-medium">
                                                                (Jum&apos;at)
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                                <Badge
                                                    variant="secondary"
                                                    className="text-[11px]"
                                                >
                                                    {jumlahPerShift.get(
                                                        shift.id,
                                                    ) ?? 0}{' '}
                                                    org
                                                </Badge>
                                            </div>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {rows.map((row) => {
                                    const style = row.pos
                                        ? getPosKerjaStyle(row.pos.nama_pos)
                                        : {
                                              borderClass: 'border-l-amber-400',
                                              printBgClass: 'bg-amber-50/40',
                                          };
                                    const posIdx = row.pos
                                        ? posRowsTerurut.findIndex(
                                              (r) => r.pos.id === row.pos?.id,
                                          )
                                        : -1;
                                    const isPosDragging =
                                        row.pos !== null &&
                                        draggedPosId === row.pos.id;
                                    const isPosDragOver =
                                        row.pos !== null &&
                                        dragOverPosId === row.pos.id &&
                                        draggedPosId !== row.pos.id;

                                    return (
                                        <tr
                                            key={row.key}
                                            className={cn(
                                                'hover:bg-muted/20',
                                                isPosDragging && 'opacity-40',
                                                isPosDragOver &&
                                                    'ring-2 ring-primary ring-inset',
                                            )}
                                        >
                                            <td
                                                draggable={
                                                    bisaUrutkanPos &&
                                                    row.pos !== null
                                                }
                                                onDragStart={() => {
                                                    if (row.pos) {
                                                        setDraggedPosId(
                                                            row.pos.id,
                                                        );
                                                    }
                                                }}
                                                onDragOver={(e) => {
                                                    if (
                                                        !bisaUrutkanPos ||
                                                        !row.pos ||
                                                        draggedPosId === null
                                                    ) {
                                                        return;
                                                    }

                                                    e.preventDefault();

                                                    if (
                                                        dragOverPosId !==
                                                        row.pos.id
                                                    ) {
                                                        setDragOverPosId(
                                                            row.pos.id,
                                                        );
                                                    }
                                                }}
                                                onDragLeave={() => {
                                                    if (
                                                        row.pos &&
                                                        dragOverPosId ===
                                                            row.pos.id
                                                    ) {
                                                        setDragOverPosId(null);
                                                    }
                                                }}
                                                onDrop={(e) => {
                                                    if (!row.pos) {
                                                        return;
                                                    }

                                                    e.preventDefault();
                                                    dropPosRow(row.pos.id);
                                                }}
                                                onDragEnd={() => {
                                                    setDraggedPosId(null);
                                                    setDragOverPosId(null);
                                                }}
                                                className={cn(
                                                    'sticky left-0 z-10 border-r border-l-4 bg-card px-3 py-2 align-top',
                                                    style.borderClass,
                                                )}
                                            >
                                                <div className="flex items-start justify-between gap-1.5">
                                                    <div className="flex min-w-0 items-start gap-1">
                                                        {bisaUrutkanPos &&
                                                            row.pos && (
                                                                <GripVertical
                                                                    className="mt-0.5 size-3.5 shrink-0 cursor-grab text-muted-foreground/50 active:cursor-grabbing"
                                                                    aria-label={`Geser urutan ${row.namaPos}`}
                                                                />
                                                            )}
                                                        <div className="min-w-0">
                                                            <div
                                                                className={cn(
                                                                    'text-xs font-medium sm:text-sm',
                                                                    !row.pos &&
                                                                        'text-amber-700 italic dark:text-amber-400',
                                                                )}
                                                            >
                                                                {row.namaPos}
                                                            </div>
                                                            {row.pos
                                                                ?.keterangan && (
                                                                <div className="text-[11px] text-muted-foreground">
                                                                    {
                                                                        row.pos
                                                                            .keterangan
                                                                    }
                                                                </div>
                                                            )}
                                                        </div>
                                                    </div>
                                                    <div className="flex shrink-0 items-center gap-0.5">
                                                        {bisaUrutkanPos &&
                                                            row.pos && (
                                                                <>
                                                                    <Button
                                                                        type="button"
                                                                        size="icon"
                                                                        variant="ghost"
                                                                        className="size-6 text-muted-foreground hover:text-foreground"
                                                                        disabled={
                                                                            posIdx <=
                                                                            0
                                                                        }
                                                                        onClick={() =>
                                                                            row.pos &&
                                                                            geserPos(
                                                                                row
                                                                                    .pos
                                                                                    .id,
                                                                                -1,
                                                                            )
                                                                        }
                                                                        aria-label={`Naikkan pos ${row.namaPos}`}
                                                                        title="Naikkan urutan pos"
                                                                    >
                                                                        <ArrowUp className="size-3" />
                                                                    </Button>
                                                                    <Button
                                                                        type="button"
                                                                        size="icon"
                                                                        variant="ghost"
                                                                        className="size-6 text-muted-foreground hover:text-foreground"
                                                                        disabled={
                                                                            posIdx ===
                                                                                -1 ||
                                                                            posIdx >=
                                                                                posRowsTerurut.length -
                                                                                    1
                                                                        }
                                                                        onClick={() =>
                                                                            row.pos &&
                                                                            geserPos(
                                                                                row
                                                                                    .pos
                                                                                    .id,
                                                                                1,
                                                                            )
                                                                        }
                                                                        aria-label={`Turunkan pos ${row.namaPos}`}
                                                                        title="Turunkan urutan pos"
                                                                    >
                                                                        <ArrowDown className="size-3" />
                                                                    </Button>
                                                                </>
                                                            )}
                                                        {row.total > 0 && (
                                                            <span className="ml-0.5 shrink-0 rounded bg-muted px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground">
                                                                {row.total}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            </td>
                                            {shifts.map((shift) => {
                                                const cellKey = `${row.key}-${shift.id}`;
                                                const items =
                                                    row.byShift.get(shift.id) ??
                                                    [];
                                                const otItems =
                                                    row.lemburByShift.get(
                                                        shift.id,
                                                    ) ?? [];
                                                const isDropTarget =
                                                    dropTargetKey === cellKey;
                                                const selKosong =
                                                    items.length === 0 &&
                                                    otItems.length === 0;

                                                return (
                                                    <td
                                                        key={cellKey}
                                                        data-drop-cell-key={
                                                            bisaKelola
                                                                ? cellKey
                                                                : undefined
                                                        }
                                                        className={cn(
                                                            'border-r p-2 align-top transition-colors last:border-r-0',
                                                            isDropTarget &&
                                                                'bg-primary/10 ring-2 ring-primary ring-inset',
                                                        )}
                                                    >
                                                        <div className="flex flex-col gap-1.5">
                                                            {items.map(
                                                                (jadwal) => {
                                                                    const isDragging =
                                                                        dragPayload?.type ===
                                                                            'jadwal' &&
                                                                        dragPayload.jadwalId ===
                                                                            jadwal.id;

                                                                    const info =
                                                                        jadwalPesertaInfo(
                                                                            jadwal,
                                                                        );

                                                                    return (
                                                                        <div
                                                                            key={`jadwal-${jadwal.id}`}
                                                                            onPointerDown={
                                                                                bisaKelola
                                                                                    ? (
                                                                                          e,
                                                                                      ) =>
                                                                                          handleDragPointerDown(
                                                                                              e,
                                                                                              {
                                                                                                  payload:
                                                                                                      {
                                                                                                          type: 'jadwal',
                                                                                                          jadwalId:
                                                                                                              jadwal.id,
                                                                                                      },
                                                                                                  label: info.simbol
                                                                                                      ? `${info.nama} ${info.simbol}`
                                                                                                      : info.nama,
                                                                                                  sublabel:
                                                                                                      info.nip ??
                                                                                                      (info.isOjt
                                                                                                          ? 'Peserta OJT'
                                                                                                          : undefined),
                                                                                              },
                                                                                          )
                                                                                    : undefined
                                                                            }
                                                                            className={cn(
                                                                                'group rounded-md border bg-background px-2 py-1.5 text-xs shadow-2xs',
                                                                                info.isOjt &&
                                                                                    'border-teal-200 bg-teal-50/40 dark:border-teal-900 dark:bg-teal-950/20',
                                                                                bisaKelola &&
                                                                                    'cursor-grab select-none active:cursor-grabbing',
                                                                                isDragging &&
                                                                                    'border-primary/40 opacity-40',
                                                                            )}
                                                                        >
                                                                            <div className="flex items-start justify-between gap-1.5">
                                                                                <div className="flex min-w-0 items-start gap-1">
                                                                                    {bisaKelola && (
                                                                                        <GripVertical className="mt-0.5 size-3 shrink-0 text-muted-foreground/50" />
                                                                                    )}
                                                                                    <div className="min-w-0 leading-tight">
                                                                                        <div className="flex flex-wrap items-center gap-1 font-medium">
                                                                                            <span className="truncate">
                                                                                                {
                                                                                                    info.nama
                                                                                                }
                                                                                            </span>
                                                                                            {info.simbol && (
                                                                                                <span className="font-semibold text-primary">
                                                                                                    {
                                                                                                        info.simbol
                                                                                                    }
                                                                                                </span>
                                                                                            )}
                                                                                            {info.isOjt && (
                                                                                                <Badge
                                                                                                    variant="outline"
                                                                                                    className="h-4 border-teal-300 bg-teal-50 px-1 text-[9px] text-teal-800 dark:border-teal-800 dark:bg-teal-950/60 dark:text-teal-300"
                                                                                                >
                                                                                                    OJT
                                                                                                </Badge>
                                                                                            )}
                                                                                        </div>
                                                                                        {info.nip && (
                                                                                            <div className="font-mono text-[11px] text-muted-foreground">
                                                                                                {
                                                                                                    info.nip
                                                                                                }
                                                                                            </div>
                                                                                        )}
                                                                                    </div>
                                                                                </div>
                                                                                {bisaKelola && (
                                                                                    <div className="flex shrink-0 items-center gap-0.5">
                                                                                        <Button
                                                                                            type="button"
                                                                                            size="icon"
                                                                                            variant="ghost"
                                                                                            className="size-6 text-muted-foreground hover:text-foreground"
                                                                                            onClick={() =>
                                                                                                onEditJadwal(
                                                                                                    jadwal,
                                                                                                )
                                                                                            }
                                                                                            aria-label={`Edit jadwal ${info.nama}`}
                                                                                        >
                                                                                            <Pencil className="size-3" />
                                                                                        </Button>
                                                                                        <Button
                                                                                            type="button"
                                                                                            size="icon"
                                                                                            variant="ghost"
                                                                                            className="size-6 text-muted-foreground hover:text-destructive"
                                                                                            onClick={() =>
                                                                                                onHapusJadwal(
                                                                                                    jadwal,
                                                                                                )
                                                                                            }
                                                                                            aria-label={`Hapus jadwal ${info.nama}`}
                                                                                        >
                                                                                            <Trash2 className="size-3" />
                                                                                        </Button>
                                                                                    </div>
                                                                                )}
                                                                            </div>
                                                                            {jadwal.cuti_pending && (
                                                                                <div className="mt-1 flex flex-wrap gap-1">
                                                                                    <Badge
                                                                                        variant="outline"
                                                                                        className="h-4 border-yellow-300 bg-yellow-100 px-1.5 text-[10px] text-yellow-900 dark:border-yellow-900 dark:bg-yellow-950 dark:text-yellow-300"
                                                                                    >
                                                                                        Cuti
                                                                                        pending
                                                                                    </Badge>
                                                                                </div>
                                                                            )}
                                                                        </div>
                                                                    );
                                                                },
                                                            )}

                                                            {otItems.map(
                                                                (lembur) => {
                                                                    const isDragging =
                                                                        dragPayload?.type ===
                                                                            'lembur' &&
                                                                        dragPayload.lemburId ===
                                                                            lembur.id;
                                                                    const jadwalReguler =
                                                                        jadwalHariIniByKaryawan.get(
                                                                            lembur.karyawan_id,
                                                                        );
                                                                    const bedaPos =
                                                                        jadwalReguler &&
                                                                        (jadwalReguler.pos_kerja_id ??
                                                                            null) !==
                                                                            (lembur.pos_kerja_id ??
                                                                                null);
                                                                    const poinTul =
                                                                        tulByLemburId.get(
                                                                            lembur.id,
                                                                        ) ?? 0;

                                                                    return (
                                                                        <div
                                                                            key={`lembur-${lembur.id}`}
                                                                            onPointerDown={
                                                                                bisaKelola
                                                                                    ? (
                                                                                          e,
                                                                                      ) =>
                                                                                          handleDragPointerDown(
                                                                                              e,
                                                                                              {
                                                                                                  payload:
                                                                                                      {
                                                                                                          type: 'lembur',
                                                                                                          lemburId:
                                                                                                              lembur.id,
                                                                                                      },
                                                                                                  label: `OT · ${lembur.karyawan?.nama ?? 'Karyawan'}`,
                                                                                                  sublabel: `${formatPoinTul(poinTul)}${lembur.karyawan?.nip ? ` · ${lembur.karyawan.nip}` : ''}`,
                                                                                              },
                                                                                          )
                                                                                    : undefined
                                                                            }
                                                                            className={cn(
                                                                                'group rounded-md border border-orange-300 bg-orange-50/90 px-2 py-1.5 text-xs shadow-2xs dark:border-orange-800 dark:bg-orange-950/50',
                                                                                bisaKelola &&
                                                                                    'cursor-grab select-none active:cursor-grabbing',
                                                                                isDragging &&
                                                                                    'border-primary/40 opacity-40',
                                                                            )}
                                                                        >
                                                                            <div className="flex items-start justify-between gap-1.5">
                                                                                <div className="flex min-w-0 items-start gap-1">
                                                                                    {bisaKelola && (
                                                                                        <GripVertical className="mt-0.5 size-3 shrink-0 text-orange-600/60 dark:text-orange-400/60" />
                                                                                    )}
                                                                                    <div className="min-w-0 leading-tight">
                                                                                        <div className="flex items-center gap-1">
                                                                                            <Badge
                                                                                                variant="outline"
                                                                                                className="h-4 shrink-0 border-orange-400 bg-orange-200/80 px-1 text-[9px] font-bold text-orange-950 dark:border-orange-700 dark:bg-orange-900 dark:text-orange-100"
                                                                                            >
                                                                                                OT{' '}
                                                                                                {formatPoinTul(
                                                                                                    poinTul,
                                                                                                )}
                                                                                            </Badge>
                                                                                            <span className="truncate font-medium text-orange-950 dark:text-orange-100">
                                                                                                {
                                                                                                    lembur
                                                                                                        .karyawan
                                                                                                        ?.nama
                                                                                                }
                                                                                                {lembur
                                                                                                    .karyawan
                                                                                                    ?.simbol && (
                                                                                                    <span className="ml-1 font-semibold text-primary">
                                                                                                        {
                                                                                                            lembur
                                                                                                                .karyawan
                                                                                                                .simbol
                                                                                                        }
                                                                                                    </span>
                                                                                                )}
                                                                                            </span>
                                                                                        </div>
                                                                                        <div className="truncate font-mono text-[10px] text-orange-900/70 dark:text-orange-200/75">
                                                                                            {
                                                                                                lembur
                                                                                                    .karyawan
                                                                                                    ?.nip
                                                                                            }
                                                                                            {bedaPos &&
                                                                                            jadwalReguler?.pos_kerja
                                                                                                ? ` · Reg: ${jadwalReguler.pos_kerja.nama_pos}`
                                                                                                : ''}
                                                                                        </div>
                                                                                        {lembur.catatan && (
                                                                                            <div className="truncate text-[10px] text-orange-900/80 italic dark:text-orange-200/80">
                                                                                                {
                                                                                                    lembur.catatan
                                                                                                }
                                                                                            </div>
                                                                                        )}
                                                                                    </div>
                                                                                </div>
                                                                                {bisaKelola && (
                                                                                    <div className="flex shrink-0 items-center gap-0.5">
                                                                                        <Button
                                                                                            type="button"
                                                                                            size="icon"
                                                                                            variant="ghost"
                                                                                            className="size-6 text-orange-800/70 hover:text-orange-950 dark:text-orange-300"
                                                                                            onClick={() =>
                                                                                                onEditLembur(
                                                                                                    lembur,
                                                                                                )
                                                                                            }
                                                                                            aria-label={`Edit OT ${lembur.karyawan?.nama}`}
                                                                                        >
                                                                                            <Pencil className="size-3" />
                                                                                        </Button>
                                                                                        <Button
                                                                                            type="button"
                                                                                            size="icon"
                                                                                            variant="ghost"
                                                                                            className="size-6 text-orange-800/70 hover:text-destructive dark:text-orange-300"
                                                                                            onClick={() =>
                                                                                                onHapusLembur(
                                                                                                    lembur,
                                                                                                )
                                                                                            }
                                                                                            aria-label={`Hapus OT ${lembur.karyawan?.nama}`}
                                                                                        >
                                                                                            <Trash2 className="size-3" />
                                                                                        </Button>
                                                                                    </div>
                                                                                )}
                                                                            </div>
                                                                        </div>
                                                                    );
                                                                },
                                                            )}

                                                            {selKosong &&
                                                                !bisaKelola && (
                                                                    <span className="py-1 text-center text-xs text-muted-foreground/50">
                                                                        &mdash;
                                                                    </span>
                                                                )}

                                                            {bisaKelola && (
                                                                <div className="grid grid-cols-2 gap-1">
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant="ghost"
                                                                        className={cn(
                                                                            'h-7 justify-center gap-1 px-1.5 text-[11px] text-muted-foreground hover:text-foreground',
                                                                            selKosong &&
                                                                                'border border-dashed border-border/80',
                                                                        )}
                                                                        onClick={() =>
                                                                            onTambahSel(
                                                                                shift,
                                                                                row.pos,
                                                                            )
                                                                        }
                                                                    >
                                                                        <Plus className="size-3" />
                                                                        Shift
                                                                    </Button>
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant="ghost"
                                                                        className={cn(
                                                                            'h-7 justify-center gap-1 px-1.5 text-[11px] text-orange-700 hover:bg-orange-50 hover:text-orange-900 dark:text-orange-400 dark:hover:bg-orange-950/50',
                                                                            selKosong &&
                                                                                'border border-dashed border-orange-300/70 dark:border-orange-800/70',
                                                                        )}
                                                                        onClick={() =>
                                                                            onTambahOtSel(
                                                                                shift,
                                                                                row.pos,
                                                                            )
                                                                        }
                                                                    >
                                                                        <Clock className="size-3" />
                                                                        OT
                                                                    </Button>
                                                                </div>
                                                            )}
                                                        </div>
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    </>
                )}
            </div>

            {activeItem && (
                <>
                    {scrollDirection === 'up' && (
                        <div className="pointer-events-none fixed inset-x-0 top-0 z-40 flex h-12 items-start justify-center bg-gradient-to-b from-primary/15 to-transparent pt-2">
                            <span className="inline-flex items-center gap-1 rounded-full border border-primary/30 bg-background/95 px-3 py-0.5 text-xs font-medium text-primary shadow-sm backdrop-blur">
                                <ChevronUp className="size-3.5 animate-bounce" />
                                Menggulir ke atas...
                            </span>
                        </div>
                    )}
                    {scrollDirection === 'down' && (
                        <div className="pointer-events-none fixed inset-x-0 bottom-0 z-40 flex h-12 items-end justify-center bg-gradient-to-t from-primary/15 to-transparent pb-2">
                            <span className="inline-flex items-center gap-1 rounded-full border border-primary/30 bg-background/95 px-3 py-0.5 text-xs font-medium text-primary shadow-sm backdrop-blur">
                                <ChevronDown className="size-3.5 animate-bounce" />
                                Menggulir ke bawah...
                            </span>
                        </div>
                    )}
                    <div
                        ref={ghostRef}
                        className="pointer-events-none fixed top-0 left-0 z-50 w-56 rounded-md border border-primary bg-background/95 px-2.5 py-2 text-xs shadow-lg ring-2 ring-primary/25 backdrop-blur"
                        style={{ willChange: 'transform' }}
                    >
                        <div className="flex items-start gap-1.5">
                            <GripVertical className="mt-0.5 size-3.5 shrink-0 text-primary" />
                            <div className="min-w-0 leading-tight">
                                <div className="truncate font-semibold text-foreground">
                                    {activeItem.label}
                                </div>
                                {activeItem.sublabel && (
                                    <div className="truncate font-mono text-[11px] text-muted-foreground">
                                        {activeItem.sublabel}
                                    </div>
                                )}
                                <div className="mt-1 text-[10px] text-muted-foreground">
                                    Lepas di sel tujuan &middot; Esc untuk batal
                                </div>
                            </div>
                        </div>
                    </div>
                </>
            )}
        </div>
    );
}
