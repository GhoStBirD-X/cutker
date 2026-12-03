import { router, useForm } from '@inertiajs/react';
import { Clock, Plus } from 'lucide-react';
import { useState } from 'react';
import JadwalShiftController from '@/actions/App/Http/Controllers/JadwalShift/JadwalShiftController';
import { konfirmasi } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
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
import {
    formatDurasiLembur,
    formatJamShift,
    isHariLibur,
    isJamJumatAktif,
} from '@/lib/lembur';
import type { JadwalShift, Lembur, PosKerja, Shift } from '@/types';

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
    lemburKaryawanHariIni?: Lembur[];
    onTambahOtUntukKaryawan?: (jadwal: JadwalShift) => void;
    onEditLembur?: (lembur: Lembur) => void;
};

export function JadwalShiftEditDialog({
    jadwal,
    onOpenChange,
    shifts,
    posKerjas,
    tanggalLabel,
    hariLiburDates,
    lemburKaryawanHariIni = [],
    onTambahOtUntukKaryawan,
    onEditLembur,
}: Props) {
    const open = jadwal !== null;

    const { data, setData, patch, processing, errors, clearErrors } = useForm({
        shift_id: jadwal ? String(jadwal.shift_id) : '',
        pos_kerja_id: jadwal?.pos_kerja_id ? String(jadwal.pos_kerja_id) : '',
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

    const liburHariIni = jadwal
        ? isHariLibur(jadwal.tanggal, hariLiburDates)
        : false;

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        Edit Jadwal Shift &middot; {jadwal?.karyawan?.nama}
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
                        <Label htmlFor="edit_shift_id">Shift Reguler</Label>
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
                        <Label htmlFor="edit_pos_kerja_id">
                            Pos Kerja Reguler
                        </Label>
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

                    {jadwal && (
                        <div className="space-y-2 rounded-md border bg-muted/30 p-3">
                            <div className="flex items-center justify-between gap-2">
                                <span className="flex items-center gap-1.5 text-xs font-semibold">
                                    <Clock className="size-3.5 text-orange-600" />
                                    Penugasan OT Terpisah
                                </span>
                                {onTambahOtUntukKaryawan && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        className="h-7 gap-1 px-2 text-xs"
                                        onClick={() => {
                                            const target = jadwal;
                                            handleOpenChange(false);
                                            onTambahOtUntukKaryawan(target);
                                        }}
                                    >
                                        <Plus className="size-3" />
                                        Tambah OT
                                    </Button>
                                )}
                            </div>
                            {liburHariIni && (
                                <p className="text-[11px] text-orange-800 dark:text-orange-300">
                                    Sabtu/Minggu/Tanggal Merah otomatis
                                    terhitung 1 shift penuh (8 jam = 17 TUL).
                                    Tambah OT di atas hanya bila ada lembur
                                    tambahan.
                                </p>
                            )}
                            {lemburKaryawanHariIni.length === 0 ? (
                                <p className="text-[11px] text-muted-foreground">
                                    Belum ada penugasan OT terpisah pada tanggal
                                    ini. Klik &ldquo;Tambah OT&rdquo; untuk
                                    menempatkan di pos OT mana pun.
                                </p>
                            ) : (
                                <div className="space-y-1">
                                    {lemburKaryawanHariIni.map((l) => (
                                        <div
                                            key={l.id}
                                            className="flex items-center justify-between gap-2 rounded border border-orange-200 bg-orange-50/70 px-2 py-1 text-xs dark:border-orange-900 dark:bg-orange-950/40"
                                        >
                                            <div className="min-w-0 truncate">
                                                <Badge
                                                    variant="outline"
                                                    className="mr-1.5 h-4 border-orange-300 bg-orange-100 px-1 text-[10px] text-orange-900 dark:border-orange-800 dark:bg-orange-950 dark:text-orange-300"
                                                >
                                                    OT{' '}
                                                    {formatDurasiLembur(
                                                        l.jam_lembur,
                                                        true,
                                                    )}
                                                </Badge>
                                                <span className="font-medium">
                                                    {l.pos_kerja?.nama_pos ??
                                                        'Belum ditentukan pos'}
                                                </span>
                                                {l.shift && (
                                                    <span className="ml-1 text-muted-foreground">
                                                        ({l.shift.nama_shift})
                                                    </span>
                                                )}
                                            </div>
                                            {onEditLembur && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    className="h-6 px-2 text-[11px]"
                                                    onClick={() => {
                                                        handleOpenChange(false);
                                                        onEditLembur(l);
                                                    }}
                                                >
                                                    Ubah
                                                </Button>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}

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
