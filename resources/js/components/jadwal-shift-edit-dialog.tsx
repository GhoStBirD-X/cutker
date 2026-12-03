import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import JadwalShiftController from '@/actions/App/Http/Controllers/JadwalShift/JadwalShiftController';
import { konfirmasi } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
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
import type { JadwalShift, PosKerja, Shift } from '@/types';

type Props = {
    jadwal: JadwalShift | null;
    onOpenChange: (open: boolean) => void;
    shifts: Shift[];
    posKerjas: PosKerja[];
    tanggalLabel: string;
};

export function JadwalShiftEditDialog({
    jadwal,
    onOpenChange,
    shifts,
    posKerjas,
    tanggalLabel,
}: Props) {
    const open = jadwal !== null;

    const { data, setData, patch, processing, errors, clearErrors } = useForm({
        shift_id: jadwal ? String(jadwal.shift_id) : '',
        pos_kerja_id: jadwal?.pos_kerja_id ? String(jadwal.pos_kerja_id) : '',
        jam_lembur: jadwal?.jam_lembur ?? '',
        catatan_lembur: jadwal?.catatan_lembur ?? '',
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
                                    {s.nama_shift} ({s.jam_mulai}-
                                    {s.jam_selesai})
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

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-[120px_1fr]">
                        <div className="grid gap-2">
                            <Label htmlFor="edit_jam_lembur">Jam Lembur</Label>
                            <Input
                                id="edit_jam_lembur"
                                type="number"
                                step="0.5"
                                min={0}
                                max={12}
                                placeholder="0"
                                value={data.jam_lembur}
                                onChange={(e) =>
                                    setData('jam_lembur', e.target.value)
                                }
                            />
                            <InputError message={errors.jam_lembur} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="edit_catatan_lembur">
                                Catatan Lembur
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
