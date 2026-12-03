import {
    ChevronDown,
    ChevronUp,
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
import {
    formatDurasiLembur,
    formatJamShift,
    formatPoinTul,
    hitungTulJadwal,
    isJamJumatAktif,
} from '@/lib/lembur';
import { getPosKerjaStyle } from '@/lib/pos-kerja-style';
import { cn } from '@/lib/utils';
import type {
    Departemen,
    JadwalShift,
    Karyawan,
    PosKerja,
    Shift,
} from '@/types';

export type PosRow = {
    key: string;
    pos: PosKerja | null;
    namaPos: string;
    byShift: Map<number, JadwalShift[]>;
    total: number;
};

type KaryawanOption = Pick<
    Karyawan,
    'id' | 'nip' | 'nama' | 'simbol' | 'departemen_id'
>;

type DragPayload =
    | { type: 'jadwal'; jadwalId: number }
    | { type: 'karyawan'; karyawanId: number };

const SHIFT_HEADER_CLASS: Record<string, string> = {
    Pagi: 'bg-amber-50/90 text-amber-950 dark:bg-amber-950/50 dark:text-amber-200',
    Siang: 'bg-sky-50/90 text-sky-950 dark:bg-sky-950/50 dark:text-sky-200',
    Malam: 'bg-indigo-50/90 text-indigo-950 dark:bg-indigo-950/50 dark:text-indigo-200',
};

type Props = {
    shifts: Shift[];
    rows: PosRow[];
    selectedDate: string;
    hariLiburDates?: ReadonlySet<string> | readonly string[];
    jumlahPerShift: Map<number, number>;
    hanyaPosTerisi: boolean;
    adaJadwalHariIni: boolean;
    bisaKelola: boolean;
    bisaPilihDepartemen: boolean;
    panelTarikTerbuka: boolean;
    karyawanBelumDijadwalkan: KaryawanOption[];
    departemens: Departemen[];
    onTambahSel: (shift: Shift, posKerja: PosKerja | null) => void;
    onEditJadwal: (jadwal: JadwalShift) => void;
    onHapusJadwal: (jadwal: JadwalShift) => void;
    onDropJadwal: (
        jadwalId: number,
        targetShift: Shift,
        targetPos: PosKerja | null,
    ) => void;
    onDropKaryawan: (
        karyawanId: number,
        targetShift: Shift,
        targetPos: PosKerja | null,
    ) => void;
};

export function JadwalShiftMatriks({
    shifts,
    rows,
    selectedDate,
    hariLiburDates,
    jumlahPerShift,
    hanyaPosTerisi,
    adaJadwalHariIni,
    bisaKelola,
    bisaPilihDepartemen,
    panelTarikTerbuka,
    karyawanBelumDijadwalkan,
    departemens,
    onTambahSel,
    onEditJadwal,
    onHapusJadwal,
    onDropJadwal,
    onDropKaryawan,
}: Props) {
    const [cariBelumDijadwalkan, setCariBelumDijadwalkan] = useState('');
    const [deptBelumDijadwalkan, setDeptBelumDijadwalkan] = useState('');
    const tableScrollRef = useRef<HTMLDivElement | null>(null);

    const departemenById = useMemo(
        () => new Map(departemens.map((d) => [d.id, d])),
        [departemens],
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

            onDropKaryawan(payload.karyawanId, target.shift, target.pos);
        },
        [cellMetaMap, onDropJadwal, onDropKaryawan],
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
                            Belum Dijadwalkan ({karyawanBelumDijadwalkan.length}
                            )
                        </div>
                        <p className="text-[11px] text-muted-foreground">
                            Tarik karyawan langsung ke sel Shift &times; Pos
                            Kerja.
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
                        {belumDijadwalkanTersaring.length === 0 && (
                            <p className="py-2 text-xs text-muted-foreground">
                                {karyawanBelumDijadwalkan.length === 0
                                    ? 'Semua karyawan sudah dijadwalkan hari ini.'
                                    : 'Tidak ada yang cocok.'}
                            </p>
                        )}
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
                            ? 'Belum ada jadwal shift pada tanggal ini.'
                            : 'Tidak ada pos kerja atau karyawan yang cocok dengan pencarian.'}
                    </p>
                ) : (
                    <div ref={tableScrollRef} className="overflow-x-auto">
                        <table className="w-full border-collapse text-sm">
                            <thead>
                                <tr className="border-b bg-muted/40">
                                    <th className="sticky left-0 z-10 min-w-52 border-r bg-muted/95 px-3 py-2.5 text-left text-xs font-semibold uppercase backdrop-blur">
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

                                    return (
                                        <tr
                                            key={row.key}
                                            className="hover:bg-muted/20"
                                        >
                                            <td
                                                className={cn(
                                                    'sticky left-0 z-10 border-r border-l-4 bg-card px-3 py-2 align-top',
                                                    style.borderClass,
                                                )}
                                            >
                                                <div className="flex items-start justify-between gap-2">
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
                                                    {row.total > 0 && (
                                                        <span className="shrink-0 rounded bg-muted px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground">
                                                            {row.total}
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            {shifts.map((shift) => {
                                                const cellKey = `${row.key}-${shift.id}`;
                                                const items =
                                                    row.byShift.get(shift.id) ??
                                                    [];
                                                const isDropTarget =
                                                    dropTargetKey === cellKey;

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

                                                                    return (
                                                                        <div
                                                                            key={
                                                                                jadwal.id
                                                                            }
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
                                                                                                  label: jadwal
                                                                                                      .karyawan
                                                                                                      ?.simbol
                                                                                                      ? `${jadwal.karyawan.nama} ${jadwal.karyawan.simbol}`
                                                                                                      : (jadwal
                                                                                                            .karyawan
                                                                                                            ?.nama ??
                                                                                                        'Karyawan'),
                                                                                                  sublabel:
                                                                                                      jadwal
                                                                                                          .karyawan
                                                                                                          ?.nip,
                                                                                              },
                                                                                          )
                                                                                    : undefined
                                                                            }
                                                                            className={cn(
                                                                                'group rounded-md border bg-background px-2 py-1.5 text-xs shadow-2xs',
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
                                                                                        <div className="truncate font-medium">
                                                                                            {
                                                                                                jadwal
                                                                                                    .karyawan
                                                                                                    ?.nama
                                                                                            }
                                                                                            {jadwal
                                                                                                .karyawan
                                                                                                ?.simbol && (
                                                                                                <span className="ml-1 font-semibold text-primary">
                                                                                                    {
                                                                                                        jadwal
                                                                                                            .karyawan
                                                                                                            .simbol
                                                                                                    }
                                                                                                </span>
                                                                                            )}
                                                                                        </div>
                                                                                        {jadwal
                                                                                            .karyawan
                                                                                            ?.nip && (
                                                                                            <div className="font-mono text-[11px] text-muted-foreground">
                                                                                                {
                                                                                                    jadwal
                                                                                                        .karyawan
                                                                                                        .nip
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
                                                                                            aria-label={`Edit jadwal ${jadwal.karyawan?.nama}`}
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
                                                                                            aria-label={`Hapus jadwal ${jadwal.karyawan?.nama}`}
                                                                                        >
                                                                                            <Trash2 className="size-3" />
                                                                                        </Button>
                                                                                    </div>
                                                                                )}
                                                                            </div>
                                                                            {(() => {
                                                                                const tul =
                                                                                    hitungTulJadwal(
                                                                                        jadwal.jam_lembur,
                                                                                        jadwal.tanggal,
                                                                                        hariLiburDates,
                                                                                    );
                                                                                const adaLembur =
                                                                                    tul.jamLembur >
                                                                                    0;

                                                                                if (
                                                                                    !jadwal.cuti_pending &&
                                                                                    !adaLembur
                                                                                ) {
                                                                                    return null;
                                                                                }

                                                                                return (
                                                                                    <div className="mt-1 flex flex-wrap gap-1">
                                                                                        {jadwal.cuti_pending && (
                                                                                            <Badge
                                                                                                variant="outline"
                                                                                                className="h-4 border-yellow-300 bg-yellow-100 px-1.5 text-[10px] text-yellow-900 dark:border-yellow-900 dark:bg-yellow-950 dark:text-yellow-300"
                                                                                            >
                                                                                                Cuti
                                                                                                pending
                                                                                            </Badge>
                                                                                        )}
                                                                                        {adaLembur && (
                                                                                            <Badge
                                                                                                variant="outline"
                                                                                                className="h-4 border-orange-200 bg-orange-100 px-1.5 text-[10px] text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-300"
                                                                                            >
                                                                                                OT{' '}
                                                                                                {formatDurasiLembur(
                                                                                                    tul.jamLembur,
                                                                                                    true,
                                                                                                )}{' '}
                                                                                                &middot;{' '}
                                                                                                {formatPoinTul(
                                                                                                    tul.poinTul,
                                                                                                )}
                                                                                            </Badge>
                                                                                        )}
                                                                                    </div>
                                                                                );
                                                                            })()}
                                                                        </div>
                                                                    );
                                                                },
                                                            )}

                                                            {items.length ===
                                                                0 &&
                                                                !bisaKelola && (
                                                                    <span className="py-1 text-center text-xs text-muted-foreground/50">
                                                                        &mdash;
                                                                    </span>
                                                                )}

                                                            {bisaKelola && (
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    className={cn(
                                                                        'h-7 w-full justify-center gap-1 text-xs text-muted-foreground hover:text-foreground',
                                                                        items.length ===
                                                                            0 &&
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
                                                                    Tambah
                                                                </Button>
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
