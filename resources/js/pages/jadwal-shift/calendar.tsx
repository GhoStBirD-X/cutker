import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    List,
    MapPin,
    Pencil,
    Plus,
    Printer,
    Table2,
    Trash2,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import JadwalShiftController from '@/actions/App/Http/Controllers/JadwalShift/JadwalShiftController';
import { konfirmasi } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { JadwalShiftEditDialog } from '@/components/jadwal-shift-edit-dialog';
import { JadwalShiftPrintSheet } from '@/components/jadwal-shift-print-sheet';
import { JadwalShiftSelDialog } from '@/components/jadwal-shift-sel-dialog';
import { PosKerjaManageDialog } from '@/components/pos-kerja-manage-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { getPosKerjaStyle } from '@/lib/pos-kerja-style';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as jadwalShiftIndex } from '@/routes/jadwal-shift';
import type {
    Auth,
    Departemen,
    JadwalShift,
    Karyawan,
    PosKerja,
    Shift,
} from '@/types';

type PageProps = {
    auth: Auth;
    jadwals: JadwalShift[];
    shifts: Shift[];
    posKerjas: PosKerja[];
    karyawans: Pick<Karyawan, 'id' | 'nip' | 'nama' | 'departemen_id'>[];
    departemens: Departemen[];
    filters: { bulan: number; tahun: number; departemen_id: number | null };
    departemenTerkunci: boolean;
};

type PosRow = {
    key: string;
    pos: PosKerja | null;
    namaPos: string;
    byShift: Map<number, JadwalShift[]>;
    total: number;
};

const NAMA_BULAN = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

const weekdayFormatter = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

const weekdayShortFormatter = new Intl.DateTimeFormat('id-ID', {
    weekday: 'short',
});

const SHIFT_BADGE_CLASS: Record<string, string> = {
    Pagi: 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950 dark:text-amber-300 dark:border-amber-900',
    Siang: 'bg-sky-100 text-sky-800 border-sky-200 dark:bg-sky-950 dark:text-sky-300 dark:border-sky-900',
    Malam: 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-950 dark:text-indigo-300 dark:border-indigo-900',
};

const SHIFT_HEADER_CLASS: Record<string, string> = {
    Pagi: 'bg-amber-50/90 text-amber-950 dark:bg-amber-950/50 dark:text-amber-200',
    Siang: 'bg-sky-50/90 text-sky-950 dark:bg-sky-950/50 dark:text-sky-200',
    Malam: 'bg-indigo-50/90 text-indigo-950 dark:bg-indigo-950/50 dark:text-indigo-200',
};

/** Parse "YYYY-MM-DD" sebagai tanggal lokal, menghindari geser sehari akibat parsing UTC bawaan `new Date(string)`. */
function parseTanggalLocal(tanggal: string): Date {
    const [tahun, bulan, hari] = tanggal.split('-').map(Number);

    return new Date(tahun, bulan - 1, hari);
}

