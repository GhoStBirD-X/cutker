import { router, useForm } from '@inertiajs/react';
import {
    CheckCircle2,
    GraduationCap,
    Pencil,
    Plus,
    Power,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import PesertaOjtController from '@/actions/App/Http/Controllers/JadwalShift/PesertaOjtController';
import { konfirmasi } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Separator } from '@/components/ui/separator';
import { formatDate } from '@/lib/format';
import type { Departemen, PesertaOjt } from '@/types';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    pesertaOjts: PesertaOjt[];
    departemens: Departemen[];
    selectedDate: string;
};

function formatDateLocal(date: Date): string {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function tambahHari(tanggal: string, jumlahHari: number): string {
    const [tahun, bulan, hari] = tanggal.split('-').map(Number);
    const d = new Date(tahun, bulan - 1, hari);
    d.setDate(d.getDate() + jumlahHari);

    return formatDateLocal(d);
}

export function JadwalShiftOjtDialog({
    open,
    onOpenChange,
    pesertaOjts,
    departemens,
    selectedDate,
}: Props) {
    const [editing, setEditing] = useState<PesertaOjt | null>(null);

    const form = useForm({
        nama: '',
        simbol: '(OJT)',
        departemen_id: '',
        tanggal_mulai: selectedDate,
        tanggal_selesai: tambahHari(selectedDate, 13),
        catatan: '',
    });

    const resetToCreate = (baseDate = selectedDate) => {
        setEditing(null);
        form.clearErrors();
        form.setData({
            nama: '',
            simbol: '(OJT)',
            departemen_id: '',
            tanggal_mulai: baseDate,
            tanggal_selesai: tambahHari(baseDate, 13),
            catatan: '',
        });
    };

    const handleOpenChange = (nextOpen: boolean) => {
        if (nextOpen) {
            resetToCreate(selectedDate);
        }

        onOpenChange(nextOpen);
    };

    const mulaiEdit = (ojt: PesertaOjt) => {
        setEditing(ojt);
        form.clearErrors();
        form.setData({
            nama: ojt.nama,
            simbol: ojt.simbol ?? '',
            departemen_id: ojt.departemen_id ? String(ojt.departemen_id) : '',
            tanggal_mulai: ojt.tanggal_mulai,
            tanggal_selesai: ojt.tanggal_selesai,
            catatan: ojt.catatan ?? '',
        });
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        const payload = {
            ...form.data,
            departemen_id: form.data.departemen_id
                ? Number(form.data.departemen_id)
                : null,
        };

        form.transform(() => payload);

        if (editing) {
            form.patch(PesertaOjtController.update.url(editing.id), {
                preserveScroll: true,
                onSuccess: () => resetToCreate(),
            });
        } else {
            form.post(PesertaOjtController.store.url(), {
                preserveScroll: true,
                onSuccess: () => resetToCreate(),
            });
        }
    };

    const toggleAktif = (ojt: PesertaOjt) => {
        router.patch(
            PesertaOjtController.update.url(ojt.id),
            { aktif: !ojt.aktif },
            { preserveScroll: true },
        );
    };

    const hapus = async (ojt: PesertaOjt) => {
        const ok = await konfirmasi({
            title: `Hapus peserta OJT "${ojt.nama}"?`,
            description:
                'Seluruh jadwal shift milik peserta OJT ini juga akan ikut terhapus. Jika ingin menyimpan riwayat jadwal, gunakan tombol Nonaktifkan saja.',
            confirmText: 'Hapus Permanen',
            destructive: true,
        });

        if (!ok) {
            return;
        }

        router.delete(PesertaOjtController.destroy.url(ojt.id), {
            preserveScroll: true,
            onSuccess: () => {
                if (editing?.id === ojt.id) {
                    resetToCreate();
                }
            },
        });
    };

    const aktifCount = pesertaOjts.filter((o) => o.masih_aktif).length;

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <GraduationCap className="size-4 text-primary" />
                        Peserta OJT (Sementara)
                    </DialogTitle>
                    <DialogDescription>
                        Tambahkan peserta OJT/orientasi untuk dijadwalkan di
                        Jadwal Shift tanpa perlu membuat akun karyawan atau
                        saldo cuti. Otomatis tidak muncul di pilihan jadwal
                        setelah melewati tanggal selesai.
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-5">
                    <form
                        onSubmit={submit}
                        className="space-y-3 rounded-lg border bg-muted/30 p-3.5"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <div className="text-sm font-semibold">
                                {editing
                                    ? `Edit Peserta OJT: ${editing.nama}`
                                    : 'Tambah Peserta OJT Baru'}
                            </div>
                            {editing && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    className="h-7 text-xs"
                                    onClick={() => resetToCreate()}
                                >
                                    Batal Edit
                                </Button>
                            )}
                        </div>

                        <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                            <div className="grid gap-1 sm:col-span-2">
                                <Label htmlFor="ojt_nama" className="text-xs">
                                    Nama Lengkap
                                </Label>
                                <Input
                                    id="ojt_nama"
                                    placeholder="Mis. Andi Pratama"
                                    value={form.data.nama}
                                    onChange={(e) =>
                                        form.setData('nama', e.target.value)
                                    }
                                />
                                <InputError message={form.errors.nama} />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="ojt_simbol" className="text-xs">
                                    Label / Simbol
                                </Label>
                                <Input
                                    id="ojt_simbol"
                                    placeholder="(OJT)"
                                    value={form.data.simbol}
                                    onChange={(e) =>
                                        form.setData('simbol', e.target.value)
                                    }
                                />
                                <InputError message={form.errors.simbol} />
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                            <div className="grid gap-1">
                                <Label htmlFor="ojt_mulai" className="text-xs">
                                    Tanggal Mulai
                                </Label>
                                <Input
                                    id="ojt_mulai"
                                    type="date"
                                    value={form.data.tanggal_mulai}
                                    onChange={(e) =>
                                        form.setData(
                                            'tanggal_mulai',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.tanggal_mulai}
                                />
                            </div>
                            <div className="grid gap-1">
                                <Label
                                    htmlFor="ojt_selesai"
                                    className="text-xs"
                                >
                                    Tanggal Selesai
                                </Label>
                                <Input
                                    id="ojt_selesai"
                                    type="date"
                                    value={form.data.tanggal_selesai}
                                    onChange={(e) =>
                                        form.setData(
                                            'tanggal_selesai',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.tanggal_selesai}
                                />
                            </div>
                            <div className="grid gap-1">
                                <Label
                                    htmlFor="ojt_departemen"
                                    className="text-xs"
                                >
                                    Departemen (opsional)
                                </Label>
                                <NativeSelect
                                    id="ojt_departemen"
                                    value={form.data.departemen_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'departemen_id',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="">Lintas Departemen</option>
                                    {departemens.map((d) => (
                                        <option key={d.id} value={d.id}>
                                            {d.nama_departemen}
                                        </option>
                                    ))}
                                </NativeSelect>
                                <InputError
                                    message={form.errors.departemen_id}
                                />
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                                <span>Durasi cepat:</span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="h-6 px-2 text-[11px]"
                                    onClick={() =>
                                        form.setData(
                                            'tanggal_selesai',
                                            tambahHari(
                                                form.data.tanggal_mulai ||
                                                    selectedDate,
                                                9,
                                            ),
                                        )
                                    }
                                >
                                    10 Hari
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    className="h-6 px-2 text-[11px]"
                                    onClick={() =>
                                        form.setData(
                                            'tanggal_selesai',
                                            tambahHari(
                                                form.data.tanggal_mulai ||
                                                    selectedDate,
                                                13,
                                            ),
                                        )
                                    }
                                >
                                    2 Pekan (14 Hari)
                                </Button>
                            </div>
                            <Button
                                type="submit"
                                size="sm"
                                disabled={
                                    form.processing ||
                                    form.data.nama.trim() === ''
                                }
                                className="gap-1.5"
                            >
                                {editing ? (
                                    <>
                                        <CheckCircle2 className="size-3.5" />
                                        Simpan Perubahan
                                    </>
                                ) : (
                                    <>
                                        <Plus className="size-3.5" />
                                        Tambah OJT
                                    </>
                                )}
                            </Button>
                        </div>
                    </form>

                    <Separator />

                    <div className="space-y-2.5">
                        <div className="flex items-center justify-between">
                            <div className="text-sm font-semibold">
                                Daftar Peserta OJT ({pesertaOjts.length})
                            </div>
                            <Badge variant="secondary" className="text-xs">
                                {aktifCount} aktif
                            </Badge>
                        </div>

                        {pesertaOjts.length === 0 ? (
                            <p className="rounded-md border border-dashed p-4 text-center text-sm text-muted-foreground">
                                Belum ada peserta OJT terdaftar. Tambahkan di
                                form atas agar bisa dipilih saat membuat jadwal
                                shift.
                            </p>
                        ) : (
                            <div className="max-h-64 divide-y overflow-y-auto rounded-md border">
                                {pesertaOjts.map((ojt) => {
                                    const masihAktif = Boolean(ojt.masih_aktif);

                                    return (
                                        <div
                                            key={ojt.id}
                                            className="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5 text-sm"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <span className="font-medium">
                                                        {ojt.nama}
                                                    </span>
                                                    {ojt.simbol && (
                                                        <span className="text-xs text-muted-foreground">
                                                            {ojt.simbol}
                                                        </span>
                                                    )}
                                                    {masihAktif ? (
                                                        <Badge
                                                            variant="outline"
                                                            className="h-5 border-teal-300 bg-teal-50 px-1.5 text-[10px] text-teal-800 dark:border-teal-800 dark:bg-teal-950/60 dark:text-teal-300"
                                                        >
                                                            Aktif
                                                        </Badge>
                                                    ) : !ojt.aktif ? (
                                                        <Badge
                                                            variant="secondary"
                                                            className="h-5 px-1.5 text-[10px]"
                                                        >
                                                            Nonaktif
                                                        </Badge>
                                                    ) : (
                                                        <Badge
                                                            variant="outline"
                                                            className="h-5 px-1.5 text-[10px] text-muted-foreground"
                                                        >
                                                            Masa OJT Selesai
                                                        </Badge>
                                                    )}
                                                </div>
                                                <div className="mt-0.5 text-xs text-muted-foreground">
                                                    {formatDate(
                                                        ojt.tanggal_mulai,
                                                    )}{' '}
                                                    &ndash;{' '}
                                                    {formatDate(
                                                        ojt.tanggal_selesai,
                                                    )}
                                                    {ojt.departemen &&
                                                        ` · ${ojt.departemen.nama_departemen}`}
                                                </div>
                                            </div>
                                            <div className="flex shrink-0 items-center gap-1">
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    className="size-7 text-muted-foreground hover:text-foreground"
                                                    title="Edit peserta OJT"
                                                    onClick={() =>
                                                        mulaiEdit(ojt)
                                                    }
                                                >
                                                    <Pencil className="size-3.5" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    className="size-7 text-muted-foreground hover:text-foreground"
                                                    title={
                                                        ojt.aktif
                                                            ? 'Nonaktifkan (riwayat jadwal tetap ada)'
                                                            : 'Aktifkan kembali'
                                                    }
                                                    onClick={() =>
                                                        toggleAktif(ojt)
                                                    }
                                                >
                                                    <Power className="size-3.5" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    className="size-7 text-muted-foreground hover:text-destructive"
                                                    title="Hapus peserta OJT"
                                                    onClick={() => hapus(ojt)}
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}
