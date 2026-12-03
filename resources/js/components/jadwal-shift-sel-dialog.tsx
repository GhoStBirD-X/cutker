import { useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import JadwalShiftController from '@/actions/App/Http/Controllers/JadwalShift/JadwalShiftController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { formatJamShift, isJamJumatAktif } from '@/lib/lembur';
import type {
    Departemen,
    JadwalShift,
    Karyawan,
    PosKerja,
    Shift,
} from '@/types';

type KaryawanOption = Pick<
    Karyawan,
    'id' | 'nip' | 'nama' | 'simbol' | 'departemen_id'
>;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    shift: Shift | null;
    posKerja: PosKerja | null;
    selectedDate: string;
    karyawans: KaryawanOption[];
    departemens: Departemen[];
    bisaPilihDepartemen: boolean;
    jadwalHariIniByKaryawan: Map<number, JadwalShift>;
    onSaved?: (tanggalMulai: string) => void;
};

function formatDateLocal(date: Date): string {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function rentangSeninJumat(tanggal: string): {
    mulai: string;
    selesai: string;
} {
    const [tahun, bulan, hari] = tanggal.split('-').map(Number);
    const d = new Date(tahun, bulan - 1, hari);
    const day = d.getDay();
    const diffToMonday = day === 0 ? -6 : 1 - day;
    const senin = new Date(d);
    senin.setDate(d.getDate() + diffToMonday);
    const jumat = new Date(senin);
    jumat.setDate(senin.getDate() + 4);

    return {
        mulai: formatDateLocal(senin),
        selesai: formatDateLocal(jumat),
    };
}

export function JadwalShiftSelDialog({
    open,
    onOpenChange,
    shift,
    posKerja,
    selectedDate,
    karyawans,
    departemens,
    bisaPilihDepartemen,
    jadwalHariIniByKaryawan,
    onSaved,
}: Props) {
    const [cari, setCari] = useState('');
    const [departemenFilter, setDepartemenFilter] = useState('');

    const departemenById = useMemo(
        () => new Map(departemens.map((d) => [d.id, d])),
        [departemens],
    );

    const { data, setData, post, processing, errors, clearErrors } = useForm({
        karyawan_ids: [] as number[],
        shift_id: shift ? String(shift.id) : '',
        pos_kerja_id: posKerja ? String(posKerja.id) : '',
        tanggal_mulai: selectedDate,
        tanggal_selesai: selectedDate,
    });

    const [lastKey, setLastKey] = useState('');
    const currentKey = open
        ? `${shift?.id ?? ''}-${posKerja?.id ?? 'null'}-${selectedDate}`
        : '';

    if (open && currentKey !== lastKey) {
        setLastKey(currentKey);
        clearErrors();
        setCari('');
        setDepartemenFilter('');
        setData({
            karyawan_ids: [],
            shift_id: shift ? String(shift.id) : '',
            pos_kerja_id: posKerja ? String(posKerja.id) : '',
            tanggal_mulai: selectedDate,
            tanggal_selesai: selectedDate,
        });
    }

    const karyawanTersaring = useMemo(() => {
        const kata = cari.trim().toLowerCase();

        return karyawans.filter(
            (k) =>
                (departemenFilter === '' ||
                    String(k.departemen_id) === departemenFilter) &&
                (kata === '' ||
                    k.nama.toLowerCase().includes(kata) ||
                    k.nip.toLowerCase().includes(kata)),
        );
    }, [karyawans, cari, departemenFilter]);

    const toggleKaryawan = (id: number) => {
        setData(
            'karyawan_ids',
            data.karyawan_ids.includes(id)
                ? data.karyawan_ids.filter((x) => x !== id)
                : [...data.karyawan_ids, id],
        );
    };

    const pilihHariIniSaja = () => {
        setData((prev) => ({
            ...prev,
            tanggal_mulai: selectedDate,
            tanggal_selesai: selectedDate,
        }));
    };

    const pilihSeninJumat = () => {
        const { mulai, selesai } = rentangSeninJumat(selectedDate);
        setData((prev) => ({
            ...prev,
            tanggal_mulai: mulai,
            tanggal_selesai: selesai,
        }));
    };

    const handleOpenChange = (nextOpen: boolean) => {
        if (!nextOpen) {
            setLastKey('');
        }

        onOpenChange(nextOpen);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const tanggalMulai = data.tanggal_mulai;

        post(JadwalShiftController.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                onSaved?.(tanggalMulai);
                handleOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        Tambah ke {shift?.nama_shift ?? 'Shift'} &middot;{' '}
                        {posKerja?.nama_pos ?? 'Belum ditentukan pos'}
                    </DialogTitle>
                    <DialogDescription>
                        {shift
                            ? `Jam kerja ${formatJamShift(shift, selectedDate)}${isJamJumatAktif(shift, selectedDate) ? " (khusus Jum'at)" : ''}. `
                            : ''}
                        Pilih karyawan yang ditempatkan pada sel ini (karyawan
                        yang sudah terjadwal di tanggal sama akan dipindahkan).
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-2">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <Label>Rentang Tanggal</Label>
                            <div className="flex gap-1.5">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="h-7 px-2 text-xs"
                                    onClick={pilihHariIniSaja}
                                >
                                    Hari ini saja
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="h-7 px-2 text-xs"
                                    onClick={pilihSeninJumat}
                                >
                                    Senin–Jumat minggu ini
                                </Button>
                            </div>
                        </div>
                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <div className="grid gap-1">
                                <Label
                                    htmlFor="sel_tanggal_mulai"
                                    className="text-xs text-muted-foreground"
                                >
                                    Dari Tanggal
                                </Label>
                                <Input
                                    id="sel_tanggal_mulai"
                                    type="date"
                                    value={data.tanggal_mulai}
                                    onChange={(e) =>
                                        setData('tanggal_mulai', e.target.value)
                                    }
                                />
                                <InputError message={errors.tanggal_mulai} />
                            </div>
                            <div className="grid gap-1">
                                <Label
                                    htmlFor="sel_tanggal_selesai"
                                    className="text-xs text-muted-foreground"
                                >
                                    Sampai Tanggal
                                </Label>
                                <Input
                                    id="sel_tanggal_selesai"
                                    type="date"
                                    value={data.tanggal_selesai}
                                    onChange={(e) =>
                                        setData(
                                            'tanggal_selesai',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={errors.tanggal_selesai} />
                            </div>
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <div className="flex items-center justify-between">
                            <Label>Pilih Karyawan</Label>
                            <span className="text-xs text-muted-foreground">
                                {data.karyawan_ids.length} dipilih
                            </span>
                        </div>
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <Input
                                placeholder="Cari nama atau NPK..."
                                value={cari}
                                onChange={(e) => setCari(e.target.value)}
                            />
                            {bisaPilihDepartemen && (
                                <NativeSelect
                                    wrapperClassName="sm:w-48"
                                    value={departemenFilter}
                                    onChange={(e) =>
                                        setDepartemenFilter(e.target.value)
                                    }
                                    aria-label="Filter departemen"
                                >
                                    <option value="">Semua departemen</option>
                                    {departemens.map((d) => (
                                        <option key={d.id} value={d.id}>
                                            {d.nama_departemen}
                                        </option>
                                    ))}
                                </NativeSelect>
                            )}
                        </div>
                        <div className="max-h-64 divide-y overflow-y-auto rounded-md border">
                            {karyawanTersaring.length === 0 && (
                                <p className="p-3 text-sm text-muted-foreground">
                                    Tidak ada karyawan yang cocok.
                                </p>
                            )}
                            {karyawanTersaring.map((k) => {
                                const dept = departemenById.get(
                                    k.departemen_id,
                                );
                                const jadwalSaatIni =
                                    jadwalHariIniByKaryawan.get(k.id);

                                return (
                                    <label
                                        key={k.id}
                                        className="flex cursor-pointer items-start justify-between gap-2 px-3 py-2 text-sm hover:bg-accent"
                                    >
                                        <div className="flex min-w-0 items-start gap-2">
                                            <Checkbox
                                                className="mt-0.5"
                                                checked={data.karyawan_ids.includes(
                                                    k.id,
                                                )}
                                                onCheckedChange={() =>
                                                    toggleKaryawan(k.id)
                                                }
                                            />
                                            <div className="min-w-0 leading-tight">
                                                <div className="truncate font-medium">
                                                    {k.nama}
                                                    {k.simbol && (
                                                        <span className="ml-1 font-semibold text-primary">
                                                            {k.simbol}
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
                                        </div>
                                        {jadwalSaatIni && (
                                            <span className="shrink-0 rounded bg-muted px-1.5 py-0.5 text-[11px] text-muted-foreground">
                                                Sudah di{' '}
                                                {jadwalSaatIni.shift
                                                    ?.nama_shift ?? 'shift'}
                                                {jadwalSaatIni.pos_kerja
                                                    ? ` · ${jadwalSaatIni.pos_kerja.nama_pos}`
                                                    : ''}
                                            </span>
                                        )}
                                    </label>
                                );
                            })}
                        </div>
                        <InputError message={errors.karyawan_ids} />
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => handleOpenChange(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            disabled={
                                processing || data.karyawan_ids.length === 0
                            }
                        >
                            Simpan ({data.karyawan_ids.length} Karyawan)
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
