import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import PosKerjaController from '@/actions/App/Http/Controllers/Master/PosKerjaController';
import { konfirmasi } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { MasterNav } from '@/components/master-nav';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import { index as posKerjaIndex } from '@/routes/master/pos-kerja';
import type { Auth, Paginated, PosKerja } from '@/types';

type PageProps = {
    auth: Auth;
    posKerjas: Paginated<PosKerja>;
    filters: { search: string };
};

export default function MasterPosKerja() {
    const { auth, posKerjas, filters } = usePage<PageProps>().props;
    const isHrdAdmin =
        auth.roles.includes('hrd') || auth.roles.includes('admin');
    const [editing, setEditing] = useState<PosKerja | null>(null);
    const [search, setSearch] = useState(filters.search ?? '');

    const { data, setData, post, put, processing, errors, reset } = useForm({
        nama_pos: '',
        keterangan: '',
        urutan: '',
    });

    const startEdit = (posKerja: PosKerja) => {
        setEditing(posKerja);
        setData({
            nama_pos: posKerja.nama_pos,
            keterangan: posKerja.keterangan ?? '',
            urutan: posKerja.urutan != null ? String(posKerja.urutan) : '',
        });
    };

    const cancelEdit = () => {
        setEditing(null);
        reset();
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (editing) {
            put(PosKerjaController.update.url(editing.id), {
                onSuccess: () => cancelEdit(),
            });
        } else {
            post(PosKerjaController.store.url(), {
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
            router.delete(PosKerjaController.destroy.url(posKerja.id));
        }
    };

    const runSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(posKerjaIndex.url(), { search }, { preserveState: true });
    };

    return (
        <>
            <Head title="Master Pos Kerja" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="text-xl font-semibold">Master Pos Kerja</h1>

                {isHrdAdmin && <MasterNav />}

                <Card className="max-w-3xl">
                    <CardContent>
                        <form
                            onSubmit={submit}
                            className="grid grid-cols-1 items-end gap-3 sm:grid-cols-[1fr_1fr_96px_auto]"
                        >
                            <div className="grid gap-2">
                                <Label htmlFor="nama_pos">Nama Pos Kerja</Label>
                                <Input
                                    id="nama_pos"
                                    placeholder="Mis. Machining CG line BYW, Cleaning CG 2DP, QC/PATROL"
                                    value={data.nama_pos}
                                    onChange={(e) =>
                                        setData('nama_pos', e.target.value)
                                    }
                                />
                                <InputError message={errors.nama_pos} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="keterangan">
                                    Keterangan (opsional)
                                </Label>
                                <Input
                                    id="keterangan"
                                    placeholder="Lokasi / deskripsi singkat"
                                    value={data.keterangan}
                                    onChange={(e) =>
                                        setData('keterangan', e.target.value)
                                    }
                                />
                                <InputError message={errors.keterangan} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="urutan">Urutan</Label>
                                <Input
                                    id="urutan"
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
                            <div className="flex gap-2">
                                <Button type="submit" disabled={processing}>
                                    {editing ? 'Simpan' : 'Tambah'}
                                </Button>
                                {editing && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={cancelEdit}
                                    >
                                        Batal
                                    </Button>
                                )}
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <form onSubmit={runSearch} className="max-w-sm">
                    <Input
                        placeholder="Cari pos kerja..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                </form>

                <Card className="gap-0 overflow-hidden py-0">
                    <CardContent className="divide-y p-0">
                        {posKerjas.data.length === 0 && (
                            <p className="p-4 text-sm text-muted-foreground">
                                Belum ada pos kerja.
                            </p>
                        )}
                        {posKerjas.data.map((posKerja) => (
                            <div
                                key={posKerja.id}
                                className="flex flex-col gap-3 p-4 text-sm sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div>
                                    <div className="flex items-center gap-2 font-medium">
                                        {posKerja.urutan != null && (
                                            <span className="rounded bg-muted px-1.5 py-0.5 font-mono text-xs text-muted-foreground">
                                                #{posKerja.urutan}
                                            </span>
                                        )}
                                        {posKerja.nama_pos}
                                    </div>
                                    <div className="text-muted-foreground">
                                        {posKerja.keterangan
                                            ? `${posKerja.keterangan} · `
                                            : ''}
                                        {posKerja.jadwal_shifts_count ?? 0}{' '}
                                        jadwal
                                    </div>
                                </div>
                                <div className="flex shrink-0 flex-wrap gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => startEdit(posKerja)}
                                    >
                                        Edit
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                        onClick={() => destroy(posKerja)}
                                    >
                                        Hapus
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <Pagination
                    links={posKerjas.links}
                    perPage={posKerjas.per_page}
                />
            </div>
        </>
    );
}

MasterPosKerja.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Master Pos Kerja', href: posKerjaIndex() },
    ],
};
