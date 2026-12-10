import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Clock,
    Copy,
    GraduationCap,
    List,
    MapPin,
    Pencil,
    Plus,
    Printer,
    Table2,
    TimerOff,
    Trash2,
    Users,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import JadwalShiftController from '@/actions/App/Http/Controllers/JadwalShift/JadwalShiftController';
import LemburController from '@/actions/App/Http/Controllers/JadwalShift/LemburController';
import PosKerjaController from '@/actions/App/Http/Controllers/Master/PosKerjaController';
import { konfirmasi } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { JadwalShiftEditDialog } from '@/components/jadwal-shift-edit-dialog';
import { JadwalShiftMatriks } from '@/components/jadwal-shift-matriks';
import type { PosRow } from '@/components/jadwal-shift-matriks';
import { JadwalShiftOjtDialog } from '@/components/jadwal-shift-ojt-dialog';
import { JadwalShiftPrintDialog } from '@/components/jadwal-shift-print-dialog';
import { JadwalShiftPrintSheet } from '@/components/jadwal-shift-print-sheet';
import type { PrintOrientasi } from '@/components/jadwal-shift-print-sheet';
import { JadwalShiftSelDialog } from '@/components/jadwal-shift-sel-dialog';
import { JadwalShiftTemplateDialog } from '@/components/jadwal-shift-template-dialog';
import { LemburFormDialog } from '@/components/lembur-form-dialog';
import { LemburStepper } from '@/components/lembur-stepper';
import { LemburTulPreview } from '@/components/lembur-tul-preview';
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
import { formatDate } from '@/lib/format';
import { jadwalPesertaInfo } from '@/lib/jadwal-peserta';
import {
    adaLemburJadwal,
    awalMingguIso,
    formatJamShift,
    formatPoinTul,
    hitungTul,
    hitungTulJadwal,
    hitungTulPerLembur,
    isHariLibur,
} from '@/lib/lembur';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as izinLemburIndex } from '@/routes/izin-lembur';
import { index as jadwalShiftIndex } from '@/routes/jadwal-shift';
import type {
    Auth,
    Departemen,
    JadwalShift,
    Karyawan,
    Lembur,
    PesertaOjt,
    PosKerja,
    Shift,
    TemplateJadwalShift,
} from '@/types';

