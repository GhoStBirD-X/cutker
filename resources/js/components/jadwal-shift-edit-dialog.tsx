import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import JadwalShiftController from '@/actions/App/Http/Controllers/JadwalShift/JadwalShiftController';
import { konfirmasi } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { LemburStepper } from '@/components/lembur-stepper';
import { LemburTulPreview } from '@/components/lembur-tul-preview';
import { Button } from '@/components/ui/button';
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
import { formatJamShift, isHariLibur, isJamJumatAktif } from '@/lib/lembur';
import type { JadwalShift, PosKerja, Shift } from '@/types';

const SIMBOL_PRESETS = [
    { simbol: '*', label: '* (Senior)' },
    { simbol: '★', label: '★ (Leader/Pic)' },
    { simbol: '(trainee)', label: '(trainee)' },
    { simbol: '(2/2DP)', label: '(2/2DP)' },
    { simbol: '(3/2DP)', label: '(3/2DP)' },
];

type Props = {
    jadwal: JadwalShift | null;
    onOpenChange: (open: boolean) => void;
    shifts: Shift[];
    posKerjas: PosKerja[];
    tanggalLabel: string;
    hariLiburDates?: ReadonlySet<string> | readonly string[];
    jamKerjaMingguLain?: number;
};

export function JadwalShiftEditDialog({
    jadwal,
    onOpenChange,
    shifts,
    posKerjas,
    tanggalLabel,
    hariLiburDates,
    jamKerjaMingguLain = 0,
}: Props) {
    const open = jadwal !== null;

    const { data, setData, patch, processing, errors, clearErrors } = useForm({
        shift_id: jadwal ? String(jadwal.shift_id) : '',
        pos_kerja_id: jadwal?.pos_kerja_id ? String(jadwal.pos_kerja_id) : '',
        jam_lembur: jadwal?.jam_lembur ?? '',
        catatan_lembur: jadwal?.catatan_lembur ?? '',
        simbol: jadwal?.karyawan?.simbol ?? '',
    });

    const [lastJadwalId, setLastJadwalId] = useState<number | null>(null);

    if (jadwal && jadwal.id !== lastJadwalId) {
        setLastJadwalId(jadwal.id);
        clearErrors();
        setData({
            shift_id: String(jadwal.shift_id),
            pos_kerja_id: jadwal.pos_kerja_id
                ? String(jadwal.pos_kerja_id)
                : '',
            jam_lembur: jadwal.jam_lembur ?? '',
            catatan_lembur: jadwal.catatan_lembur ?? '',
            simbol: jadwal.karyawan?.simbol ?? '',
        });
    }

    const handleOpenChange = (nextOpen: boolean) => {
        if (!nextOpen) {
            setLastJadwalId(null);
        }

        onOpenChange(nextOpen);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (!jadwal) {
            return;
        }

        patch(JadwalShiftController.update.url(jadwal.id), {
            preserveScroll: true,
            onSuccess: () => handleOpenChange(false),
        });
    };

    const hapus = async () => {
        if (!jadwal) {
            return;
        }

        const labelKaryawan = jadwal.karyawan?.nip
            ? `${jadwal.karyawan.nama} (${jadwal.karyawan.nip})`
            : jadwal.karyawan?.nama;

        if (
            await konfirmasi({
                title: `Hapus jadwal shift ${labelKaryawan}?`,
                description: `Jadwal pada ${tanggalLabel} akan dihapus.`,
                confirmText: 'Hapus',
                destructive: true,
            })
        ) {
            router.delete(JadwalShiftController.destroy.url(jadwal.id), {
                preserveScroll: true,
                onSuccess: () => handleOpenChange(false),
            });
        }
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        Edit Jadwal &middot; {jadwal?.karyawan?.nama}
                    </DialogTitle>
                    <DialogDescription>
                        {jadwal?.karyawan?.nip
                            ? `NPK ${jadwal.karyawan.nip} · `
                            : ''}
                        {tanggalLabel}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="edit_shift_id">Shift</Label>
                        <NativeSelect
                            id="edit_shift_id"
                            value={data.shift_id}
                            onChange={(e) =>
                                setData('shift_id', e.target.value)
                            }
                        >
                            {shifts.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.nama_shift} (
                                    {formatJamShift(s, jadwal?.tanggal)}
                                    {isJamJumatAktif(s, jadwal?.tanggal)
                                        ? " · Jum'at"
                                        : ''}
                                    )
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={errors.shift_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="edit_pos_kerja_id">Pos Kerja</Label>
                        <NativeSelect
                            id="edit_pos_kerja_id"
                            value={data.pos_kerja_id}
                            onChange={(e) =>
                                setData('pos_kerja_id', e.target.value)
                            }
                        >
                            <option value="">Belum ditentukan</option>
                            {posKerjas.map((pos) => (
                                <option key={pos.id} value={pos.id}>
                                    {pos.nama_pos}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={errors.pos_kerja_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="edit_simbol">
                            Simbol / Tanda Pengenal Karyawan
                        </Label>
                        <Input
                            id="edit_simbol"
                            placeholder="Mis. * (Senior), ★, (trainee), (2/2DP)"
                            maxLength={30}
                            value={data.simbol}
                            onChange={(e) => setData('simbol', e.target.value)}
                        />
                        <div className="flex flex-wrap gap-1">
                            {SIMBOL_PRESETS.map((preset) => (
                                <Button
                                    key={preset.simbol}
                                    type="button"
                                    size="sm"
                                    variant={
                                        data.simbol === preset.simbol
                                            ? 'default'
                                            : 'outline'
                                    }
                                    className="h-6 px-2 text-[11px]"
                                    onClick={() =>
                                        setData('simbol', preset.simbol)
                                    }
                                >
                                    {preset.label}
                                </Button>
                            ))}
                            {data.simbol !== '' && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    className="h-6 px-2 text-[11px] text-muted-foreground"
                                    onClick={() => setData('simbol', '')}
                                >
                                    Kosongkan
                                </Button>
                            )}
                        </div>
                        <p className="text-[11px] text-muted-foreground">
                            Simbol tersimpan di profil karyawan dan tampil
                            otomatis di semua jadwal &amp; cetakan.
                        </p>
                        <InputError message={errors.simbol} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="edit_jam_lembur">
                            {jadwal &&
                            isHariLibur(jadwal.tanggal, hariLiburDates)
                                ? 'Tambahan Lembur di Atas 8 Jam (jam, opsional)'
                                : 'Durasi Lembur (jam)'}
                        </Label>
                        <LemburStepper
                            id="edit_jam_lembur"
                            value={data.jam_lembur}
                            onChange={(val) => setData('jam_lembur', val)}
                        />
                        {jadwal && (
                            <LemburTulPreview
                                jamLembur={data.jam_lembur}
                                tanggal={jadwal.tanggal}
                                shift={
                                    shifts.find(
                                        (s) => String(s.id) === data.shift_id,
                                    ) ?? jadwal.shift
                                }
                                hariLiburDates={hariLiburDates}
                                jamKerjaMingguLain={jamKerjaMingguLain}
                            />
                        )}
                        <InputError message={errors.jam_lembur} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="edit_catatan_lembur">
                            Catatan Lembur (opsional)
                        </Label>
                        <Input
                            id="edit_catatan_lembur"
                            placeholder="Opsional"
                            value={data.catatan_lembur}
                            onChange={(e) =>
                                setData('catatan_lembur', e.target.value)
                            }
                        />
                        <InputError message={errors.catatan_lembur} />
                    </div>

                    <DialogFooter className="flex-col-reverse gap-2 sm:flex-row sm:justify-between">
                        <Button
                            type="button"
                            variant="destructive"
                            size="sm"
                            onClick={hapus}
                        >
                            Hapus Jadwal
                        </Button>
                        <div className="flex justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => handleOpenChange(false)}
                            >
                                Batal
                            </Button>
                            <Button type="submit" disabled={processing}>
                                Simpan
                            </Button>
                        </div>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
