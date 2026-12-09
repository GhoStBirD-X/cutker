import { router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, GripVertical } from 'lucide-react';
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
import { cn } from '@/lib/utils';
import type { PosKerja } from '@/types';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    posKerjas: PosKerja[];
};

export function PosKerjaManageDialog({ open, onOpenChange, posKerjas }: Props) {
    const [editing, setEditing] = useState<PosKerja | null>(null);
    const [reordering, setReordering] = useState(false);
    const [draggedId, setDraggedId] = useState<number | null>(null);
    const [dragOverId, setDragOverId] = useState<number | null>(null);

    const { data, setData, post, put, processing, errors, reset, clearErrors } =
        useForm({
            nama_pos: '',
            keterangan: '',
            urutan: '',
        });

    const startEdit = (posKerja: PosKerja) => {
        setEditing(posKerja);
        clearErrors();
        setData({
            nama_pos: posKerja.nama_pos,
            keterangan: posKerja.keterangan ?? '',
            urutan: posKerja.urutan != null ? String(posKerja.urutan) : '',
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
            setDraggedId(null);
            setDragOverId(null);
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

    const simpanUrutan = (ids: number[]) => {
        setReordering(true);
        router.post(
            PosKerjaController.reorder.url(),
            { ids },
            {
                preserveScroll: true,
                onFinish: () => setReordering(false),
            },
        );
    };

    const geserUrutan = (index: number, arah: -1 | 1) => {
        const targetIndex = index + arah;

        if (targetIndex < 0 || targetIndex >= posKerjas.length || reordering) {
            return;
        }

        const nextIds = posKerjas.map((p) => p.id);
        const [moved] = nextIds.splice(index, 1);
        nextIds.splice(targetIndex, 0, moved);
        simpanUrutan(nextIds);
    };

    const dropPadaPos = (targetId: number) => {
        const sourceId = draggedId;
        setDraggedId(null);
        setDragOverId(null);

        if (sourceId === null || sourceId === targetId || reordering) {
            return;
        }

        const nextIds = posKerjas.map((p) => p.id);
        const fromIdx = nextIds.indexOf(sourceId);
        const toIdx = nextIds.indexOf(targetId);

        if (fromIdx === -1 || toIdx === -1) {
            return;
        }

        const [moved] = nextIds.splice(fromIdx, 1);
        nextIds.splice(toIdx, 0, moved);
        simpanUrutan(nextIds);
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
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Kelola &amp; Urutkan Pos Kerja</DialogTitle>
                    <DialogDescription>
                        Tambah, ubah, atau tarik/klik panah naik-turun untuk
                        mengatur urutan pos kerja di matriks &amp; cetakan.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-3">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_92px]">
                        <div className="grid gap-2">
                            <Label htmlFor="dialog_nama_pos">
                                Nama Pos Kerja
                            </Label>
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
                            <Label htmlFor="dialog_urutan">Urutan</Label>
                            <Input
                                id="dialog_urutan"
                                type="number"
                                min={0}
                                max={9999}
                                placeholder="Auto"
                                value={data.urutan}
                                onChange={(e) =>
                                    setData('urutan', e.target.value)
                                }
                            />
                            <InputError message={errors.urutan} />
                        </div>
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

                <div className="mt-2 max-h-72 divide-y overflow-y-auto rounded-md border">
                    {posKerjas.length === 0 && (
                        <p className="p-3 text-sm text-muted-foreground">
                            Belum ada pos kerja. Tambahkan pos kerja pertama di
                            atas.
                        </p>
                    )}
                    {posKerjas.map((pos, idx) => (
                        <div
                            key={pos.id}
                            draggable={!reordering}
                            onDragStart={() => setDraggedId(pos.id)}
                            onDragOver={(e) => {
                                e.preventDefault();

                                if (dragOverId !== pos.id) {
                                    setDragOverId(pos.id);
                                }
                            }}
                            onDragLeave={() => {
                                if (dragOverId === pos.id) {
                                    setDragOverId(null);
                                }
                            }}
                            onDrop={(e) => {
                                e.preventDefault();
                                dropPadaPos(pos.id);
                            }}
                            onDragEnd={() => {
                                setDraggedId(null);
                                setDragOverId(null);
                            }}
                            className={cn(
                                'flex items-center justify-between gap-2 px-3 py-2 text-sm transition-colors',
                                draggedId === pos.id && 'opacity-40',
                                dragOverId === pos.id &&
                                    draggedId !== pos.id &&
                                    'bg-primary/10 ring-1 ring-primary ring-inset',
                            )}
                        >
                            <div className="flex min-w-0 items-center gap-2">
                                <GripVertical className="size-4 shrink-0 cursor-grab text-muted-foreground/60 active:cursor-grabbing" />
                                <span className="shrink-0 rounded bg-muted px-1.5 py-0.5 font-mono text-[11px] text-muted-foreground">
                                    #{idx + 1}
                                </span>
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
                            </div>
                            <div className="flex shrink-0 items-center gap-0.5">
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    className="size-7"
                                    disabled={idx === 0 || reordering}
                                    onClick={() => geserUrutan(idx, -1)}
                                    aria-label={`Naikkan ${pos.nama_pos}`}
                                    title="Naikkan urutan"
                                >
                                    <ArrowUp className="size-3.5" />
                                </Button>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    className="size-7"
                                    disabled={
                                        idx === posKerjas.length - 1 ||
                                        reordering
                                    }
                                    onClick={() => geserUrutan(idx, 1)}
                                    aria-label={`Turunkan ${pos.nama_pos}`}
                                    title="Turunkan urutan"
                                >
                                    <ArrowDown className="size-3.5" />
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    className="h-7 px-2 text-xs"
                                    onClick={() => startEdit(pos)}
                                >
                                    Edit
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    className="h-7 px-2 text-xs text-destructive"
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
