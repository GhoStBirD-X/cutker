import { Head, router, usePage } from '@inertiajs/react';
import { CalendarClock, CalendarPlus, Undo2, UserCheck } from 'lucide-react';
import { useState } from 'react';
import KonfirmasiKontrakController from '@/actions/App/Http/Controllers/Cuti/KonfirmasiKontrakController';
import { konfirmasi as tampilkanKonfirmasi } from '@/components/confirm-dialog';
import type { KonfirmasiOptions } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as konfirmasiKontrakIndex } from '@/routes/cuti/konfirmasi-kontrak';
import type { KonfirmasiKontrakCuti, Paginated } from '@/types';

type PageProps = {
    konfirmasiKontraks: Paginated<KonfirmasiKontrakCuti>;
    jumlahBisaDiperpanjangMassal: number;
};

const STATUS_LABEL: Record<KonfirmasiKontrakCuti['status'], string> = {
    menunggu: 'Menunggu Konfirmasi',
    diperpanjang: 'Diperpanjang',
    tidak_diperpanjang: 'Tidak Diperpanjang',
    diangkat_tetap: 'Diangkat Karyawan Tetap',
};

/** Tanggal setelah "YYYY-MM-DD" yang diberikan (default awal periode/kontrak baru & batas minimal tanggal berakhir). */
function tanggalSetelah(tanggal: string): string {
    const [tahun, bulan, hari] = tanggal.split('-').map(Number);
    const tanggalBerikutnya = new Date(tahun, bulan - 1, hari + 1);

    return `${tanggalBerikutnya.getFullYear()}-${String(tanggalBerikutnya.getMonth() + 1).padStart(2, '0')}-${String(tanggalBerikutnya.getDate()).padStart(2, '0')}`;
}

/** Tanggal berakhir tepat 1 tahun sejak tanggal mulai "YYYY-MM-DD" (mulai + 1 tahun - 1 hari), untuk isi cepat tombol "1 Tahun". */
function berakhirSatuTahunDari(tanggalMulai: string): string {
    const [tahun, bulan, hari] = tanggalMulai.split('-').map(Number);
    const tanggalAkhir = new Date(tahun + 1, bulan - 1, hari - 1);

    return `${tanggalAkhir.getFullYear()}-${String(tanggalAkhir.getMonth() + 1).padStart(2, '0')}-${String(tanggalAkhir.getDate()).padStart(2, '0')}`;
}

type Keputusan = 'perpanjang' | 'angkat_tetap' | 'tidak_diperpanjang';

/** Urutan kontrak terakhir dalam siklus; setelahnya karyawan diangkat tetap atau kontrak ulang ke K1. */
const AKHIR_SIKLUS_KONTRAK = 5;