type PageProps = {
    auth: Auth;
    jadwals: JadwalShift[];
    lemburs?: Lembur[];
    shifts: Shift[];
    posKerjas: PosKerja[];
    templates: TemplateJadwalShift[];
    pesertaOjts?: PesertaOjt[];
    izinLemburPendingCount: number;
    hariLiburDates?: string[];
    karyawans: Pick<
        Karyawan,
        'id' | 'nip' | 'nama' | 'simbol' | 'departemen_id'
    >[];
    departemens: Departemen[];
    filters: { bulan: number; tahun: number; departemen_id: number | null };
    departemenTerkunci: boolean;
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
        lemburs = [],
        shifts,
        posKerjas,
        templates,
        pesertaOjts = [],
        izinLemburPendingCount,
        hariLiburDates = [],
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

    const hariLiburSet = useMemo(
        () => new Set(hariLiburDates),
        [hariLiburDates],
    );

    const hitungJamKerjaMingguLain = (
        karyawanId: number,
        tanggal: string,
        kecualikanJadwalId?: number,
        kecualikanLemburId?: number,
    ): number => {
        const mingguTarget = awalMingguIso(tanggal);
        let total = 0;

        for (const item of lemburs) {
            if (
                item.karyawan_id !== karyawanId ||
                item.id === kecualikanLemburId ||
                Number(item.jam_lembur) <= 0
            ) {
                continue;
            }

            if (
                awalMingguIso(item.tanggal) === mingguTarget &&
                !isHariLibur(item.tanggal, hariLiburSet)
            ) {
                total += Number(item.jam_lembur);
            }
        }

        for (const item of jadwals) {
            if (
                item.karyawan_id !== karyawanId ||
                item.id === kecualikanJadwalId ||
                !item.jam_lembur ||
                Number(item.jam_lembur) <= 0
            ) {
                continue;
            }

            if (
                awalMingguIso(item.tanggal) === mingguTarget &&
                !isHariLibur(item.tanggal, hariLiburSet)
            ) {
                total += Number(item.jam_lembur);
            }
        }

        return Math.round(total * 100) / 100;
    };

    const [formMassalTerbuka, setFormMassalTerbuka] = useState(false);
    const [viewMode, setViewMode] = useState<'matriks' | 'ot' | 'daftar'>(
        'matriks',
    );
    const [cariMatriks, setCariMatriks] = useState('');
    const [hanyaPosTerisi, setHanyaPosTerisi] = useState(false);

    const [cariKaryawan, setCariKaryawan] = useState('');
    const [departemenFormFilter, setDepartemenFormFilter] = useState('');
    const [posDialogOpen, setPosDialogOpen] = useState(false);
    const [templateDialogOpen, setTemplateDialogOpen] = useState(false);
    const [ojtDialogOpen, setOjtDialogOpen] = useState(false);
    const [printDialogOpen, setPrintDialogOpen] = useState(false);
    const [printOrientasi, setPrintOrientasi] =
        useState<PrintOrientasi>('landscape');
    const [printJumlahHalaman, setPrintJumlahHalaman] = useState(1);
    const printFitRef = useRef<(() => void) | null>(null);
    const [panelTarikTerbuka, setPanelTarikTerbuka] = useState(false);

    const [selDialogState, setSelDialogState] = useState<{
        open: boolean;
        shift: Shift | null;
        posKerja: PosKerja | null;
    }>({ open: false, shift: null, posKerja: null });
    const [editingJadwal, setEditingJadwal] = useState<JadwalShift | null>(
        null,
    );
    const [lemburDialogState, setLemburDialogState] = useState<{
        open: boolean;
        editing: Lembur | null;
        prefillShiftId: number | null;
        prefillPosKerjaId: number | null;
        prefillKaryawanId: number | null;
    }>({
        open: false,
        editing: null,
        prefillShiftId: null,
        prefillPosKerjaId: null,
        prefillKaryawanId: null,
    });

    const { data, setData, post, processing, errors, reset } = useForm({
        karyawan_ids: [] as number[],
        peserta_ojt_ids: [] as number[],
        shift_id: '',
        pos_kerja_id: '',
        tanggal_mulai: '',
        tanggal_selesai: '',
    });

    const pesertaOjtsAktif = useMemo(
        () => pesertaOjts.filter((o) => o.masih_aktif),
        [pesertaOjts],
    );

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

    const ojtTersaringForm = useMemo(() => {
        const kata = cariKaryawan.trim().toLowerCase();

        return pesertaOjtsAktif.filter(
            (o) =>
                (departemenFormFilter === '' ||
                    o.departemen_id === null ||
                    String(o.departemen_id) === departemenFormFilter) &&
                (kata === '' ||
                    o.nama.toLowerCase().includes(kata) ||
                    'ojt'.includes(kata)),
        );
    }, [pesertaOjtsAktif, cariKaryawan, departemenFormFilter]);

    const semuaTerlihatTerpilih =
        karyawanTersaring.length + ojtTersaringForm.length > 0 &&
        karyawanTersaring.every((k) => data.karyawan_ids.includes(k.id)) &&
        ojtTersaringForm.every((o) => data.peserta_ojt_ids.includes(o.id));

    const toggleKaryawan = (id: number) => {
        setData(
            'karyawan_ids',
            data.karyawan_ids.includes(id)
                ? data.karyawan_ids.filter((x) => x !== id)
                : [...data.karyawan_ids, id],
        );
    };

    const toggleOjtForm = (id: number) => {
        setData(
            'peserta_ojt_ids',
            data.peserta_ojt_ids.includes(id)
                ? data.peserta_ojt_ids.filter((x) => x !== id)
                : [...data.peserta_ojt_ids, id],
        );
    };

    const toggleSemuaTerlihat = () => {
        const idKaryawanTerlihat = karyawanTersaring.map((k) => k.id);
        const idOjtTerlihat = ojtTersaringForm.map((o) => o.id);
        setData((prev) => ({
            ...prev,
            karyawan_ids: semuaTerlihatTerpilih
                ? prev.karyawan_ids.filter(
                      (id) => !idKaryawanTerlihat.includes(id),
                  )
                : [...new Set([...prev.karyawan_ids, ...idKaryawanTerlihat])],
            peserta_ojt_ids: semuaTerlihatTerpilih
                ? prev.peserta_ojt_ids.filter(
                      (id) => !idOjtTerlihat.includes(id),
                  )
                : [...new Set([...prev.peserta_ojt_ids, ...idOjtTerlihat])],
        }));
    };

    const totalPesertaFormDipilih =
        data.karyawan_ids.length + data.peserta_ojt_ids.length;

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const tanggalMulaiDiinput = data.tanggal_mulai;
        post(JadwalShiftController.store.url(), {
            onSuccess: () => {
                reset('karyawan_ids', 'peserta_ojt_ids');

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
        const info = jadwalPesertaInfo(jadwal);
        const labelKaryawan = info.nip
            ? `${info.nama} (${info.nip})`
            : info.isOjt
              ? `${info.nama} (OJT)`
              : info.nama;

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
            items.sort((a, b) => {
                const infoA = jadwalPesertaInfo(a);
                const infoB = jadwalPesertaInfo(b);

                return (
                    infoA.nama.localeCompare(infoB.nama) ||
                    (infoA.nip ?? '').localeCompare(infoB.nip ?? '')
                );
            });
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

    const jadwalHariIniByKaryawan = useMemo(() => {
        const map = new Map<number, JadwalShift>();

        for (const j of jadwalTanggalTerpilih) {
            if (j.karyawan_id !== null) {
                map.set(j.karyawan_id, j);
            }
        }

        return map;
    }, [jadwalTanggalTerpilih]);

    const jadwalHariIniByOjt = useMemo(() => {
        const map = new Map<number, JadwalShift>();

        for (const j of jadwalTanggalTerpilih) {
            if (j.peserta_ojt_id !== null) {
                map.set(j.peserta_ojt_id, j);
            }
        }

        return map;
    }, [jadwalTanggalTerpilih]);

    const lemburPerTanggal = useMemo(() => {
        const map = new Map<string, Lembur[]>();

        for (const lembur of lemburs) {
            const list = map.get(lembur.tanggal) ?? [];
            list.push(lembur);
            map.set(lembur.tanggal, list);
        }

        return map;
    }, [lemburs]);

    const lemburTanggalTerpilih = useMemo(
        () => lemburPerTanggal.get(selectedDate) ?? [],
        [lemburPerTanggal, selectedDate],
    );

    const lemburHariIniByKaryawan = useMemo(() => {
        const map = new Map<number, Lembur[]>();

        for (const lembur of lemburTanggalTerpilih) {
            const list = map.get(lembur.karyawan_id) ?? [];
            list.push(lembur);
            map.set(lembur.karyawan_id, list);
        }

        return map;
    }, [lemburTanggalTerpilih]);

    const tulByLemburId = useMemo(
        () =>
            hitungTulPerLembur(
                lemburTanggalTerpilih,
                selectedDate,
                hariLiburSet,
            ),
        [lemburTanggalTerpilih, selectedDate, hariLiburSet],
    );

    const karyawanBelumDijadwalkan = useMemo(
        () => karyawans.filter((k) => !jadwalHariIniByKaryawan.has(k.id)),
        [karyawans, jadwalHariIniByKaryawan],
    );

    const ojtBelumDijadwalkan = useMemo(
        () => pesertaOjtsAktif.filter((o) => !jadwalHariIniByOjt.has(o.id)),
        [pesertaOjtsAktif, jadwalHariIniByOjt],
    );

    const bukaTambahOt = (opts?: {
        shiftId?: number | null;
        posKerjaId?: number | null;
        karyawanId?: number | null;
    }) => {
        setLemburDialogState({
            open: true,
            editing: null,
            prefillShiftId: opts?.shiftId ?? null,
            prefillPosKerjaId: opts?.posKerjaId ?? null,
            prefillKaryawanId: opts?.karyawanId ?? null,
        });
    };

    const bukaEditOt = (lembur: Lembur) => {
        setLemburDialogState({
            open: true,
            editing: lembur,
            prefillShiftId: null,
            prefillPosKerjaId: null,
            prefillKaryawanId: null,
        });
    };

    const hapusLembur = async (lembur: Lembur) => {
        const label = lembur.karyawan?.nama ?? 'karyawan';
        const poinTul =
            tulByLemburId.get(lembur.id) ??
            hitungTul(lembur.jam_lembur, lembur.tanggal, hariLiburSet).poinTul;

        if (
            await konfirmasi({
                title: `Hapus penugasan OT ${label}?`,
                description: `Penugasan OT ${formatPoinTul(poinTul)} di ${lembur.pos_kerja?.nama_pos ?? 'Belum ditentukan pos'} akan dihapus. Jadwal shift reguler tetap aman.`,
                confirmText: 'Hapus OT',
                destructive: true,
            })
        ) {
            router.delete(LemburController.destroy.url(lembur.id), {
                preserveScroll: true,
            });
        }
    };

    const handleDropJadwal = (
        jadwalId: number,
        targetShift: Shift,
        targetPos: PosKerja | null,
    ) => {
        const jadwal = jadwalTanggalTerpilih.find((j) => j.id === jadwalId);

        if (!jadwal) {
            return;
        }

        const targetPosId = targetPos?.id ?? null;

        if (
            jadwal.shift_id === targetShift.id &&
            (jadwal.pos_kerja_id ?? null) === targetPosId
        ) {
            return;
        }

        router.patch(
            JadwalShiftController.update.url(jadwal.id),
            {
                shift_id: targetShift.id,
                pos_kerja_id: targetPosId,
            },
            { preserveScroll: true },
        );
    };

    const handleDropLembur = (
        lemburId: number,
        targetShift: Shift,
        targetPos: PosKerja | null,
    ) => {
        const lembur = lemburTanggalTerpilih.find((l) => l.id === lemburId);

        if (!lembur) {
            return;
        }

        const targetPosId = targetPos?.id ?? null;

        if (
            lembur.shift_id === targetShift.id &&
            (lembur.pos_kerja_id ?? null) === targetPosId
        ) {
            return;
        }

        router.patch(
            LemburController.update.url(lembur.id),
            {
                shift_id: targetShift.id,
                pos_kerja_id: targetPosId,
                jam_lembur: lembur.jam_lembur,
                catatan: lembur.catatan,
            },
            { preserveScroll: true },
        );
    };

    const handleReorderPosKerja = (orderedIds: number[]) => {
        router.post(
            PosKerjaController.reorder.url(),
            { ids: orderedIds },
            { preserveScroll: true },
        );
    };

    const handleDropKaryawan = (
        karyawanId: number,
        targetShift: Shift,
        targetPos: PosKerja | null,
    ) => {
        router.post(
            JadwalShiftController.store.url(),
            {
                karyawan_ids: [karyawanId],
                shift_id: targetShift.id,
                pos_kerja_id: targetPos?.id ?? null,
                tanggal_mulai: selectedDate,
                tanggal_selesai: selectedDate,
            },
            { preserveScroll: true, preserveState: true },
        );
    };

    const handleDropPesertaOjt = (
        pesertaOjtId: number,
        targetShift: Shift,
        targetPos: PosKerja | null,
    ) => {
        router.post(
            JadwalShiftController.store.url(),
            {
                peserta_ojt_ids: [pesertaOjtId],
                shift_id: targetShift.id,
                pos_kerja_id: targetPos?.id ?? null,
                tanggal_mulai: selectedDate,
                tanggal_selesai: selectedDate,
            },
            { preserveScroll: true, preserveState: true },
        );
    };

    const jumlahPerShift = useMemo(() => {
        const counts = new Map<number, number>();

        for (const jadwal of jadwalTanggalTerpilih) {
            counts.set(jadwal.shift_id, (counts.get(jadwal.shift_id) ?? 0) + 1);
        }

        return counts;
    }, [jadwalTanggalTerpilih]);

    const matriksRowsSemua = useMemo<PosRow[]>(() => {
        const grouped = new Map<number | null, Map<number, JadwalShift[]>>();
        const groupedLembur = new Map<number | null, Map<number, Lembur[]>>();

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

        for (const lembur of lemburTanggalTerpilih) {
            const posKey = lembur.pos_kerja_id ?? null;
            let shiftMap = groupedLembur.get(posKey);

            if (!shiftMap) {
                shiftMap = new Map<number, Lembur[]>();
                groupedLembur.set(posKey, shiftMap);
            }

            const list = shiftMap.get(lembur.shift_id) ?? [];
            list.push(lembur);
            shiftMap.set(lembur.shift_id, list);
        }

        const rows: PosRow[] = posKerjas.map((pos) => {
            const byShift =
                grouped.get(pos.id) ?? new Map<number, JadwalShift[]>();
            const lemburByShift =
                groupedLembur.get(pos.id) ?? new Map<number, Lembur[]>();
            let total = 0;

            for (const items of byShift.values()) {
                total += items.length;
            }

            for (const items of lemburByShift.values()) {
                total += items.length;
            }

            return {
                key: `pos-${pos.id}`,
                pos,
                namaPos: pos.nama_pos,
                byShift,
                lemburByShift,
                total,
            };
        });

        const tanpaPos = grouped.get(null) ?? new Map<number, JadwalShift[]>();
        const tanpaPosLembur =
            groupedLembur.get(null) ?? new Map<number, Lembur[]>();
        let totalTanpaPos = 0;

        for (const items of tanpaPos.values()) {
            totalTanpaPos += items.length;
        }

        for (const items of tanpaPosLembur.values()) {
            totalTanpaPos += items.length;
        }

        if (totalTanpaPos > 0) {
            rows.push({
                key: 'pos-unassigned',
                pos: null,
                namaPos: 'Belum ditentukan pos',
                byShift: tanpaPos,
                lemburByShift: tanpaPosLembur,
                total: totalTanpaPos,
            });
        }

        return rows;
    }, [jadwalTanggalTerpilih, lemburTanggalTerpilih, posKerjas]);

    const totalBarisCetak = useMemo(() => {
        let total = 0;

        for (const row of matriksRowsSemua) {
            let maxSlots = 1;

            for (const shift of shifts) {
                const count =
                    (row.byShift.get(shift.id)?.length ?? 0) +
                    (row.lemburByShift.get(shift.id)?.length ?? 0);

                if (count > maxSlots) {
                    maxSlots = count;
                }
            }

            total += maxSlots;
        }

        return total;
    }, [matriksRowsSemua, shifts]);

    const handleMulaiCetak = () => {
        setPrintDialogOpen(false);
        window.setTimeout(() => {
            printFitRef.current?.();
            window.print();
        }, 120);
    };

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
                    items.some((j) => {
                        const info = jadwalPesertaInfo(j);

                        return (
                            info.nama.toLowerCase().includes(kata) ||
                            (info.nip ?? '').toLowerCase().includes(kata) ||
                            (info.isOjt && 'ojt'.includes(kata))
                        );
                    })
                ) {
                    return true;
                }
            }

            for (const items of row.lemburByShift.values()) {
                if (
                    items.some(
                        (l) =>
                            (l.karyawan?.nama ?? '')
                                .toLowerCase()
                                .includes(kata) ||
                            (l.karyawan?.nip ?? '')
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

    const lemburDaftarTersaring = useMemo(() => {
        const kata = cariMatriks.trim().toLowerCase();

        if (kata === '') {
            return lemburTanggalTerpilih;
        }

        return lemburTanggalTerpilih.filter(
            (l) =>
                (l.karyawan?.nama ?? '').toLowerCase().includes(kata) ||
                (l.karyawan?.nip ?? '').toLowerCase().includes(kata) ||
                (l.pos_kerja?.nama_pos ?? '').toLowerCase().includes(kata) ||
                (l.catatan ?? '').toLowerCase().includes(kata),
        );
    }, [lemburTanggalTerpilih, cariMatriks]);

    const ringkasanOtHariIni = useMemo(() => {
        const jamByKaryawan = new Map<number, number>();

        for (const lembur of lemburTanggalTerpilih) {
            jamByKaryawan.set(
                lembur.karyawan_id,
                (jamByKaryawan.get(lembur.karyawan_id) ?? 0) +
                    Number(lembur.jam_lembur),
            );
        }

        for (const jadwal of jadwalTanggalTerpilih) {
            if (
                jadwal.karyawan_id !== null &&
                jadwal.jam_lembur &&
                Number(jadwal.jam_lembur) > 0
            ) {
                jamByKaryawan.set(
                    jadwal.karyawan_id,
                    (jamByKaryawan.get(jadwal.karyawan_id) ?? 0) +
                        Number(jadwal.jam_lembur),
                );
            }
        }

        let totalJam = 0;
        let totalTul = 0;
        const tulByKaryawan = new Map<
            number,
            { totalJam: number; poinTul: number }
        >();

        for (const [karyawanId, jam] of jamByKaryawan.entries()) {
            const hasil = hitungTul(jam, selectedDate, hariLiburSet);
            totalJam += hasil.jamLembur;
            totalTul += hasil.poinTul;
            tulByKaryawan.set(karyawanId, {
                totalJam: hasil.jamLembur,
                poinTul: hasil.poinTul,
            });
        }

        return {
            jumlahPersonel: jamByKaryawan.size,
            totalJam: Math.round(totalJam * 100) / 100,
            totalTul: Math.round(totalTul * 10000) / 10000,
            tulByKaryawan,
        };
    }, [
        selectedDate,
        hariLiburSet,
        jadwalTanggalTerpilih,
        lemburTanggalTerpilih,
    ]);

    const daftarTersaring = useMemo(() => {
        const kata = cariMatriks.trim().toLowerCase();

        if (kata === '') {
            return jadwalTanggalTerpilih;
        }

        return jadwalTanggalTerpilih.filter((j) => {
            const info = jadwalPesertaInfo(j);

            return (
                info.nama.toLowerCase().includes(kata) ||
                (info.nip ?? '').toLowerCase().includes(kata) ||
                (info.isOjt && 'ojt'.includes(kata)) ||
                (j.pos_kerja?.nama_pos ?? '').toLowerCase().includes(kata)
            );
        });
    }, [jadwalTanggalTerpilih, cariMatriks]);

    const [jadwalTerpilih, setJadwalTerpilih] = useState<
        Record<number, boolean>
    >({});
    const [lemburTerpilih, setLemburTerpilih] = useState<
        Record<number, boolean>
    >({});
    const [hapusMassalProcessing, setHapusMassalProcessing] = useState(false);
    const [hapusLemburMassalProcessing, setHapusLemburMassalProcessing] =
        useState(false);
    const [posMassalId, setPosMassalId] = useState('');
    const [posMassalProcessing, setPosMassalProcessing] = useState(false);
    const [tanggalTerpilihUntukSeleksi, setTanggalTerpilihUntukSeleksi] =
        useState(selectedDate);

    if (tanggalTerpilihUntukSeleksi !== selectedDate) {
        setTanggalTerpilihUntukSeleksi(selectedDate);
        setJadwalTerpilih({});
        setLemburTerpilih({});
    }

    const jumlahLemburTerpilih = lemburDaftarTersaring.filter(
        (l) => lemburTerpilih[l.id],
    ).length;
    const semuaLemburTerpilih =
        lemburDaftarTersaring.length > 0 &&
        jumlahLemburTerpilih === lemburDaftarTersaring.length;

    const toggleSemuaLembur = (checked: boolean) => {
        const next: Record<number, boolean> = {};
        lemburDaftarTersaring.forEach((l) => {
            next[l.id] = checked;
        });
        setLemburTerpilih(next);
    };

    const hapusLemburTerpilih = async () => {
        const ids = lemburDaftarTersaring
            .filter((l) => lemburTerpilih[l.id])
            .map((l) => l.id);

        if (ids.length === 0) {
            return;
        }

        if (
            !(await konfirmasi({
                title: `Hapus ${ids.length} penugasan OT terpilih?`,
                description:
                    'Semua penugasan OT terpilih pada tanggal ini akan dihapus. Jadwal shift reguler tetap aman.',
                confirmText: 'Hapus OT',
                destructive: true,
            }))
        ) {
            return;
        }

        setHapusLemburMassalProcessing(true);
        router.post(
            LemburController.destroyMassal.url(),
            { lembur_ids: ids },
            {
                preserveScroll: true,
                onSuccess: () => setLemburTerpilih({}),
                onFinish: () => setHapusLemburMassalProcessing(false),
            },
        );
    };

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
            <div className="flex w-full min-w-0 flex-1 flex-col gap-3.5 overflow-x-hidden p-3 sm:gap-4 sm:p-4 print:hidden">
                <div className="space-y-2.5">
                    <div className="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                        <div className="min-w-0">
                            <h1 className="flex items-center gap-2 text-lg font-semibold sm:text-xl">
                                <CalendarDays className="size-5 shrink-0 text-primary" />
                                Jadwal Shift
                            </h1>
                            {departemenTerkunci && departemenSaatIni && (
                                <p className="text-xs text-muted-foreground sm:text-sm">
                                    Departemen{' '}
                                    {departemenSaatIni.nama_departemen}
                                </p>
                            )}
                        </div>

                        {/* Navigasi Periode, Tanggal & Filter Departemen */}
                        <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                            <div className="flex items-center justify-between gap-1 rounded-md border bg-card p-1 sm:w-auto">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="size-7"
                                    onClick={() =>
                                        gantiPeriode(
                                            bulanSebelumnya.bulan,
                                            bulanSebelumnya.tahun,
                                        )
                                    }
                                    aria-label="Bulan sebelumnya"
                                >
                                    <ChevronLeft className="size-4" />
                                </Button>
                                <span className="min-w-32 text-center text-sm font-medium">
                                    {NAMA_BULAN[filters.bulan - 1]}{' '}
                                    {filters.tahun}
                                </span>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="size-7"
                                    onClick={() =>
                                        gantiPeriode(
                                            bulanBerikutnya.bulan,
                                            bulanBerikutnya.tahun,
                                        )
                                    }
                                    aria-label="Bulan berikutnya"
                                >
                                    <ChevronRight className="size-4" />
                                </Button>
                            </div>

                            <div
                                className={cn(
                                    'grid gap-2 sm:flex sm:items-center',
                                    bisaPilihDepartemen
                                        ? 'grid-cols-2'
                                        : 'grid-cols-1',
                                )}
                            >
                                <Input
                                    type="date"
                                    value={selectedDate}
                                    onChange={(e) =>
                                        pilihTanggalKalender(e.target.value)
                                    }
                                    className="h-9 min-w-0 sm:w-auto"
                                    aria-label="Lompat ke tanggal"
                                />

                                {bisaPilihDepartemen && (
                                    <NativeSelect
                                        wrapperClassName="min-w-0 sm:w-auto"
                                        value={filters.departemen_id ?? ''}
                                        onChange={(e) =>
                                            gantiDepartemen(e.target.value)
                                        }
                                    >
                                        <option value="">
                                            Semua Departemen
                                        </option>
                                        {departemens.map((d) => (
                                            <option key={d.id} value={d.id}>
                                                {d.nama_departemen}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                )}
                            </div>
                        </div>
                    </div>

                    {/* Bar Aksi Cepat */}
                    {(bisaLihatSemuaDepartemen || bisaKelola) && (
                        <div className="grid grid-cols-2 gap-1.5 sm:flex sm:flex-wrap sm:items-center sm:gap-2">
                            {bisaLihatSemuaDepartemen && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="h-8 justify-center gap-1.5 text-xs sm:h-8"
                                    onClick={() => setPrintDialogOpen(true)}
                                >
                                    <Printer className="size-3.5 shrink-0" />
                                    <span>Cetak</span>
                                </Button>
                            )}

                            {bisaKelola && (
                                <>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="h-8 justify-center gap-1.5 text-xs"
                                        asChild
                                    >
                                        <Link href={izinLemburIndex()}>
                                            <TimerOff className="size-3.5 shrink-0" />
                                            <span className="truncate">
                                                Izin Lembur
                                            </span>
                                            {izinLemburPendingCount > 0 && (
                                                <Badge
                                                    variant="destructive"
                                                    className="ml-0.5 h-4 px-1.5 text-[10px]"
                                                >
                                                    {izinLemburPendingCount}
                                                </Badge>
                                            )}
                                        </Link>
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="h-8 justify-center gap-1.5 text-xs"
                                        onClick={() => setOjtDialogOpen(true)}
                                    >
                                        <GraduationCap className="size-3.5 shrink-0" />
                                        <span className="truncate">
                                            Peserta OJT
                                        </span>
                                        {pesertaOjtsAktif.length > 0 && (
                                            <Badge
                                                variant="secondary"
                                                className="ml-0.5 h-4 px-1.5 text-[10px]"
                                            >
                                                {pesertaOjtsAktif.length}
                                            </Badge>
                                        )}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="h-8 justify-center gap-1.5 text-xs"
                                        onClick={() =>
                                            setTemplateDialogOpen(true)
                                        }
                                    >
                                        <Copy className="size-3.5 shrink-0" />
                                        <span className="truncate">
                                            Template
                                        </span>
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="col-span-2 h-8 justify-center gap-1.5 text-xs sm:col-span-1"
                                        onClick={() => setPosDialogOpen(true)}
                                    >
                                        <MapPin className="size-3.5 shrink-0" />
                                        <span className="truncate">
                                            Kelola Pos Kerja
                                        </span>
                                    </Button>
                                </>
                            )}
                        </div>
                    )}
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
                                                            {s.jam_selesai}
                                                            {s.jam_selesai_jumat
                                                                ? ` · Jum'at ${s.jam_selesai_jumat}`
                                                                : ''}
                                                            )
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
                                                <Label>
                                                    Pilih Karyawan / Peserta OJT
                                                </Label>
                                                <span className="text-xs text-muted-foreground">
                                                    {totalPesertaFormDipilih}{' '}
                                                    dipilih
                                                </span>
                                            </div>
                                            <div className="flex flex-col gap-2 sm:flex-row">
                                                <Input
                                                    placeholder="Cari nama, NPK, atau OJT..."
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
                                                {karyawanTersaring.length +
                                                    ojtTersaringForm.length}
                                                )
                                            </label>
                                            <div className="grid max-h-56 gap-1 overflow-y-auto rounded-md border p-2 sm:grid-cols-2 lg:grid-cols-3">
                                                {ojtTersaringForm.map((ojt) => {
                                                    const dept =
                                                        ojt.departemen_id
                                                            ? departemenById.get(
                                                                  ojt.departemen_id,
                                                              )
                                                            : undefined;

                                                    return (
                                                        <label
                                                            key={`ojt-${ojt.id}`}
                                                            className="flex cursor-pointer items-start gap-2 rounded bg-teal-50/40 px-2 py-1.5 text-sm hover:bg-accent dark:bg-teal-950/20"
                                                        >
                                                            <Checkbox
                                                                className="mt-0.5"
                                                                checked={data.peserta_ojt_ids.includes(
                                                                    ojt.id,
                                                                )}
                                                                onCheckedChange={() =>
                                                                    toggleOjtForm(
                                                                        ojt.id,
                                                                    )
                                                                }
                                                            />
                                                            <div className="min-w-0 leading-tight">
                                                                <div className="flex flex-wrap items-center gap-1 font-medium">
                                                                    <span className="truncate">
                                                                        {
                                                                            ojt.nama
                                                                        }
                                                                    </span>
                                                                    <Badge
                                                                        variant="outline"
                                                                        className="h-4 border-teal-300 bg-teal-50 px-1 text-[9px] text-teal-800 dark:border-teal-800 dark:bg-teal-950/60 dark:text-teal-300"
                                                                    >
                                                                        OJT
                                                                    </Badge>
                                                                </div>
                                                                <div className="truncate text-xs text-muted-foreground">
                                                                    s/d{' '}
                                                                    {formatDate(
                                                                        ojt.tanggal_selesai,
                                                                    )}
                                                                    {dept
                                                                        ? ` · ${dept.nama_departemen}`
                                                                        : ''}
                                                                </div>
                                                            </div>
                                                        </label>
                                                    );
                                                })}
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
                                                                    {k.simbol && (
                                                                        <span className="ml-1 font-semibold text-primary">
                                                                            {
                                                                                k.simbol
                                                                            }
                                                                        </span>
                                                                    )}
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
                                                    0 &&
                                                    ojtTersaringForm.length ===
                                                        0 && (
                                                        <p className="col-span-full p-2 text-sm text-muted-foreground">
                                                            Tidak ada karyawan
                                                            atau peserta OJT
                                                            yang cocok.
                                                        </p>
                                                    )}
                                            </div>
                                            <InputError
                                                message={
                                                    errors.karyawan_ids ??
                                                    errors.peserta_ojt_ids
                                                }
                                            />
                                        </div>

                                        <Button
                                            type="submit"
                                            disabled={
                                                processing ||
                                                totalPesertaFormDipilih === 0
                                            }
                                        >
                                            Tambah untuk{' '}
                                            {totalPesertaFormDipilih} Orang
                                        </Button>
                                    </form>
                                </CardContent>
                            </CollapsibleContent>
                        </Card>
                    </Collapsible>
                )}

                <div className="flex min-w-0 items-center gap-1">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="hidden shrink-0 sm:inline-flex"
                        onClick={() => scrollStrip('kiri')}
                    >
                        <ChevronLeft className="size-4" />
                    </Button>
                    <div
                        ref={stripRef}
                        className="flex min-w-0 flex-1 snap-x gap-1.5 overflow-x-auto scroll-smooth pb-1 sm:gap-2"
                    >
                        {tanggalBulanIni.map((tanggal) => {
                            const items = jadwalPerTanggal.get(tanggal) ?? [];
                            const otHariIni =
                                lemburPerTanggal.get(tanggal) ?? [];
                            const otKaryawanSet = new Set<number>(
                                otHariIni.map((l) => l.karyawan_id),
                            );

                            for (const j of items) {
                                if (
                                    j.karyawan_id !== null &&
                                    adaLemburJadwal(j.jam_lembur)
                                ) {
                                    otKaryawanSet.add(j.karyawan_id);
                                }
                            }

                            const jumlahOt = otKaryawanSet.size;
                            const isSelected = tanggal === selectedDate;
                            const isToday = tanggal === tanggalHariIni();
                            const isLibur = isHariLibur(tanggal, hariLiburSet);
                            const tgl = parseTanggalLocal(tanggal);

                            return (
                                <button
                                    key={tanggal}
                                    type="button"
                                    data-tanggal={tanggal}
                                    onClick={() => setSelectedDate(tanggal)}
                                    className={cn(
                                        'flex shrink-0 snap-center flex-col items-center gap-0.5 rounded-lg border px-2.5 py-1.5 text-center transition-colors sm:px-3 sm:py-2',
                                        isSelected
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-card hover:bg-accent',
                                        !isSelected &&
                                            isToday &&
                                            'border-primary/60',
                                        !isSelected &&
                                            jumlahOt > 0 &&
                                            'border-orange-300 dark:border-orange-800',
                                    )}
                                >
                                    <span
                                        className={cn(
                                            'text-[10px] font-medium uppercase opacity-80',
                                            !isSelected &&
                                                isLibur &&
                                                'text-red-600 dark:text-red-400',
                                        )}
                                    >
                                        {weekdayShortFormatter.format(tgl)}
                                    </span>
                                    <span
                                        className={cn(
                                            'text-base font-semibold',
                                            !isSelected &&
                                                isLibur &&
                                                'text-red-600 dark:text-red-400',
                                        )}
                                    >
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
                                    {jumlahOt > 0 && (
                                        <span
                                            className={cn(
                                                'rounded px-1 text-[9px] font-semibold',
                                                isSelected
                                                    ? 'bg-orange-400/90 text-orange-950'
                                                    : 'bg-orange-100 text-orange-800 dark:bg-orange-950 dark:text-orange-300',
                                            )}
                                        >
                                            {bisaLihatSemuaDepartemen
                                                ? `OT ${jumlahOt}`
                                                : `OT ${formatPoinTul(
                                                      hitungTul(
                                                          otHariIni.reduce(
                                                              (s, l) =>
                                                                  s +
                                                                  Number(
                                                                      l.jam_lembur,
                                                                  ),
                                                              items.reduce(
                                                                  (s, j) =>
                                                                      s +
                                                                      (j.jam_lembur
                                                                          ? Number(
                                                                                j.jam_lembur,
                                                                            )
                                                                          : 0),
                                                                  0,
                                                              ),
                                                          ),
                                                          tanggal,
                                                          hariLiburSet,
                                                      ).poinTul,
                                                  )}`}
                                        </span>
                                    )}
                                </button>
                            );
                        })}
                    </div>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="hidden shrink-0 sm:inline-flex"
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
                        {jadwalTanggalTerpilih.length === 0 &&
                        lemburTanggalTerpilih.length === 0 ? (
                            <CardContent className="text-sm text-muted-foreground">
                                Tidak ada jadwal shift atau OT pada tanggal ini.
                            </CardContent>
                        ) : (
                            <CardContent className="divide-y border-t p-0">
                                {jadwalTanggalTerpilih.map((jadwal) => (
                                    <div
                                        key={`j-${jadwal.id}`}
                                        className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm"
                                    >
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium">
                                                {jadwal.karyawan?.nama}
                                                {jadwal.karyawan?.simbol && (
                                                    <span className="ml-1 font-semibold text-primary">
                                                        {jadwal.karyawan.simbol}
                                                    </span>
                                                )}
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
                                                            jadwal.shift
                                                                .nama_shift
                                                        ],
                                                )}
                                                variant="outline"
                                            >
                                                {jadwal.shift?.nama_shift}{' '}
                                                &middot;{' '}
                                                {jadwal.shift
                                                    ? formatJamShift(
                                                          jadwal.shift,
                                                          jadwal.tanggal,
                                                      )
                                                    : ''}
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
                                            {(() => {
                                                const tul = hitungTulJadwal(
                                                    jadwal.jam_lembur,
                                                    jadwal.tanggal,
                                                    hariLiburSet,
                                                );

                                                if (tul.jamLembur <= 0) {
                                                    return null;
                                                }

                                                return (
                                                    <Badge
                                                        variant="outline"
                                                        className="border-orange-200 bg-orange-100 text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-300"
                                                    >
                                                        OT{' '}
                                                        {formatPoinTul(
                                                            tul.poinTul,
                                                        )}
                                                    </Badge>
                                                );
                                            })()}
                                        </div>
                                        {adaLemburJadwal(jadwal.jam_lembur) && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                asChild
                                            >
                                                <Link
                                                    href={izinLemburIndex.url({
                                                        query: {
                                                            jadwal_shift_id:
                                                                jadwal.id,
                                                        },
                                                    })}
                                                >
                                                    <TimerOff className="size-3.5" />
                                                    Izin Tidak Lembur
                                                </Link>
                                            </Button>
                                        )}
                                    </div>
                                ))}
                                {lemburTanggalTerpilih.map((lembur) => {
                                    const poinTulEntri =
                                        tulByLemburId.get(lembur.id) ??
                                        hitungTul(
                                            lembur.jam_lembur,
                                            lembur.tanggal,
                                            hariLiburSet,
                                        ).poinTul;

                                    return (
                                        <div
                                            key={`l-${lembur.id}`}
                                            className="flex flex-wrap items-center justify-between gap-2 bg-orange-50/40 px-4 py-3 text-sm dark:bg-orange-950/20"
                                        >
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge
                                                    variant="outline"
                                                    className="border-orange-300 bg-orange-100 text-orange-900 dark:border-orange-800 dark:bg-orange-950 dark:text-orange-300"
                                                >
                                                    OT{' '}
                                                    {formatPoinTul(
                                                        poinTulEntri,
                                                    )}
                                                </Badge>
                                                {lembur.pos_kerja && (
                                                    <Badge
                                                        variant="outline"
                                                        className="gap-1 border-emerald-200 bg-emerald-100 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300"
                                                    >
                                                        <MapPin className="size-3" />
                                                        Pos OT:{' '}
                                                        {
                                                            lembur.pos_kerja
                                                                .nama_pos
                                                        }
                                                    </Badge>
                                                )}
                                                {lembur.catatan && (
                                                    <span className="text-xs text-muted-foreground">
                                                        &middot;{' '}
                                                        {lembur.catatan}
                                                    </span>
                                                )}
                                            </div>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                asChild
                                            >
                                                <Link
                                                    href={izinLemburIndex.url({
                                                        query: {
                                                            lembur_id:
                                                                lembur.id,
                                                        },
                                                    })}
                                                >
                                                    <TimerOff className="size-3.5" />
                                                    Izin Tidak Lembur
                                                </Link>
                                            </Button>
                                        </div>
                                    );
                                })}
                            </CardContent>
                        )}
                    </Card>
                ) : (
                    <Card className="min-w-0 overflow-hidden">
                        <CardHeader className="space-y-3 p-3.5 sm:p-6">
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

                                <div className="grid w-full grid-cols-3 rounded-md border bg-muted/40 p-0.5 sm:inline-flex sm:w-auto">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            viewMode === 'matriks'
                                                ? 'default'
                                                : 'ghost'
                                        }
                                        className="h-7 gap-1 px-2 text-xs sm:gap-1.5 sm:px-2.5"
                                        onClick={() => setViewMode('matriks')}
                                    >
                                        <Table2 className="size-3.5 shrink-0" />
                                        Matriks
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            viewMode === 'ot'
                                                ? 'default'
                                                : 'ghost'
                                        }
                                        className="h-7 gap-1 px-2 text-xs sm:gap-1.5 sm:px-2.5"
                                        onClick={() => setViewMode('ot')}
                                    >
                                        <Clock className="size-3.5 shrink-0" />
                                        <span className="truncate">OT</span>
                                        {ringkasanOtHariIni.jumlahPersonel >
                                            0 && (
                                            <span className="rounded bg-orange-200 px-1 text-[10px] font-semibold text-orange-950 dark:bg-orange-900 dark:text-orange-100">
                                                {
                                                    ringkasanOtHariIni.jumlahPersonel
                                                }
                                            </span>
                                        )}
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            viewMode === 'daftar'
                                                ? 'default'
                                                : 'ghost'
                                        }
                                        className="h-7 gap-1 px-2 text-xs sm:gap-1.5 sm:px-2.5"
                                        onClick={() => setViewMode('daftar')}
                                    >
                                        <List className="size-3.5 shrink-0" />
                                        Daftar
                                    </Button>
                                </div>
                            </div>

                            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                <div className="flex min-w-0 flex-1 flex-wrap items-center gap-2 sm:gap-3">
                                    <Input
                                        placeholder="Cari nama, NPK, atau pos kerja..."
                                        value={cariMatriks}
                                        onChange={(e) =>
                                            setCariMatriks(e.target.value)
                                        }
                                        className="h-8 w-full text-sm sm:max-w-xs"
                                    />
                                    {viewMode === 'matriks' && (
                                        <>
                                            <label className="flex cursor-pointer items-center gap-2 text-xs text-muted-foreground">
                                                <Checkbox
                                                    checked={hanyaPosTerisi}
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        setHanyaPosTerisi(
                                                            Boolean(checked),
                                                        )
                                                    }
                                                />
                                                Hanya pos terisi
                                            </label>
                                            {bisaKelola && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant={
                                                        panelTarikTerbuka
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                    className="hidden h-8 gap-1.5 text-xs md:inline-flex"
                                                    onClick={() =>
                                                        setPanelTarikTerbuka(
                                                            (v) => !v,
                                                        )
                                                    }
                                                >
                                                    <Users className="size-3.5" />
                                                    Belum dijadwalkan (
                                                    {karyawanBelumDijadwalkan.length +
                                                        ojtBelumDijadwalkan.length}
                                                    )
                                                </Button>
                                            )}
                                        </>
                                    )}
                                    {bisaKelola && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="ml-auto h-8 gap-1.5 border-orange-300 bg-orange-50 text-xs text-orange-900 hover:bg-orange-100 sm:ml-0 dark:border-orange-800 dark:bg-orange-950/50 dark:text-orange-200"
                                            onClick={() => bukaTambahOt()}
                                        >
                                            <Plus className="size-3.5" />
                                            Tambah OT
                                        </Button>
                                    )}
                                </div>

                                {viewMode === 'daftar' &&
                                    jumlahJadwalTerpilih > 0 && (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <NativeSelect
                                                wrapperClassName="w-full sm:w-56"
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
                                <JadwalShiftMatriks
                                    shifts={shifts}
                                    rows={matriksRowsTersaring}
                                    selectedDate={selectedDate}
                                    jumlahPerShift={jumlahPerShift}
                                    jadwalHariIniByKaryawan={
                                        jadwalHariIniByKaryawan
                                    }
                                    tulByLemburId={tulByLemburId}
                                    hanyaPosTerisi={hanyaPosTerisi}
                                    adaJadwalHariIni={
                                        jadwalTanggalTerpilih.length > 0 ||
                                        lemburTanggalTerpilih.length > 0
                                    }
                                    bisaKelola={bisaKelola}
                                    bisaUrutkanPos={
                                        bisaKelola &&
                                        cariMatriks.trim() === '' &&
                                        !hanyaPosTerisi
                                    }
                                    bisaPilihDepartemen={bisaPilihDepartemen}
                                    panelTarikTerbuka={panelTarikTerbuka}
                                    karyawanBelumDijadwalkan={
                                        karyawanBelumDijadwalkan
                                    }
                                    ojtBelumDijadwalkan={ojtBelumDijadwalkan}
                                    departemens={departemens}
                                    onTambahSel={bukaTambahSel}
                                    onTambahOtSel={(shift, pos) =>
                                        bukaTambahOt({
                                            shiftId: shift.id,
                                            posKerjaId: pos?.id ?? null,
                                        })
                                    }
                                    onEditJadwal={setEditingJadwal}
                                    onHapusJadwal={destroy}
                                    onEditLembur={bukaEditOt}
                                    onHapusLembur={hapusLembur}
                                    onDropJadwal={handleDropJadwal}
                                    onDropLembur={handleDropLembur}
                                    onDropKaryawan={handleDropKaryawan}
                                    onDropPesertaOjt={handleDropPesertaOjt}
                                    onReorderPosKerja={handleReorderPosKerja}
                                />
                            </CardContent>
                        ) : viewMode === 'ot' ? (
                            <CardContent className="divide-y border-t p-0">
                                <div className="flex flex-wrap items-center justify-between gap-2 bg-orange-50/60 px-4 py-2.5 text-xs dark:bg-orange-950/30">
                                    <div className="flex flex-wrap items-center gap-3">
                                        {bisaKelola &&
                                            lemburDaftarTersaring.length >
                                                0 && (
                                                <label className="flex cursor-pointer items-center gap-2 font-medium text-foreground">
                                                    <Checkbox
                                                        checked={
                                                            semuaLemburTerpilih
                                                        }
                                                        onCheckedChange={(
                                                            checked,
                                                        ) =>
                                                            toggleSemuaLembur(
                                                                Boolean(
                                                                    checked,
                                                                ),
                                                            )
                                                        }
                                                        aria-label="Pilih semua OT pada tanggal ini"
                                                    />
                                                    <span>
                                                        Pilih Semua (
                                                        {
                                                            lemburDaftarTersaring.length
                                                        }
                                                        )
                                                    </span>
                                                </label>
                                            )}
                                        <span>
                                            <strong>
                                                {
                                                    ringkasanOtHariIni.jumlahPersonel
                                                }
                                            </strong>{' '}
                                            personel OT
                                        </span>
                                        <span>&middot;</span>
                                        <span className="font-semibold text-orange-800 dark:text-orange-300">
                                            Total:{' '}
                                            {formatPoinTul(
                                                ringkasanOtHariIni.totalTul,
                                            )}
                                        </span>
                                    </div>
                                    {bisaKelola && jumlahLemburTerpilih > 0 ? (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="destructive"
                                            className="h-7 gap-1.5 text-xs"
                                            disabled={
                                                hapusLemburMassalProcessing
                                            }
                                            onClick={() =>
                                                void hapusLemburTerpilih()
                                            }
                                        >
                                            <Trash2 className="size-3.5" />
                                            Hapus {jumlahLemburTerpilih} OT
                                            Terpilih
                                        </Button>
                                    ) : (
                                        <span className="text-[11px] text-muted-foreground">
                                            OT dikelola terpisah dari pos shift
                                            reguler (TUL kumulatif per karyawan
                                            per hari).
                                        </span>
                                    )}
                                </div>

                                {lemburDaftarTersaring.length === 0 && (
                                    <p className="p-4 text-sm text-muted-foreground">
                                        Belum ada penugasan OT pada tanggal ini.
                                    </p>
                                )}

                                {lemburDaftarTersaring.map((lembur) => {
                                    const jadwalReguler =
                                        jadwalHariIniByKaryawan.get(
                                            lembur.karyawan_id,
                                        );
                                    const bedaPos =
                                        jadwalReguler &&
                                        (jadwalReguler.pos_kerja_id ?? null) !==
                                            (lembur.pos_kerja_id ?? null);
                                    const poinTulEntri =
                                        tulByLemburId.get(lembur.id) ??
                                        hitungTul(
                                            lembur.jam_lembur,
                                            lembur.tanggal,
                                            hariLiburSet,
                                        ).poinTul;
                                    const infoTul =
                                        ringkasanOtHariIni.tulByKaryawan.get(
                                            lembur.karyawan_id,
                                        );
                                    const banyakEntriHariIni =
                                        (
                                            lemburHariIniByKaryawan.get(
                                                lembur.karyawan_id,
                                            ) ?? []
                                        ).length > 1;

                                    return (
                                        <div
                                            key={lembur.id}
                                            className="flex flex-col gap-2 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div className="flex items-start gap-3">
                                                {bisaKelola && (
                                                    <Checkbox
                                                        className="mt-1"
                                                        checked={
                                                            !!lemburTerpilih[
                                                                lembur.id
                                                            ]
                                                        }
                                                        onCheckedChange={(
                                                            checked,
                                                        ) =>
                                                            setLemburTerpilih(
                                                                (prev) => ({
                                                                    ...prev,
                                                                    [lembur.id]:
                                                                        Boolean(
                                                                            checked,
                                                                        ),
                                                                }),
                                                            )
                                                        }
                                                        aria-label={`Pilih OT ${lembur.karyawan?.nama ?? lembur.id}`}
                                                    />
                                                )}
                                                <div className="space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-medium">
                                                            {
                                                                lembur.karyawan
                                                                    ?.nama
                                                            }
                                                            {lembur.karyawan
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
                                                        {lembur.karyawan
                                                            ?.nip && (
                                                            <span className="font-mono text-xs text-muted-foreground">
                                                                {
                                                                    lembur
                                                                        .karyawan
                                                                        .nip
                                                                }
                                                            </span>
                                                        )}
                                                        {lembur.shift && (
                                                            <Badge
                                                                variant="outline"
                                                                className={cn(
                                                                    'text-xs',
                                                                    SHIFT_BADGE_CLASS[
                                                                        lembur
                                                                            .shift
                                                                            .nama_shift
                                                                    ],
                                                                )}
                                                            >
                                                                {
                                                                    lembur.shift
                                                                        .nama_shift
                                                                }{' '}
                                                                &middot;{' '}
                                                                {formatJamShift(
                                                                    lembur.shift,
                                                                    lembur.tanggal,
                                                                )}
                                                            </Badge>
                                                        )}
                                                        <Badge
                                                            variant="outline"
                                                            className="border-orange-300 bg-orange-100 text-xs text-orange-900 dark:border-orange-800 dark:bg-orange-950 dark:text-orange-200"
                                                        >
                                                            OT{' '}
                                                            {formatPoinTul(
                                                                poinTulEntri,
                                                            )}
                                                            {banyakEntriHariIni &&
                                                            infoTul
                                                                ? ` · total ${formatPoinTul(infoTul.poinTul)}/hari`
                                                                : ''}
                                                        </Badge>
                                                    </div>
                                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                                        <span className="inline-flex items-center gap-1 font-medium text-foreground">
                                                            <MapPin className="size-3 text-emerald-600" />
                                                            Pos OT:{' '}
                                                            {lembur.pos_kerja
                                                                ?.nama_pos ??
                                                                'Belum ditentukan'}
                                                        </span>
                                                        {jadwalReguler && (
                                                            <span>
                                                                Pos reguler:{' '}
                                                                {jadwalReguler
                                                                    .pos_kerja
                                                                    ?.nama_pos ??
                                                                    'Belum ditentukan'}
                                                                {bedaPos && (
                                                                    <strong className="ml-1 text-orange-700 dark:text-orange-300">
                                                                        (beda
                                                                        pos)
                                                                    </strong>
                                                                )}
                                                            </span>
                                                        )}
                                                        {lembur.catatan && (
                                                            <span>
                                                                &middot;{' '}
                                                                {lembur.catatan}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>
                                            {bisaKelola && (
                                                <div className="flex shrink-0 items-center gap-1.5 border-t pt-2 sm:border-t-0 sm:pt-0">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        className="h-7 flex-1 gap-1 px-2 text-xs sm:flex-none"
                                                        onClick={() =>
                                                            bukaEditOt(lembur)
                                                        }
                                                    >
                                                        <Pencil className="size-3" />
                                                        Edit
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        className="h-7 flex-1 px-2 text-xs text-destructive sm:flex-none"
                                                        onClick={() =>
                                                            hapusLembur(lembur)
                                                        }
                                                    >
                                                        <Trash2 className="size-3" />
                                                        Hapus
                                                    </Button>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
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
                                                                aria-label={`Pilih jadwal ${jadwalPesertaInfo(jadwal).nama}`}
                                                            />
                                                        )}
                                                        <span className="font-medium">
                                                            {
                                                                jadwalPesertaInfo(
                                                                    jadwal,
                                                                ).nama
                                                            }
                                                            {jadwalPesertaInfo(
                                                                jadwal,
                                                            ).simbol && (
                                                                <span className="ml-1 font-semibold text-primary">
                                                                    {
                                                                        jadwalPesertaInfo(
                                                                            jadwal,
                                                                        ).simbol
                                                                    }
                                                                </span>
                                                            )}
                                                        </span>
                                                        {jadwalPesertaInfo(
                                                            jadwal,
                                                        ).isOjt ? (
                                                            <Badge
                                                                variant="outline"
                                                                className="border-teal-300 bg-teal-50 text-[10px] text-teal-800 dark:border-teal-800 dark:bg-teal-950/60 dark:text-teal-300"
                                                            >
                                                                OJT
                                                            </Badge>
                                                        ) : (
                                                            jadwal.karyawan
                                                                ?.nip && (
                                                                <span className="font-mono text-xs text-muted-foreground">
                                                                    {
                                                                        jadwal
                                                                            .karyawan
                                                                            .nip
                                                                    }
                                                                </span>
                                                            )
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
                                                            {jadwal.shift
                                                                ? formatJamShift(
                                                                      jadwal.shift,
                                                                      jadwal.tanggal,
                                                                  )
                                                                : ''}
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
                                                        {(() => {
                                                            const tul =
                                                                hitungTulJadwal(
                                                                    jadwal.jam_lembur,
                                                                    jadwal.tanggal,
                                                                    hariLiburSet,
                                                                );

                                                            if (
                                                                tul.jamLembur <=
                                                                0
                                                            ) {
                                                                return null;
                                                            }

                                                            return (
                                                                <Badge
                                                                    variant="outline"
                                                                    className="border-orange-200 bg-orange-100 text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-300"
                                                                >
                                                                    OT{' '}
                                                                    {formatPoinTul(
                                                                        tul.poinTul,
                                                                    )}
                                                                    {jadwal.catatan_lembur
                                                                        ? ` · ${jadwal.catatan_lembur}`
                                                                        : ''}
                                                                </Badge>
                                                            );
                                                        })()}
                                                    </div>
                                                    {bisaKelola && (
                                                        <div className="flex w-full flex-wrap items-center gap-1.5 sm:w-auto">
                                                            <NativeSelect
                                                                wrapperClassName="min-w-0 flex-1 sm:w-56 sm:flex-none"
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
                                                                aria-label={`Pos kerja ${jadwalPesertaInfo(jadwal).nama}`}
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
                                                            {jadwal.karyawan_id !==
                                                                null && (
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
                                                            )}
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
                                                    <div className="mt-2 space-y-2 rounded-md border bg-muted/30 p-3">
                                                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-[minmax(260px,auto)_1fr_auto_auto]">
                                                            <div className="grid gap-1">
                                                                <Label
                                                                    htmlFor={`jam-lembur-${jadwal.id}`}
                                                                    className="text-xs"
                                                                >
                                                                    Nilai Lembur
                                                                    (TUL / Jam
                                                                    &amp; Menit)
                                                                </Label>
                                                                <LemburStepper
                                                                    id={`jam-lembur-${jadwal.id}`}
                                                                    compact
                                                                    value={
                                                                        lemburJam
                                                                    }
                                                                    onChange={
                                                                        setLemburJam
                                                                    }
                                                                    tanggal={
                                                                        jadwal.tanggal
                                                                    }
                                                                    hariLiburDates={
                                                                        hariLiburSet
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
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        setLemburCatatan(
                                                                            e
                                                                                .target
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
                                                        <LemburTulPreview
                                                            jamLembur={
                                                                lemburJam
                                                            }
                                                            tanggal={
                                                                jadwal.tanggal
                                                            }
                                                            shift={jadwal.shift}
                                                            hariLiburDates={
                                                                hariLiburSet
                                                            }
                                                            jamKerjaMingguLain={
                                                                jadwal.karyawan_id !==
                                                                null
                                                                    ? hitungJamKerjaMingguLain(
                                                                          jadwal.karyawan_id,
                                                                          jadwal.tanggal,
                                                                          jadwal.id,
                                                                      )
                                                                    : 0
                                                            }
                                                        />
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
                        <JadwalShiftOjtDialog
                            open={ojtDialogOpen}
                            onOpenChange={setOjtDialogOpen}
                            pesertaOjts={pesertaOjts}
                            departemens={departemens}
                            selectedDate={selectedDate}
                        />
                        <JadwalShiftTemplateDialog
                            open={templateDialogOpen}
                            onOpenChange={setTemplateDialogOpen}
                            templates={templates}
                            shifts={shifts}
                            selectedDate={selectedDate}
                            tanggalLabel={tanggalTerpilihLabel}
                            jumlahJadwalHariIni={
                                jadwalTanggalTerpilih.filter((j) =>
                                    j.peserta_ojt
                                        ? Boolean(j.peserta_ojt.aktif)
                                        : j.karyawan?.status !== 'nonaktif',
                                ).length
                            }
                            departemenId={filters.departemen_id}
                            onApplied={(tanggalMulai) => {
                                if (tanggalMulai) {
                                    setSelectedDate(tanggalMulai);
                                }
                            }}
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
                            pesertaOjts={pesertaOjtsAktif}
                            departemens={departemens}
                            bisaPilihDepartemen={bisaPilihDepartemen}
                            jadwalHariIniByKaryawan={jadwalHariIniByKaryawan}
                            jadwalHariIniByOjt={jadwalHariIniByOjt}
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
                            lemburKaryawanHariIni={
                                editingJadwal &&
                                editingJadwal.karyawan_id !== null
                                    ? (lemburHariIniByKaryawan.get(
                                          editingJadwal.karyawan_id,
                                      ) ?? [])
                                    : []
                            }
                            tulByLemburId={tulByLemburId}
                            onTambahOtUntukKaryawan={(jadwal) => {
                                if (jadwal.karyawan_id === null) {
                                    return;
                                }

                                bukaTambahOt({
                                    shiftId: jadwal.shift_id,
                                    posKerjaId: jadwal.pos_kerja_id,
                                    karyawanId: jadwal.karyawan_id,
                                });
                            }}
                            onEditLembur={bukaEditOt}
                        />
                        <LemburFormDialog
                            open={lemburDialogState.open}
                            onOpenChange={(open) =>
                                setLemburDialogState((prev) => ({
                                    ...prev,
                                    open,
                                }))
                            }
                            editingLembur={lemburDialogState.editing}
                            selectedDate={selectedDate}
                            tanggalLabel={tanggalTerpilihLabel}
                            shifts={shifts}
                            posKerjas={posKerjas}
                            karyawans={karyawans}
                            departemens={departemens}
                            bisaPilihDepartemen={bisaPilihDepartemen}
                            jadwalHariIniByKaryawan={jadwalHariIniByKaryawan}
                            lemburHariIniByKaryawan={lemburHariIniByKaryawan}
                            hariLiburDates={hariLiburSet}
                            prefillShiftId={lemburDialogState.prefillShiftId}
                            prefillPosKerjaId={
                                lemburDialogState.prefillPosKerjaId
                            }
                            prefillKaryawanId={
                                lemburDialogState.prefillKaryawanId
                            }
                            getJamKerjaMingguLain={(
                                karyawanId,
                                tanggal,
                                kecualikanLemburId,
                            ) =>
                                hitungJamKerjaMingguLain(
                                    karyawanId,
                                    tanggal,
                                    undefined,
                                    kecualikanLemburId,
                                )
                            }
                        />
                    </>
                )}
            </div>

            {bisaLihatSemuaDepartemen && (
                <>
                    <JadwalShiftPrintDialog
                        open={printDialogOpen}
                        onOpenChange={setPrintDialogOpen}
                        tanggalLabel={tanggalTerpilihLabel}
                        totalBodyRows={totalBarisCetak}
                        orientasi={printOrientasi}
                        onOrientasiChange={setPrintOrientasi}
                        jumlahHalaman={printJumlahHalaman}
                        onJumlahHalamanChange={setPrintJumlahHalaman}
                        onPrint={handleMulaiCetak}
                    />
                    <JadwalShiftPrintSheet
                        selectedDate={selectedDate}
                        tanggalLabel={tanggalTerpilihLabel}
                        departemen={departemenSaatIni}
                        shifts={shifts}
                        rows={matriksRowsSemua}
                        hariLiburDates={hariLiburSet}
                        orientasi={printOrientasi}
                        jumlahHalaman={printJumlahHalaman}
                        fitRef={printFitRef}
                    />
                </>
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