function tanggalHariIni(): string {
    const now = new Date();

    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

function semuaTanggalDiBulan(bulan: number, tahun: number): string[] {
    const jumlahHari = new Date(tahun, bulan, 0).getDate();
    const bulanStr = String(bulan).padStart(2, '0');

    return Array.from(
        { length: jumlahHari },
        (_, i) => `${tahun}-${bulanStr}-${String(i + 1).padStart(2, '0')}`,
    );
}

export default function JadwalShiftCalendar() {
    const {
        auth,
        jadwals,
        shifts,
        posKerjas,
        karyawans,
        departemens,
        filters,
        departemenTerkunci,
    } = usePage<PageProps>().props;

    const bisaKelola =
        auth.roles.includes('hrd') ||
        auth.roles.includes('admin') ||
        auth.roles.includes('koordinator_shift');
    const bisaLihatSemuaDepartemen =
        auth.roles.includes('hrd') ||
        auth.roles.includes('admin') ||
        auth.roles.includes('kepala_bagian') ||
        auth.roles.includes('manager') ||
        auth.roles.includes('koordinator_shift');
    const bisaPilihDepartemen = bisaLihatSemuaDepartemen && !departemenTerkunci;

    const departemenSaatIni =
        departemens.find((d) => d.id === filters.departemen_id) ?? null;
    const departemenById = useMemo(
        () => new Map(departemens.map((d) => [d.id, d])),
        [departemens],
    );

    const [formMassalTerbuka, setFormMassalTerbuka] = useState(false);
    const [viewMode, setViewMode] = useState<'matriks' | 'daftar'>('matriks');
    const [cariMatriks, setCariMatriks] = useState('');
    const [hanyaPosTerisi, setHanyaPosTerisi] = useState(false);

    const [cariKaryawan, setCariKaryawan] = useState('');
    const [departemenFormFilter, setDepartemenFormFilter] = useState('');
    const [posDialogOpen, setPosDialogOpen] = useState(false);

    const [selDialogState, setSelDialogState] = useState<{
        open: boolean;
        shift: Shift | null;
        posKerja: PosKerja | null;
    }>({ open: false, shift: null, posKerja: null });
    const [editingJadwal, setEditingJadwal] = useState<JadwalShift | null>(
        null,
    );

    const { data, setData, post, processing, errors, reset } = useForm({
        karyawan_ids: [] as number[],
        shift_id: '',
        pos_kerja_id: '',
        tanggal_mulai: '',
        tanggal_selesai: '',
    });

    const karyawanTersaring = useMemo(() => {
        const kata = cariKaryawan.trim().toLowerCase();

        return karyawans.filter(
            (k) =>
                (departemenFormFilter === '' ||
                    String(k.departemen_id) === departemenFormFilter) &&
                (kata === '' ||
                    k.nama.toLowerCase().includes(kata) ||
                    k.nip.toLowerCase().includes(kata)),
        );
    }, [karyawans, cariKaryawan, departemenFormFilter]);

    const semuaTerlihatTerpilih =
        karyawanTersaring.length > 0 &&
        karyawanTersaring.every((k) => data.karyawan_ids.includes(k.id));

    const toggleKaryawan = (id: number) => {
        setData(
            'karyawan_ids',
            data.karyawan_ids.includes(id)
                ? data.karyawan_ids.filter((x) => x !== id)
                : [...data.karyawan_ids, id],
        );
    };

    const toggleSemuaTerlihat = () => {
        const idTerlihat = karyawanTersaring.map((k) => k.id);
        setData(
            'karyawan_ids',
            semuaTerlihatTerpilih
                ? data.karyawan_ids.filter((id) => !idTerlihat.includes(id))
                : [...new Set([...data.karyawan_ids, ...idTerlihat])],
        );
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const tanggalMulaiDiinput = data.tanggal_mulai;
        post(JadwalShiftController.store.url(), {
            onSuccess: () => {
                reset('karyawan_ids');

                if (tanggalMulaiDiinput) {
                    setSelectedDate(tanggalMulaiDiinput);
                }
            },
        });
    };

    const [editingLemburId, setEditingLemburId] = useState<number | null>(null);
    const [lemburJam, setLemburJam] = useState('');
    const [lemburCatatan, setLemburCatatan] = useState('');
    const [lemburErrors, setLemburErrors] = useState<{
        jam_lembur?: string;
        catatan_lembur?: string;
    }>({});
    const [lemburProcessing, setLemburProcessing] = useState(false);

    const startEditLembur = (jadwal: JadwalShift) => {
        setEditingLemburId(jadwal.id);
        setLemburJam(jadwal.jam_lembur ?? '');
        setLemburCatatan(jadwal.catatan_lembur ?? '');
        setLemburErrors({});
    };

    const cancelEditLembur = () => {
        setEditingLemburId(null);
        setLemburErrors({});
    };

    const submitLembur = (jadwal: JadwalShift) => {
        setLemburProcessing(true);
        router.patch(
            JadwalShiftController.updateLembur.url(jadwal.id),
            {
                jam_lembur: lemburJam === '' ? null : lemburJam,
                catatan_lembur: lemburCatatan === '' ? null : lemburCatatan,
            },
            {
                preserveScroll: true,
                onSuccess: () => setEditingLemburId(null),
                onError: (errs) =>
                    setLemburErrors(
                        errs as {
                            jam_lembur?: string;
                            catatan_lembur?: string;
                        },
                    ),
                onFinish: () => setLemburProcessing(false),
            },
        );
    };

    const [updatingPosId, setUpdatingPosId] = useState<number | null>(null);

    const updatePosKerja = (jadwal: JadwalShift, posKerjaId: string) => {
        setUpdatingPosId(jadwal.id);
        router.patch(
            JadwalShiftController.updatePosKerja.url(jadwal.id),
            {
                pos_kerja_id: posKerjaId === '' ? null : Number(posKerjaId),
            },
            {
                preserveScroll: true,
                onFinish: () => setUpdatingPosId(null),
            },
        );
    };

    const destroy = async (jadwal: JadwalShift) => {
        const labelKaryawan = jadwal.karyawan?.nip
            ? `${jadwal.karyawan.nama} (${jadwal.karyawan.nip})`
            : jadwal.karyawan?.nama;

        if (
            await konfirmasi({
                title: `Hapus jadwal shift ${labelKaryawan}?`,
                description: `Jadwal pada ${weekdayFormatter.format(parseTanggalLocal(jadwal.tanggal))} akan dihapus.`,
                confirmText: 'Hapus',
                destructive: true,
            })
        ) {
            router.delete(JadwalShiftController.destroy.url(jadwal.id), {
                preserveScroll: true,
            });
        }
    };

    const gantiPeriode = (bulan: number, tahun: number) => {
        router.get(
            jadwalShiftIndex.url(),
            { bulan, tahun, departemen_id: filters.departemen_id },
            { preserveState: true },
        );
    };

    const gantiDepartemen = (departemenId: string) => {
        router.get(
            jadwalShiftIndex.url(),
            {
                bulan: filters.bulan,
                tahun: filters.tahun,
                departemen_id: departemenId || undefined,
            },
            { preserveState: true },
        );
    };

    const bulanSebelumnya =
        filters.bulan === 1
            ? { bulan: 12, tahun: filters.tahun - 1 }
            : { bulan: filters.bulan - 1, tahun: filters.tahun };
    const bulanBerikutnya =
        filters.bulan === 12
            ? { bulan: 1, tahun: filters.tahun + 1 }
            : { bulan: filters.bulan + 1, tahun: filters.tahun };

    const jadwalPerTanggal = useMemo(() => {
        const map = new Map<string, JadwalShift[]>();

        for (const jadwal of jadwals) {
            const list = map.get(jadwal.tanggal) ?? [];
            list.push(jadwal);
            map.set(jadwal.tanggal, list);
        }

        for (const items of map.values()) {
            items.sort(
                (a, b) =>
                    (a.karyawan?.nama ?? '').localeCompare(
                        b.karyawan?.nama ?? '',
                    ) ||
                    (a.karyawan?.nip ?? '').localeCompare(
                        b.karyawan?.nip ?? '',
                    ),
            );
        }

        return map;
    }, [jadwals]);

    const tanggalBulanIni = useMemo(
        () => semuaTanggalDiBulan(filters.bulan, filters.tahun),
        [filters.bulan, filters.tahun],
    );

    const dalamBulanIni = (tanggal: string) =>
        tanggal.startsWith(
            `${filters.tahun}-${String(filters.bulan).padStart(2, '0')}`,
        );

    const tanggalDefault = () => {
        const hariIni = tanggalHariIni();

        return dalamBulanIni(hariIni)
            ? hariIni
            : `${filters.tahun}-${String(filters.bulan).padStart(2, '0')}-01`;
    };

    const [selectedDate, setSelectedDate] = useState(tanggalDefault);
    const [periodeTerpilih, setPeriodeTerpilih] = useState({
        bulan: filters.bulan,
        tahun: filters.tahun,
    });
    const stripRef = useRef<HTMLDivElement>(null);

    if (
        periodeTerpilih.bulan !== filters.bulan ||
        periodeTerpilih.tahun !== filters.tahun
    ) {
        setPeriodeTerpilih({ bulan: filters.bulan, tahun: filters.tahun });
        setSelectedDate(
            dalamBulanIni(selectedDate) ? selectedDate : tanggalDefault(),
        );
    }

    useEffect(() => {
        const strip = stripRef.current;
        const tombol = strip?.querySelector<HTMLElement>(
            `[data-tanggal="${selectedDate}"]`,
        );

        if (!strip || !tombol) {
            return;
        }

        strip.scrollTo({
            left:
                strip.scrollLeft +
                tombol.getBoundingClientRect().left -
                strip.getBoundingClientRect().left -
                (strip.clientWidth - tombol.clientWidth) / 2,
            behavior: 'smooth',
        });
    }, [selectedDate]);

    const pilihTanggalKalender = (tanggal: string) => {
        if (!tanggal) {
            return;
        }

        const [tahunPilih, bulanPilih] = tanggal.split('-').map(Number);
        setSelectedDate(tanggal);

        if (bulanPilih !== filters.bulan || tahunPilih !== filters.tahun) {
            gantiPeriode(bulanPilih, tahunPilih);
        }
    };

    const scrollStrip = (arah: 'kiri' | 'kanan') => {
        stripRef.current?.scrollBy({
            left: arah === 'kiri' ? -240 : 240,
            behavior: 'smooth',
        });
    };

    const jadwalTanggalTerpilih = useMemo(
        () => jadwalPerTanggal.get(selectedDate) ?? [],
        [jadwalPerTanggal, selectedDate],
    );

    const jadwalHariIniByKaryawan = useMemo(
        () => new Map(jadwalTanggalTerpilih.map((j) => [j.karyawan_id, j])),
        [jadwalTanggalTerpilih],
    );

    const jumlahPerShift = useMemo(() => {
        const counts = new Map<number, number>();

        for (const jadwal of jadwalTanggalTerpilih) {
            counts.set(jadwal.shift_id, (counts.get(jadwal.shift_id) ?? 0) + 1);
        }

        return counts;
    }, [jadwalTanggalTerpilih]);

    const matriksRowsSemua = useMemo<PosRow[]>(() => {
        const grouped = new Map<number | null, Map<number, JadwalShift[]>>();

        for (const jadwal of jadwalTanggalTerpilih) {
            const posKey = jadwal.pos_kerja_id ?? null;
            let shiftMap = grouped.get(posKey);

            if (!shiftMap) {
                shiftMap = new Map<number, JadwalShift[]>();
                grouped.set(posKey, shiftMap);
            }

            const list = shiftMap.get(jadwal.shift_id) ?? [];
            list.push(jadwal);
            shiftMap.set(jadwal.shift_id, list);
        }

        const rows: PosRow[] = posKerjas.map((pos) => {
            const byShift =
                grouped.get(pos.id) ?? new Map<number, JadwalShift[]>();
            let total = 0;

            for (const items of byShift.values()) {
                total += items.length;
            }

            return {
                key: `pos-${pos.id}`,
                pos,
                namaPos: pos.nama_pos,
                byShift,
                total,
            };
        });

        const tanpaPos = grouped.get(null);

        if (tanpaPos) {
            let total = 0;

            for (const items of tanpaPos.values()) {
                total += items.length;
            }

            if (total > 0) {
                rows.push({
                    key: 'pos-unassigned',
                    pos: null,
                    namaPos: 'Belum ditentukan pos',
                    byShift: tanpaPos,
                    total,
                });
            }
        }

        return rows;
    }, [jadwalTanggalTerpilih, posKerjas]);

    const matriksRowsTersaring = useMemo(() => {
        const kata = cariMatriks.trim().toLowerCase();

        return matriksRowsSemua.filter((row) => {
            if (hanyaPosTerisi && row.total === 0) {
                return false;
            }

            if (kata === '') {
                return true;
            }

            if (row.namaPos.toLowerCase().includes(kata)) {
                return true;
            }

            for (const items of row.byShift.values()) {
                if (
                    items.some(
                        (j) =>
                            (j.karyawan?.nama ?? '')
                                .toLowerCase()
                                .includes(kata) ||
                            (j.karyawan?.nip ?? '')
                                .toLowerCase()
                                .includes(kata),
                    )
                ) {
                    return true;
                }
            }

            return false;
        });
    }, [matriksRowsSemua, cariMatriks, hanyaPosTerisi]);

    const daftarTersaring = useMemo(() => {
        const kata = cariMatriks.trim().toLowerCase();

        if (kata === '') {
            return jadwalTanggalTerpilih;
        }

        return jadwalTanggalTerpilih.filter(
            (j) =>
                (j.karyawan?.nama ?? '').toLowerCase().includes(kata) ||
                (j.karyawan?.nip ?? '').toLowerCase().includes(kata) ||
                (j.pos_kerja?.nama_pos ?? '').toLowerCase().includes(kata),
        );
    }, [jadwalTanggalTerpilih, cariMatriks]);

    const [jadwalTerpilih, setJadwalTerpilih] = useState<
        Record<number, boolean>
    >({});
    const [hapusMassalProcessing, setHapusMassalProcessing] = useState(false);
    const [posMassalId, setPosMassalId] = useState('');
    const [posMassalProcessing, setPosMassalProcessing] = useState(false);
    const [tanggalTerpilihUntukSeleksi, setTanggalTerpilihUntukSeleksi] =
        useState(selectedDate);

    if (tanggalTerpilihUntukSeleksi !== selectedDate) {
        setTanggalTerpilihUntukSeleksi(selectedDate);
        setJadwalTerpilih({});
    }

    const jumlahJadwalTerpilih = jadwalTanggalTerpilih.filter(
        (j) => jadwalTerpilih[j.id],
    ).length;
    const semuaJadwalTerpilih =
        jadwalTanggalTerpilih.length > 0 &&
        jumlahJadwalTerpilih === jadwalTanggalTerpilih.length;

    const toggleSemuaJadwal = (checked: boolean) => {
        const next: Record<number, boolean> = {};
        jadwalTanggalTerpilih.forEach((j) => {
            next[j.id] = checked;
        });
        setJadwalTerpilih(next);
    };

    const terapkanPosMassal = () => {
        const ids = jadwalTanggalTerpilih
            .filter((j) => jadwalTerpilih[j.id])
            .map((j) => j.id);

        if (ids.length === 0) {
            return;
        }

        setPosMassalProcessing(true);
        router.post(
            JadwalShiftController.updatePosKerjaMassal.url(),
            {
                jadwal_shift_ids: ids,
                pos_kerja_id: posMassalId === '' ? null : Number(posMassalId),
            },
            {
                preserveScroll: true,
                onSuccess: () => setJadwalTerpilih({}),
                onFinish: () => setPosMassalProcessing(false),
            },
        );
    };

    const hapusJadwalTerpilih = async () => {
        const ids = jadwalTanggalTerpilih
            .filter((j) => jadwalTerpilih[j.id])
            .map((j) => j.id);

        if (ids.length === 0) {
            return;
        }

        if (
            !(await konfirmasi({
                title: `Hapus ${ids.length} jadwal shift terpilih?`,
                description:
                    'Semua jadwal terpilih pada tanggal ini akan dihapus. Tindakan ini tidak bisa dibatalkan.',
                confirmText: 'Hapus',
                destructive: true,
            }))
        ) {
            return;
        }

        setHapusMassalProcessing(true);
        router.post(
            JadwalShiftController.destroyMassal.url(),
            { jadwal_shift_ids: ids },
            {
                preserveScroll: true,
                onSuccess: () => setJadwalTerpilih({}),
                onFinish: () => setHapusMassalProcessing(false),
            },
        );
    };

    const tanggalTerpilihLabel = weekdayFormatter.format(
        parseTanggalLocal(selectedDate),
    );

    const bukaTambahSel = (shift: Shift, posKerja: PosKerja | null) => {
        setSelDialogState({ open: true, shift, posKerja });
    };

    return (
        <>
            <Head title="Jadwal Shift" />
            <div className="flex flex-1 flex-col gap-4 p-4 print:hidden">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-xl font-semibold">
                            <CalendarDays className="size-5 text-primary" />
                            Jadwal Shift
                        </h1>
                        {departemenTerkunci && departemenSaatIni && (
                            <p className="text-sm text-muted-foreground">
                                Departemen {departemenSaatIni.nama_departemen}
                            </p>
                        )}
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                gantiPeriode(
                                    bulanSebelumnya.bulan,
                                    bulanSebelumnya.tahun,
                                )
                            }
                        >
                            &larr;
                        </Button>
                        <span className="min-w-32 text-center text-sm font-medium">
                            {NAMA_BULAN[filters.bulan - 1]} {filters.tahun}
                        </span>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                gantiPeriode(
                                    bulanBerikutnya.bulan,
                                    bulanBerikutnya.tahun,
                                )
                            }
                        >
                            &rarr;
                        </Button>
                        <Input
                            type="date"
                            value={selectedDate}
                            onChange={(e) =>
                                pilihTanggalKalender(e.target.value)
                            }
                            className="h-9 w-auto"
                            aria-label="Lompat ke tanggal"
                        />

                        {bisaPilihDepartemen && (
                            <NativeSelect
                                wrapperClassName="sm:w-auto"
                                value={filters.departemen_id ?? ''}
                                onChange={(e) =>
                                    gantiDepartemen(e.target.value)
                                }
                            >
                                <option value="">Semua Departemen</option>
                                {departemens.map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.nama_departemen}
                                    </option>
                                ))}
                            </NativeSelect>
                        )}

                        {bisaLihatSemuaDepartemen && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => window.print()}
                            >
                                <Printer className="size-4" />
                                Cetak
                            </Button>
                        )}

                        {bisaKelola && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setPosDialogOpen(true)}
                            >
                                <MapPin className="size-4" />
                                Kelola Pos Kerja
                            </Button>
                        )}
                    </div>
                </div>

                {bisaKelola && (
                    <Collapsible
                        open={formMassalTerbuka}
                        onOpenChange={setFormMassalTerbuka}
                    >
                        <Card>
                            <CollapsibleTrigger asChild>
                                <button
                                    type="button"
                                    className="flex w-full items-center justify-between gap-3 px-6 py-4 text-left transition-colors hover:bg-muted/40"
                                >
                                    <div>
                                        <div className="text-sm font-semibold">
                                            Tambah Jadwal Massal
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            Jadwalkan banyak karyawan sekaligus
                                            untuk rentang tanggal (atau gunakan
                                            tombol + Tambah di tiap sel
                                            matriks).
                                        </p>
                                    </div>
                                    <ChevronDown
                                        className={cn(
                                            'size-4 shrink-0 text-muted-foreground transition-transform',
                                            formMassalTerbuka && 'rotate-180',
                                        )}
                                    />
                                </button>
                            </CollapsibleTrigger>
                            <CollapsibleContent>
                                <CardContent className="border-t pt-4">
                                    <form
                                        onSubmit={submit}
                                        className="space-y-4"
                                    >
                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                            <div className="grid gap-2">
                                                <Label htmlFor="shift_id">
                                                    Shift
                                                </Label>
                                                <NativeSelect
                                                    id="shift_id"
                                                    value={data.shift_id}
                                                    onChange={(e) =>
                                                        setData(
                                                            'shift_id',
                                                            e.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        Pilih shift
                                                    </option>
                                                    {shifts.map((s) => (
                                                        <option
                                                            key={s.id}
                                                            value={s.id}
                                                        >
                                                            {s.nama_shift} (
                                                            {s.jam_mulai}-
                                                            {s.jam_selesai})
                                                        </option>
                                                    ))}
                                                </NativeSelect>
                                                <InputError
                                                    message={errors.shift_id}
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="pos_kerja_id">
                                                    Pos Kerja (opsional)
                                                </Label>
                                                <NativeSelect
                                                    id="pos_kerja_id"
                                                    value={data.pos_kerja_id}
                                                    onChange={(e) =>
                                                        setData(
                                                            'pos_kerja_id',
                                                            e.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        Belum ditentukan
                                                    </option>
                                                    {posKerjas.map((pos) => (
                                                        <option
                                                            key={pos.id}
                                                            value={pos.id}
                                                        >
                                                            {pos.nama_pos}
                                                        </option>
                                                    ))}
                                                </NativeSelect>
                                                <InputError
                                                    message={
                                                        errors.pos_kerja_id
                                                    }
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="tanggal_mulai">
                                                    Dari Tanggal
                                                </Label>
                                                <Input
                                                    id="tanggal_mulai"
                                                    type="date"
                                                    value={data.tanggal_mulai}
                                                    onChange={(e) =>
                                                        setData(
                                                            'tanggal_mulai',
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        errors.tanggal_mulai
                                                    }
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="tanggal_selesai">
                                                    Sampai Tanggal
                                                </Label>
                                                <Input
                                                    id="tanggal_selesai"
                                                    type="date"
                                                    value={data.tanggal_selesai}
                                                    onChange={(e) =>
                                                        setData(
                                                            'tanggal_selesai',
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        errors.tanggal_selesai
                                                    }
                                                />
                                            </div>
                                        </div>

                                        <div className="grid gap-2">
                                            <div className="flex items-center justify-between">
                                                <Label>Pilih Karyawan</Label>
                                                <span className="text-xs text-muted-foreground">
                                                    {data.karyawan_ids.length}{' '}
                                                    dipilih
                                                </span>
                                            </div>
                                            <div className="flex flex-col gap-2 sm:flex-row">
                                                <Input
                                                    placeholder="Cari nama atau NPK karyawan..."
                                                    value={cariKaryawan}
                                                    onChange={(e) =>
                                                        setCariKaryawan(
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                                {bisaPilihDepartemen && (
                                                    <NativeSelect
                                                        wrapperClassName="sm:max-w-56"
                                                        value={
                                                            departemenFormFilter
                                                        }
                                                        onChange={(e) =>
                                                            setDepartemenFormFilter(
                                                                e.target.value,
                                                            )
                                                        }
                                                        aria-label="Filter departemen karyawan"
                                                    >
                                                        <option value="">
                                                            Semua departemen
                                                        </option>
                                                        {departemens.map(
                                                            (d) => (
                                                                <option
                                                                    key={d.id}
                                                                    value={d.id}
                                                                >
                                                                    {
                                                                        d.nama_departemen
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </NativeSelect>
                                                )}
                                            </div>
                                            <label className="flex cursor-pointer items-center gap-2 border-b pb-2 text-sm text-muted-foreground">
                                                <Checkbox
                                                    checked={
                                                        semuaTerlihatTerpilih
                                                    }
                                                    onCheckedChange={
                                                        toggleSemuaTerlihat
                                                    }
                                                />
                                                Pilih semua yang terlihat (
                                                {karyawanTersaring.length})
                                            </label>
                                            <div className="grid max-h-56 gap-1 overflow-y-auto rounded-md border p-2 sm:grid-cols-2 lg:grid-cols-3">
                                                {karyawanTersaring.map((k) => {
                                                    const dept =
                                                        departemenById.get(
                                                            k.departemen_id,
                                                        );

                                                    return (
                                                        <label
                                                            key={k.id}
                                                            className="flex cursor-pointer items-start gap-2 rounded px-2 py-1.5 text-sm hover:bg-accent"
                                                        >
                                                            <Checkbox
                                                                className="mt-0.5"
                                                                checked={data.karyawan_ids.includes(
                                                                    k.id,
                                                                )}
                                                                onCheckedChange={() =>
                                                                    toggleKaryawan(
                                                                        k.id,
                                                                    )
                                                                }
                                                            />
                                                            <div className="min-w-0 leading-tight">
                                                                <div className="truncate font-medium">
                                                                    {k.nama}
                                                                </div>
                                                                <div className="truncate text-xs text-muted-foreground">
                                                                    {k.nip}
                                                                    {dept
                                                                        ? ` · ${dept.nama_departemen}`
                                                                        : ''}
                                                                </div>
                                                            </div>
                                                        </label>
                                                    );
                                                })}
                                                {karyawanTersaring.length ===
                                                    0 && (
                                                    <p className="col-span-full p-2 text-sm text-muted-foreground">
                                                        Tidak ada karyawan yang
                                                        cocok.
                                                    </p>
                                                )}
                                            </div>
                                            <InputError
                                                message={errors.karyawan_ids}
                                            />
                                        </div>

                                        <Button
                                            type="submit"
                                            disabled={
                                                processing ||
                                                data.karyawan_ids.length === 0
                                            }
                                        >
                                            Tambah untuk{' '}
                                            {data.karyawan_ids.length} Karyawan
                                        </Button>
                                    </form>
                                </CardContent>
                            </CollapsibleContent>
                        </Card>
                    </Collapsible>
                )}

                <div className="flex items-center gap-1">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="shrink-0"
                        onClick={() => scrollStrip('kiri')}
                    >
                        <ChevronLeft className="size-4" />
                    </Button>
                    <div
                        ref={stripRef}
                        className="flex flex-1 gap-2 overflow-x-auto scroll-smooth pb-1"
                    >
                        {tanggalBulanIni.map((tanggal) => {
                            const items = jadwalPerTanggal.get(tanggal) ?? [];
                            const isSelected = tanggal === selectedDate;
                            const isToday = tanggal === tanggalHariIni();
                            const tgl = parseTanggalLocal(tanggal);

                            return (
                                <button
                                    key={tanggal}
                                    type="button"
                                    data-tanggal={tanggal}
                                    onClick={() => setSelectedDate(tanggal)}
                                    className={cn(
                                        'flex shrink-0 flex-col items-center gap-0.5 rounded-lg border px-3 py-2 text-center transition-colors',
                                        isSelected
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-card hover:bg-accent',
                                        !isSelected &&
                                            isToday &&
                                            'border-primary/60',
                                    )}
                                >
                                    <span className="text-[10px] font-medium uppercase opacity-80">
                                        {weekdayShortFormatter.format(tgl)}
                                    </span>
                                    <span className="text-base font-semibold">
                                        {tgl.getDate()}
                                    </span>
                                    <span
                                        className={cn(
                                            'text-[10px]',
                                            items.length === 0 && 'opacity-0',
                                            isSelected
                                                ? 'text-primary-foreground/80'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {items.length || '-'} jadwal
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="shrink-0"
                        onClick={() => scrollStrip('kanan')}
                    >
                        <ChevronRight className="size-4" />
                    </Button>
                </div>

                {!bisaLihatSemuaDepartemen ? (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm font-medium capitalize">
                                {tanggalTerpilihLabel}
                            </CardTitle>
                        </CardHeader>
                        {jadwalTanggalTerpilih.length === 0 ? (
                            <CardContent className="text-sm text-muted-foreground">
                                Tidak ada jadwal shift pada tanggal ini.
                            </CardContent>
                        ) : (
                            <CardContent className="divide-y border-t p-0">
                                {jadwalTanggalTerpilih.map((jadwal) => (
                                    <div
                                        key={jadwal.id}
                                        className="flex flex-wrap items-center gap-2 px-4 py-3 text-sm"
                                    >
                                        <span className="font-medium">
                                            {jadwal.karyawan?.nama}
                                        </span>
                                        {jadwal.karyawan?.nip && (
                                            <span className="font-mono text-xs text-muted-foreground">
                                                {jadwal.karyawan.nip}
                                            </span>
                                        )}
                                        <Badge
                                            className={cn(
                                                jadwal.shift &&
                                                    SHIFT_BADGE_CLASS[
                                                        jadwal.shift.nama_shift
                                                    ],
                                            )}
                                            variant="outline"
                                        >
                                            {jadwal.shift?.nama_shift} &middot;{' '}
                                            {jadwal.shift?.jam_mulai}-
                                            {jadwal.shift?.jam_selesai}
                                        </Badge>
                                        {jadwal.pos_kerja && (
                                            <Badge
                                                variant="outline"
                                                className="gap-1 border-emerald-200 bg-emerald-100 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300"
                                            >
                                                <MapPin className="size-3" />
                                                {jadwal.pos_kerja.nama_pos}
                                            </Badge>
                                        )}
                                        {jadwal.cuti_pending && (
                                            <Badge
                                                variant="outline"
                                                className="border-yellow-300 bg-yellow-100 text-yellow-900 dark:border-yellow-900 dark:bg-yellow-950 dark:text-yellow-300"
                                            >
                                                Cuti pending
                                            </Badge>
                                        )}
                                        {jadwal.jam_lembur && (
                                            <Badge
                                                variant="outline"
                                                className="border-orange-200 bg-orange-100 text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-300"
                                            >
                                                {jadwal.jam_lembur} jam lembur
                                                {jadwal.catatan_lembur
                                                    ? ` · ${jadwal.catatan_lembur}`
                                                    : ''}
                                            </Badge>
                                        )}
                                    </div>
                                ))}
                            </CardContent>
                        )}
                    </Card>
                ) : (
                    <Card className="overflow-hidden">
                        <CardHeader className="space-y-3">
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div className="flex flex-wrap items-center gap-2">
                                    {viewMode === 'daftar' &&
                                        bisaKelola &&
                                        jadwalTanggalTerpilih.length > 0 && (
                                            <Checkbox
                                                checked={semuaJadwalTerpilih}
                                                onCheckedChange={(checked) =>
                                                    toggleSemuaJadwal(
                                                        Boolean(checked),
                                                    )
                                                }
                                                aria-label="Pilih semua jadwal pada tanggal ini"
                                            />
                                        )}
                                    <CardTitle className="text-sm font-semibold capitalize">
                                        {tanggalTerpilihLabel}
                                    </CardTitle>
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {shifts.map((shift) => (
                                            <Badge
                                                key={shift.id}
                                                variant="outline"
                                                className={cn(
                                                    'text-[11px]',
                                                    SHIFT_BADGE_CLASS[
                                                        shift.nama_shift
                                                    ],
                                                )}
                                            >
                                                {shift.nama_shift}:{' '}
                                                {jumlahPerShift.get(shift.id) ??
                                                    0}
                                            </Badge>
                                        ))}
                                    </div>
                                </div>

                                <div className="inline-flex self-start rounded-md border bg-muted/40 p-0.5 sm:self-auto">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            viewMode === 'matriks'
                                                ? 'default'
                                                : 'ghost'
                                        }
                                        className="h-7 gap-1.5 px-2.5 text-xs"
                                        onClick={() => setViewMode('matriks')}
                                    >
                                        <Table2 className="size-3.5" />
                                        Matriks
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            viewMode === 'daftar'
                                                ? 'default'
                                                : 'ghost'
                                        }
                                        className="h-7 gap-1.5 px-2.5 text-xs"
                                        onClick={() => setViewMode('daftar')}
                                    >
                                        <List className="size-3.5" />
                                        Daftar
                                    </Button>
                                </div>
                            </div>

                            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                <div className="flex flex-1 flex-wrap items-center gap-3">
                                    <Input
                                        placeholder="Cari nama, NPK, atau pos kerja..."
                                        value={cariMatriks}
                                        onChange={(e) =>
                                            setCariMatriks(e.target.value)
                                        }
                                        className="h-8 max-w-xs text-sm"
                                    />
                                    {viewMode === 'matriks' && (
                                        <label className="flex cursor-pointer items-center gap-2 text-xs text-muted-foreground">
                                            <Checkbox
                                                checked={hanyaPosTerisi}
                                                onCheckedChange={(checked) =>
                                                    setHanyaPosTerisi(
                                                        Boolean(checked),
                                                    )
                                                }
                                            />
                                            Hanya pos terisi
                                        </label>
                                    )}
                                </div>

                                {viewMode === 'daftar' &&
                                    jumlahJadwalTerpilih > 0 && (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <NativeSelect
                                                wrapperClassName="w-56"
                                                className="h-8 text-xs"
                                                value={posMassalId}
                                                onChange={(e) =>
                                                    setPosMassalId(
                                                        e.target.value,
                                                    )
                                                }
                                                aria-label="Pilih pos kerja massal"
                                            >
                                                <option value="">
                                                    Kosongkan pos
                                                </option>
                                                {posKerjas.map((pos) => (
                                                    <option
                                                        key={pos.id}
                                                        value={pos.id}
                                                    >
                                                        {pos.nama_pos}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={posMassalProcessing}
                                                onClick={terapkanPosMassal}
                                            >
                                                Atur Pos ({jumlahJadwalTerpilih}
                                                )
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="destructive"
                                                disabled={hapusMassalProcessing}
                                                onClick={hapusJadwalTerpilih}
                                            >
                                                Hapus {jumlahJadwalTerpilih}{' '}
                                                Terpilih
                                            </Button>
                                        </div>
                                    )}
                            </div>
                        </CardHeader>

                        {viewMode === 'matriks' ? (
                            <CardContent className="border-t p-0">
                                {matriksRowsTersaring.length === 0 ? (
                                    <p className="p-4 text-sm text-muted-foreground">
                                        {hanyaPosTerisi &&
                                        jadwalTanggalTerpilih.length === 0
                                            ? 'Belum ada jadwal shift pada tanggal ini.'
                                            : 'Tidak ada pos kerja atau karyawan yang cocok dengan pencarian.'}
                                    </p>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full border-collapse text-sm">
                                            <thead>
                                                <tr className="border-b bg-muted/40">
                                                    <th className="sticky left-0 z-10 min-w-52 border-r bg-muted/95 px-3 py-2.5 text-left text-xs font-semibold uppercase backdrop-blur">
                                                        Pos Kerja
                                                    </th>
                                                    {shifts.map(
                                                        (shift, idx) => (
                                                            <th
                                                                key={shift.id}
                                                                className={cn(
                                                                    'min-w-60 border-r px-3 py-2 text-left last:border-r-0',
                                                                    SHIFT_HEADER_CLASS[
                                                                        shift
                                                                            .nama_shift
                                                                    ],
                                                                )}
                                                            >
                                                                <div className="flex items-center justify-between gap-2">
                                                                    <div>
                                                                        <div className="text-xs font-semibold">
                                                                            Shift{' '}
                                                                            {idx +
                                                                                1}{' '}
                                                                            &middot;{' '}
                                                                            {
                                                                                shift.nama_shift
                                                                            }
                                                                        </div>
                                                                        <div className="text-[11px] font-normal opacity-80">
                                                                            {
                                                                                shift.jam_mulai
                                                                            }{' '}
                                                                            -{' '}
                                                                            {
                                                                                shift.jam_selesai
                                                                            }
                                                                        </div>
                                                                    </div>
                                                                    <Badge
                                                                        variant="secondary"
                                                                        className="text-[11px]"
                                                                    >
                                                                        {jumlahPerShift.get(
                                                                            shift.id,
                                                                        ) ??
                                                                            0}{' '}
                                                                        org
                                                                    </Badge>
                                                                </div>
                                                            </th>
                                                        ),
                                                    )}
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {matriksRowsTersaring.map(
                                                    (row) => {
                                                        const style = row.pos
                                                            ? getPosKerjaStyle(
                                                                  row.pos
                                                                      .nama_pos,
                                                              )
                                                            : {
                                                                  borderClass:
                                                                      'border-l-amber-400',
                                                                  printBgClass:
                                                                      'bg-amber-50/40',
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
                                                                                {
                                                                                    row.namaPos
                                                                                }
                                                                            </div>
                                                                            {row
                                                                                .pos
                                                                                ?.keterangan && (
                                                                                <div className="text-[11px] text-muted-foreground">
                                                                                    {
                                                                                        row
                                                                                            .pos
                                                                                            .keterangan
                                                                                    }
                                                                                </div>
                                                                            )}
                                                                        </div>
                                                                        {row.total >
                                                                            0 && (
                                                                            <span className="shrink-0 rounded bg-muted px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground">
                                                                                {
                                                                                    row.total
                                                                                }
                                                                            </span>
                                                                        )}
                                                                    </div>
                                                                </td>
                                                                {shifts.map(
                                                                    (shift) => {
                                                                        const items =
                                                                            row.byShift.get(
                                                                                shift.id,
                                                                            ) ??
                                                                            [];

                                                                        return (
                                                                            <td
                                                                                key={`${row.key}-${shift.id}`}
                                                                                className="border-r p-2 align-top last:border-r-0"
                                                                            >
                                                                                <div className="flex flex-col gap-1.5">
                                                                                    {items.map(
                                                                                        (
                                                                                            jadwal,
                                                                                        ) => (
                                                                                            <div
                                                                                                key={
                                                                                                    jadwal.id
                                                                                                }
                                                                                                className="group rounded-md border bg-background px-2 py-1.5 text-xs shadow-2xs"
                                                                                            >
                                                                                                <div className="flex items-start justify-between gap-1.5">
                                                                                                    <div className="min-w-0 leading-tight">
                                                                                                        <div className="truncate font-medium">
                                                                                                            {
                                                                                                                jadwal
                                                                                                                    .karyawan
                                                                                                                    ?.nama
                                                                                                            }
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
                                                                                                    {bisaKelola && (
                                                                                                        <div className="flex shrink-0 items-center gap-0.5">
                                                                                                            <Button
                                                                                                                type="button"
                                                                                                                size="icon"
                                                                                                                variant="ghost"
                                                                                                                className="size-6 text-muted-foreground hover:text-foreground"
                                                                                                                onClick={() =>
                                                                                                                    setEditingJadwal(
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
                                                                                                                    destroy(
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
                                                                                                {(jadwal.cuti_pending ||
                                                                                                    jadwal.jam_lembur) && (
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
                                                                                                        {jadwal.jam_lembur && (
                                                                                                            <Badge
                                                                                                                variant="outline"
                                                                                                                className="h-4 border-orange-200 bg-orange-100 px-1.5 text-[10px] text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-300"
                                                                                                            >
                                                                                                                +
                                                                                                                {
                                                                                                                    jadwal.jam_lembur
                                                                                                                }

                                                                                                                j
                                                                                                                lembur
                                                                                                            </Badge>
                                                                                                        )}
                                                                                                    </div>
                                                                                                )}
                                                                                            </div>
                                                                                        ),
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
                                                                                                bukaTambahSel(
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
                                                                    },
                                                                )}
                                                            </tr>
                                                        );
                                                    },
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </CardContent>
                        ) : (
                            <>
                                {daftarTersaring.length === 0 && (
                                    <CardContent className="border-t pt-4 text-sm text-muted-foreground">
                                        {jadwalTanggalTerpilih.length === 0
                                            ? 'Tidak ada jadwal shift pada tanggal ini.'
                                            : 'Tidak ada jadwal yang cocok dengan pencarian.'}
                                    </CardContent>
                                )}
                                {daftarTersaring.length > 0 && (
                                    <CardContent className="divide-y border-t p-0">
                                        {daftarTersaring.map((jadwal) => (
                                            <div
                                                key={jadwal.id}
                                                className="px-4 py-2.5"
                                            >
                                                <div className="flex flex-col gap-2 text-sm sm:flex-row sm:items-center sm:justify-between">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        {bisaKelola && (
                                                            <Checkbox
                                                                checked={
                                                                    !!jadwalTerpilih[
                                                                        jadwal
                                                                            .id
                                                                    ]
                                                                }
                                                                onCheckedChange={(
                                                                    checked,
                                                                ) =>
                                                                    setJadwalTerpilih(
                                                                        (
                                                                            prev,
                                                                        ) => ({
                                                                            ...prev,
                                                                            [jadwal.id]:
                                                                                Boolean(
                                                                                    checked,
                                                                                ),
                                                                        }),
                                                                    )
                                                                }
                                                                aria-label={`Pilih jadwal ${jadwal.karyawan?.nama}`}
                                                            />
                                                        )}
                                                        <span className="font-medium">
                                                            {
                                                                jadwal.karyawan
                                                                    ?.nama
                                                            }
                                                        </span>
                                                        {jadwal.karyawan
                                                            ?.nip && (
                                                            <span className="font-mono text-xs text-muted-foreground">
                                                                {
                                                                    jadwal
                                                                        .karyawan
                                                                        .nip
                                                                }
                                                            </span>
                                                        )}
                                                        <Badge
                                                            className={cn(
                                                                jadwal.shift &&
                                                                    SHIFT_BADGE_CLASS[
                                                                        jadwal
                                                                            .shift
                                                                            .nama_shift
                                                                    ],
                                                            )}
                                                            variant="outline"
                                                        >
                                                            {
                                                                jadwal.shift
                                                                    ?.nama_shift
                                                            }{' '}
                                                            &middot;{' '}
                                                            {
                                                                jadwal.shift
                                                                    ?.jam_mulai
                                                            }
                                                            -
                                                            {
                                                                jadwal.shift
                                                                    ?.jam_selesai
                                                            }
                                                        </Badge>
                                                        {!bisaKelola &&
                                                            jadwal.pos_kerja && (
                                                                <Badge
                                                                    variant="outline"
                                                                    className="gap-1 border-emerald-200 bg-emerald-100 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300"
                                                                >
                                                                    <MapPin className="size-3" />
                                                                    {
                                                                        jadwal
                                                                            .pos_kerja
                                                                            .nama_pos
                                                                    }
                                                                </Badge>
                                                            )}
                                                        {jadwal.cuti_pending && (
                                                            <Badge
                                                                variant="outline"
                                                                className="border-yellow-300 bg-yellow-100 text-yellow-900 dark:border-yellow-900 dark:bg-yellow-950 dark:text-yellow-300"
                                                            >
                                                                Cuti pending
                                                            </Badge>
                                                        )}
                                                        {jadwal.jam_lembur && (
                                                            <Badge
                                                                variant="outline"
                                                                className="border-orange-200 bg-orange-100 text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-300"
                                                            >
                                                                {
                                                                    jadwal.jam_lembur
                                                                }{' '}
                                                                jam lembur
                                                                {jadwal.catatan_lembur
                                                                    ? ` · ${jadwal.catatan_lembur}`
                                                                    : ''}
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    {bisaKelola && (
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <NativeSelect
                                                                wrapperClassName="w-56"
                                                                className={cn(
                                                                    'h-8 text-xs',
                                                                    jadwal.pos_kerja_id &&
                                                                        'border-emerald-300 bg-emerald-50/70 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200',
                                                                )}
                                                                value={
                                                                    jadwal.pos_kerja_id ??
                                                                    ''
                                                                }
                                                                disabled={
                                                                    updatingPosId ===
                                                                    jadwal.id
                                                                }
                                                                onChange={(e) =>
                                                                    updatePosKerja(
                                                                        jadwal,
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                aria-label={`Pos kerja ${jadwal.karyawan?.nama}`}
                                                            >
                                                                <option value="">
                                                                    {posKerjas.length ===
                                                                    0
                                                                        ? 'Belum ada pos kerja'
                                                                        : 'Pilih pos kerja...'}
                                                                </option>
                                                                {posKerjas.map(
                                                                    (pos) => (
                                                                        <option
                                                                            key={
                                                                                pos.id
                                                                            }
                                                                            value={
                                                                                pos.id
                                                                            }
                                                                        >
                                                                            {
                                                                                pos.nama_pos
                                                                            }
                                                                        </option>
                                                                    ),
                                                                )}
                                                            </NativeSelect>
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() =>
                                                                    editingLemburId ===
                                                                    jadwal.id
                                                                        ? cancelEditLembur()
                                                                        : startEditLembur(
                                                                              jadwal,
                                                                          )
                                                                }
                                                            >
                                                                Lembur
                                                            </Button>
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                className="text-destructive"
                                                                onClick={() =>
                                                                    destroy(
                                                                        jadwal,
                                                                    )
                                                                }
                                                            >
                                                                Hapus
                                                            </Button>
                                                        </div>
                                                    )}
                                                </div>

                                                {editingLemburId ===
                                                    jadwal.id && (
                                                    <div className="mt-2 grid grid-cols-1 gap-2 rounded-md border bg-muted/30 p-3 sm:grid-cols-[100px_1fr_auto_auto]">
                                                        <div className="grid gap-1">
                                                            <Label
                                                                htmlFor={`jam-lembur-${jadwal.id}`}
                                                                className="text-xs"
                                                            >
                                                                Jam Lembur
                                                            </Label>
                                                            <Input
                                                                id={`jam-lembur-${jadwal.id}`}
                                                                type="number"
                                                                step="0.5"
                                                                min={0}
                                                                max={12}
                                                                value={
                                                                    lemburJam
                                                                }
                                                                onChange={(e) =>
                                                                    setLemburJam(
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                            />
                                                            <InputError
                                                                message={
                                                                    lemburErrors.jam_lembur
                                                                }
                                                            />
                                                        </div>
                                                        <div className="grid gap-1">
                                                            <Label
                                                                htmlFor={`catatan-lembur-${jadwal.id}`}
                                                                className="text-xs"
                                                            >
                                                                Catatan
                                                                (opsional)
                                                            </Label>
                                                            <Input
                                                                id={`catatan-lembur-${jadwal.id}`}
                                                                value={
                                                                    lemburCatatan
                                                                }
                                                                onChange={(e) =>
                                                                    setLemburCatatan(
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                            />
                                                            <InputError
                                                                message={
                                                                    lemburErrors.catatan_lembur
                                                                }
                                                            />
                                                        </div>
                                                        <Button
                                                            size="sm"
                                                            className="self-end"
                                                            disabled={
                                                                lemburProcessing
                                                            }
                                                            onClick={() =>
                                                                submitLembur(
                                                                    jadwal,
                                                                )
                                                            }
                                                        >
                                                            Simpan
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="self-end"
                                                            onClick={
                                                                cancelEditLembur
                                                            }
                                                        >
                                                            Batal
                                                        </Button>
                                                    </div>
                                                )}
                                            </div>
                                        ))}
                                    </CardContent>
                                )}
                            </>
                        )}
                    </Card>
                )}

                {bisaKelola && (
                    <>
                        <PosKerjaManageDialog
                            open={posDialogOpen}
                            onOpenChange={setPosDialogOpen}
                            posKerjas={posKerjas}
                        />
                        <JadwalShiftSelDialog
                            open={selDialogState.open}
                            onOpenChange={(open) =>
                                setSelDialogState((prev) => ({
                                    ...prev,
                                    open,
                                }))
                            }
                            shift={selDialogState.shift}
                            posKerja={selDialogState.posKerja}
                            selectedDate={selectedDate}
                            karyawans={karyawans}
                            departemens={departemens}
                            bisaPilihDepartemen={bisaPilihDepartemen}
                            jadwalHariIniByKaryawan={jadwalHariIniByKaryawan}
                            onSaved={(tanggalMulai) => {
                                if (tanggalMulai) {
                                    setSelectedDate(tanggalMulai);
                                }
                            }}
                        />
                        <JadwalShiftEditDialog
                            jadwal={editingJadwal}
                            onOpenChange={(open) => {
                                if (!open) {
                                    setEditingJadwal(null);
                                }
                            }}
                            shifts={shifts}
                            posKerjas={posKerjas}
                            tanggalLabel={tanggalTerpilihLabel}
                        />
                    </>
                )}
            </div>

            {bisaLihatSemuaDepartemen && (
                <JadwalShiftPrintSheet
                    tanggalLabel={tanggalTerpilihLabel}
                    departemen={departemenSaatIni}
                    shifts={shifts}
                    rows={matriksRowsSemua}
                />
            )}
        </>
    );
}

JadwalShiftCalendar.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal Shift', href: jadwalShiftIndex() },
    ],
};
