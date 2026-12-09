import { router, useForm } from '@inertiajs/react';
import { CalendarPlus, Copy, RotateCw, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import TemplateJadwalShiftController from '@/actions/App/Http/Controllers/JadwalShift/TemplateJadwalShiftController';
import { konfirmasi } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import type { Shift, TemplateJadwalShift } from '@/types';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    templates: TemplateJadwalShift[];
    shifts: Shift[];
    selectedDate: string;
    tanggalLabel: string;
    jumlahJadwalHariIni: number;
    departemenId: number | null;
    onApplied?: (tanggalMulai: string) => void;
};

function formatDateLocal(date: Date): string {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function rentangSeninJumat(
    tanggal: string,
    mingguOffset: number,
): { mulai: string; selesai: string } {
    const [tahun, bulan, hari] = tanggal.split('-').map(Number);
    const d = new Date(tahun, bulan - 1, hari);
    const day = d.getDay();
    const diffToMonday = day === 0 ? -6 : 1 - day;
    const senin = new Date(d);
    senin.setDate(d.getDate() + diffToMonday + mingguOffset * 7);
    const jumat = new Date(senin);
    jumat.setDate(senin.getDate() + 4);

    return {
        mulai: formatDateLocal(senin),
        selesai: formatDateLocal(jumat),
    };
}

const ROTASI_TUKAR_1_3_PILIH_2 = 'tukar_1_3_pilih_2';

function labelRotasiShift(shifts: Shift[], rotasi: number): string {
    if (rotasi === 0) {
        return 'Sama persis seperti template (tanpa rotasi)';
    }

    if (shifts.length < 2) {
        return `Geser +${rotasi} shift`;
    }

    const contoh = shifts
        .map(
            (s, i) =>
                `${s.nama_shift} → ${shifts[(i + rotasi) % shifts.length].nama_shift}`,
        )
        .join(', ');

    return `Geser +${rotasi} shift (${contoh})`;
}

function labelRotasiTukar13Pilih2(shifts: Shift[]): string {
    if (shifts.length < 3) {
        return 'Tukar Shift 1 ↔ 3 (opsional pilih Shift 2)';
    }

    return `Tukar ${shifts[0].nama_shift} ↔ ${shifts[2].nama_shift} (opsional pilih orang ke ${shifts[1].nama_shift})`;
}

export function JadwalShiftTemplateDialog({
    open,
    onOpenChange,
    templates,
    shifts,
    selectedDate,
    tanggalLabel,
    jumlahJadwalHariIni,
    departemenId,
    onApplied,
}: Props) {
    const [selectedTemplateId, setSelectedTemplateId] = useState<number | null>(
        null,
    );
    const [cariShift1, setCariShift1] = useState('');

    const saveForm = useForm({
        nama: '',
        keterangan: '',
        tanggal: selectedDate,
        departemen_id: departemenId ? String(departemenId) : '',
    });

    const applyForm = useForm({
        tanggal_mulai: selectedDate,
        tanggal_selesai: selectedDate,
        rotasi_shift: '0',
        shift_2_item_ids: [] as number[],
    });

    const handleOpenChange = (nextOpen: boolean) => {
        if (nextOpen) {
            saveForm.clearErrors();
            saveForm.setData({
                nama: '',
                keterangan: '',
                tanggal: selectedDate,
                departemen_id: departemenId ? String(departemenId) : '',
            });

            const mingguDepan = rentangSeninJumat(selectedDate, 1);
            applyForm.clearErrors();
            applyForm.setData({
                tanggal_mulai: mingguDepan.mulai,
                tanggal_selesai: mingguDepan.selesai,
                rotasi_shift: '0',
                shift_2_item_ids: [],
            });
            setSelectedTemplateId(templates[0]?.id ?? null);
            setCariShift1('');
        }

        onOpenChange(nextOpen);
    };

    const submitSave = (e: React.FormEvent) => {
        e.preventDefault();

        saveForm.transform((formData) => ({
            ...formData,
            tanggal: selectedDate,
            departemen_id: departemenId ?? null,
        }));

        saveForm.post(TemplateJadwalShiftController.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                saveForm.reset('nama', 'keterangan');
            },
        });
    };

    const activeTemplate =
        templates.find((t) => t.id === selectedTemplateId) ??
        templates[0] ??
        null;

    const shift1Id = shifts[0]?.id ?? null;

    const kandidatShift1 = useMemo(() => {
        if (!activeTemplate?.items || shift1Id === null) {
            return [];
        }

        const kata = cariShift1.trim().toLowerCase();

        return activeTemplate.items
            .filter((item) => item.shift_id === shift1Id)
            .map((item) => {
                const nama =
                    item.karyawan?.nama ?? item.peserta_ojt?.nama ?? 'Peserta';
                const simbol =
                    item.karyawan?.simbol ?? item.peserta_ojt?.simbol ?? null;
                const isOjt = item.peserta_ojt_id !== null;
                const posNama = item.pos_kerja?.nama_pos ?? null;

                return {
                    id: item.id,
                    nama,
                    simbol,
                    nip: item.karyawan?.nip ?? null,
                    isOjt,
                    posNama,
                };
            })
            .filter(
                (k) =>
                    kata === '' ||
                    k.nama.toLowerCase().includes(kata) ||
                    (k.posNama ?? '').toLowerCase().includes(kata) ||
                    (k.nip ?? '').toLowerCase().includes(kata),
            )
            .sort(
                (a, b) =>
                    (a.posNama ?? 'ZZZ').localeCompare(b.posNama ?? 'ZZZ') ||
                    a.nama.localeCompare(b.nama),
            );
    }, [activeTemplate, shift1Id, cariShift1]);

    const toggleShift2Item = (itemId: number) => {
        const current = applyForm.data.shift_2_item_ids;
        applyForm.setData(
            'shift_2_item_ids',
            current.includes(itemId)
                ? current.filter((id) => id !== itemId)
                : [...current, itemId],
        );
    };

    const pilihTemplate = (templateId: number) => {
        setSelectedTemplateId(templateId);
        setCariShift1('');
        applyForm.setData('shift_2_item_ids', []);
    };

    const submitApply = (e: React.FormEvent) => {
        e.preventDefault();

        if (!activeTemplate) {
            return;
        }

        const tanggalMulai = applyForm.data.tanggal_mulai;

        applyForm.transform((formData) => ({
            ...formData,
            shift_2_item_ids:
                formData.rotasi_shift === ROTASI_TUKAR_1_3_PILIH_2
                    ? formData.shift_2_item_ids
                    : [],
        }));

        applyForm.post(
            TemplateJadwalShiftController.terapkan.url(activeTemplate.id),
            {
                preserveScroll: true,
                onSuccess: () => {
                    onApplied?.(tanggalMulai);
                    onOpenChange(false);
                },
            },
        );
    };

    const destroyTemplate = async (template: TemplateJadwalShift) => {
        if (
            await konfirmasi({
                title: `Hapus template "${template.nama}"?`,
                description:
                    'Jadwal shift yang sudah dibuat dari template ini tidak ikut terhapus.',
                confirmText: 'Hapus',
                destructive: true,
            })
        ) {
            router.delete(
                TemplateJadwalShiftController.destroy.url(template.id),
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        if (selectedTemplateId === template.id) {
                            setSelectedTemplateId(null);
                            applyForm.setData('shift_2_item_ids', []);
                        }
                    },
                },
            );
        }
    };

    const setRentangApply = (mulai: string, selesai: string) => {
        applyForm.setData((prev) => ({
            ...prev,
            tanggal_mulai: mulai,
            tanggal_selesai: selesai,
        }));
    };

    const opsiRotasi = Array.from(
        { length: Math.max(1, shifts.length) },
        (_, idx) => idx,
    );

    const isTukar13 =
        applyForm.data.rotasi_shift === ROTASI_TUKAR_1_3_PILIH_2 &&
        shifts.length >= 3;

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <Copy className="size-4 text-primary" />
                        Template Jadwal Shift
                    </DialogTitle>
                    <DialogDescription>
                        Simpan susunan jadwal hari ini sebagai template pola
                        shift, lalu terapkan ke minggu berikutnya (termasuk opsi
                        rotasi shift).
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-5">
                    <form onSubmit={submitSave} className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="text-sm font-semibold">
                                Simpan Jadwal Aktif sebagai Template
                            </div>
                            <Badge variant="secondary" className="text-xs">
                                {jumlahJadwalHariIni} jadwal pada {tanggalLabel}
                            </Badge>
                        </div>

                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="template_nama">
                                    Nama Template
                                </Label>
                                <Input
                                    id="template_nama"
                                    placeholder="Mis. Pola Minggu A, Pola Normal"
                                    value={saveForm.data.nama}
                                    onChange={(e) =>
                                        saveForm.setData('nama', e.target.value)
                                    }
                                />
                                <InputError message={saveForm.errors.nama} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="template_keterangan">
                                    Keterangan (opsional)
                                </Label>
                                <Input
                                    id="template_keterangan"
                                    placeholder="Catatan singkat pola shift"
                                    value={saveForm.data.keterangan}
                                    onChange={(e) =>
                                        saveForm.setData(
                                            'keterangan',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={saveForm.errors.keterangan}
                                />
                            </div>
                        </div>

                        <InputError message={saveForm.errors.tanggal} />

                        <Button
                            type="submit"
                            size="sm"
                            disabled={
                                saveForm.processing ||
                                jumlahJadwalHariIni === 0 ||
                                saveForm.data.nama.trim() === ''
                            }
                        >
                            Simpan sebagai Template
                        </Button>
                    </form>

                    <Separator />

                    <div className="space-y-3">
                        <div className="text-sm font-semibold">
                            Terapkan Template Tersimpan ({templates.length})
                        </div>

                        {templates.length === 0 ? (
                            <p className="rounded-md border border-dashed p-3 text-sm text-muted-foreground">
                                Belum ada template tersimpan. Susun jadwal dulu
                                lalu simpan di form atas.
                            </p>
                        ) : (
                            <div className="space-y-4">
                                <div className="max-h-44 divide-y overflow-y-auto rounded-md border">
                                    {templates.map((template) => {
                                        const isSelected =
                                            activeTemplate?.id === template.id;

                                        return (
                                            <div
                                                key={template.id}
                                                className={`flex items-center justify-between gap-2 px-3 py-2 text-sm transition-colors ${
                                                    isSelected
                                                        ? 'bg-primary/10'
                                                        : 'hover:bg-muted/40'
                                                }`}
                                            >
                                                <button
                                                    type="button"
                                                    className="min-w-0 flex-1 text-left"
                                                    onClick={() =>
                                                        pilihTemplate(
                                                            template.id,
                                                        )
                                                    }
                                                >
                                                    <div className="flex items-center gap-2">
                                                        <span className="truncate font-medium">
                                                            {template.nama}
                                                        </span>
                                                        <Badge
                                                            variant="outline"
                                                            className="shrink-0 text-[11px]"
                                                        >
                                                            {
                                                                template.items_count
                                                            }{' '}
                                                            org
                                                        </Badge>
                                                    </div>
                                                    {template.keterangan && (
                                                        <div className="truncate text-xs text-muted-foreground">
                                                            {
                                                                template.keterangan
                                                            }
                                                        </div>
                                                    )}
                                                </button>
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    className="size-7 shrink-0 text-muted-foreground hover:text-destructive"
                                                    onClick={() =>
                                                        destroyTemplate(
                                                            template,
                                                        )
                                                    }
                                                    aria-label={`Hapus template ${template.nama}`}
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            </div>
                                        );
                                    })}
                                </div>

                                {activeTemplate && (
                                    <form
                                        onSubmit={submitApply}
                                        className="space-y-3 rounded-md border bg-muted/30 p-3"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="text-xs font-semibold">
                                                Terapkan:{' '}
                                                <span className="text-primary">
                                                    {activeTemplate.nama}
                                                </span>{' '}
                                                ({activeTemplate.items_count}{' '}
                                                orang)
                                            </div>
                                            <div className="flex flex-wrap gap-1">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-7 px-2 text-xs"
                                                    onClick={() =>
                                                        setRentangApply(
                                                            selectedDate,
                                                            selectedDate,
                                                        )
                                                    }
                                                >
                                                    Hari ini
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-7 px-2 text-xs"
                                                    onClick={() => {
                                                        const r =
                                                            rentangSeninJumat(
                                                                selectedDate,
                                                                0,
                                                            );
                                                        setRentangApply(
                                                            r.mulai,
                                                            r.selesai,
                                                        );
                                                    }}
                                                >
                                                    Sen–Jum minggu ini
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-7 px-2 text-xs"
                                                    onClick={() => {
                                                        const r =
                                                            rentangSeninJumat(
                                                                selectedDate,
                                                                1,
                                                            );
                                                        setRentangApply(
                                                            r.mulai,
                                                            r.selesai,
                                                        );
                                                    }}
                                                >
                                                    Sen–Jum minggu depan
                                                </Button>
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                            <div className="grid gap-1">
                                                <Label
                                                    htmlFor="apply_tanggal_mulai"
                                                    className="text-xs"
                                                >
                                                    Dari Tanggal
                                                </Label>
                                                <Input
                                                    id="apply_tanggal_mulai"
                                                    type="date"
                                                    value={
                                                        applyForm.data
                                                            .tanggal_mulai
                                                    }
                                                    onChange={(e) =>
                                                        applyForm.setData(
                                                            'tanggal_mulai',
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        applyForm.errors
                                                            .tanggal_mulai
                                                    }
                                                />
                                            </div>
                                            <div className="grid gap-1">
                                                <Label
                                                    htmlFor="apply_tanggal_selesai"
                                                    className="text-xs"
                                                >
                                                    Sampai Tanggal
                                                </Label>
                                                <Input
                                                    id="apply_tanggal_selesai"
                                                    type="date"
                                                    value={
                                                        applyForm.data
                                                            .tanggal_selesai
                                                    }
                                                    onChange={(e) =>
                                                        applyForm.setData(
                                                            'tanggal_selesai',
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        applyForm.errors
                                                            .tanggal_selesai
                                                    }
                                                />
                                            </div>
                                        </div>

                                        <div className="grid gap-1.5">
                                            <Label
                                                htmlFor="apply_rotasi_shift"
                                                className="flex items-center gap-1.5 text-xs"
                                            >
                                                <RotateCw className="size-3.5" />
                                                Rotasi Shift
                                            </Label>
                                            <NativeSelect
                                                id="apply_rotasi_shift"
                                                value={
                                                    applyForm.data.rotasi_shift
                                                }
                                                onChange={(e) => {
                                                    const nextRotasi =
                                                        e.target.value;
                                                    applyForm.setData(
                                                        (prev) => ({
                                                            ...prev,
                                                            rotasi_shift:
                                                                nextRotasi,
                                                            shift_2_item_ids:
                                                                nextRotasi ===
                                                                ROTASI_TUKAR_1_3_PILIH_2
                                                                    ? prev.shift_2_item_ids
                                                                    : [],
                                                        }),
                                                    );
                                                }}
                                            >
                                                {opsiRotasi.map((r) => (
                                                    <option key={r} value={r}>
                                                        {labelRotasiShift(
                                                            shifts,
                                                            r,
                                                        )}
                                                    </option>
                                                ))}
                                                {shifts.length >= 3 && (
                                                    <option
                                                        value={
                                                            ROTASI_TUKAR_1_3_PILIH_2
                                                        }
                                                    >
                                                        {labelRotasiTukar13Pilih2(
                                                            shifts,
                                                        )}
                                                    </option>
                                                )}
                                            </NativeSelect>

                                            {isTukar13 && (
                                                <div className="space-y-2 rounded-md border border-primary/20 bg-background p-2.5 text-xs">
                                                    <div className="space-y-0.5 text-muted-foreground">
                                                        <p className="font-medium text-foreground">
                                                            Pilih orang dari{' '}
                                                            {
                                                                shifts[0]
                                                                    .nama_shift
                                                            }{' '}
                                                            untuk dipindahkan ke{' '}
                                                            {
                                                                shifts[1]
                                                                    .nama_shift
                                                            }{' '}
                                                            (opsional):
                                                        </p>
                                                        <p className="text-[11px]">
                                                            Jika tidak ada yang
                                                            dipilih, seluruh{' '}
                                                            {
                                                                shifts[0]
                                                                    .nama_shift
                                                            }{' '}
                                                            →{' '}
                                                            {
                                                                shifts[2]
                                                                    .nama_shift
                                                            }
                                                            ,{' '}
                                                            {
                                                                shifts[2]
                                                                    .nama_shift
                                                            }{' '}
                                                            →{' '}
                                                            {
                                                                shifts[0]
                                                                    .nama_shift
                                                            }
                                                            , dan{' '}
                                                            {
                                                                shifts[1]
                                                                    .nama_shift
                                                            }{' '}
                                                            lama →{' '}
                                                            {
                                                                shifts[2]
                                                                    .nama_shift
                                                            }
                                                            .
                                                        </p>
                                                    </div>

                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <Input
                                                            value={cariShift1}
                                                            onChange={(e) =>
                                                                setCariShift1(
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            placeholder={`Cari nama atau pos di ${shifts[0].nama_shift}...`}
                                                            className="h-7 flex-1 text-xs"
                                                        />
                                                        <div className="flex items-center gap-1.5">
                                                            <Badge
                                                                variant={
                                                                    applyForm
                                                                        .data
                                                                        .shift_2_item_ids
                                                                        .length >
                                                                    0
                                                                        ? 'default'
                                                                        : 'secondary'
                                                                }
                                                                className="h-6 text-[11px]"
                                                            >
                                                                {
                                                                    applyForm
                                                                        .data
                                                                        .shift_2_item_ids
                                                                        .length
                                                                }{' '}
                                                                ke{' '}
                                                                {
                                                                    shifts[1]
                                                                        .nama_shift
                                                                }
                                                            </Badge>
                                                            {applyForm.data
                                                                .shift_2_item_ids
                                                                .length > 0 && (
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="sm"
                                                                    className="h-6 px-1.5 text-[11px]"
                                                                    onClick={() =>
                                                                        applyForm.setData(
                                                                            'shift_2_item_ids',
                                                                            [],
                                                                        )
                                                                    }
                                                                >
                                                                    Reset
                                                                </Button>
                                                            )}
                                                        </div>
                                                    </div>

                                                    <div className="max-h-40 divide-y overflow-y-auto rounded border">
                                                        {kandidatShift1.length ===
                                                        0 ? (
                                                            <p className="p-2 text-center text-[11px] text-muted-foreground">
                                                                Tidak ada
                                                                peserta{' '}
                                                                {
                                                                    shifts[0]
                                                                        .nama_shift
                                                                }{' '}
                                                                yang cocok.
                                                            </p>
                                                        ) : (
                                                            kandidatShift1.map(
                                                                (k) => (
                                                                    <label
                                                                        key={
                                                                            k.id
                                                                        }
                                                                        className="flex cursor-pointer items-center justify-between gap-2 px-2.5 py-1.5 hover:bg-accent"
                                                                    >
                                                                        <div className="flex min-w-0 items-center gap-2">
                                                                            <Checkbox
                                                                                checked={applyForm.data.shift_2_item_ids.includes(
                                                                                    k.id,
                                                                                )}
                                                                                onCheckedChange={() =>
                                                                                    toggleShift2Item(
                                                                                        k.id,
                                                                                    )
                                                                                }
                                                                            />
                                                                            <span className="truncate font-medium">
                                                                                {
                                                                                    k.nama
                                                                                }
                                                                                {k.simbol
                                                                                    ? ` ${k.simbol}`
                                                                                    : ''}
                                                                            </span>
                                                                            {k.isOjt && (
                                                                                <Badge
                                                                                    variant="outline"
                                                                                    className="h-4 border-teal-300 bg-teal-50 px-1 text-[9px] text-teal-800 dark:border-teal-800 dark:bg-teal-950/60 dark:text-teal-300"
                                                                                >
                                                                                    OJT
                                                                                </Badge>
                                                                            )}
                                                                        </div>
                                                                        {k.posNama && (
                                                                            <span className="shrink-0 truncate text-[11px] text-muted-foreground">
                                                                                {
                                                                                    k.posNama
                                                                                }
                                                                            </span>
                                                                        )}
                                                                    </label>
                                                                ),
                                                            )
                                                        )}
                                                    </div>
                                                    <InputError
                                                        message={
                                                            applyForm.errors
                                                                .shift_2_item_ids
                                                        }
                                                    />
                                                </div>
                                            )}

                                            <InputError
                                                message={
                                                    applyForm.errors
                                                        .rotasi_shift
                                                }
                                            />
                                        </div>

                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={applyForm.processing}
                                        >
                                            <CalendarPlus className="size-4" />
                                            Terapkan Template
                                        </Button>
                                    </form>
                                )}
                            </div>
                        )}
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}
