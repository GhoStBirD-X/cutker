import { router, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import LemburController from '@/actions/App/Http/Controllers/JadwalShift/LemburController';
import { konfirmasi } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { LemburStepper } from '@/components/lembur-stepper';
import { LemburTulPreview } from '@/components/lembur-tul-preview';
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
import {
    formatJamShift,
    formatPoinTul,
    hitungTul,
    isHariLibur,
    isJamJumatAktif,
} from '@/lib/lembur';
import type {
    Departemen,
    JadwalShift,
    Karyawan,
    Lembur,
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
    editingLembur: Lembur | null;
    selectedDate: string;
    tanggalLabel: string;
    shifts: Shift[];
    posKerjas: PosKerja[];
    karyawans: KaryawanOption[];
    departemens: Departemen[];
    bisaPilihDepartemen: boolean;
    jadwalHariIniByKaryawan: Map<number, JadwalShift>;
    lemburHariIniByKaryawan: Map<number, Lembur[]>;
    hariLiburDates: ReadonlySet<string>;
    prefillShiftId?: number | null;
    prefillPosKerjaId?: number | null;
    prefillKaryawanId?: number | null;
    getJamKerjaMingguLain: (
        karyawanId: number,
        tanggal: string,
        kecualikanLemburId?: number,
    ) => number;
};

export function LemburFormDialog({
    open,
    onOpenChange,
    editingLembur,
    selectedDate,
    tanggalLabel,
    shifts,
    posKerjas,
    karyawans,
    departemens,
    bisaPilihDepartemen,
    jadwalHariIniByKaryawan,
    lemburHariIniByKaryawan,
    hariLiburDates,
    prefillShiftId = null,
    prefillPosKerjaId = null,
    prefillKaryawanId = null,
    getJamKerjaMingguLain,
}: Props) {
    const [cari, setCari] = useState('');
    const [deptFilter, setDeptFilter] = useState('');

    const departemenById = useMemo(
        () => new Map(departemens.map((d) => [d.id, d])),
        [departemens],
    );

    const { data, setData, post, patch, processing, errors, clearErrors } =
        useForm({
            karyawan_ids: [] as number[],
            tanggal: selectedDate,
            shift_id: shifts[0] ? String(shifts[0].id) : '',
            pos_kerja_id: '',
            jam_lembur: '2',
            catatan: '',
        });

    const [lastOpenKey, setLastOpenKey] = useState('');
    const currentKey = open
        ? editingLembur
            ? `edit-${editingLembur.id}`
            : `new-${selectedDate}-${prefillShiftId ?? ''}-${prefillPosKerjaId ?? ''}-${prefillKaryawanId ?? ''}`
        : '';

    if (open && currentKey !== lastOpenKey) {
        setLastOpenKey(currentKey);
        clearErrors();
        setCari('');
        setDeptFilter('');

        if (editingLembur) {
            setData({
                karyawan_ids: [editingLembur.karyawan_id],
                tanggal: editingLembur.tanggal,
                shift_id: String(editingLembur.shift_id),
                pos_kerja_id: editingLembur.pos_kerja_id
                    ? String(editingLembur.pos_kerja_id)
                    : '',
                jam_lembur: editingLembur.jam_lembur,
                catatan: editingLembur.catatan ?? '',
            });
        } else {
            const jadwalPrefill = prefillKaryawanId
                ? jadwalHariIniByKaryawan.get(prefillKaryawanId)
                : undefined;

            setData({
                karyawan_ids: prefillKaryawanId ? [prefillKaryawanId] : [],
                tanggal: selectedDate,
                shift_id: prefillShiftId
                    ? String(prefillShiftId)
                    : jadwalPrefill
                      ? String(jadwalPrefill.shift_id)
                      : shifts[0]
                        ? String(shifts[0].id)
                        : '',
                pos_kerja_id:
                    prefillPosKerjaId !== null &&
                    prefillPosKerjaId !== undefined
                        ? String(prefillPosKerjaId)
                        : '',
                jam_lembur: isHariLibur(selectedDate, hariLiburDates)
                    ? '8'
                    : '2',
                catatan: '',
            });
        }
    }

    const handleOpenChange = (nextOpen: boolean) => {
        if (!nextOpen) {
            setLastOpenKey('');
        }

        onOpenChange(nextOpen);
    };

    const karyawanTersaring = useMemo(() => {
        const kata = cari.trim().toLowerCase();

        return karyawans.filter(
            (k) =>
                (deptFilter === '' || String(k.departemen_id) === deptFilter) &&
                (kata === '' ||
                    k.nama.toLowerCase().includes(kata) ||
                    k.nip.toLowerCase().includes(kata)),
        );
    }, [karyawans, cari, deptFilter]);

    const toggleKaryawan = (id: number) => {
        setData(
            'karyawan_ids',
            data.karyawan_ids.includes(id)
                ? data.karyawan_ids.filter((x) => x !== id)
                : [...data.karyawan_ids, id],
        );
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (editingLembur) {
            patch(LemburController.update.url(editingLembur.id), {
                preserveScroll: true,
                onSuccess: () => handleOpenChange(false),
            });
        } else {
            post(LemburController.store.url(), {
                preserveScroll: true,
                onSuccess: () => handleOpenChange(false),
            });
        }
    };

    const hapus = async () => {
        if (!editingLembur) {
            return;
        }

        if (
            await konfirmasi({
                title: `Hapus penugasan OT ${editingLembur.karyawan?.nama ?? 'karyawan'}?`,
                description: `Penugasan OT pada ${tanggalLabel} akan dihapus. Jadwal shift reguler tetap aman.`,
                confirmText: 'Hapus OT',
                destructive: true,
            })
        ) {
            router.delete(LemburController.destroy.url(editingLembur.id), {
                preserveScroll: true,
                onSuccess: () => handleOpenChange(false),
            });
        }
    };

    const previewKaryawanId = editingLembur
        ? editingLembur.karyawan_id
        : data.karyawan_ids.length === 1
          ? data.karyawan_ids[0]
          : null;

    const previewTanggal = editingLembur ? editingLembur.tanggal : data.tanggal;
    const previewJadwalReguler = previewKaryawanId
        ? jadwalHariIniByKaryawan.get(previewKaryawanId)
        : undefined;
    const previewOtLainHariIni = previewKaryawanId
        ? (lemburHariIniByKaryawan.get(previewKaryawanId) ?? [])
              .filter((l) => l.id !== editingLembur?.id)
              .reduce((acc, l) => acc + Number(l.jam_lembur), 0)
        : 0;
    const previewMingguLain = previewKaryawanId
        ? getJamKerjaMingguLain(
              previewKaryawanId,
              previewTanggal,
              editingLembur?.id,
          )
        : 0;

    const selectedShift =
        shifts.find((s) => String(s.id) === data.shift_id) ?? null;

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {editingLembur
                            ? `Edit Penugasan OT · ${editingLembur.karyawan?.nama ?? ''}`
                            : 'Tambah Penugasan OT (Lembur)'}
                    </DialogTitle>
                    <DialogDescription>
                        {editingLembur ? (
                            <>
                                {editingLembur.karyawan?.nip
                                    ? `NPK ${editingLembur.karyawan.nip} · `
                                    : ''}
                                {tanggalLabel}
                                {previewJadwalReguler?.pos_kerja
                                    ? ` · Shift reguler: ${previewJadwalReguler.pos_kerja.nama_pos}`
                                    : ''}
                            </>
                        ) : (
                            <>
                                {tanggalLabel}. Pos Kerja OT terpisah dari pos
                                shift reguler sehingga karyawan bisa OT di pos
                                berbeda.
                            </>
                        )}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4">
                    {!editingLembur && (
                        <div className="grid gap-2">
                            <div className="flex items-center justify-between">
                                <Label>Pilih Karyawan OT</Label>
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
                                        wrapperClassName="sm:w-44"
                                        value={deptFilter}
                                        onChange={(e) =>
                                            setDeptFilter(e.target.value)
                                        }
                                        aria-label="Filter departemen karyawan OT"
                                    >
                                        <option value="">
                                            Semua departemen
                                        </option>
                                        {departemens.map((d) => (
                                            <option key={d.id} value={d.id}>
                                                {d.nama_departemen}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                )}
                            </div>
                            <div className="max-h-48 divide-y overflow-y-auto rounded-md border">
                                {karyawanTersaring.length === 0 && (
                                    <p className="p-3 text-sm text-muted-foreground">
                                        Tidak ada karyawan yang cocok.
                                    </p>
                                )}
                                {karyawanTersaring.map((k) => {
                                    const dept = departemenById.get(
                                        k.departemen_id,
                                    );
                                    const jadwalReguler =
                                        jadwalHariIniByKaryawan.get(k.id);
                                    const otSudahAda =
                                        lemburHariIniByKaryawan.get(k.id) ?? [];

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
                                            <div className="flex shrink-0 flex-col items-end gap-0.5 text-[10px]">
                                                {jadwalReguler && (
                                                    <span className="rounded bg-muted px-1.5 py-0.5 text-muted-foreground">
                                                        Reg:{' '}
                                                        {jadwalReguler.shift
                                                            ?.nama_shift ?? ''}
                                                        {jadwalReguler.pos_kerja
                                                            ? ` · ${jadwalReguler.pos_kerja.nama_pos}`
                                                            : ''}
                                                    </span>
                                                )}
                                                {otSudahAda.length > 0 && (
                                                    <span className="rounded bg-orange-100 px-1.5 py-0.5 font-medium text-orange-800 dark:bg-orange-950 dark:text-orange-300">
                                                        Sudah OT (
                                                        {formatPoinTul(
                                                            hitungTul(
                                                                otSudahAda.reduce(
                                                                    (s, l) =>
                                                                        s +
                                                                        Number(
                                                                            l.jam_lembur,
                                                                        ),
                                                                    0,
                                                                ),
                                                                previewTanggal,
                                                                hariLiburDates,
                                                            ).poinTul,
                                                        )}
                                                        )
                                                    </span>
                                                )}
                                            </div>
                                        </label>
                                    );
                                })}
                            </div>
                            <InputError message={errors.karyawan_ids} />
                        </div>
                    )}

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="ot_shift_id">Shift OT</Label>
                            <NativeSelect
                                id="ot_shift_id"
                                value={data.shift_id}
                                onChange={(e) =>
                                    setData('shift_id', e.target.value)
                                }
                            >
                                {shifts.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.nama_shift} (
                                        {formatJamShift(s, previewTanggal)}
                                        {isJamJumatAktif(s, previewTanggal)
                                            ? " · Jum'at"
                                            : ''}
                                        )
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.shift_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="ot_pos_kerja_id">
                                Pos Kerja Tempat OT
                            </Label>
                            <NativeSelect
                                id="ot_pos_kerja_id"
                                value={data.pos_kerja_id}
                                onChange={(e) =>
                                    setData('pos_kerja_id', e.target.value)
                                }
                            >
                                <option value="">Belum ditentukan pos</option>
                                {posKerjas.map((pos) => (
                                    <option key={pos.id} value={pos.id}>
                                        {pos.nama_pos}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.pos_kerja_id} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="ot_jam_lembur">
                            Nilai OT (TUL / Jam &amp; Menit)
                        </Label>
                        <LemburStepper
                            id="ot_jam_lembur"
                            value={data.jam_lembur}
                            onChange={(val) => setData('jam_lembur', val)}
                            tanggal={previewTanggal}
                            hariLiburDates={hariLiburDates}
                            jamOtLainHariIni={previewOtLainHariIni}
                        />
                        <LemburTulPreview
                            jamLembur={data.jam_lembur}
                            tanggal={previewTanggal}
                            shift={selectedShift}
                            hariLiburDates={hariLiburDates}
                            jamKerjaMingguLain={previewMingguLain}
                            jamOtLainHariIni={previewOtLainHariIni}
                        />
                        <InputError message={errors.jam_lembur} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="ot_catatan">
                            Catatan OT (opsional)
                        </Label>
                        <Input
                            id="ot_catatan"
                            placeholder="Mis. Bantu line BYW, kejar shipment, dll."
                            value={data.catatan}
                            onChange={(e) => setData('catatan', e.target.value)}
                        />
                        <InputError message={errors.catatan} />
                    </div>

                    <DialogFooter className="flex-col-reverse gap-2 sm:flex-row sm:justify-between">
                        {editingLembur ? (
                            <Button
                                type="button"
                                variant="destructive"
                                size="sm"
                                onClick={hapus}
                            >
                                Hapus OT
                            </Button>
                        ) : (
                            <span />
                        )}
                        <div className="flex justify-end gap-2">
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
                                    processing ||
                                    (!editingLembur &&
                                        data.karyawan_ids.length === 0) ||
                                    !data.jam_lembur ||
                                    Number(data.jam_lembur) <= 0
                                }
                            >
                                {editingLembur
                                    ? 'Simpan OT'
                                    : `Simpan OT (${data.karyawan_ids.length})`}
                            </Button>
                        </div>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
