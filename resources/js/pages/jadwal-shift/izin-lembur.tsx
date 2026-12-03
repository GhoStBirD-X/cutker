import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Check, Clock, MapPin, TimerOff, UserCheck, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import IzinLemburController from '@/actions/App/Http/Controllers/JadwalShift/IzinLemburController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import {
    formatDurasiLembur,
    formatJamShift,
    formatPoinTul,
    hitungTul,
    hitungTulJadwal,
} from '@/lib/lembur';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as izinLemburIndex } from '@/routes/izin-lembur';
import { index as jadwalShiftIndex } from '@/routes/jadwal-shift';
import type {
    Auth,
    IzinLembur,
    JadwalShift,
    Karyawan,
    Lembur,
    StatusIzinLembur,
} from '@/types';

type KaryawanOption = Pick<
    Karyawan,
    'id' | 'nip' | 'nama' | 'simbol' | 'departemen_id'
>;

type PageProps = {
    auth: Auth;
    lemburSaya?: Lembur[];
    jadwalLemburSaya: JadwalShift[];
    izinSaya: IzinLembur[];
    daftarApproval: IzinLembur[];
    karyawans: KaryawanOption[];
    bisaApprove: boolean;
    hariLiburDates?: string[];
    prefillLemburId?: number | null;
    prefillJadwalShiftId: number | null;
};

const tanggalFormatter = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

function formatTanggal(tanggal: string): string {
    const [tahun, bulan, hari] = tanggal.split('-').map(Number);

    return tanggalFormatter.format(new Date(tahun, bulan - 1, hari));
}

const STATUS_STYLE: Record<
    StatusIzinLembur,
    { label: string; className: string }
> = {
    pending: {
        label: 'Menunggu Persetujuan',
        className:
            'border-yellow-300 bg-yellow-100 text-yellow-900 dark:border-yellow-900 dark:bg-yellow-950 dark:text-yellow-300',
    },
    disetujui: {
        label: 'Disetujui',
        className:
            'border-emerald-300 bg-emerald-100 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300',
    },
    ditolak: {
        label: 'Ditolak',
        className:
            'border-red-300 bg-red-100 text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-300',
    },
};

