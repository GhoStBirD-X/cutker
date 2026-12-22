import { router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowLeftRight,
    ArrowUpDown,
    Clock,
    Lock,
    Pencil,
    PlusCircle,
    Scissors,
    Trash2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import AbsensiController from '@/actions/App/Http/Controllers/Absensi/AbsensiController';
import { konfirmasi } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { formatDate } from '@/lib/format';
import type { Karyawan, Shift, StatusAbsensi } from '@/types';

export type EditableAbsensi = {
    /** `null` berarti mode input manual baru (bisa tanpa jadwal shift). */
    id: number | null;
    karyawan_id?: number | null;
    karyawan_nama?: string;
    karyawan_nip?: string;
    tanggal: string;
    jam_masuk: string | null;
    jam_pulang: string | null;
    lintas_hari?: boolean;
    shift_id: number | null;
    status: StatusAbsensi;
    menit_terlambat: number;
    menit_pulang_cepat: number;
    konflik_cuti: boolean;
    terkunci_manual?: boolean;
    keterangan: string | null;
    log_scan?: string[] | null;
    potensi_ot?: boolean;
    keterangan_ot?: string | null;
};

type OpsiItem = { value: string; label: string };
type KaryawanOption = Pick<
    Karyawan,
    'id' | 'nip' | 'pin_absensi' | 'nama' | 'departemen_id'
>;

function normalisasiJamInput(val: string | null): string {
    if (!val) {
        return '';
    }

    if (/^\d{2}:\d{2}/.test(val)) {
        return val.slice(0, 5);
    }

    const d = new Date(val);

    if (Number.isNaN(d.getTime())) {
        return '';
    }

    return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
}

export function AbsensiEditDialog({
    item,
    karyawans,
    shifts,
    opsiStatus,
    onClose,
}: {
    item: EditableAbsensi | null;
    karyawans: KaryawanOption[];
    shifts: Shift[];
    opsiStatus: OpsiItem[];
    onClose: () => void;
}) {
    const modeBaru = item !== null && item.id === null;
    const perluPilihKaryawan = modeBaru && !item?.karyawan_id;
    const [sedangPuzzle, setSedangPuzzle] = useState<string | null>(null);

    const form = useForm({
        karyawan_id: '',
        tanggal: '',
        jam_masuk: '',
        jam_pulang: '',
        shift_id: '',
        status: 'hadir' as StatusAbsensi,
        menit_terlambat: 0,
        menit_pulang_cepat: 0,
        konflik_cuti: false,
        terkunci_manual: true,
        hitung_otomatis: false,
        keterangan: '',
    });

    useEffect(() => {
        if (!item) {
            return;
        }

        form.setData({
            karyawan_id: item.karyawan_id ? String(item.karyawan_id) : '',
            tanggal: item.tanggal,
            jam_masuk: normalisasiJamInput(item.jam_masuk),
            jam_pulang: normalisasiJamInput(item.jam_pulang),
            shift_id: item.shift_id ? String(item.shift_id) : '',
            status: item.status,
            menit_terlambat: item.menit_terlambat,
            menit_pulang_cepat: item.menit_pulang_cepat,
            konflik_cuti: item.konflik_cuti,
            terkunci_manual: item.terkunci_manual ?? true,
            hitung_otomatis: false,
            keterangan: item.keterangan ?? '',
        });
        form.clearErrors();
        setSedangPuzzle(null);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [item?.id, item?.karyawan_id, item?.tanggal]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (!item) {
            return;
        }

        form.transform((data) => ({
            ...data,
            karyawan_id: data.karyawan_id ? Number(data.karyawan_id) : null,
            jam_masuk: data.jam_masuk || null,
            jam_pulang: data.jam_pulang || null,
            shift_id: data.shift_id ? Number(data.shift_id) : null,
            keterangan: data.keterangan.trim() || null,
        }));

        if (item.id === null) {
            form.post(AbsensiController.store.url(), {
                preserveScroll: true,
                onSuccess: () => onClose(),
            });
        } else {
            form.patch(AbsensiController.update.url(item.id), {
                preserveScroll: true,
                onSuccess: () => onClose(),
            });
        }
    };

    const hapus = async () => {
        if (!item || item.id === null) {
            return;
        }

        if (
            await konfirmasi({
                title: `Hapus absensi ${item.karyawan_nama ?? ''}?`,
                description: `Data absensi tanggal ${formatDate(item.tanggal)} akan dihapus permanen.`,
                confirmText: 'Hapus',
                destructive: true,
            })
        ) {
            router.delete(AbsensiController.destroy.url(item.id), {
                preserveScroll: true,
                onSuccess: () => onClose(),
            });
        }
    };

    const jalankanAksiPuzzle = (
        aksi:
            | 'tukar_masuk_pulang'
            | 'geser_ke_pulang_kemarin'
            | 'pisah_ke_dua_hari'
            | 'gabung_dengan_besok',
    ) => {
        if (!item || item.id === null || sedangPuzzle !== null) {
            return;
        }

        setSedangPuzzle(aksi);
        router.post(
            AbsensiController.aksiPuzzle.url(item.id),
            { aksi },
            {
                preserveScroll: true,
                onSuccess: () => onClose(),
                onFinish: () => setSedangPuzzle(null),
            },
        );
    };

    const jamMasukAsli = normalisasiJamInput(item?.jam_masuk ?? null);
    const jamPulangAsli = normalisasiJamInput(item?.jam_pulang ?? null);
    const jamScanPertama = jamMasukAsli || jamPulangAsli;
    const jamAngkaPertama = jamScanPertama
        ? Number(jamScanPertama.slice(0, 2))
        : null;
    const bisaTukar =
        !modeBaru && Boolean(jamMasukAsli) !== Boolean(jamPulangAsli);
    const bisaGeserKemarin =
        !modeBaru &&
        jamAngkaPertama !== null &&
        jamAngkaPertama < 13 &&
        Boolean(jamScanPertama);
    const bisaPisahDuaHari =
        !modeBaru &&
        Boolean(item?.lintas_hari) &&
        Boolean(jamMasukAsli) &&
        Boolean(jamPulangAsli);
    const bisaGabungBesok =
        !modeBaru &&
        Boolean(jamScanPertama) &&
        !(Boolean(jamMasukAsli) && Boolean(jamPulangAsli)) &&
        jamAngkaPertama !== null &&
        jamAngkaPertama >= 12;
    const adaAksiPuzzle =
        bisaTukar || bisaGeserKemarin || bisaPisahDuaHari || bisaGabungBesok;

    const tanggalAktif = form.data.tanggal || item?.tanggal || '';
    const shiftAktif = shifts.find((s) => String(s.id) === form.data.shift_id);
    const adalahJumat =
        tanggalAktif !== '' &&
        new Date(`${tanggalAktif}T00:00:00`).getDay() === 5;
    const jamSelesaiShiftAktif = shiftAktif
        ? adalahJumat && shiftAktif.jam_selesai_jumat
            ? shiftAktif.jam_selesai_jumat.slice(0, 5)
            : shiftAktif.jam_selesai.slice(0, 5)
        : null;

    return (
        <Dialog open={item !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-lg">
                {item && (
                    <form onSubmit={submit} className="space-y-4">
                        <div className="space-y-1">
                            <DialogTitle className="flex items-center gap-2">
                                {modeBaru ? (
                                    <PlusCircle className="size-4 text-primary" />
                                ) : (
                                    <Pencil className="size-4 text-primary" />
                                )}
                                {modeBaru
                                    ? 'Input Absensi / Keterangan Manual'
                                    : 'Edit Hasil Absensi'}
                            </DialogTitle>
                            <DialogDescription>
                                {!perluPilihKaryawan && item.karyawan_nama ? (
                                    <>
                                        <strong>{item.karyawan_nama}</strong> (
                                        {item.karyawan_nip}) &middot;{' '}
                                        {formatDate(item.tanggal)}
                                    </>
                                ) : (
                                    'Catat status kehadiran atau keterangan (mis. Sakit dengan/tanpa Surat Dokter, Alpha) meskipun tidak ada jadwal shift.'
                                )}
                            </DialogDescription>
                        </div>

                        {perluPilihKaryawan && (
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="manual-karyawan">
                                        Karyawan
                                    </Label>
                                    <NativeSelect
                                        id="manual-karyawan"
                                        value={form.data.karyawan_id}
                                        onChange={(e) =>
                                            form.setData(
                                                'karyawan_id',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    >
                                        <option value="">
                                            — Pilih Karyawan —
                                        </option>
                                        {karyawans.map((k) => (
                                            <option
                                                key={k.id}
                                                value={String(k.id)}
                                            >
                                                {k.nip} · {k.nama}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <InputError
                                        message={form.errors.karyawan_id}
                                    />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="manual-tanggal">
                                        Tanggal
                                    </Label>
                                    <Input
                                        id="manual-tanggal"
                                        type="date"
                                        value={form.data.tanggal}
                                        onChange={(e) =>
                                            form.setData(
                                                'tanggal',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                    <InputError message={form.errors.tanggal} />
                                </div>
                            </div>
                        )}

                        {item.potensi_ot && item.keterangan_ot && (
                            <div className="flex items-start gap-2 rounded-md border border-violet-300/80 bg-violet-50/80 px-3 py-2 text-xs text-violet-950 dark:border-violet-800 dark:bg-violet-950/40 dark:text-violet-200">
                                <Clock className="mt-0.5 size-3.5 shrink-0 text-violet-600 dark:text-violet-400" />
                                <div>
                                    <div className="font-semibold">
                                        Berkemungkinan Lembur (OT)
                                    </div>
                                    <div className="text-[11px] opacity-90">
                                        {item.keterangan_ot}
                                    </div>
                                </div>
                            </div>
                        )}

                        {item.log_scan && item.log_scan.length > 0 && (
                            <div className="rounded-md border bg-muted/40 px-3 py-2 text-xs">
                                <div className="mb-1 font-medium text-muted-foreground">
                                    Riwayat scan asli dari mesin (
                                    {item.log_scan.length}× tap):
                                </div>
                                <div className="flex flex-wrap gap-1.5 font-mono">
                                    {item.log_scan.map((ts) => (
                                        <span
                                            key={ts}
                                            className="rounded border bg-background px-1.5 py-0.5 text-[11px]"
                                        >
                                            {ts.slice(0, 10) !== item.tanggal
                                                ? `${ts.slice(11, 16)} (+1)`
                                                : ts.slice(11, 16)}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        )}

                        {adaAksiPuzzle && (
                            <div className="space-y-1.5 rounded-md border border-primary/20 bg-primary/5 px-3 py-2 text-xs">
                                <div className="font-medium text-primary">
                                    Aksi Cepat Puzzle (1-Klik &amp; Otomatis
                                    Kunci):
                                </div>
                                <div className="flex flex-wrap gap-1.5">
                                    {bisaTukar && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="h-7 gap-1 bg-background text-xs"
                                            disabled={sedangPuzzle !== null}
                                            onClick={() =>
                                                jalankanAksiPuzzle(
                                                    'tukar_masuk_pulang',
                                                )
                                            }
                                        >
                                            {sedangPuzzle ===
                                            'tukar_masuk_pulang' ? (
                                                <Spinner className="size-3" />
                                            ) : (
                                                <ArrowUpDown className="size-3" />
                                            )}
                                            Tukar Masuk ↔ Pulang
                                        </Button>
                                    )}
                                    {bisaGeserKemarin && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="h-7 gap-1 bg-background text-xs"
                                            disabled={sedangPuzzle !== null}
                                            onClick={() =>
                                                jalankanAksiPuzzle(
                                                    'geser_ke_pulang_kemarin',
                                                )
                                            }
                                        >
                                            {sedangPuzzle ===
                                            'geser_ke_pulang_kemarin' ? (
                                                <Spinner className="size-3" />
                                            ) : (
                                                <ArrowLeft className="size-3" />
                                            )}
                                            Geser ke Pulang Kemarin (H-1)
                                        </Button>
                                    )}
                                    {bisaPisahDuaHari && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="h-7 gap-1 bg-background text-xs"
                                            disabled={sedangPuzzle !== null}
                                            onClick={() =>
                                                jalankanAksiPuzzle(
                                                    'pisah_ke_dua_hari',
                                                )
                                            }
                                        >
                                            {sedangPuzzle ===
                                            'pisah_ke_dua_hari' ? (
                                                <Spinner className="size-3" />
                                            ) : (
                                                <Scissors className="size-3" />
                                            )}
                                            Pisahkan ke 2 Hari
                                        </Button>
                                    )}
                                    {bisaGabungBesok && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="h-7 gap-1 bg-background text-xs"
                                            disabled={sedangPuzzle !== null}
                                            onClick={() =>
                                                jalankanAksiPuzzle(
                                                    'gabung_dengan_besok',
                                                )
                                            }
                                        >
                                            {sedangPuzzle ===
                                            'gabung_dengan_besok' ? (
                                                <Spinner className="size-3" />
                                            ) : (
                                                <ArrowLeftRight className="size-3" />
                                            )}
                                            Gabung dgn Scan Besok (H+1)
                                        </Button>
                                    )}
                                </div>
                            </div>
                        )}

                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid gap-1.5">
                                <div className="flex items-center justify-between gap-1">
                                    <Label htmlFor="edit-jam-masuk">
                                        Jam Masuk (Opsional)
                                    </Label>
                                    {shiftAktif && (
                                        <button
                                            type="button"
                                            className="text-[11px] text-primary hover:underline"
                                            onClick={() =>
                                                form.setData(
                                                    'jam_masuk',
                                                    shiftAktif.jam_mulai.slice(
                                                        0,
                                                        5,
                                                    ),
                                                )
                                            }
                                        >
                                            Isi{' '}
                                            {shiftAktif.jam_mulai.slice(0, 5)}
                                        </button>
                                    )}
                                </div>
                                <Input
                                    id="edit-jam-masuk"
                                    type="time"
                                    value={form.data.jam_masuk}
                                    onChange={(e) =>
                                        form.setData(
                                            'jam_masuk',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={form.errors.jam_masuk} />
                            </div>

                            <div className="grid gap-1.5">
                                <div className="flex items-center justify-between gap-1">
                                    <Label htmlFor="edit-jam-pulang">
                                        Jam Pulang (Opsional)
                                    </Label>
                                    {jamSelesaiShiftAktif && (
                                        <button
                                            type="button"
                                            className="text-[11px] text-primary hover:underline"
                                            onClick={() =>
                                                form.setData(
                                                    'jam_pulang',
                                                    jamSelesaiShiftAktif,
                                                )
                                            }
                                        >
                                            Isi {jamSelesaiShiftAktif}
                                        </button>
                                    )}
                                </div>
                                <Input
                                    id="edit-jam-pulang"
                                    type="time"
                                    value={form.data.jam_pulang}
                                    onChange={(e) =>
                                        form.setData(
                                            'jam_pulang',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={form.errors.jam_pulang} />
                            </div>
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="edit-shift">
                                Shift Acuan (Opsional — boleh dikosongkan)
                            </Label>
                            <NativeSelect
                                id="edit-shift"
                                value={form.data.shift_id}
                                onChange={(e) =>
                                    form.setData('shift_id', e.target.value)
                                }
                            >
                                <option value="">— Tanpa Shift —</option>
                                {shifts.map((s) => (
                                    <option key={s.id} value={String(s.id)}>
                                        {s.nama_shift} (
                                        {s.jam_mulai.slice(0, 5)} –{' '}
                                        {s.jam_selesai.slice(0, 5)})
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={form.errors.shift_id} />
                        </div>

                        <label className="flex cursor-pointer items-center gap-2 rounded-md border bg-muted/30 px-3 py-2 text-xs">
                            <Checkbox
                                checked={form.data.hitung_otomatis}
                                onCheckedChange={(checked) =>
                                    form.setData(
                                        'hitung_otomatis',
                                        Boolean(checked),
                                    )
                                }
                            />
                            <span>
                                Hitung ulang status, terlambat, &amp; pulang
                                cepat otomatis dari Jam Masuk/Pulang + Shift
                            </span>
                        </label>

                        {!form.data.hitung_otomatis && (
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="edit-status">Status</Label>
                                    <NativeSelect
                                        id="edit-status"
                                        value={form.data.status}
                                        onChange={(e) =>
                                            form.setData(
                                                'status',
                                                e.target.value as StatusAbsensi,
                                            )
                                        }
                                    >
                                        {opsiStatus.map((s) => (
                                            <option
                                                key={s.value}
                                                value={s.value}
                                            >
                                                {s.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <InputError message={form.errors.status} />
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="edit-telat">
                                        Telat (menit)
                                    </Label>
                                    <Input
                                        id="edit-telat"
                                        type="number"
                                        min={0}
                                        value={form.data.menit_terlambat}
                                        onChange={(e) =>
                                            form.setData(
                                                'menit_terlambat',
                                                Math.max(
                                                    0,
                                                    Number(e.target.value) || 0,
                                                ),
                                            )
                                        }
                                    />
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="edit-plg">
                                        Plg. Cepat (menit)
                                    </Label>
                                    <Input
                                        id="edit-plg"
                                        type="number"
                                        min={0}
                                        value={form.data.menit_pulang_cepat}
                                        onChange={(e) =>
                                            form.setData(
                                                'menit_pulang_cepat',
                                                Math.max(
                                                    0,
                                                    Number(e.target.value) || 0,
                                                ),
                                            )
                                        }
                                    />
                                </div>
                            </div>
                        )}

                        <div className="grid gap-1.5">
                            <Label htmlFor="edit-keterangan">
                                Keterangan / Catatan
                            </Label>
                            <Input
                                id="edit-keterangan"
                                placeholder="Mis. Surat dokter RS Harapan / Sakit demam tanpa surat / Lupa tap pulang"
                                value={form.data.keterangan}
                                onChange={(e) =>
                                    form.setData('keterangan', e.target.value)
                                }
                            />
                            <InputError message={form.errors.keterangan} />
                        </div>

                        {!modeBaru && (
                            <div className="space-y-2">
                                <label className="flex cursor-pointer items-center gap-2 rounded-md border bg-muted/30 px-3 py-2 text-xs">
                                    <Checkbox
                                        checked={form.data.terkunci_manual}
                                        onCheckedChange={(checked) =>
                                            form.setData(
                                                'terkunci_manual',
                                                Boolean(checked),
                                            )
                                        }
                                    />
                                    <Lock className="size-3.5 shrink-0 text-amber-600 dark:text-amber-400" />
                                    <span>
                                        Kunci koreksi manual (tidak akan diubah
                                        saat Sinkronkan Ulang / Import Ulang)
                                    </span>
                                </label>
                                <label className="flex cursor-pointer items-center gap-2 text-xs text-muted-foreground">
                                    <Checkbox
                                        checked={form.data.konflik_cuti}
                                        onCheckedChange={(checked) =>
                                            form.setData(
                                                'konflik_cuti',
                                                Boolean(checked),
                                            )
                                        }
                                    />
                                    <span>Tandai memiliki konflik cuti</span>
                                </label>
                            </div>
                        )}

                        <DialogFooter className="flex items-center justify-between gap-2 sm:justify-between">
                            {!modeBaru ? (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="gap-1 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                    onClick={() => void hapus()}
                                >
                                    <Trash2 className="size-3.5" />
                                    Hapus Baris
                                </Button>
                            ) : (
                                <span />
                            )}
                            <div className="flex items-center gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    {form.processing && (
                                        <Spinner className="mr-1.5 size-4" />
                                    )}
                                    {modeBaru
                                        ? 'Simpan Absensi'
                                        : 'Simpan Perubahan'}
                                </Button>
                            </div>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