function KonfirmasiRow({
    konfirmasi,
    dipilih,
    onPilih,
}: {
    konfirmasi: KonfirmasiKontrakCuti;
    dipilih: boolean;
    onPilih: (dipilih: boolean) => void;
}) {
    const defaultTanggalMulai = tanggalSetelah(konfirmasi.tanggal_batas);
    const [catatan, setCatatan] = useState('');
    const [tanggalMulaiBaru, setTanggalMulaiBaru] =
        useState(defaultTanggalMulai);
    const [tanggalAkhirKontrakBaru, setTanggalAkhirKontrakBaru] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const nama = konfirmasi.karyawan?.nama;
    const akhirK5 = konfirmasi.urutan_kontrak === AKHIR_SIKLUS_KONTRAK;
    const menunggu = konfirmasi.status === 'menunggu';
    const tinjauan = konfirmasi.tinjauan_siklus;

    const DIALOG: Record<Keputusan, KonfirmasiOptions> = {
        angkat_tetap: {
            title: `Angkat ${nama} menjadi karyawan tetap?`,
            description: tinjauan
                ? `Cuti Besar langsung didapat penuh mulai ${tanggalMulaiBaru ? formatDate(tanggalMulaiBaru) : '-'}. Bila karyawan masih di tahun pertama setelah K5, sisa Cuti Tahunan-nya dikoreksi menjadi 0.`
                : `Berlaku mulai ${tanggalMulaiBaru ? formatDate(tanggalMulaiBaru) : '-'}. Cuti Besar langsung didapat penuh sejak tanggal tersebut. Cuti Tahunan tahun pertama setelah pengangkatan tidak didapat (0), tahun berikutnya normal.`,
            confirmText: 'Angkat Tetap',
        },
        perpanjang: akhirK5
            ? {
                  title: `Kontrak ulang ${nama} ke K1?`,
                  description: tinjauan
                      ? 'Keadaan khusus: bila karyawan sedang berada di K1, sisa saldo Cuti Tahunan-nya dikoreksi menjadi 0. Hari yang sudah terpakai tidak dijadikan utang.'
                      : `Berlaku ${tanggalMulaiBaru ? formatDate(tanggalMulaiBaru) : '-'} s/d ${tanggalAkhirKontrakBaru ? formatDate(tanggalAkhirKontrakBaru) : '-'}. Keadaan khusus: hitungan kontrak kembali ke K1 dan saldo Cuti Tahunan dimulai dari 0 seperti karyawan baru.`,
                  confirmText: 'Kontrak Ulang ke K1',
              }
            : {
                  title: `Perpanjang kontrak ${nama}?`,
                  description: `Kontrak baru berlaku ${tanggalMulaiBaru ? formatDate(tanggalMulaiBaru) : '-'} s/d ${tanggalAkhirKontrakBaru ? formatDate(tanggalAkhirKontrakBaru) : '-'}. Periode Cuti Tahunan baru mengikuti tanggal mulai tersebut.`,
                  confirmText: 'Perpanjang',
              },
        tidak_diperpanjang: {
            title: `Kontrak ${nama} tidak diperpanjang?`,
            description:
                'Karyawan akan dinonaktifkan dan sisa cutinya dibuatkan kompensasi. Keputusan tidak bisa diubah.',
            confirmText: 'Tidak Diperpanjang',
            destructive: true,
        },
    };

    const batalkanKeputusan = async () => {
        if (
            !(await tampilkanKonfirmasi({
                title: `Batalkan keputusan untuk ${nama}?`,
                description:
                    'Untuk koreksi salah input. Efek keputusan ditarik kembali (saldo periode baru, Cuti Besar, dan kompensasi yang dibuat dihapus; tipe, status, dan tanggal akhir kontrak karyawan dikembalikan), lalu konfirmasi kembali menunggu untuk diputuskan ulang. Tidak bisa bila saldo baru sudah dipakai cuti atau kompensasinya sudah diproses.',
                confirmText: 'Batalkan Keputusan',
                destructive: true,
            }))
        ) {
            return;
        }

        setProcessing(true);
        router.post(
            KonfirmasiKontrakController.batalkan.url(konfirmasi.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setProcessing(false),
            },
        );
    };

    const submit = async (keputusan: Keputusan) => {
        const kurang: Record<string, string> = {};

        if (
            (keputusan === 'perpanjang' || keputusan === 'angkat_tetap') &&
            !tanggalMulaiBaru
        ) {
            kurang.tanggal_mulai_baru = 'Isi tanggal mulai berlaku.';
        }

        if (keputusan === 'perpanjang') {
            if (!tanggalAkhirKontrakBaru) {
                kurang.tanggal_akhir_kontrak_baru =
                    'Isi tanggal berakhir kontrak baru (atau klik "1 Tahun").';
            } else if (
                tanggalMulaiBaru &&
                tanggalAkhirKontrakBaru <= tanggalMulaiBaru
            ) {
                kurang.tanggal_akhir_kontrak_baru =
                    'Tanggal berakhir kontrak baru harus setelah tanggal mulai.';
            }

            if (akhirK5 && catatan.trim() === '') {
                kurang.catatan =
                    'Alasan wajib diisi untuk kontrak ulang ke K1 setelah K5.';
            }
        }

        if (Object.keys(kurang).length > 0) {
            setErrors(kurang);

            return;
        }

        setErrors({});

        if (!(await tampilkanKonfirmasi(DIALOG[keputusan]))) {
            return;
        }

        setProcessing(true);
        router.post(
            KonfirmasiKontrakController.konfirmasi.url(konfirmasi.id),
            {
                keputusan,
                catatan,
                tanggal_mulai_baru:
                    keputusan === 'perpanjang' || keputusan === 'angkat_tetap'
                        ? tanggalMulaiBaru
                        : undefined,
                tanggal_akhir_kontrak_baru:
                    keputusan === 'perpanjang'
                        ? tanggalAkhirKontrakBaru
                        : undefined,
            },
            {
                onError: (err) => setErrors(err),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <div
            className={cn(
                'flex flex-col gap-3 border-l-4 p-4 text-sm lg:flex-row lg:items-center lg:justify-between',
                menunggu
                    ? 'border-l-amber-500 bg-amber-50/40 dark:bg-amber-950/10'
                    : 'border-l-transparent',
            )}
        >
            <div className="flex items-start gap-3">
                {menunggu && (
                    <Checkbox
                        className="mt-0.5"
                        aria-label={`Pilih ${nama}`}
                        checked={dipilih && !akhirK5}
                        disabled={akhirK5}
                        title={
                            akhirK5
                                ? 'Akhir K5 harus diputuskan satu per satu'
                                : undefined
                        }
                        onCheckedChange={(v) => onPilih(v === true)}
                    />
                )}
                <div>
                    <div className="flex flex-wrap items-center gap-2 font-medium">
                        {nama} &middot;{' '}
                        {konfirmasi.saldo_cuti?.jenis_cuti?.nama_jenis}
                        <Badge variant="outline">
                            K{konfirmasi.urutan_kontrak}
                        </Badge>
                    </div>
                    <div className="text-muted-foreground">
                        Periode ke-{konfirmasi.periode_ke} berakhir{' '}
                        {formatDate(konfirmasi.tanggal_batas)}
                    </div>
                    {!menunggu && konfirmasi.tanggal_mulai_baru && (
                        <div className="text-xs text-muted-foreground">
                            Mulai berlaku{' '}
                            {formatDate(konfirmasi.tanggal_mulai_baru)}
                        </div>
                    )}
                    {konfirmasi.karyawan?.tanggal_akhir_kontrak && (
                        <div className="text-xs text-muted-foreground">
                            Kontrak saat ini berakhir{' '}
                            {formatDate(
                                konfirmasi.karyawan.tanggal_akhir_kontrak,
                            )}
                        </div>
                    )}
                    {tinjauan && (
                        <p className="mt-1 text-xs text-muted-foreground">
                            <Badge variant="outline" className="mr-1">
                                Tinjauan susulan
                            </Badge>
                            Telanjur diperpanjang melewati K5 sebelum aturan
                            siklus berlaku; saat ini berada di K
                            {konfirmasi.saldo_cuti?.periode_ke
                                ? ((konfirmasi.saldo_cuti.periode_ke - 1) %
                                      AKHIR_SIKLUS_KONTRAK) +
                                  1
                                : '-'}
                            .
                        </p>
                    )}
                    {menunggu && akhirK5 && (
                        <p className="mt-1 text-xs font-medium text-amber-800 dark:text-amber-300">
                            Akhir K5: angkat menjadi karyawan tetap, atau
                            kontrak ulang ke K1 (keadaan khusus, wajib isi
                            alasan).
                        </p>
                    )}
                </div>
            </div>
            {menunggu ? (
                <div className="flex flex-col gap-2 lg:items-end">
                    <div className="flex flex-col flex-wrap gap-2 sm:flex-row sm:items-start">
                        <div className="grid gap-1">
                            <Label
                                htmlFor={`tanggal-mulai-${konfirmasi.id}`}
                                className="text-xs text-muted-foreground"
                            >
                                {akhirK5
                                    ? 'Mulai berlaku'
                                    : 'Mulai kontrak baru'}
                            </Label>
                            <Input
                                id={`tanggal-mulai-${konfirmasi.id}`}
                                type="date"
                                value={tanggalMulaiBaru}
                                onChange={(e) =>
                                    setTanggalMulaiBaru(e.target.value)
                                }
                                className="sm:w-40"
                            />
                            <InputError message={errors.tanggal_mulai_baru} />
                        </div>
                        <div className="grid gap-1">
                            <Label
                                htmlFor={`tanggal-akhir-${konfirmasi.id}`}
                                className="text-xs text-muted-foreground"
                            >
                                {akhirK5
                                    ? 'Kontrak ulang (K1) berlaku hingga'
                                    : 'Kontrak baru berlaku hingga'}
                            </Label>
                            <div className="flex gap-1">
                                <Input
                                    id={`tanggal-akhir-${konfirmasi.id}`}
                                    type="date"
                                    min={
                                        tanggalMulaiBaru
                                            ? tanggalSetelah(tanggalMulaiBaru)
                                            : undefined
                                    }
                                    value={tanggalAkhirKontrakBaru}
                                    onChange={(e) =>
                                        setTanggalAkhirKontrakBaru(
                                            e.target.value,
                                        )
                                    }
                                    className="sm:w-40"
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        setTanggalAkhirKontrakBaru(
                                            berakhirSatuTahunDari(
                                                tanggalMulaiBaru ||
                                                    defaultTanggalMulai,
                                            ),
                                        )
                                    }
                                >
                                    1 Tahun
                                </Button>
                            </div>
                            <InputError
                                message={errors.tanggal_akhir_kontrak_baru}
                            />
                        </div>
                        <div className="grid gap-1">
                            <Label
                                htmlFor={`catatan-${konfirmasi.id}`}
                                className="text-xs text-muted-foreground"
                            >
                                {akhirK5
                                    ? 'Alasan kontrak ulang (wajib)'
                                    : 'Catatan (opsional)'}
                            </Label>
                            <Input
                                id={`catatan-${konfirmasi.id}`}
                                value={catatan}
                                onChange={(e) => setCatatan(e.target.value)}
                                className="sm:w-56"
                            />
                            <InputError message={errors.catatan} />
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {akhirK5 && (
                            <Button
                                size="sm"
                                className="gap-1.5"
                                disabled={processing}
                                onClick={() => submit('angkat_tetap')}
                            >
                                <UserCheck className="size-4" />
                                Angkat Karyawan Tetap
                            </Button>
                        )}
                        <Button
                            size="sm"
                            variant={akhirK5 ? 'outline' : 'default'}
                            disabled={processing}
                            onClick={() => submit('perpanjang')}
                        >
                            {akhirK5 ? 'Kontrak Ulang ke K1' : 'Perpanjang'}
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            className="border-destructive/50 text-destructive hover:bg-destructive/10 hover:text-destructive"
                            disabled={processing}
                            onClick={() => submit('tidak_diperpanjang')}
                        >
                            Tidak Diperpanjang
                        </Button>
                    </div>
                </div>
            ) : (
                <div className="flex flex-col items-start gap-2 md:items-end">
                    <Badge
                        variant={
                            konfirmasi.status === 'tidak_diperpanjang'
                                ? 'destructive'
                                : 'secondary'
                        }
                    >
                        {STATUS_LABEL[konfirmasi.status]}
                    </Badge>
                    {konfirmasi.bisa_dibatalkan && (
                        <Button
                            size="sm"
                            variant="ghost"
                            className="h-7 gap-1.5 text-xs text-muted-foreground"
                            disabled={processing}
                            onClick={batalkanKeputusan}
                        >
                            <Undo2 className="size-3.5" />
                            Batalkan Keputusan
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}

export default function KonfirmasiKontrakIndex() {
    const { konfirmasiKontraks, jumlahBisaDiperpanjangMassal } =
        usePage<PageProps>().props;

    // Akhir K5 tidak bisa ikut perpanjangan massal — wajib diputuskan per orang.
    const menungguDiHalaman = konfirmasiKontraks.data.filter(
        (k) =>
            k.status === 'menunggu' &&
            k.urutan_kontrak !== AKHIR_SIKLUS_KONTRAK,
    );
    const [dipilih, setDipilih] = useState<Set<number>>(new Set());
    const [semua, setSemua] = useState(false);
    const [catatanMassal, setCatatanMassal] = useState('');
    const [errorsMassal, setErrorsMassal] = useState<Record<string, string>>(
        {},
    );
    const [processingMassal, setProcessingMassal] = useState(false);

    const idDipilih = menungguDiHalaman
        .filter((k) => dipilih.has(k.id))
        .map((k) => k.id);
    const jumlahDipilih = semua
        ? jumlahBisaDiperpanjangMassal
        : idDipilih.length;
    const semuaHalamanDipilih =
        menungguDiHalaman.length > 0 &&
        idDipilih.length === menungguDiHalaman.length;

    const pilih = (id: number, nilai: boolean) => {
        setSemua(false);
        setDipilih((prev) => {
            const next = new Set(prev);

            if (nilai) {
                next.add(id);
            } else {
                next.delete(id);
            }

            return next;
        });
    };

    const pilihSemuaHalaman = (nilai: boolean) => {
        setSemua(false);
        setDipilih(
            nilai ? new Set(menungguDiHalaman.map((k) => k.id)) : new Set(),
        );
    };

    const perpanjangMassal = async () => {
        if (
            !(await tampilkanKonfirmasi({
                title: `Perpanjang kontrak ${jumlahDipilih} karyawan?`,
                description:
                    'Masing-masing diperpanjang 1 tahun dari tanggal berakhir periodenya.',
                confirmText: 'Perpanjang',
            }))
        ) {
            return;
        }

        router.post(
            KonfirmasiKontrakController.perpanjangMassal.url(),
            {
                semua,
                konfirmasi_ids: semua ? [] : idDipilih,
                catatan: catatanMassal || undefined,
            },
            {
                preserveScroll: true,
                onStart: () => setProcessingMassal(true),
                onFinish: () => setProcessingMassal(false),
                onError: (err) => setErrorsMassal(err),
                onSuccess: () => {
                    setDipilih(new Set());
                    setSemua(false);
                    setCatatanMassal('');
                    setErrorsMassal({});
                },
            },
        );
    };

    return (
        <>
            <Head title="Konfirmasi Perpanjangan Kontrak" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <h1 className="flex items-center gap-2 text-xl font-semibold">
                    <CalendarClock className="size-5 text-amber-600 dark:text-amber-400" />
                    Konfirmasi Perpanjangan Kontrak
                </h1>
                <p className="text-sm text-muted-foreground">
                    Karyawan kontrak yang periode cuti tahunannya sudah berakhir
                    tertahan di sini sampai HRD mengonfirmasi status
                    perpanjangan kontraknya. Kontrak berjalan dari K1 sampai K5;
                    setelah K5 karyawan diangkat tetap atau, dalam keadaan
                    khusus, kontrak ulang ke K1.
                </p>

                {jumlahBisaDiperpanjangMassal > 0 && (
                    <Card>
                        <CardContent className="flex flex-col gap-3">
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                                <label className="flex cursor-pointer items-center gap-2 font-medium">
                                    <Checkbox
                                        checked={semuaHalamanDipilih && !semua}
                                        disabled={
                                            menungguDiHalaman.length === 0
                                        }
                                        onCheckedChange={(v) =>
                                            pilihSemuaHalaman(v === true)
                                        }
                                    />
                                    Pilih semua di halaman ini (
                                    {menungguDiHalaman.length})
                                </label>
                                <label className="flex cursor-pointer items-center gap-2 font-medium">
                                    <Checkbox
                                        checked={semua}
                                        onCheckedChange={(v) => {
                                            setSemua(v === true);
                                            setDipilih(new Set());
                                        }}
                                    />
                                    Semua yang bisa diperpanjang (
                                    {jumlahBisaDiperpanjangMassal})
                                </label>
                            </div>
                            <div className="flex flex-col gap-2 md:flex-row md:items-start">
                                <div className="grid flex-1 gap-1">
                                    <Input
                                        placeholder="Catatan (opsional), mis. Perpanjangan kontrak gelombang Oktober"
                                        value={catatanMassal}
                                        onChange={(e) =>
                                            setCatatanMassal(e.target.value)
                                        }
                                    />
                                    <InputError
                                        message={
                                            errorsMassal.konfirmasi_ids ??
                                            errorsMassal.catatan
                                        }
                                    />
                                </div>
                                <Button
                                    className="gap-1.5"
                                    disabled={
                                        processingMassal || jumlahDipilih === 0
                                    }
                                    onClick={perpanjangMassal}
                                >
                                    <CalendarPlus className="size-4" />
                                    Perpanjang 1 Tahun ({jumlahDipilih})
                                </Button>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Kontrak baru tiap karyawan berlaku hingga tepat
                                1 tahun setelah periodenya berakhir. Untuk
                                tanggal lain atau &quot;Tidak
                                Diperpanjang&quot;, gunakan form di
                                masing-masing baris. Karyawan di akhir K5 selalu
                                dilewati dan harus diputuskan satu per satu.
                            </p>
                        </CardContent>
                    </Card>
                )}

                <Card className="gap-0 overflow-hidden py-0">
                    <CardContent className="divide-y p-0">
                        {konfirmasiKontraks.data.length === 0 && (
                            <p className="p-4 text-sm text-muted-foreground">
                                Tidak ada konfirmasi yang perlu ditindak.
                            </p>
                        )}
                        {konfirmasiKontraks.data.map((konfirmasi) => (
                            <KonfirmasiRow
                                key={konfirmasi.id}
                                konfirmasi={konfirmasi}
                                dipilih={semua || dipilih.has(konfirmasi.id)}
                                onPilih={(nilai) => pilih(konfirmasi.id, nilai)}
                            />
                        ))}
                    </CardContent>
                </Card>

                <Pagination
                    links={konfirmasiKontraks.links}
                    perPage={konfirmasiKontraks.per_page}
                />
            </div>
        </>
    );
}

KonfirmasiKontrakIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        {
            title: 'Konfirmasi Kontrak',
            href: konfirmasiKontrakIndex(),
        },
    ],
};