function ApprovalIzinRow({
    izin,
    karyawans,
    hariLiburDates,
}: {
    izin: IzinLembur;
    karyawans: KaryawanOption[];
    hariLiburDates: readonly string[];
}) {
    const [cariPengganti, setCariPengganti] = useState('');
    const [penggantiId, setPenggantiId] = useState(
        izin.pengganti_usulan_id ? String(izin.pengganti_usulan_id) : '',
    );
    const [catatan, setCatatan] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errorMsg, setErrorMsg] = useState<string | undefined>(undefined);

    const kandidatPengganti = useMemo(() => {
        const kata = cariPengganti.trim().toLowerCase();

        return karyawans.filter(
            (k) =>
                k.id !== izin.karyawan_id &&
                (kata === '' ||
                    k.nama.toLowerCase().includes(kata) ||
                    k.nip.toLowerCase().includes(kata)),
        );
    }, [karyawans, izin.karyawan_id, cariPengganti]);

    const setujui = () => {
        setProcessing(true);
        setErrorMsg(undefined);

        router.post(
            IzinLemburController.approve.url(izin.id),
            {
                pengganti_id: penggantiId === '' ? null : Number(penggantiId),
                catatan_approval: catatan.trim() === '' ? null : catatan.trim(),
            },
            {
                preserveScroll: true,
                onError: (errs) => setErrorMsg(errs.pengganti_id),
                onFinish: () => setProcessing(false),
            },
        );
    };

    const tolak = () => {
        setProcessing(true);
        setErrorMsg(undefined);

        router.post(
            IzinLemburController.reject.url(izin.id),
            {
                catatan_approval: catatan.trim() === '' ? null : catatan.trim(),
            },
            {
                preserveScroll: true,
                onFinish: () => setProcessing(false),
            },
        );
    };

    const statusInfo = STATUS_STYLE[izin.status];

    return (
        <div className="space-y-3 p-4 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-semibold">
                            {izin.karyawan?.nama}
                            {izin.karyawan?.simbol && (
                                <span className="ml-1 text-primary">
                                    {izin.karyawan.simbol}
                                </span>
                            )}
                        </span>
                        {izin.karyawan?.nip && (
                            <span className="font-mono text-xs text-muted-foreground">
                                {izin.karyawan.nip}
                            </span>
                        )}
                        {izin.karyawan?.departemen && (
                            <span className="text-xs text-muted-foreground">
                                &middot;{' '}
                                {izin.karyawan.departemen.nama_departemen}
                            </span>
                        )}
                    </div>
                    <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                        <span className="capitalize">
                            {formatTanggal(izin.tanggal)}
                        </span>
                        {izin.shift && (
                            <Badge variant="outline" className="text-[11px]">
                                <Clock className="mr-1 size-3" />
                                {izin.shift.nama_shift} (
                                {formatJamShift(izin.shift, izin.tanggal)})
                            </Badge>
                        )}
                        {izin.pos_kerja && (
                            <Badge variant="outline" className="text-[11px]">
                                <MapPin className="mr-1 size-3" />
                                {izin.pos_kerja.nama_pos}
                            </Badge>
                        )}
                        <Badge
                            variant="outline"
                            className="border-orange-200 bg-orange-100 text-[11px] text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-300"
                        >
                            Lembur {formatDurasiLembur(izin.jam_lembur)} &middot;{' '}
                            {formatPoinTul(
                                hitungTul(
                                    izin.jam_lembur,
                                    izin.tanggal,
                                    hariLiburDates,
                                ).poinTul,
                            )}
                        </Badge>
                    </div>
                </div>
                <Badge
                    variant="outline"
                    className={cn('text-xs', statusInfo.className)}
                >
                    {statusInfo.label}
                </Badge>
            </div>

            <div className="rounded-md bg-muted/40 p-2.5 text-xs">
                <div className="font-medium text-muted-foreground">
                    Alasan / Hajat:
                </div>
                <p className="mt-0.5 whitespace-pre-wrap text-foreground">
                    {izin.alasan}
                </p>
                {izin.pengganti_usulan && (
                    <div className="mt-1.5 text-muted-foreground">
                        Usulan pengganti dari pengaju:{' '}
                        <span className="font-medium text-foreground">
                            {izin.pengganti_usulan.nama} (
                            {izin.pengganti_usulan.nip})
                        </span>
                    </div>
                )}
            </div>

            {izin.status === 'pending' ? (
                <div className="space-y-2 rounded-md border bg-card p-3">
                    <div className="grid grid-cols-1 gap-2 md:grid-cols-[180px_1fr_1fr]">
                        <div className="grid gap-1">
                            <Label
                                htmlFor={`cari-pengganti-${izin.id}`}
                                className="text-xs"
                            >
                                Cari Pengganti
                            </Label>
                            <Input
                                id={`cari-pengganti-${izin.id}`}
                                placeholder="Nama / NPK..."
                                className="h-8 text-xs"
                                value={cariPengganti}
                                onChange={(e) =>
                                    setCariPengganti(e.target.value)
                                }
                            />
                        </div>
                        <div className="grid gap-1">
                            <Label
                                htmlFor={`pengganti-${izin.id}`}
                                className="text-xs"
                            >
                                Karyawan Pengganti{' '}
                                <span className="text-destructive">*</span>
                            </Label>
                            <NativeSelect
                                id={`pengganti-${izin.id}`}
                                className="h-8 text-xs"
                                value={penggantiId}
                                onChange={(e) => {
                                    setPenggantiId(e.target.value);
                                    setErrorMsg(undefined);
                                }}
                            >
                                <option value="">
                                    Pilih pengganti (wajib untuk setujui)...
                                </option>
                                {kandidatPengganti.map((k) => (
                                    <option key={k.id} value={k.id}>
                                        {k.nama}
                                        {k.simbol ? ` ${k.simbol}` : ''} (
                                        {k.nip})
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1">
                            <Label
                                htmlFor={`catatan-approval-${izin.id}`}
                                className="text-xs"
                            >
                                Catatan (opsional)
                            </Label>
                            <Input
                                id={`catatan-approval-${izin.id}`}
                                placeholder="Catatan persetujuan / penolakan"
                                className="h-8 text-xs"
                                value={catatan}
                                onChange={(e) => setCatatan(e.target.value)}
                            />
                        </div>
                    </div>
                    <InputError message={errorMsg} />
                    <div className="flex flex-wrap items-center gap-2 pt-1">
                        <Button
                            type="button"
                            size="sm"
                            disabled={processing || penggantiId === ''}
                            onClick={setujui}
                        >
                            <Check className="size-3.5" />
                            Setujui &amp; Pindahkan Lembur
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="destructive"
                            disabled={processing}
                            onClick={tolak}
                        >
                            <X className="size-3.5" />
                            Tolak
                        </Button>
                    </div>
                </div>
            ) : (
                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                    {izin.pengganti && (
                        <span className="flex items-center gap-1 text-foreground">
                            <UserCheck className="size-3.5 text-emerald-600" />
                            Pengganti:{' '}
                            <strong>
                                {izin.pengganti.nama} ({izin.pengganti.nip})
                            </strong>
                        </span>
                    )}
                    {izin.diproses_oleh && (
                        <span>Diproses oleh: {izin.diproses_oleh.nama}</span>
                    )}
                    {izin.catatan_approval && (
                        <span>Catatan: {izin.catatan_approval}</span>
                    )}
                </div>
            )}
        </div>
    );
}

export default function IzinLemburPage() {
    const {
        auth,
        lemburSaya = [],
        jadwalLemburSaya,
        izinSaya,
        daftarApproval,
        karyawans,
        bisaApprove,
        hariLiburDates = [],
        prefillLemburId = null,
        prefillJadwalShiftId,
    } = usePage<PageProps>().props;

    const myKaryawanId = auth.user.karyawan?.id ?? null;
    const [cariPenggantiUsulan, setCariPenggantiUsulan] = useState('');

    const opsiLemburSaya = useMemo(() => {
        const dariLembur = lemburSaya.map((l) => {
            const tul = hitungTul(l.jam_lembur, l.tanggal, hariLiburDates);

            return {
                key: `lembur:${l.id}`,
                lemburId: l.id,
                jadwalShiftId: null as number | null,
                tanggal: l.tanggal,
                label: `${formatTanggal(l.tanggal)} · ${l.shift?.nama_shift ?? ''}${l.pos_kerja ? ` · Pos OT: ${l.pos_kerja.nama_pos}` : ''} · OT ${formatDurasiLembur(l.jam_lembur)} (${formatPoinTul(tul.poinTul)})`,
            };
        });

        const dariJadwal = jadwalLemburSaya.map((j) => {
            const tul = hitungTulJadwal(j.jam_lembur, j.tanggal, hariLiburDates);

            return {
                key: `jadwal:${j.id}`,
                lemburId: null as number | null,
                jadwalShiftId: j.id,
                tanggal: j.tanggal,
                label: `${formatTanggal(j.tanggal)} · ${j.shift?.nama_shift ?? ''}${j.pos_kerja ? ` · ${j.pos_kerja.nama_pos}` : ''} · Lembur ${formatDurasiLembur(tul.jamLembur)} (${formatPoinTul(tul.poinTul)})`,
            };
        });

        return [...dariLembur, ...dariJadwal].sort((a, b) =>
            a.tanggal.localeCompare(b.tanggal),
        );
    }, [lemburSaya, jadwalLemburSaya, hariLiburDates]);

    const defaultKey =
        prefillLemburId &&
        opsiLemburSaya.some((o) => o.key === `lembur:${prefillLemburId}`)
            ? `lembur:${prefillLemburId}`
            : prefillJadwalShiftId &&
                opsiLemburSaya.some(
                    (o) => o.key === `jadwal:${prefillJadwalShiftId}`,
                )
              ? `jadwal:${prefillJadwalShiftId}`
              : (opsiLemburSaya[0]?.key ?? '');

    const [selectedTargetKey, setSelectedTargetKey] = useState(defaultKey);

    const { data, setData, post, processing, errors, reset, transform } =
        useForm({
            lembur_id: '',
            jadwal_shift_id: '',
            alasan: '',
            pengganti_usulan_id: '',
        });

    const kandidatPenggantiUsulan = useMemo(() => {
        const kata = cariPenggantiUsulan.trim().toLowerCase();

        return karyawans.filter(
            (k) =>
                k.id !== myKaryawanId &&
                (kata === '' ||
                    k.nama.toLowerCase().includes(kata) ||
                    k.nip.toLowerCase().includes(kata)),
        );
    }, [karyawans, myKaryawanId, cariPenggantiUsulan]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        const opsi = opsiLemburSaya.find((o) => o.key === selectedTargetKey);

        transform((current) => ({
            ...current,
            lembur_id: opsi?.lemburId ?? null,
            jadwal_shift_id: opsi?.jadwalShiftId ?? null,
        }));

        post(IzinLemburController.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                reset('alasan', 'pengganti_usulan_id');
                setCariPenggantiUsulan('');
            },
        });
    };

    const jumlahPending = daftarApproval.filter(
        (i) => i.status === 'pending',
    ).length;

    return (
        <>
            <Head title="Izin Tidak Masuk Lembur" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="flex items-center gap-2 text-xl font-semibold">
                        <TimerOff className="size-5 text-primary" />
                        Izin Tidak Masuk Lembur
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Ajukan izin bila berhalangan melaksanakan perintah
                        lembur. Persetujuan dilakukan oleh Koordinator Shift
                        dengan menentukan karyawan pengganti.
                    </p>
                </div>

                {bisaApprove && (
                    <Card>
                        <CardHeader className="flex-row items-center justify-between gap-2">
                            <CardTitle className="text-base">
                                Approval Izin Lembur
                            </CardTitle>
                            {jumlahPending > 0 && (
                                <Badge variant="destructive">
                                    {jumlahPending} menunggu persetujuan
                                </Badge>
                            )}
                        </CardHeader>
                        {daftarApproval.length === 0 ? (
                            <CardContent className="text-sm text-muted-foreground">
                                Belum ada pengajuan izin tidak masuk lembur.
                            </CardContent>
                        ) : (
                            <CardContent className="divide-y border-t p-0">
                                {daftarApproval.map((izin) => (
                                    <ApprovalIzinRow
                                        key={izin.id}
                                        izin={izin}
                                        karyawans={karyawans}
                                        hariLiburDates={hariLiburDates}
                                    />
                                ))}
                            </CardContent>
                        )}
                    </Card>
                )}

                {myKaryawanId && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Form Pengajuan Izin Tidak Masuk Lembur
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {opsiLemburSaya.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Saat ini Anda tidak memiliki jadwal perintah
                                    lembur yang bisa diajukan izin.
                                </p>
                            ) : (
                                <form
                                    onSubmit={submit}
                                    className="max-w-2xl space-y-4"
                                >
                                    <div className="grid gap-2">
                                        <Label htmlFor="jadwal_shift_id">
                                            Pilih Penugasan Lembur / OT
                                        </Label>
                                        <NativeSelect
                                            id="jadwal_shift_id"
                                            value={selectedTargetKey}
                                            onChange={(e) =>
                                                setSelectedTargetKey(
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            <option value="">
                                                Pilih tanggal lembur...
                                            </option>
                                            {opsiLemburSaya.map((opsi) => (
                                                <option
                                                    key={opsi.key}
                                                    value={opsi.key}
                                                >
                                                    {opsi.label}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                        <InputError
                                            message={
                                                errors.lembur_id ??
                                                errors.jadwal_shift_id
                                            }
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="alasan">
                                            Hajat / Alasan Berhalangan Lembur
                                        </Label>
                                        <Textarea
                                            id="alasan"
                                            rows={3}
                                            placeholder="Jelaskan hajat atau alasan berhalangan melaksanakan lembur..."
                                            value={data.alasan}
                                            onChange={(e) =>
                                                setData(
                                                    'alasan',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError message={errors.alasan} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="pengganti_usulan_id">
                                            Usulan Karyawan Pengganti (opsional)
                                        </Label>
                                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-[200px_1fr]">
                                            <Input
                                                placeholder="Cari nama atau NPK..."
                                                value={cariPenggantiUsulan}
                                                onChange={(e) =>
                                                    setCariPenggantiUsulan(
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            <NativeSelect
                                                id="pengganti_usulan_id"
                                                value={data.pengganti_usulan_id}
                                                onChange={(e) =>
                                                    setData(
                                                        'pengganti_usulan_id',
                                                        e.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    Tidak mengusulkan pengganti
                                                </option>
                                                {kandidatPenggantiUsulan.map(
                                                    (k) => (
                                                        <option
                                                            key={k.id}
                                                            value={k.id}
                                                        >
                                                            {k.nama}
                                                            {k.simbol
                                                                ? ` ${k.simbol}`
                                                                : ''}{' '}
                                                            ({k.nip})
                                                        </option>
                                                    ),
                                                )}
                                            </NativeSelect>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            Pengganti final tetap akan
                                            ditentukan oleh Koordinator Shift
                                            saat menyetujui pengajuan Anda.
                                        </p>
                                        <InputError
                                            message={errors.pengganti_usulan_id}
                                        />
                                    </div>

                                    <Button
                                        type="submit"
                                        disabled={
                                            processing ||
                                            !selectedTargetKey ||
                                            data.alasan.trim() === ''
                                        }
                                    >
                                        Ajukan Izin Tidak Lembur
                                    </Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                )}

                {myKaryawanId && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Riwayat Izin Lembur Saya
                            </CardTitle>
                        </CardHeader>
                        {izinSaya.length === 0 ? (
                            <CardContent className="text-sm text-muted-foreground">
                                Belum ada riwayat pengajuan izin lembur.
                            </CardContent>
                        ) : (
                            <CardContent className="divide-y border-t p-0">
                                {izinSaya.map((izin) => {
                                    const statusInfo =
                                        STATUS_STYLE[izin.status];

                                    return (
                                        <div
                                            key={izin.id}
                                            className="space-y-1.5 p-4 text-sm"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-medium capitalize">
                                                        {formatTanggal(
                                                            izin.tanggal,
                                                        )}
                                                    </span>
                                                    {izin.shift && (
                                                        <Badge
                                                            variant="outline"
                                                            className="text-xs"
                                                        >
                                                            {
                                                                izin.shift
                                                                    .nama_shift
                                                            }{' '}
                                                            (
                                                            {formatJamShift(
                                                                izin.shift,
                                                                izin.tanggal,
                                                            )}
                                                            )
                                                        </Badge>
                                                    )}
                                                    {izin.pos_kerja && (
                                                        <Badge
                                                            variant="outline"
                                                            className="text-xs"
                                                        >
                                                            {
                                                                izin.pos_kerja
                                                                    .nama_pos
                                                            }
                                                        </Badge>
                                                    )}
                                                    <Badge
                                                        variant="outline"
                                                        className="border-orange-200 bg-orange-100 text-xs text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-300"
                                                    >
                                                        Lembur{' '}
                                                        {formatDurasiLembur(
                                                            izin.jam_lembur,
                                                        )}{' '}
                                                        &middot;{' '}
                                                        {formatPoinTul(
                                                            hitungTul(
                                                                izin.jam_lembur,
                                                                izin.tanggal,
                                                                hariLiburDates,
                                                            ).poinTul,
                                                        )}
                                                    </Badge>
                                                </div>
                                                <Badge
                                                    variant="outline"
                                                    className={cn(
                                                        'text-xs',
                                                        statusInfo.className,
                                                    )}
                                                >
                                                    {statusInfo.label}
                                                </Badge>
                                            </div>
                                            <p className="text-xs text-muted-foreground">
                                                Hajat / Alasan: {izin.alasan}
                                            </p>
                                            <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                                {izin.pengganti_usulan && (
                                                    <span>
                                                        Usulan pengganti:{' '}
                                                        {
                                                            izin
                                                                .pengganti_usulan
                                                                .nama
                                                        }{' '}
                                                        (
                                                        {
                                                            izin
                                                                .pengganti_usulan
                                                                .nip
                                                        }
                                                        )
                                                    </span>
                                                )}
                                                {izin.pengganti && (
                                                    <span className="font-medium text-foreground">
                                                        Pengganti ditetapkan:{' '}
                                                        {izin.pengganti.nama} (
                                                        {izin.pengganti.nip})
                                                    </span>
                                                )}
                                                {izin.catatan_approval && (
                                                    <span>
                                                        Catatan:{' '}
                                                        {izin.catatan_approval}
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </CardContent>
                        )}
                    </Card>
                )}
            </div>
        </>
    );
}

IzinLemburPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal Shift', href: jadwalShiftIndex() },
        { title: 'Izin Lembur', href: izinLemburIndex() },
    ],
};
