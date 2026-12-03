import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import PosKerjaController from '@/actions/App/Http/Controllers/Master/PosKerjaController';
import { konfirmasi } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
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
import type { PosKerja } from '@/types';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    posKerjas: PosKerja[];
};

export function PosKerjaManageDialog({ open, onOpenChange, posKerjas }: Props) {
    const [editing, setEditing] = useState<PosKerja | null>(null);

    const { data, setData, post, put, processing, errors, reset, clearErrors } =
        useForm({
            nama_pos: '',
            keterangan: '',
        });

    const startEdit = (posKerja: PosKerja) => {
        setEditing(posKerja);
        clearErrors();
        setData({
            nama_pos: posKerja.nama_pos,
            keterangan: posKerja.keterangan ?? '',
        });
    };

    const cancelEdit = () => {
        setEditing(null);
        clearErrors();
        reset();
    };

    const handleOpenChange = (nextOpen: boolean) => {
        if (!nextOpen) {
            cancelEdit();
        }

        onOpenChange(nextOpen);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (editing) {
            put(PosKerjaController.update.url(editing.id), {
                preserveScroll: true,
                onSuccess: () => cancelEdit(),
            });
        } else {
            post(PosKerjaController.store.url(), {
                preserveScroll: true,
                onSuccess: () => reset(),
            });
        }
    };

    const destroy = async (posKerja: PosKerja) => {
        if (
            await konfirmasi({
                title: `Hapus pos kerja "${posKerja.nama_pos}"?`,
                description: 'Data yang dihapus tidak bisa dikembalikan.',
                confirmText: 'Hapus',
                destructive: true,
            })
        ) {
            router.delete(PosKerjaController.destroy.url(posKerja.id), {
                preserveScroll: true,
                onSuccess: () => {
                    if (editing?.id === posKerja.id) {
                        cancelEdit();
                    }
                },
            });
        }
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Kelola Pos Kerja</DialogTitle>
                    <DialogDescription>
                        Tambahkan atau ubah daftar pos kerja yang bisa
                        dihubungkan ke jadwal shift karyawan.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-3">
                    <div className="grid gap-2">
                        <Label htmlFor="dialog_nama_pos">Nama Pos Kerja</Label>
                        <Input
                            id="dialog_nama_pos"
                            placeholder="Mis. Machining CG line BYW, Cleaning CG 2DP, QC/PATROL"
                            value={data.nama_pos}
                            onChange={(e) =>
                                setData('nama_pos', e.target.value)
                            }
                        />
                        <InputError message={errors.nama_pos} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="dialog_keterangan">
                            Keterangan (opsional)
                        </Label>
                        <Input
                            id="dialog_keterangan"
                            placeholder="Lokasi / deskripsi singkat"
                            value={data.keterangan}
                            onChange={(e) =>
                                setData('keterangan', e.target.value)
                            }
                        />
                        <InputError message={errors.keterangan} />
                    </div>
                    <div className="flex gap-2">
                        <Button type="submit" size="sm" disabled={processing}>
                            {editing ? 'Simpan Perubahan' : 'Tambah Pos Kerja'}
                        </Button>
                        {editing && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={cancelEdit}
                            >
                                Batal
                            </Button>
                        )}
                    </div>
                </form>

                <div className="mt-2 max-h-64 divide-y overflow-y-auto rounded-md border">
                    {posKerjas.length === 0 && (
                        <p className="p-3 text-sm text-muted-foreground">
                            Belum ada pos kerja. Tambahkan pos kerja pertama di
                            atas.
                        </p>
                    )}
                    {posKerjas.map((pos) => (
                        <div
                            key={pos.id}
                            className="flex items-center justify-between gap-2 px-3 py-2 text-sm"
                        >
                            <div className="min-w-0">
                                <div className="truncate font-medium">
                                    {pos.nama_pos}
                                </div>
                                {pos.keterangan && (
                                    <div className="truncate text-xs text-muted-foreground">
                                        {pos.keterangan}
                                    </div>
                                )}
                            </div>
                            <div className="flex shrink-0 gap-1">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() => startEdit(pos)}
                                >
                                    Edit
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    className="text-destructive"
                                    onClick={() => destroy(pos)}
                                >
                                    Hapus
                                </Button>
                            </div>
                        </div>
                    ))}
                </div>
            </DialogContent>
        </Dialog>
    );
}
