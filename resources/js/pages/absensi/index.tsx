import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Award,
    Check,
    ClipboardCopy,
    ClipboardPaste,
    Clock,
    Copy,
    Download,
    Fingerprint,
    GripVertical,
    History,
    Link2,
    Lock,
    MousePointerClick,
    Pencil,
    PlusCircle,
    Puzzle,
    RefreshCw,
    RotateCcw,
    Search,
    Table2,
    TableProperties,
    Trash2,
    UserPen,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import AbsensiController from '@/actions/App/Http/Controllers/Absensi/AbsensiController';
import ImportAbsensiController from '@/actions/App/Http/Controllers/Absensi/ImportAbsensiController';
import PengajuanCutiController from '@/actions/App/Http/Controllers/Cuti/PengajuanCutiController';
import { AbsensiEditDialog } from '@/components/absensi-edit-dialog';
import type { EditableAbsensi } from '@/components/absensi-edit-dialog';
import { AbsensiImportDialog } from '@/components/absensi-import-dialog';
import { AbsensiPanduanTanda } from '@/components/absensi-panduan-tanda';
import { konfirmasi } from '@/components/confirm-dialog';
import { Pagination } from '@/components/pagination';
import { PeriodeSelector } from '@/components/periode-selector';
import type { PeriodeValue } from '@/components/periode-selector';
import { StatusAbsensiBadge } from '@/components/status-absensi-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { formatDate, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as absensiIndex } from '@/routes/absensi';
import { create as inputCutiCreate } from '@/routes/cuti/input-karyawan';
import type {
    Absensi,
    BarisMatriksAbsensi,
    Departemen,
    ImportAbsensi,
    Karyawan,
    KategoriInsentifAbsensi,
    KolomTanggalPeriode,
    ModePeriode,
    Paginated,
    PemetaanAbsensiKaryawan,
    SelAbsensiMatriks,
    Shift,
    StatusAbsensi,
} from '@/types';

type Summary = {
    total: number;
    hadir: number;
    terlambat: number;
    pulang_cepat: number;
    terlambat_pulang_cepat: number;
    scan_tidak_lengkap: number;
    cuti: number;
    sakit_dengan_surat: number;
    sakit_tanpa_surat: number;
    libur: number;
    alpha: number;
    konflik_cuti: number;
    potensi_ot: number;
    terlambat_lt_15: number;
    terlambat_gte_15: number;
    pulang_cepat_lt_4_jam: number;
    pulang_cepat_gte_4_jam: number;
};

type Filters = {
    search: string;
    departemen_id: number | null;
    karyawan_id: number | null;
    status: string | null;
    merek_mesin: string | null;
    konflik_cuti: boolean;
    potensi_ot: boolean;
    kategori_insentif: KategoriInsentifAbsensi | null;
    mode_periode: ModePeriode;
    periode_bulan: number;
    periode_tahun: number;
    dari: string | null;
    sampai: string | null;
};

type FilterForm = {
    search: string;
    departemen_id: string;
    karyawan_id: string;
    status: string;
    merek_mesin: string;
    konflik_cuti: boolean;
    potensi_ot: boolean;
    kategori_insentif: '' | KategoriInsentifAbsensi;
    mode_periode: ModePeriode;
    periode_bulan: number;
    periode_tahun: number;
    dari: string;
    sampai: string;
};

type OpsiItem = { value: string; label: string };

type PageProps = {
    absensis: Paginated<Absensi>;
    summary: Summary;
    daftarTanggal: KolomTanggalPeriode[];
    matriksAbsensi: BarisMatriksAbsensi[];
    insentifBerlaku: boolean;
    riwayatImport: ImportAbsensi[];
    pemetaanTersimpan: PemetaanAbsensiKaryawan[];
    departemens: Departemen[];
    karyawans: Pick<
        Karyawan,
        'id' | 'nip' | 'pin_absensi' | 'nama' | 'departemen_id'
    >[];
    shifts: Shift[];
    filters: Filters;
    opsiMerek: OpsiItem[];
    opsiStatus: OpsiItem[];
    bisaKelola: boolean;
    departemenTerkunciId: number | null;
};

type ActiveTab = 'matriks' | 'insentif' | 'harian' | 'riwayat';

const BATAS_TELAT_RINGAN_MENIT = 15;
const BATAS_PULANG_CEPAT_RINGAN_MENIT = 240;

const KODE_STATUS: Record<StatusAbsensi, string> = {
    hadir: 'H',
    terlambat: 'T',
    pulang_cepat: 'PC',
    terlambat_pulang_cepat: 'TP',
    scan_tidak_lengkap: 'SK',
    cuti: 'C',
    sakit_dengan_surat: 'SD',
    sakit_tanpa_surat: 'ST',
    libur: 'L',
    alpha: 'A',
};

const LABEL_STATUS: Record<StatusAbsensi, string> = {
    hadir: 'Hadir',
    terlambat: 'Terlambat',
    pulang_cepat: 'Pulang Cepat',
    terlambat_pulang_cepat: 'Terlambat & Pulang Cepat',
    scan_tidak_lengkap: 'Scan Tidak Lengkap',
    cuti: 'Cuti',
    sakit_dengan_surat: 'Sakit (Surat Dokter)',
    sakit_tanpa_surat: 'Sakit (Tanpa Surat Dokter)',
    libur: 'Libur',
    alpha: 'Alpha',
};

const WARNA_SEL_MATRIKS: Record<StatusAbsensi, string> = {
    hadir: 'bg-emerald-50/90 text-emerald-900 border-emerald-200/90 dark:bg-emerald-950/40 dark:text-emerald-200 dark:border-emerald-900',
    terlambat:
        'bg-amber-50/90 text-amber-900 border-amber-200/90 dark:bg-amber-950/40 dark:text-amber-200 dark:border-amber-900',
    pulang_cepat:
        'bg-amber-50/90 text-amber-900 border-amber-200/90 dark:bg-amber-950/40 dark:text-amber-200 dark:border-amber-900',
    terlambat_pulang_cepat:
        'bg-orange-50/90 text-orange-900 border-orange-200/90 dark:bg-orange-950/40 dark:text-orange-200 dark:border-orange-900',
    scan_tidak_lengkap:
        'bg-yellow-50/90 text-yellow-900 border-yellow-300/80 dark:bg-yellow-950/40 dark:text-yellow-200 dark:border-yellow-900',
    cuti: 'bg-sky-50/90 text-sky-900 border-sky-200/90 dark:bg-sky-950/40 dark:text-sky-200 dark:border-sky-900',
    sakit_dengan_surat:
        'bg-purple-50/90 text-purple-900 border-purple-200/90 dark:bg-purple-950/40 dark:text-purple-200 dark:border-purple-900',
    sakit_tanpa_surat:
        'bg-pink-50/90 text-pink-900 border-pink-200/90 dark:bg-pink-950/40 dark:text-pink-200 dark:border-pink-900',
    libur: 'bg-muted/70 text-muted-foreground border-border/60',
    alpha: 'bg-red-50/90 text-red-900 border-red-200/90 dark:bg-red-950/40 dark:text-red-200 dark:border-red-900',
};

const LABEL_MEREK: Record<string, string> = {
    zkteco: 'ZKTeco',
    fingerspot: 'Fingerspot',
    solution: 'Solution',
    hikvision: 'Hikvision',
    lainnya: 'Lainnya',
};

const LABEL_FORMAT: Record<string, string> = {
    log_scan: 'Log Scan',
    rekap_harian: 'Rekap Harian',
    matriks_usb: 'Matriks USB',
};

function formatJam(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    if (/^\d{2}:\d{2}/.test(iso)) {
        return iso.slice(0, 5);
    }

    const d = new Date(iso);

    if (Number.isNaN(d.getTime())) {
        return iso.slice(11, 16) || '—';
    }

    return d.toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    });
}

function apakahPulangLintasHari(
    tanggal: string,
    jamPulang: string | null,
): boolean {
    if (!jamPulang || /^\d{2}:\d{2}/.test(jamPulang)) {
        return false;
    }

    const d = new Date(jamPulang);

    if (Number.isNaN(d.getTime())) {
        return false;
    }

    const tglPulang = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

    return tglPulang > tanggal;
}

function formatDurasi(menit: number | null): string {
    if (menit === null) {
        return '—';
    }

    const jam = Math.floor(menit / 60);
    const sisa = menit % 60;

    return `${jam}j ${String(sisa).padStart(2, '0')}m`;
}

function formatRupiah(nominal: number): string {
    return `Rp ${nominal.toLocaleString('id-ID')}`;
}

function buatTooltipSel(
    baris: BarisMatriksAbsensi,
    sel: SelAbsensiMatriks,
): string {
    const bagian = [
        `${baris.nama} (${baris.nip})`,
        `Tanggal: ${formatDate(sel.tanggal)}`,
        `Status: ${LABEL_STATUS[sel.status] ?? sel.status}`,
    ];

    if (sel.shift_nama) {
        bagian.push(`Shift: ${sel.shift_nama}`);
    }

    if (sel.jam_masuk || sel.jam_pulang) {
        bagian.push(
            `Jam: ${sel.jam_masuk ?? '—'} – ${sel.jam_pulang ?? '—'}${sel.lintas_hari ? ' (+1 hari berikutnya)' : ''}`,
        );
    }

    if (sel.durasi_kerja_menit !== null) {
        bagian.push(`Durasi: ${formatDurasi(sel.durasi_kerja_menit)}`);
    }

    if (sel.menit_terlambat > 0) {
        const ketTelat =
            sel.menit_terlambat >= BATAS_TELAT_RINGAN_MENIT
                ? '≥ 15 mnt'
                : '< 15 mnt';
        bagian.push(`Terlambat: ${sel.menit_terlambat} menit (${ketTelat})`);
    }

    if (sel.menit_pulang_cepat > 0) {
        const ketPc =
            sel.menit_pulang_cepat >= BATAS_PULANG_CEPAT_RINGAN_MENIT
                ? '≥ 4 jam'
                : '< 4 jam';
        bagian.push(
            `Pulang cepat: ${formatDurasi(sel.menit_pulang_cepat)} (${sel.menit_pulang_cepat} mnt · ${ketPc})`,
        );
    }

    if (sel.konflik_cuti) {
        bagian.push('⚠ Konflik: tercatat scan pada tanggal cuti disetujui');
    }

    if (sel.potensi_ot && sel.keterangan_ot) {
        bagian.push(`⚡ Berkemungkinan OT: ${sel.keterangan_ot}`);
    }

    if (sel.terkunci_manual) {
        bagian.push('🔒 Terkunci manual (tidak berubah saat sinkronisasi ulang)');
    }

    if (sel.keterangan) {
        bagian.push(`Catatan: ${sel.keterangan}`);
    }

    return bagian.join('\n');
}

type FormatSalinMatriks =
    | 'jam'
    | 'jam_2_baris'
    | 'jam_2_baris_terpisah'
    | 'status'
    | 'lengkap';

function quoteTsvCell(nilai: string): string {
    if (
        nilai.includes('\n') ||
        nilai.includes('\t') ||
        nilai.includes('"')
    ) {
        return `"${nilai.replaceAll('"', '""')}"`;
    }

    return nilai;
}

function formatNilaiSelSalin(
    sel: SelAbsensiMatriks | undefined,
    format: FormatSalinMatriks,
): string {
    if (!sel) {
        return '';
    }

    const kode = KODE_STATUS[sel.status] ?? sel.status;
    const masuk = sel.jam_masuk ?? '—';
    const pulang = sel.jam_pulang ?? '—';
    const adaJam = Boolean(sel.jam_masuk || sel.jam_pulang);

    if (format === 'status') {
        return kode;
    }

    if (format === 'jam_2_baris') {
        if (!adaJam) {
            return kode;
        }

        return `${masuk}\n${pulang}`;
    }

    if (format === 'lengkap') {
        if (!adaJam) {
            return kode;
        }

        return `${kode} (${masuk} - ${pulang})`;
    }

    // Default: 'jam'
    if (!adaJam) {
        return kode;
    }

    return `${masuk} - ${pulang}`;
}

function buatTsvDariPilihan(
    matriksAbsensi: BarisMatriksAbsensi[],
    daftarTanggal: KolomTanggalPeriode[],
    selTerpilih: Set<string>,
    format: FormatSalinMatriks,
    sertakanHeader: boolean,
): string {
    if (selTerpilih.size === 0) {
        return '';
    }

    const barisSet = new Set<number>();
    const kolomSet = new Set<number>();

    for (const kunci of selTerpilih) {
        const [rStr, cStr] = kunci.split(':');
        const r = Number(rStr);
        const c = Number(cStr);

        if (
            !Number.isNaN(r) &&
            !Number.isNaN(c) &&
            r >= 0 &&
            r < matriksAbsensi.length &&
            c >= 0 &&
            c < daftarTanggal.length
        ) {
            barisSet.add(r);
            kolomSet.add(c);
        }
    }

    const barisUrut = Array.from(barisSet).sort((a, b) => a - b);
    const kolomUrut = Array.from(kolomSet).sort((a, b) => a - b);

    if (barisUrut.length === 0 || kolomUrut.length === 0) {
        return '';
    }

    const hasilBaris: string[] = [];
    const adalahDuaBarisBedaSel = format === 'jam_2_baris_terpisah';

    if (sertakanHeader) {
        const headerCols = [
            'NPK',
            'Nama Karyawan',
            ...(adalahDuaBarisBedaSel ? ['Baris'] : []),
            ...kolomUrut.map((c) => {
                const col = daftarTanggal[c];

                return `${col.angka} ${col.bulan_singkat} (${col.hari})`;
            }),
        ];
        hasilBaris.push(headerCols.map(quoteTsvCell).join('\t'));
    }

    for (const r of barisUrut) {
        const baris = matriksAbsensi[r];

        if (adalahDuaBarisBedaSel) {
            const nilaiMasuk = kolomUrut.map((c) => {
                if (!selTerpilih.has(`${r}:${c}`)) {
                    return '';
                }

                const sel = baris.sel[daftarTanggal[c].tanggal];

                if (!sel) {
                    return '';
                }

                const adaJam = Boolean(sel.jam_masuk || sel.jam_pulang);

                if (!adaJam) {
                    return KODE_STATUS[sel.status] ?? sel.status;
                }

                return sel.jam_masuk
                    ? sel.jam_masuk.replaceAll(':', '.')
                    : '';
            });

            const nilaiPulang = kolomUrut.map((c) => {
                if (!selTerpilih.has(`${r}:${c}`)) {
                    return '';
                }

                const sel = baris.sel[daftarTanggal[c].tanggal];

                if (!sel) {
                    return '';
                }

                return sel.jam_pulang
                    ? sel.jam_pulang.replaceAll(':', '.')
                    : '';
            });

            const rowMasuk = sertakanHeader
                ? [baris.nip, baris.nama, 'Masuk', ...nilaiMasuk]
                : nilaiMasuk;
            const rowPulang = sertakanHeader
                ? [baris.nip, baris.nama, 'Pulang', ...nilaiPulang]
                : nilaiPulang;

            hasilBaris.push(rowMasuk.map(quoteTsvCell).join('\t'));
            hasilBaris.push(rowPulang.map(quoteTsvCell).join('\t'));

            continue;
        }

        const nilaiSel = kolomUrut.map((c) => {
            if (!selTerpilih.has(`${r}:${c}`)) {
                return '';
            }

            const col = daftarTanggal[c];

            return formatNilaiSelSalin(baris.sel[col.tanggal], format);
        });

        const rowCols = sertakanHeader
            ? [baris.nip, baris.nama, ...nilaiSel]
            : nilaiSel;
        hasilBaris.push(rowCols.map(quoteTsvCell).join('\t'));
    }

    return hasilBaris.join('\n');
}

async function salinKeClipboard(teks: string): Promise<boolean> {
    if (teks === '') {
        return false;
    }

    if (navigator.clipboard && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(teks);

            return true;
        } catch {
            // Lanjut ke fallback textarea
        }
    }

    const textarea = document.createElement('textarea');
    textarea.value = teks;
    textarea.style.position = 'fixed';
    textarea.style.left = '-9999px';
    textarea.style.top = '-9999px';
    document.body.appendChild(textarea);
    textarea.focus();
    textarea.select();

    try {
        return document.execCommand('copy');
    } catch {
        return false;
    } finally {
        document.body.removeChild(textarea);
    }
}

export default function AbsensiIndex() {
    const {
        absensis,
        summary,
        daftarTanggal,
        matriksAbsensi,
        insentifBerlaku,
        riwayatImport,
        pemetaanTersimpan,
        departemens,
        karyawans,
        shifts,
        filters,
        opsiMerek,
        opsiStatus,
        bisaKelola,
        departemenTerkunciId,
    } = usePage<PageProps>().props;

    const [activeTab, setActiveTab] = useState<ActiveTab>('matriks');
    const [sinkronProcessing, setSinkronProcessing] = useState(false);
    const [editingItem, setEditingItem] = useState<EditableAbsensi | null>(
        null,
    );

    // State Mode Pilih & Copy-Paste ke Excel pada Matriks
    const [modePilih, setModePilih] = useState(false);
    const [selTerpilih, setSelTerpilih] = useState<Set<string>>(
        () => new Set(),
    );
    const [jangkarPilih, setJangkarPilih] = useState<{
        r: number;
        c: number;
    } | null>(null);
    const [seretState, setSeretState] = useState<{
        r: number;
        c: number;
        basis: Set<string>;
    } | null>(null);
    const [formatSalin, setFormatSalin] = useState<FormatSalinMatriks>('jam');
    const [sertakanHeaderSalin, setSertakanHeaderSalin] = useState(true);
    const [baruDisalin, setBaruDisalin] = useState(false);

    // State Papan Klip Internal: Copy sel terisi -> Paste ke sel kosong di matriks
    type ItemPapanKlipSel = {
        dr: number;
        dc: number;
        sumber_id: number;
        status: StatusAbsensi;
        jam_masuk: string | null;
        jam_pulang: string | null;
        lintas_hari: boolean;
    };
    type PapanKlipSel = {
        kunciAsal: Set<string>;
        jumlahBaris: number;
        jumlahKolom: number;
        items: ItemPapanKlipSel[];
    };
    const [papanKlipSel, setPapanKlipSel] = useState<PapanKlipSel | null>(
        null,
    );
    const [sedangTempel, setSedangTempel] = useState(false);

    // State Mode Susun Puzzle (pisah Masuk & Pulang + seret / klik pindah antar kolom)
    type SlotKeping = 'masuk' | 'pulang';
    type KepingAktif = {
        karyawan_id: number;
        karyawan_nama: string;
        sumber_id: number;
        sumber_tanggal: string;
        sumber_slot: SlotKeping;
        jam_label: string;
    };
    const [modePuzzle, setModePuzzle] = useState(false);
    const [kepingAktif, setKepingAktif] = useState<KepingAktif | null>(null);
    const [targetHoverPuzzle, setTargetHoverPuzzle] = useState<string | null>(
        null,
    );
    const [memindahKeping, setMemindahKeping] = useState(false);

    const keluarModePuzzle = useCallback(() => {
        setModePuzzle(false);
        setKepingAktif(null);
        setTargetHoverPuzzle(null);
    }, []);

    const eksekusiPindahKeping = useCallback(
        (
            keping: KepingAktif,
            targetKaryawanId: number,
            targetTanggal: string,
            targetSlot: SlotKeping,
        ) => {
            if (memindahKeping) {
                return;
            }

            if (keping.karyawan_id !== targetKaryawanId) {
                toast.error(
                    'Kepingan jam hanya bisa dipindahkan di baris karyawan yang sama.',
                );
                setKepingAktif(null);
                setTargetHoverPuzzle(null);

                return;
            }

            if (
                keping.sumber_tanggal === targetTanggal &&
                keping.sumber_slot === targetSlot
            ) {
                setKepingAktif(null);
                setTargetHoverPuzzle(null);

                return;
            }

            setMemindahKeping(true);
            setTargetHoverPuzzle(null);

            router.post(
                AbsensiController.pindahKeping.url(),
                {
                    sumber_id: keping.sumber_id,
                    sumber_slot: keping.sumber_slot,
                    target_tanggal: targetTanggal,
                    target_slot: targetSlot,
                },
                {
                    preserveScroll: true,
                    onFinish: () => {
                        setMemindahKeping(false);
                        setKepingAktif(null);
                    },
                },
            );
        },
        [memindahKeping],
    );

    const klikSlotPuzzle = (
        baris: BarisMatriksAbsensi,
        tanggal: string,
        slot: SlotKeping,
        sel: SelAbsensiMatriks | undefined,
    ) => {
        if (!modePuzzle || memindahKeping) {
            return;
        }

        const jamDiSlot =
            slot === 'masuk' ? sel?.jam_masuk ?? null : sel?.jam_pulang ?? null;

        // Jika sudah memegang 1 kepingan -> tempatkan/tukar ke slot yang diklik!
        if (kepingAktif) {
            if (
                kepingAktif.karyawan_id === baris.karyawan_id &&
                kepingAktif.sumber_tanggal === tanggal &&
                kepingAktif.sumber_slot === slot
            ) {
                setKepingAktif(null);

                return;
            }

            if (kepingAktif.karyawan_id === baris.karyawan_id) {
                eksekusiPindahKeping(
                    kepingAktif,
                    baris.karyawan_id,
                    tanggal,
                    slot,
                );

                return;
            }
        }

        // Belum memegang kepingan (atau klik baris karyawan lain): angkat kepingan bila slot terisi
        if (sel && jamDiSlot) {
            setKepingAktif({
                karyawan_id: baris.karyawan_id,
                karyawan_nama: baris.nama,
                sumber_id: sel.id,
                sumber_tanggal: tanggal,
                sumber_slot: slot,
                jam_label:
                    slot === 'pulang' && sel.lintas_hari
                        ? `${jamDiSlot} (+1)`
                        : jamDiSlot,
            });
        }
    };

    const ringkasanPilihan = useMemo(() => {
        const barisSet = new Set<number>();
        const kolomSet = new Set<number>();
        let jumlahTerisi = 0;
        let jumlahKosong = 0;

        for (const kunci of selTerpilih) {
            const [rStr, cStr] = kunci.split(':');
            const r = Number(rStr);
            const c = Number(cStr);
            barisSet.add(r);
            kolomSet.add(c);
            const baris = matriksAbsensi[r];
            const col = daftarTanggal[c];

            if (baris && col) {
                if (baris.sel[col.tanggal]) {
                    jumlahTerisi++;
                } else {
                    jumlahKosong++;
                }
            }
        }

        return {
            jumlahSel: selTerpilih.size,
            jumlahKaryawan: barisSet.size,
            jumlahHari: kolomSet.size,
            jumlahTerisi,
            jumlahKosong,
        };
    }, [selTerpilih, matriksAbsensi, daftarTanggal]);

    const buatPapanKlipDariPilihan = useCallback((): PapanKlipSel | null => {
        if (selTerpilih.size === 0) {
            return null;
        }

        const coords: { r: number; c: number; sel: SelAbsensiMatriks }[] = [];

        for (const kunci of selTerpilih) {
            const [rStr, cStr] = kunci.split(':');
            const r = Number(rStr);
            const c = Number(cStr);
            const baris = matriksAbsensi[r];
            const col = daftarTanggal[c];

            if (!baris || !col) {
                continue;
            }

            const sel = baris.sel[col.tanggal];

            if (sel) {
                coords.push({ r, c, sel });
            }
        }

        if (coords.length === 0) {
            return null;
        }

        const minR = Math.min(...coords.map((item) => item.r));
        const maxR = Math.max(...coords.map((item) => item.r));
        const minC = Math.min(...coords.map((item) => item.c));
        const maxC = Math.max(...coords.map((item) => item.c));

        return {
            kunciAsal: new Set(coords.map((item) => `${item.r}:${item.c}`)),
            jumlahBaris: maxR - minR + 1,
            jumlahKolom: maxC - minC + 1,
            items: coords.map((item) => ({
                dr: item.r - minR,
                dc: item.c - minC,
                sumber_id: item.sel.id,
                status: item.sel.status,
                jam_masuk: item.sel.jam_masuk,
                jam_pulang: item.sel.jam_pulang,
                lintas_hari: item.sel.lintas_hari,
            })),
        };
    }, [selTerpilih, matriksAbsensi, daftarTanggal]);

    const salinSelUntukPaste = useCallback(() => {
        if (!bisaKelola) {
            return;
        }

        const hasil = buatPapanKlipDariPilihan();

        if (!hasil) {
            toast.error(
                'Pilih minimal 1 sel yang sudah terisi untuk di-copy.',
            );

            return;
        }

        setPapanKlipSel(hasil);
        setSelTerpilih(new Set());
        setJangkarPilih(null);
        setSeretState(null);

        if (hasil.items.length === 1) {
            const satu = hasil.items[0];
            const kode = KODE_STATUS[satu.status] ?? satu.status;
            const labelJam =
                satu.jam_masuk || satu.jam_pulang
                    ? ` (${satu.jam_masuk ?? '—'}–${satu.jam_pulang ?? '—'})`
                    : '';
            toast.success(
                `Sel ${kode}${labelJam} berhasil di-copy. Pilih sel kosong (·) lalu klik Paste atau tekan Ctrl+V.`,
            );
        } else {
            toast.success(
                `${hasil.items.length} sel berhasil di-copy. Pilih sel tujuan yang kosong (·) lalu klik Paste atau tekan Ctrl+V.`,
            );
        }
    }, [bisaKelola, buatPapanKlipDariPilihan]);

    const rencanaTempel = useMemo(() => {
        if (!papanKlipSel || selTerpilih.size === 0) {
            return {
                siapTempel: [] as {
                    sumber_id: number;
                    karyawan_id: number;
                    tanggal: string;
                }[],
                jumlahDilewati: 0,
            };
        }

        const siapTempel: {
            sumber_id: number;
            karyawan_id: number;
            tanggal: string;
        }[] = [];
        const kunciTargetDipakai = new Set<string>();
        let jumlahDilewati = 0;

        const targetCoords: { r: number; c: number }[] = [];

        for (const kunci of selTerpilih) {
            const [rStr, cStr] = kunci.split(':');
            const r = Number(rStr);
            const c = Number(cStr);

            if (
                !Number.isNaN(r) &&
                !Number.isNaN(c) &&
                r >= 0 &&
                r < matriksAbsensi.length &&
                c >= 0 &&
                c < daftarTanggal.length
            ) {
                targetCoords.push({ r, c });
            }
        }

        if (targetCoords.length === 0) {
            return { siapTempel, jumlahDilewati };
        }

        const cobaTambah = (r: number, c: number, sumberId: number) => {
            if (
                r < 0 ||
                r >= matriksAbsensi.length ||
                c < 0 ||
                c >= daftarTanggal.length
            ) {
                return;
            }

            const baris = matriksAbsensi[r];
            const col = daftarTanggal[c];
            const kunci = `${baris.karyawan_id}|${col.tanggal}`;

            if (kunciTargetDipakai.has(kunci)) {
                return;
            }

            if (baris.sel[col.tanggal]) {
                jumlahDilewati++;

                return;
            }

            kunciTargetDipakai.add(kunci);
            siapTempel.push({
                sumber_id: sumberId,
                karyawan_id: baris.karyawan_id,
                tanggal: col.tanggal,
            });
        };

        // Kasus 1: 1 sel di-copy -> tempel ke seluruh sel kosong yang sedang dipilih
        if (papanKlipSel.items.length === 1) {
            const sumberId = papanKlipSel.items[0].sumber_id;

            for (const { r, c } of targetCoords) {
                cobaTambah(r, c, sumberId);
            }

            return { siapTempel, jumlahDilewati };
        }

        // Kasus 2: Banyak sel di-copy + 1 sel jangkar dipilih -> tempel sesuai pola (dr, dc)
        if (targetCoords.length === 1) {
            const { r: anchorR, c: anchorC } = targetCoords[0];

            for (const item of papanKlipSel.items) {
                cobaTambah(anchorR + item.dr, anchorC + item.dc, item.sumber_id);
            }

            return { siapTempel, jumlahDilewati };
        }

        // Kasus 3: Banyak sel di-copy + area target dipilih -> petakan berulang terhadap bounding box
        const minR = Math.min(...targetCoords.map((t) => t.r));
        const minC = Math.min(...targetCoords.map((t) => t.c));
        const petaSumber = new Map<string, number>();

        for (const item of papanKlipSel.items) {
            petaSumber.set(`${item.dr}:${item.dc}`, item.sumber_id);
        }

        for (const { r, c } of targetCoords) {
            const dr = (r - minR) % papanKlipSel.jumlahBaris;
            const dc = (c - minC) % papanKlipSel.jumlahKolom;
            const sumberId = petaSumber.get(`${dr}:${dc}`);

            if (sumberId !== undefined) {
                cobaTambah(r, c, sumberId);
            }
        }

        return { siapTempel, jumlahDilewati };
    }, [papanKlipSel, selTerpilih, matriksAbsensi, daftarTanggal]);

    const bersihkanPilihan = useCallback(() => {
        setSelTerpilih(new Set());
        setJangkarPilih(null);
        setSeretState(null);
    }, []);

    const keluarModePilih = useCallback(() => {
        setModePilih(false);
        setPapanKlipSel(null);
        bersihkanPilihan();
    }, [bersihkanPilihan]);

    const tempelSelSekarang = useCallback(() => {
        if (!bisaKelola || !papanKlipSel || sedangTempel) {
            return;
        }

        if (rencanaTempel.siapTempel.length === 0) {
            toast.error(
                rencanaTempel.jumlahDilewati > 0
                    ? 'Semua sel tujuan yang dipilih sudah terisi. Pilih sel kosong (·) untuk paste.'
                    : 'Pilih minimal 1 sel kosong (·) terlebih dahulu untuk menempelkan salinan.',
            );

            return;
        }

        setSedangTempel(true);
        router.post(
            AbsensiController.tempelSel.url(),
            { items: rencanaTempel.siapTempel },
            {
                preserveScroll: true,
                onSuccess: () => {
                    bersihkanPilihan();
                },
                onFinish: () => {
                    setSedangTempel(false);
                },
            },
        );
    }, [bisaKelola, papanKlipSel, sedangTempel, rencanaTempel, bersihkanPilihan]);

    const salinPilihanSekarang = useCallback(async () => {
        if (selTerpilih.size === 0) {
            return;
        }

        const papanInternal = bisaKelola ? buatPapanKlipDariPilihan() : null;

        if (papanInternal) {
            setPapanKlipSel(papanInternal);
        }

        const tsv = buatTsvDariPilihan(
            matriksAbsensi,
            daftarTanggal,
            selTerpilih,
            formatSalin,
            sertakanHeaderSalin,
        );

        const ok = await salinKeClipboard(tsv);

        if (ok) {
            setBaruDisalin(true);
            toast.success(
                papanInternal
                    ? `${selTerpilih.size} sel tersalin — siap paste (Ctrl+V) ke Excel maupun ke sel kosong di tabel ini.`
                    : `${selTerpilih.size} sel absensi tersalin — siap paste (Ctrl+V) ke Excel / Spreadsheet.`,
            );
            window.setTimeout(() => setBaruDisalin(false), 2000);
        } else if (papanInternal) {
            toast.success(
                `${papanInternal.items.length} sel tersalin — pilih sel kosong lalu tekan Ctrl+V / Paste.`,
            );
        } else {
            toast.error('Gagal menyalin ke clipboard browser.');
        }
    }, [
        selTerpilih,
        bisaKelola,
        buatPapanKlipDariPilihan,
        matriksAbsensi,
        daftarTanggal,
        formatSalin,
        sertakanHeaderSalin,
    ]);

    useEffect(() => {
        if (!seretState) {
            return;
        }

        const stopSeret = () => setSeretState(null);
        window.addEventListener('mouseup', stopSeret);

        return () => window.removeEventListener('mouseup', stopSeret);
    }, [seretState]);

    useEffect(() => {
        if (!modePilih && selTerpilih.size === 0 && !modePuzzle && !kepingAktif) {
            return;
        }

        const onKeyDown = (e: KeyboardEvent) => {
            const target = e.target as HTMLElement | null;
            const sedangKetik =
                target !== null &&
                (target.tagName === 'INPUT' ||
                    target.tagName === 'TEXTAREA' ||
                    target.tagName === 'SELECT' ||
                    target.isContentEditable);

            if (sedangKetik) {
                return;
            }

            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'c') {
                if (selTerpilih.size > 0 && !window.getSelection()?.toString()) {
                    e.preventDefault();
                    void salinPilihanSekarang();
                }
            } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'v') {
                if (bisaKelola && papanKlipSel && selTerpilih.size > 0) {
                    e.preventDefault();
                    tempelSelSekarang();
                }
            } else if (e.key === 'Escape') {
                if (kepingAktif) {
                    setKepingAktif(null);
                    setTargetHoverPuzzle(null);
                } else if (modePuzzle) {
                    keluarModePuzzle();
                } else if (papanKlipSel && selTerpilih.size === 0) {
                    setPapanKlipSel(null);
                } else {
                    keluarModePilih();
                }
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [
        modePilih,
        selTerpilih.size,
        modePuzzle,
        kepingAktif,
        bisaKelola,
        papanKlipSel,
        salinPilihanSekarang,
        tempelSelSekarang,
        keluarModePilih,
        keluarModePuzzle,
    ]);

    const buatBlokRentang = (
        r1: number,
        c1: number,
        r2: number,
        c2: number,
        basis?: Set<string>,
    ): Set<string> => {
        const next = new Set(basis ?? []);
        const rMin = Math.min(r1, r2);
        const rMax = Math.max(r1, r2);
        const cMin = Math.min(c1, c2);
        const cMax = Math.max(c1, c2);

        for (let r = rMin; r <= rMax; r++) {
            for (let c = cMin; c <= cMax; c++) {
                next.add(`${r}:${c}`);
            }
        }

        return next;
    };

    const mulaiSeretSel = (
        e: React.MouseEvent,
        r: number,
        c: number,
    ) => {
        if (e.button !== 0) {
            return;
        }

        if (!modePilih && !e.shiftKey) {
            return;
        }

        e.preventDefault();

        if (!modePilih) {
            setModePilih(true);
        }

        if (e.shiftKey && jangkarPilih) {
            setSelTerpilih(
                buatBlokRentang(
                    jangkarPilih.r,
                    jangkarPilih.c,
                    r,
                    c,
                    e.ctrlKey || e.metaKey ? selTerpilih : undefined,
                ),
            );

            return;
        }

        const kunci = `${r}:${c}`;
        const basis = e.ctrlKey || e.metaKey ? new Set(selTerpilih) : new Set<string>();

        if (e.ctrlKey || e.metaKey) {
            if (basis.has(kunci)) {
                basis.delete(kunci);
            } else {
                basis.add(kunci);
            }

            setSelTerpilih(basis);
            setJangkarPilih({ r, c });
            setSeretState({ r, c, basis });

            return;
        }

        // Di Mode Pilih tanpa Ctrl: klik 1x toggle jika sel itu satu-satunya terpilih, atau mulai blok baru
        if (selTerpilih.size === 1 && selTerpilih.has(kunci)) {
            setSelTerpilih(new Set());
            setJangkarPilih(null);
            setSeretState(null);

            return;
        }

        const awal = new Set(selTerpilih);

        if (awal.has(kunci)) {
            awal.delete(kunci);
            setSelTerpilih(awal);
            setJangkarPilih({ r, c });
            setSeretState(null);
        } else {
            awal.add(kunci);
            setSelTerpilih(awal);
            setJangkarPilih({ r, c });
            setSeretState({ r, c, basis: new Set(selTerpilih) });
        }
    };

    const masukSelSaatSeret = (r: number, c: number) => {
        if (!seretState) {
            return;
        }

        setSelTerpilih(
            buatBlokRentang(seretState.r, seretState.c, r, c, seretState.basis),
        );
    };

    const togglePilihBarisKaryawan = (r: number) => {
        if (!modePilih) {
            return;
        }

        let semuaTerpilih = daftarTanggal.length > 0;

        for (let c = 0; c < daftarTanggal.length; c++) {
            if (!selTerpilih.has(`${r}:${c}`)) {
                semuaTerpilih = false;
                break;
            }
        }

        const next = new Set(selTerpilih);

        for (let c = 0; c < daftarTanggal.length; c++) {
            if (semuaTerpilih) {
                next.delete(`${r}:${c}`);
            } else {
                next.add(`${r}:${c}`);
            }
        }

        setSelTerpilih(next);
    };

    const togglePilihKolomTanggal = (c: number) => {
        if (!modePilih) {
            return;
        }

        let semuaTerpilih = matriksAbsensi.length > 0;

        for (let r = 0; r < matriksAbsensi.length; r++) {
            if (!selTerpilih.has(`${r}:${c}`)) {
                semuaTerpilih = false;
                break;
            }
        }

        const next = new Set(selTerpilih);

        for (let r = 0; r < matriksAbsensi.length; r++) {
            if (semuaTerpilih) {
                next.delete(`${r}:${c}`);
            } else {
                next.add(`${r}:${c}`);
            }
        }

        setSelTerpilih(next);
    };

    const pilihSemuaMatriks = () => {
        setModePilih(true);
        setSelTerpilih(
            buatBlokRentang(
                0,
                0,
                Math.max(0, matriksAbsensi.length - 1),
                Math.max(0, daftarTanggal.length - 1),
            ),
        );
    };

    const [form, setForm] = useState<FilterForm>({
        search: filters.search ?? '',
        departemen_id: filters.departemen_id
            ? String(filters.departemen_id)
            : '',
        karyawan_id: filters.karyawan_id ? String(filters.karyawan_id) : '',
        status: filters.status ?? '',
        merek_mesin: filters.merek_mesin ?? '',
        konflik_cuti: filters.konflik_cuti ?? false,
        potensi_ot: filters.potensi_ot ?? false,
        kategori_insentif: filters.kategori_insentif ?? '',
        mode_periode: filters.mode_periode ?? 'bulanan',
        periode_bulan: filters.periode_bulan,
        periode_tahun: filters.periode_tahun,
        dari: filters.dari ?? '',
        sampai: filters.sampai ?? '',
    });

    const buildQuery = (f: FilterForm): Record<string, string> => {
        const params: Record<string, string> = {
            mode_periode: f.mode_periode,
        };

        if (f.mode_periode !== 'custom') {
            params.periode_bulan = String(f.periode_bulan);
            params.periode_tahun = String(f.periode_tahun);
        } else {
            if (f.dari) {
                params.dari = f.dari;
            }

            if (f.sampai) {
                params.sampai = f.sampai;
            }
        }

        if (f.search.trim()) {
            params.search = f.search.trim();
        }

        if (f.departemen_id) {
            params.departemen_id = f.departemen_id;
        }

        if (f.karyawan_id) {
            params.karyawan_id = f.karyawan_id;
        }

        if (f.status) {
            params.status = f.status;
        }

        if (f.merek_mesin) {
            params.merek_mesin = f.merek_mesin;
        }

        if (f.konflik_cuti) {
            params.konflik_cuti = '1';
        }

        if (f.potensi_ot) {
            params.potensi_ot = '1';
        }

        if (f.kategori_insentif) {
            params.kategori_insentif = f.kategori_insentif;
        }

        return params;
    };

    const applyFilters = (nextForm: FilterForm) => {
        setForm(nextForm);
        router.get(absensiIndex.url(), buildQuery(nextForm), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handlePeriodeChange = (nextPeriode: PeriodeValue) => {
        const nextForm: FilterForm = {
            ...form,
            mode_periode: nextPeriode.mode_periode,
            periode_bulan: nextPeriode.periode_bulan,
            periode_tahun: nextPeriode.periode_tahun,
            dari: nextPeriode.dari,
            sampai: nextPeriode.sampai,
        };

        if (nextPeriode.mode_periode !== 'custom') {
            applyFilters(nextForm);
        } else {
            setForm(nextForm);

            if (
                nextPeriode.dari &&
                nextPeriode.sampai &&
                nextPeriode.dari <= nextPeriode.sampai
            ) {
                applyFilters(nextForm);
            }
        }
    };

    const submitFilter = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters(form);
    };

    const resetFilter = () => {
        const now = new Date();
        const bulan = now.getMonth() + 1;
        const tahun = now.getFullYear();

        applyFilters({
            search: '',
            departemen_id: departemenTerkunciId
                ? String(departemenTerkunciId)
                : '',
            karyawan_id: '',
            status: '',
            merek_mesin: '',
            konflik_cuti: false,
            potensi_ot: false,
            kategori_insentif: '',
            mode_periode: 'bulanan',
            periode_bulan: bulan,
            periode_tahun: tahun,
            dari: '',
            sampai: '',
        });
    };

    const toggleQuickStatus = (status: string) => {
        applyFilters({
            ...form,
            status: form.status === status ? '' : status,
            konflik_cuti: false,
            potensi_ot: false,
            kategori_insentif: '',
        });
    };

    const toggleQuickKonflik = () => {
        applyFilters({
            ...form,
            status: '',
            potensi_ot: false,
            kategori_insentif: '',
            konflik_cuti: !form.konflik_cuti,
        });
    };

    const toggleQuickPotensiOt = () => {
        applyFilters({
            ...form,
            status: '',
            konflik_cuti: false,
            kategori_insentif: '',
            potensi_ot: !form.potensi_ot,
        });
    };

    const toggleQuickInsentif = (kategori: KategoriInsentifAbsensi) => {
        applyFilters({
            ...form,
            status: '',
            konflik_cuti: false,
            potensi_ot: false,
            kategori_insentif:
                form.kategori_insentif === kategori ? '' : kategori,
        });
    };

    const lihatHarianKaryawan = (baris: BarisMatriksAbsensi) => {
        setActiveTab('harian');
        applyFilters({
            ...form,
            search: baris.nip,
            karyawan_id: String(baris.karyawan_id),
        });
    };

    const aktifkanPeriode2120 = () => {
        applyFilters({
            ...form,
            mode_periode: 'periode_21_20',
        });
    };

    const bukaTabInsentif = () => {
        setActiveTab('insentif');

        if (form.mode_periode !== 'periode_21_20') {
            aktifkanPeriode2120();
        }
    };

    const handleSinkronkan = () => {
        setSinkronProcessing(true);
        router.post(
            AbsensiController.sinkronkan.url(),
            {
                dari: filters.dari || null,
                sampai: filters.sampai || null,
                departemen_id: form.departemen_id
                    ? Number(form.departemen_id)
                    : null,
            },
            {
                preserveScroll: true,
                onFinish: () => setSinkronProcessing(false),
            },
        );
    };

    const bukaEditDariHarian = (row: Absensi) => {
        const lintasHari =
            Boolean(row.jam_pulang) &&
            String(row.jam_pulang).slice(0, 10) > row.tanggal;

        setEditingItem({
            id: row.id,
            karyawan_nama: row.karyawan?.nama ?? '-',
            karyawan_nip: row.karyawan?.nip ?? '-',
            tanggal: row.tanggal,
            jam_masuk: row.jam_masuk,
            jam_pulang: row.jam_pulang,
            lintas_hari: lintasHari,
            shift_id: row.shift_id,
            status: row.status,
            menit_terlambat: row.menit_terlambat,
            menit_pulang_cepat: row.menit_pulang_cepat,
            konflik_cuti: row.konflik_cuti,
            terkunci_manual: row.terkunci_manual ?? false,
            keterangan: row.keterangan,
            log_scan: row.log_scan,
            potensi_ot: row.potensi_ot,
            keterangan_ot: row.keterangan_ot,
        });
    };

    const bukaEditDariSel = (
        baris: BarisMatriksAbsensi,
        sel: SelAbsensiMatriks,
    ) => {
        if (!bisaKelola) {
            return;
        }

        setEditingItem({
            id: sel.id,
            karyawan_id: baris.karyawan_id,
            karyawan_nama: baris.nama,
            karyawan_nip: baris.nip,
            tanggal: sel.tanggal,
            jam_masuk: sel.jam_masuk,
            jam_pulang: sel.jam_pulang,
            lintas_hari: sel.lintas_hari,
            shift_id: sel.shift_id,
            status: sel.status,
            menit_terlambat: sel.menit_terlambat,
            menit_pulang_cepat: sel.menit_pulang_cepat,
            konflik_cuti: sel.konflik_cuti,
            terkunci_manual: sel.terkunci_manual ?? false,
            keterangan: sel.keterangan,
            log_scan: sel.log_scan,
            potensi_ot: sel.potensi_ot,
            keterangan_ot: sel.keterangan_ot,
        });
    };

    const bukaInputManualPadaSel = (
        baris: BarisMatriksAbsensi,
        tanggal: string,
    ) => {
        if (!bisaKelola) {
            return;
        }

        setEditingItem({
            id: null,
            karyawan_id: baris.karyawan_id,
            karyawan_nama: baris.nama,
            karyawan_nip: baris.nip,
            tanggal,
            jam_masuk: null,
            jam_pulang: null,
            shift_id: null,
            status: 'sakit_dengan_surat',
            menit_terlambat: 0,
            menit_pulang_cepat: 0,
            konflik_cuti: false,
            keterangan: null,
            log_scan: null,
        });
    };

    const bukaInputManualBaru = () => {
        const defaultTgl =
            filters.dari || new Date().toISOString().slice(0, 10);

        setEditingItem({
            id: null,
            karyawan_id: null,
            tanggal: defaultTgl,
            jam_masuk: null,
            jam_pulang: null,
            shift_id: null,
            status: 'sakit_dengan_surat',
            menit_terlambat: 0,
            menit_pulang_cepat: 0,
            konflik_cuti: false,
            keterangan: null,
            log_scan: null,
        });
    };

    const hapusBatch = async (batch: ImportAbsensi) => {
        if (
            await konfirmasi({
                title: `Hapus riwayat import "${batch.nama_file}"?`,
                description: `Seluruh ${batch.jumlah_tersimpan} baris absensi yang berasal dari batch import ini akan ikut dihapus permanen.`,
                confirmText: 'Hapus Batch',
                destructive: true,
            })
        ) {
            router.delete(ImportAbsensiController.destroy.url(batch.id), {
                preserveScroll: true,
            });
        }
    };

    const hapusPemetaan = async (item: PemetaanAbsensiKaryawan) => {
        if (
            await konfirmasi({
                title: 'Hapus memori pemetaan ini?',
                description: `Pemetaan "${item.nama_di_mesin ?? item.pin_mesin ?? '-'}" → ${item.karyawan?.nama ?? '-'} tidak lagi dipakai otomatis pada import berikutnya.`,
                confirmText: 'Hapus',
                destructive: true,
            })
        ) {
            router.delete(ImportAbsensiController.hapusPemetaan.url(item.id), {
                preserveScroll: true,
            });
        }
    };

    const exportUrl = AbsensiController.exportExcel.url({
        query: buildQuery(form),
    });

    const totalTelatGabungan =
        summary.terlambat + summary.terlambat_pulang_cepat;

    const filterAktif =
        form.search.trim() !== '' ||
        (departemenTerkunciId === null && form.departemen_id !== '') ||
        form.karyawan_id !== '' ||
        form.status !== '' ||
        form.merek_mesin !== '' ||
        form.konflik_cuti ||
        form.potensi_ot ||
        form.kategori_insentif !== '';

    const totalRekapInsentif = matriksAbsensi.reduce(
        (acc, b) => ({
            hadir: acc.hadir + b.hadir,
            terlambat_lt_15: acc.terlambat_lt_15 + b.terlambat_lt_15,
            terlambat_gte_15: acc.terlambat_gte_15 + b.terlambat_gte_15,
            total_menit_terlambat:
                acc.total_menit_terlambat + b.total_menit_terlambat,
            pulang_cepat_lt_4_jam:
                acc.pulang_cepat_lt_4_jam + b.pulang_cepat_lt_4_jam,
            pulang_cepat_gte_4_jam:
                acc.pulang_cepat_gte_4_jam + b.pulang_cepat_gte_4_jam,
            total_menit_pulang_cepat:
                acc.total_menit_pulang_cepat + b.total_menit_pulang_cepat,
            scan_tidak_lengkap: acc.scan_tidak_lengkap + b.scan_tidak_lengkap,
            cuti: acc.cuti + b.cuti,
            sakit_dengan_surat: acc.sakit_dengan_surat + b.sakit_dengan_surat,
            sakit_tanpa_surat: acc.sakit_tanpa_surat + b.sakit_tanpa_surat,
            alpha: acc.alpha + b.alpha,
            hari_kosong: acc.hari_kosong + b.hari_kosong,
            insentif_nominal: acc.insentif_nominal + (b.insentif_nominal ?? 0),
        }),
        {
            hadir: 0,
            terlambat_lt_15: 0,
            terlambat_gte_15: 0,
            total_menit_terlambat: 0,
            pulang_cepat_lt_4_jam: 0,
            pulang_cepat_gte_4_jam: 0,
            total_menit_pulang_cepat: 0,
            scan_tidak_lengkap: 0,
            cuti: 0,
            sakit_dengan_surat: 0,
            sakit_tanpa_surat: 0,
            alpha: 0,
            hari_kosong: 0,
            insentif_nominal: 0,
        },
    );

    return (
        <>
            <Head title="Absensi Karyawan" />
            <div className="flex flex-1 flex-col gap-3.5 p-4 md:p-5">
                {/* 1. Header & Tombol Aksi */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-0.5">
                        <h1 className="flex items-center gap-2 text-xl font-semibold tracking-tight">
                            <Fingerprint className="size-5 text-primary" />
                            Absensi Karyawan
                        </h1>
                        <p className="text-xs text-muted-foreground sm:text-sm">
                            Monitoring kehadiran urut NPK terkecil ke terbesar
                            dengan mode Per Bulan maupun Buka–Tutup Periode
                            (21–20).
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {bisaKelola && (
                            <>
                                <AbsensiImportDialog
                                    karyawans={karyawans}
                                    opsiMerek={opsiMerek}
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={bukaInputManualBaru}
                                    className="gap-1.5"
                                >
                                    <PlusCircle className="size-3.5" />
                                    Input Manual
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={sinkronProcessing}
                                    onClick={handleSinkronkan}
                                    className="gap-1.5"
                                >
                                    {sinkronProcessing ? (
                                        <Spinner className="size-3.5" />
                                    ) : (
                                        <RefreshCw className="size-3.5" />
                                    )}
                                    Sinkronkan Cuti/Shift
                                </Button>
                            </>
                        )}
                        <Button
                            size="sm"
                            variant="outline"
                            asChild
                            className="gap-1.5"
                        >
                            <a href={exportUrl}>
                                <Download className="size-3.5" />
                                Export Excel
                            </a>
                        </Button>
                    </div>
                </div>

                {/* 2. Panel Kontrol Periode, Tab, Filter, & Strip Ringkasan */}
                <div className="space-y-3 rounded-lg border bg-card p-3.5">
                    {/* Baris A: Pemilih Periode & Tab Tampilan */}
                    <div className="flex flex-wrap items-center justify-between gap-2.5">
                        <PeriodeSelector
                            value={{
                                mode_periode: form.mode_periode,
                                periode_bulan: form.periode_bulan,
                                periode_tahun: form.periode_tahun,
                                dari: form.dari,
                                sampai: form.sampai,
                            }}
                            onChange={handlePeriodeChange}
                        />

                        <div
                            role="tablist"
                            aria-label="Mode Tampilan Absensi"
                            className="inline-flex rounded-lg border bg-muted/50 p-0.5 text-xs"
                        >
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'matriks'}
                                onClick={() => setActiveTab('matriks')}
                                className={cn(
                                    'inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 font-medium transition-colors',
                                    activeTab === 'matriks'
                                        ? 'bg-background text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <TableProperties className="size-3.5" />
                                Matriks ({matriksAbsensi.length})
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'insentif'}
                                onClick={bukaTabInsentif}
                                className={cn(
                                    'inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 font-medium transition-colors',
                                    activeTab === 'insentif'
                                        ? 'bg-background text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Award className="size-3.5" />
                                Rekap Insentif ({matriksAbsensi.length})
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'harian'}
                                onClick={() => setActiveTab('harian')}
                                className={cn(
                                    'inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 font-medium transition-colors',
                                    activeTab === 'harian'
                                        ? 'bg-background text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Table2 className="size-3.5" />
                                Harian ({absensis.total})
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'riwayat'}
                                onClick={() => setActiveTab('riwayat')}
                                className={cn(
                                    'inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 font-medium transition-colors',
                                    activeTab === 'riwayat'
                                        ? 'bg-background text-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <History className="size-3.5" />
                                Riwayat ({riwayatImport.length})
                            </button>
                        </div>
                    </div>

                    {/* Baris B: Filter Pencarian & Dropdown */}
                    {activeTab !== 'riwayat' && (
                        <>
                            <form
                                onSubmit={submitFilter}
                                className="grid grid-cols-1 gap-2 border-t pt-3 sm:grid-cols-2 lg:flex lg:flex-wrap lg:items-center"
                            >
                                <div className="relative lg:w-60">
                                    <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        placeholder="Cari nama, NPK (K-...), atau PIN..."
                                        value={form.search}
                                        onChange={(e) =>
                                            setForm((prev) => ({
                                                ...prev,
                                                search: e.target.value,
                                                karyawan_id: '',
                                            }))
                                        }
                                        className="h-8 pl-8 text-xs"
                                    />
                                </div>

                                <NativeSelect
                                    disabled={departemenTerkunciId !== null}
                                    value={form.departemen_id}
                                    onChange={(e) =>
                                        applyFilters({
                                            ...form,
                                            departemen_id: e.target.value,
                                        })
                                    }
                                    className="h-8 text-xs lg:w-44"
                                    aria-label="Filter departemen"
                                >
                                    {departemenTerkunciId === null && (
                                        <option value="">
                                            Semua Departemen
                                        </option>
                                    )}
                                    {departemens.map((d) => (
                                        <option key={d.id} value={String(d.id)}>
                                            {d.nama_departemen}
                                        </option>
                                    ))}
                                </NativeSelect>

                                <NativeSelect
                                    value={form.status}
                                    onChange={(e) =>
                                        applyFilters({
                                            ...form,
                                            status: e.target.value,
                                            konflik_cuti: false,
                                            kategori_insentif: '',
                                        })
                                    }
                                    className="h-8 text-xs lg:w-44"
                                    aria-label="Filter status"
                                >
                                    <option value="">Semua Status</option>
                                    {opsiStatus.map((s) => (
                                        <option key={s.value} value={s.value}>
                                            {s.label}
                                        </option>
                                    ))}
                                </NativeSelect>

                                <NativeSelect
                                    value={form.merek_mesin}
                                    onChange={(e) =>
                                        applyFilters({
                                            ...form,
                                            merek_mesin: e.target.value,
                                        })
                                    }
                                    className="h-8 text-xs lg:w-36"
                                    aria-label="Filter merek mesin"
                                >
                                    <option value="">Semua Merek</option>
                                    {opsiMerek.map((m) => (
                                        <option key={m.value} value={m.value}>
                                            {m.label}
                                        </option>
                                    ))}
                                </NativeSelect>

                                <div className="flex items-center gap-1.5">
                                    <Button
                                        type="submit"
                                        size="sm"
                                        className="h-8 text-xs"
                                    >
                                        Cari
                                    </Button>
                                    {filterAktif && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={resetFilter}
                                            className="h-8 gap-1 text-xs text-muted-foreground"
                                        >
                                            <RotateCcw className="size-3.5" />
                                            Reset
                                        </Button>
                                    )}
                                </div>
                            </form>

                            {/* Baris C: Strip Ringkasan Klik-Cepat (Label Jelas) */}
                            <div className="flex flex-wrap items-center gap-1.5 border-t pt-2.5 text-xs">
                                <span className="mr-1 text-[11px] font-medium text-muted-foreground">
                                    Filter cepat:
                                </span>
                                <button
                                    type="button"
                                    onClick={() =>
                                        applyFilters({
                                            ...form,
                                            status: '',
                                            konflik_cuti: false,
                                            potensi_ot: false,
                                            kategori_insentif: '',
                                        })
                                    }
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                        !form.status &&
                                            !form.konflik_cuti &&
                                            !form.potensi_ot &&
                                            !form.kategori_insentif
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'bg-muted/40 text-muted-foreground hover:bg-muted',
                                    )}
                                >
                                    <span>Semua</span>
                                    <span className="font-semibold">
                                        {summary.total}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => toggleQuickStatus('hadir')}
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                        form.status === 'hadir'
                                            ? 'border-emerald-600 bg-emerald-600 text-white'
                                            : 'border-emerald-200 bg-emerald-50/80 text-emerald-800 hover:bg-emerald-100 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300',
                                    )}
                                >
                                    <span>Hadir</span>
                                    <span className="font-semibold">
                                        {summary.hadir}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() =>
                                        toggleQuickStatus('terlambat')
                                    }
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                        form.status === 'terlambat'
                                            ? 'border-amber-600 bg-amber-600 text-white'
                                            : 'border-amber-200 bg-amber-50/80 text-amber-800 hover:bg-amber-100 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300',
                                    )}
                                >
                                    <span>Terlambat</span>
                                    <span className="font-semibold">
                                        {totalTelatGabungan}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() =>
                                        toggleQuickStatus('pulang_cepat')
                                    }
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                        form.status === 'pulang_cepat'
                                            ? 'border-amber-600 bg-amber-600 text-white'
                                            : 'border-amber-200 bg-amber-50/60 text-amber-800 hover:bg-amber-100 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-300',
                                    )}
                                >
                                    <span>Pulang Cepat</span>
                                    <span className="font-semibold">
                                        {summary.pulang_cepat}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() =>
                                        toggleQuickStatus('scan_tidak_lengkap')
                                    }
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                        form.status === 'scan_tidak_lengkap'
                                            ? 'border-yellow-600 bg-yellow-600 text-white'
                                            : 'border-yellow-300 bg-yellow-50/80 text-yellow-900 hover:bg-yellow-100 dark:border-yellow-900 dark:bg-yellow-950/40 dark:text-yellow-300',
                                    )}
                                >
                                    <span>Scan Kurang</span>
                                    <span className="font-semibold">
                                        {summary.scan_tidak_lengkap}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => toggleQuickStatus('cuti')}
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                        form.status === 'cuti'
                                            ? 'border-sky-600 bg-sky-600 text-white'
                                            : 'border-sky-200 bg-sky-50/80 text-sky-800 hover:bg-sky-100 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-300',
                                    )}
                                >
                                    <span>Cuti</span>
                                    <span className="font-semibold">
                                        {summary.cuti}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() =>
                                        toggleQuickStatus('sakit_dengan_surat')
                                    }
                                    title="Izin sakit dengan surat dokter"
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                        form.status === 'sakit_dengan_surat'
                                            ? 'border-purple-600 bg-purple-600 text-white'
                                            : 'border-purple-200 bg-purple-50/80 text-purple-800 hover:bg-purple-100 dark:border-purple-900 dark:bg-purple-950/40 dark:text-purple-300',
                                    )}
                                >
                                    <span>Sakit (SD)</span>
                                    <span className="font-semibold">
                                        {summary.sakit_dengan_surat}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() =>
                                        toggleQuickStatus('sakit_tanpa_surat')
                                    }
                                    title="Izin sakit tanpa surat dokter"
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                        form.status === 'sakit_tanpa_surat'
                                            ? 'border-pink-600 bg-pink-600 text-white'
                                            : 'border-pink-200 bg-pink-50/80 text-pink-800 hover:bg-pink-100 dark:border-pink-900 dark:bg-pink-950/40 dark:text-pink-300',
                                    )}
                                >
                                    <span>Sakit (ST)</span>
                                    <span className="font-semibold">
                                        {summary.sakit_tanpa_surat}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => toggleQuickStatus('alpha')}
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                        form.status === 'alpha'
                                            ? 'border-red-600 bg-red-600 text-white'
                                            : 'border-red-200 bg-red-50/80 text-red-800 hover:bg-red-100 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300',
                                    )}
                                >
                                    <span>Alpha</span>
                                    <span className="font-semibold">
                                        {summary.alpha}
                                    </span>
                                </button>

                                {summary.konflik_cuti > 0 && (
                                    <button
                                        type="button"
                                        onClick={toggleQuickKonflik}
                                        className={cn(
                                            'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                            form.konflik_cuti
                                                ? 'border-orange-600 bg-orange-600 text-white'
                                                : 'border-orange-300 bg-orange-100 text-orange-900 hover:bg-orange-200 dark:border-orange-800 dark:bg-orange-950/60 dark:text-orange-200',
                                        )}
                                    >
                                        <AlertTriangle className="size-3" />
                                        <span>Konflik Cuti</span>
                                        <span className="font-semibold">
                                            {summary.konflik_cuti}
                                        </span>
                                    </button>
                                )}

                                {summary.potensi_ot > 0 && (
                                    <button
                                        type="button"
                                        onClick={toggleQuickPotensiOt}
                                        title="Filter baris yang berkemungkinan Lembur (OT): hadir di akhir pekan/libur, pulang ≥ 45m lebih lama, atau masuk awal ≥ 45m dengan kelebihan durasi"
                                        className={cn(
                                            'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                            form.potensi_ot
                                                ? 'border-violet-600 bg-violet-600 text-white'
                                                : 'border-violet-300 bg-violet-100 text-violet-900 hover:bg-violet-200 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-200',
                                        )}
                                    >
                                        <Clock className="size-3" />
                                        <span>Potensi OT</span>
                                        <span className="font-semibold">
                                            {summary.potensi_ot}
                                        </span>
                                    </button>
                                )}

                                <span
                                    aria-hidden="true"
                                    className="mx-1 hidden h-4 w-px bg-border sm:inline-block"
                                />
                                <span className="text-[11px] font-medium text-muted-foreground">
                                    Insentif:
                                </span>

                                <button
                                    type="button"
                                    onClick={() =>
                                        toggleQuickInsentif('terlambat_lt_15')
                                    }
                                    title="Filter keterlambatan kurang dari 15 menit (1–14 menit)"
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                        form.kategori_insentif ===
                                            'terlambat_lt_15'
                                            ? 'border-amber-600 bg-amber-600 text-white'
                                            : 'border-amber-200 bg-amber-50/70 text-amber-800 hover:bg-amber-100 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300',
                                    )}
                                >
                                    <span>Telat &lt; 15m</span>
                                    <span className="font-semibold">
                                        {summary.terlambat_lt_15}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() =>
                                        toggleQuickInsentif('terlambat_gte_15')
                                    }
                                    title="Filter keterlambatan 15 menit atau lebih (≥ 15 menit)"
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                        form.kategori_insentif ===
                                            'terlambat_gte_15'
                                            ? 'border-orange-600 bg-orange-600 text-white'
                                            : 'border-orange-300 bg-orange-50 text-orange-900 hover:bg-orange-100 dark:border-orange-900 dark:bg-orange-950/50 dark:text-orange-300',
                                    )}
                                >
                                    <span>Telat &ge; 15m</span>
                                    <span className="font-semibold">
                                        {summary.terlambat_gte_15}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() =>
                                        toggleQuickInsentif(
                                            'pulang_cepat_lt_4_jam',
                                        )
                                    }
                                    title="Filter pulang cepat kurang dari 4 jam (< 240 menit)"
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                        form.kategori_insentif ===
                                            'pulang_cepat_lt_4_jam'
                                            ? 'border-amber-600 bg-amber-600 text-white'
                                            : 'border-amber-200 bg-amber-50/70 text-amber-800 hover:bg-amber-100 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300',
                                    )}
                                >
                                    <span>PC &lt; 4j</span>
                                    <span className="font-semibold">
                                        {summary.pulang_cepat_lt_4_jam}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() =>
                                        toggleQuickInsentif(
                                            'pulang_cepat_gte_4_jam',
                                        )
                                    }
                                    title="Filter pulang cepat 4 jam atau lebih (≥ 240 menit)"
                                    className={cn(
                                        'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 tabular-nums transition-colors',
                                        form.kategori_insentif ===
                                            'pulang_cepat_gte_4_jam'
                                            ? 'border-rose-600 bg-rose-600 text-white'
                                            : 'border-rose-300 bg-rose-50 text-rose-900 hover:bg-rose-100 dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-300',
                                    )}
                                >
                                    <span>PC &ge; 4j</span>
                                    <span className="font-semibold">
                                        {summary.pulang_cepat_gte_4_jam}
                                    </span>
                                </button>
                            </div>
                        </>
                    )}
                </div>

                {/* 3. Panduan Tanda & Kode Warna (untuk Tab Matriks & Harian) */}
                {activeTab !== 'riwayat' && (
                    <AbsensiPanduanTanda bisaKelola={bisaKelola} />
                )}

                {/* TAB 1: TABEL MATRIKS MONITORING (KARYAWAN × TANGGAL) */}
                {activeTab === 'matriks' && (
                    <div className="overflow-hidden rounded-lg border bg-card shadow-2xs">
                        {matriksAbsensi.length === 0 ? (
                            <div className="flex flex-col items-center justify-center gap-2 p-12 text-center">
                                <Fingerprint className="size-8 text-muted-foreground/40" />
                                <p className="text-sm font-medium text-muted-foreground">
                                    Belum ada data absensi pada periode ini.
                                </p>
                                {bisaKelola && (
                                    <p className="text-xs text-muted-foreground">
                                        Klik tombol{' '}
                                        <strong>Import Excel Mesin</strong> di
                                        kanan atas untuk mengunggah file export
                                        dari mesin sidik jari.
                                    </p>
                                )}
                            </div>
                        ) : (
                            <>
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b bg-muted/30 px-3.5 py-2 text-xs text-muted-foreground">
                                    <span>
                                        Menampilkan{' '}
                                        <strong className="text-foreground">
                                            {matriksAbsensi.length} karyawan
                                        </strong>{' '}
                                        (urut NPK terkecil &rarr; terbesar)
                                    </span>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {bisaKelola &&
                                            !modePilih &&
                                            !modePuzzle && (
                                                <span className="hidden lg:inline">
                                                    Klik sel untuk edit ·
                                                    Shift+Klik untuk pilih &amp;
                                                    salin
                                                </span>
                                            )}
                                        {bisaKelola && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant={
                                                    modePuzzle
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                className={cn(
                                                    'h-7 gap-1.5 text-xs',
                                                    modePuzzle &&
                                                        'bg-indigo-600 text-white hover:bg-indigo-700',
                                                )}
                                                onClick={() => {
                                                    if (modePuzzle) {
                                                        keluarModePuzzle();
                                                    } else {
                                                        keluarModePilih();
                                                        setModePuzzle(true);
                                                    }
                                                }}
                                            >
                                                <Puzzle className="size-3.5" />
                                                {modePuzzle
                                                    ? 'Mode Puzzle Aktif'
                                                    : 'Susun Puzzle'}
                                            </Button>
                                        )}
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant={
                                                modePilih
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            className="h-7 gap-1.5 text-xs"
                                            onClick={() => {
                                                if (modePilih) {
                                                    keluarModePilih();
                                                } else {
                                                    keluarModePuzzle();
                                                    setModePilih(true);
                                                }
                                            }}
                                        >
                                            <MousePointerClick className="size-3.5" />
                                            {modePilih
                                                ? 'Mode Pilih Aktif'
                                                : 'Mode Pilih & Salin'}
                                        </Button>
                                    </div>
                                </div>

                                {modePuzzle && (
                                    <div className="flex flex-wrap items-center justify-between gap-2 border-b bg-indigo-50/85 px-3.5 py-2 text-xs dark:bg-indigo-950/40">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Badge
                                                variant="secondary"
                                                className="gap-1 bg-indigo-600 text-white hover:bg-indigo-600"
                                            >
                                                <Puzzle className="size-3" />
                                                Susun Puzzle
                                            </Badge>
                                            {memindahKeping ? (
                                                <span className="inline-flex items-center gap-1.5 font-medium text-indigo-950 dark:text-indigo-100">
                                                    <Spinner className="size-3.5" />
                                                    Memindahkan &amp; menghitung
                                                    ulang...
                                                </span>
                                            ) : kepingAktif ? (
                                                <span className="text-indigo-950 dark:text-indigo-100">
                                                    Memegang{' '}
                                                    <strong className="rounded bg-indigo-600/15 px-1.5 py-0.5 font-mono">
                                                        {kepingAktif.jam_label}
                                                    </strong>{' '}
                                                    ({kepingAktif.karyawan_nama}{' '}
                                                    &middot;{' '}
                                                    {formatDate(
                                                        kepingAktif.sumber_tanggal,
                                                    )}{' '}
                                                    &middot;{' '}
                                                    {kepingAktif.sumber_slot ===
                                                    'masuk'
                                                        ? 'Masuk'
                                                        : 'Pulang'}
                                                    ) — klik slot{' '}
                                                    <strong>M</strong> /{' '}
                                                    <strong>P</strong> di
                                                    tanggal tujuan pada baris
                                                    yang sama
                                                </span>
                                            ) : (
                                                <span className="text-indigo-950/90 dark:text-indigo-100/90">
                                                    Slot{' '}
                                                    <strong>Masuk (M)</strong>{' '}
                                                    dan{' '}
                                                    <strong>Pulang (P)</strong>{' '}
                                                    terpisah.{' '}
                                                    <strong>Seret</strong>{' '}
                                                    kepingan jam ke kolom/slot
                                                    mana saja (atau{' '}
                                                    <strong>klik</strong>{' '}
                                                    kepingan lalu klik slot
                                                    tujuan). Hasil otomatis
                                                    dikunci.
                                                </span>
                                            )}
                                        </div>

                                        <div className="flex items-center gap-1.5">
                                            {kepingAktif && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-7 bg-background text-xs"
                                                    onClick={() => {
                                                        setKepingAktif(null);
                                                        setTargetHoverPuzzle(
                                                            null,
                                                        );
                                                    }}
                                                >
                                                    Batal Pegang (Esc)
                                                </Button>
                                            )}
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                className="h-7 gap-1 text-xs"
                                                onClick={keluarModePuzzle}
                                            >
                                                <X className="size-3.5" />
                                                Selesai
                                            </Button>
                                        </div>
                                    </div>
                                )}

                                {(modePilih || selTerpilih.size > 0) && (
                                    <div className="space-y-2 border-b bg-blue-50/80 px-3.5 py-2 text-xs dark:bg-blue-950/35">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge
                                                    variant="secondary"
                                                    className="bg-blue-600 text-white hover:bg-blue-600"
                                                >
                                                    {ringkasanPilihan.jumlahSel}{' '}
                                                    sel
                                                </Badge>
                                                {ringkasanPilihan.jumlahSel >
                                                0 ? (
                                                    <span className="text-blue-950 dark:text-blue-100">
                                                        <strong>
                                                            {
                                                                ringkasanPilihan.jumlahKaryawan
                                                            }{' '}
                                                            karyawan
                                                        </strong>{' '}
                                                        &times;{' '}
                                                        <strong>
                                                            {
                                                                ringkasanPilihan.jumlahHari
                                                            }{' '}
                                                            hari
                                                        </strong>{' '}
                                                        terpilih
                                                        {bisaKelola && (
                                                            <span className="ml-1 opacity-75">
                                                                (
                                                                {
                                                                    ringkasanPilihan.jumlahTerisi
                                                                }{' '}
                                                                terisi,{' '}
                                                                {
                                                                    ringkasanPilihan.jumlahKosong
                                                                }{' '}
                                                                kosong)
                                                            </span>
                                                        )}
                                                    </span>
                                                ) : papanKlipSel ? (
                                                    <span className="text-emerald-950 dark:text-emerald-100">
                                                        Sekarang klik/seret sel{' '}
                                                        <strong>
                                                            kosong (&middot;)
                                                        </strong>{' '}
                                                        tujuan lalu klik{' '}
                                                        <strong>Paste</strong>{' '}
                                                        atau tekan{' '}
                                                        <kbd className="rounded border bg-background px-1 py-0.5 font-mono text-[10px]">
                                                            Ctrl+V
                                                        </kbd>
                                                    </span>
                                                ) : (
                                                    <span className="text-blue-900/80 dark:text-blue-200/80">
                                                        Klik atau seret sel
                                                        (atau klik Nama /
                                                        Tanggal) untuk memilih
                                                        area, lalu tekan{' '}
                                                        <kbd className="rounded border bg-background px-1 py-0.5 font-mono text-[10px]">
                                                            Ctrl+C
                                                        </kbd>
                                                    </span>
                                                )}
                                            </div>

                                            <div className="flex flex-wrap items-center gap-2">
                                                <NativeSelect
                                                    aria-label="Format salin ke Excel"
                                                    value={formatSalin}
                                                    onChange={(e) =>
                                                        setFormatSalin(
                                                            e.target
                                                                .value as FormatSalinMatriks,
                                                        )
                                                    }
                                                    className="h-7 w-auto bg-background text-xs"
                                                >
                                                    <option value="jam">
                                                        Jam (07:00 - 15:30)
                                                    </option>
                                                    <option value="jam_2_baris_terpisah">
                                                        Jam 2 Baris Beda Sel
                                                        (07.00 / 15.30)
                                                    </option>
                                                    <option value="jam_2_baris">
                                                        Jam 2 Baris 1 Sel
                                                        (Atas/Bawah)
                                                    </option>
                                                    <option value="status">
                                                        Kode Status (H / T / SK)
                                                    </option>
                                                    <option value="lengkap">
                                                        Lengkap (H 07:00-15:30)
                                                    </option>
                                                </NativeSelect>

                                                <label className="flex cursor-pointer items-center gap-1.5 text-blue-950 dark:text-blue-100">
                                                    <Checkbox
                                                        checked={
                                                            sertakanHeaderSalin
                                                        }
                                                        onCheckedChange={(v) =>
                                                            setSertakanHeaderSalin(
                                                                Boolean(v),
                                                            )
                                                        }
                                                    />
                                                    <span>
                                                        Header Nama &amp;
                                                        Tanggal
                                                    </span>
                                                </label>

                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-7 bg-background text-xs"
                                                    onClick={pilihSemuaMatriks}
                                                >
                                                    Pilih Semua
                                                </Button>

                                                {selTerpilih.size > 0 && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        className="h-7 text-xs"
                                                        onClick={
                                                            bersihkanPilihan
                                                        }
                                                    >
                                                        Bersihkan
                                                    </Button>
                                                )}

                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    className="h-7 gap-1.5 text-xs"
                                                    disabled={
                                                        selTerpilih.size === 0
                                                    }
                                                    onClick={() =>
                                                        void salinPilihanSekarang()
                                                    }
                                                >
                                                    {baruDisalin ? (
                                                        <>
                                                            <Check className="size-3.5" />
                                                            Tersalin!
                                                        </>
                                                    ) : (
                                                        <>
                                                            <Copy className="size-3.5" />
                                                            Salin ke Excel
                                                        </>
                                                    )}
                                                </Button>

                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    className="size-7"
                                                    title="Keluar Mode Pilih (Esc)"
                                                    onClick={keluarModePilih}
                                                >
                                                    <X className="size-3.5" />
                                                </Button>
                                            </div>
                                        </div>

                                        {bisaKelola && (
                                            <div className="flex flex-wrap items-center justify-between gap-2 border-t border-blue-200/80 pt-2 dark:border-blue-800/70">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-medium text-blue-950 dark:text-blue-100">
                                                        Copy &amp; Paste Antar
                                                        Sel:
                                                    </span>
                                                    {papanKlipSel ? (
                                                        <span className="inline-flex items-center gap-1.5 rounded-md border border-emerald-300 bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
                                                            <ClipboardCopy className="size-3 shrink-0" />
                                                            {papanKlipSel.items
                                                                .length ===
                                                            1 ? (
                                                                <span>
                                                                    Disalin:{' '}
                                                                    <strong>
                                                                        {KODE_STATUS[
                                                                            papanKlipSel
                                                                                .items[0]
                                                                                .status
                                                                        ] ??
                                                                            papanKlipSel
                                                                                .items[0]
                                                                                .status}
                                                                    </strong>
                                                                    {(papanKlipSel
                                                                        .items[0]
                                                                        .jam_masuk ||
                                                                        papanKlipSel
                                                                            .items[0]
                                                                            .jam_pulang) &&
                                                                        ` (${papanKlipSel.items[0].jam_masuk ?? '—'}–${papanKlipSel.items[0].jam_pulang ?? '—'}${papanKlipSel.items[0].lintas_hari ? ' +1' : ''})`}
                                                                </span>
                                                            ) : (
                                                                <span>
                                                                    Disalin:{' '}
                                                                    <strong>
                                                                        {
                                                                            papanKlipSel
                                                                                .items
                                                                                .length
                                                                        }{' '}
                                                                        sel
                                                                    </strong>{' '}
                                                                    (
                                                                    {
                                                                        papanKlipSel.jumlahBaris
                                                                    }
                                                                    &times;
                                                                    {
                                                                        papanKlipSel.jumlahKolom
                                                                    }
                                                                    )
                                                                </span>
                                                            )}
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    setPapanKlipSel(
                                                                        null,
                                                                    )
                                                                }
                                                                title="Kosongkan salinan sel"
                                                                className="ml-0.5 rounded p-0.5 hover:bg-emerald-200/70 dark:hover:bg-emerald-900"
                                                            >
                                                                <X className="size-3" />
                                                            </button>
                                                        </span>
                                                    ) : (
                                                        <span className="text-[11px] text-blue-900/75 dark:text-blue-200/75">
                                                            Pilih 1 atau banyak
                                                            sel terisi &rarr;
                                                            klik{' '}
                                                            <strong>
                                                                Copy Sel
                                                            </strong>{' '}
                                                            &rarr; pilih sel
                                                            kosong (&middot;)
                                                            &rarr; klik{' '}
                                                            <strong>
                                                                Paste
                                                            </strong>{' '}
                                                            (sel terisi tidak
                                                            tertimpa).
                                                        </span>
                                                    )}
                                                    {papanKlipSel &&
                                                        rencanaTempel.jumlahDilewati >
                                                            0 && (
                                                            <span className="text-[11px] text-amber-800 dark:text-amber-300">
                                                                (
                                                                {
                                                                    rencanaTempel.jumlahDilewati
                                                                }{' '}
                                                                sel sudah terisi
                                                                akan dilewati)
                                                            </span>
                                                        )}
                                                </div>

                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        className="h-7 gap-1.5 bg-background text-xs"
                                                        disabled={
                                                            ringkasanPilihan.jumlahTerisi ===
                                                            0
                                                        }
                                                        onClick={
                                                            salinSelUntukPaste
                                                        }
                                                    >
                                                        <ClipboardCopy className="size-3.5" />
                                                        Copy Sel
                                                        {ringkasanPilihan.jumlahTerisi >
                                                            0 &&
                                                            ` (${ringkasanPilihan.jumlahTerisi})`}
                                                    </Button>

                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        className={cn(
                                                            'h-7 gap-1.5 text-xs',
                                                            rencanaTempel
                                                                .siapTempel
                                                                .length > 0 &&
                                                                'bg-emerald-600 text-white hover:bg-emerald-700',
                                                        )}
                                                        disabled={
                                                            !papanKlipSel ||
                                                            rencanaTempel
                                                                .siapTempel
                                                                .length === 0 ||
                                                            sedangTempel
                                                        }
                                                        onClick={
                                                            tempelSelSekarang
                                                        }
                                                    >
                                                        {sedangTempel ? (
                                                            <Spinner className="size-3.5" />
                                                        ) : (
                                                            <ClipboardPaste className="size-3.5" />
                                                        )}
                                                        Paste ke Sel Kosong
                                                        {rencanaTempel
                                                            .siapTempel.length >
                                                            0 &&
                                                            ` (${rencanaTempel.siapTempel.length})`}
                                                    </Button>
                                                </div>
                                            </div>
                                        )}
                                    </div>
                                )}
                                {daftarTanggal.length === 0 &&
                                    matriksAbsensi.length > 0 && (
                                        <div className="flex items-center gap-2 border-b bg-amber-50/90 px-3.5 py-2 text-xs text-amber-950 dark:bg-amber-950/40 dark:text-amber-200">
                                            <AlertTriangle className="size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                                            <span>
                                                Kolom tanggal harian tidak
                                                ditampilkan karena rentang
                                                kustom melebihi 366 hari (hanya
                                                ringkasan per karyawan).
                                                Perkecil rentang tanggal atau
                                                buka tab{' '}
                                                <strong>Harian</strong> untuk
                                                melihat rincian per tanggal.
                                            </span>
                                        </div>
                                    )}
                                <div
                                    className={cn(
                                        'max-h-[68vh] overflow-auto',
                                        (modePilih || modePuzzle) &&
                                            'select-none',
                                    )}
                                >
                                    <table className="w-full border-collapse text-left text-xs">
                                        <thead className="sticky top-0 z-20 bg-muted/95 backdrop-blur-xs">
                                            <tr className="border-b text-[11px] text-muted-foreground">
                                                <th className="sticky left-0 z-30 min-w-56 border-r bg-muted/95 px-3 py-2 font-semibold shadow-[2px_0_4px_-2px_rgba(0,0,0,0.08)]">
                                                    Karyawan (NPK)
                                                </th>
                                                {daftarTanggal.map(
                                                    (col, colIdx) => (
                                                        <th
                                                            key={col.tanggal}
                                                            onClick={() =>
                                                                togglePilihKolomTanggal(
                                                                    colIdx,
                                                                )
                                                            }
                                                            className={cn(
                                                                'min-w-14 border-r px-1 py-1.5 text-center font-medium tabular-nums',
                                                                (col.is_weekend ||
                                                                    col.is_libur) &&
                                                                    'bg-red-50/80 text-red-700 dark:bg-red-950/40 dark:text-red-300',
                                                                modePilih &&
                                                                    'cursor-pointer hover:bg-blue-100/70 dark:hover:bg-blue-900/40',
                                                            )}
                                                            title={`${col.hari}, ${formatDate(col.tanggal)}${col.is_libur ? ' (Hari Libur)' : col.is_weekend ? ' (Akhir Pekan)' : ''}${modePilih ? ' · Klik untuk pilih seluruh kolom tanggal ini' : ''}`}
                                                        >
                                                            <div className="text-[10px] leading-tight opacity-75">
                                                                {col.hari}
                                                            </div>
                                                            <div className="text-xs font-semibold">
                                                                {col.angka}
                                                            </div>
                                                            {colIdx === 0 ||
                                                            col.angka ===
                                                                '01' ||
                                                            col.angka ===
                                                                '21' ? (
                                                                <div className="text-[9px] leading-none font-normal opacity-75">
                                                                    {
                                                                        col.bulan_singkat
                                                                    }
                                                                </div>
                                                            ) : null}
                                                        </th>
                                                    ),
                                                )}
                                                <th
                                                    className="min-w-9 border-r px-1.5 py-2 text-center font-semibold text-emerald-700 dark:text-emerald-400"
                                                    title="Total Hari Hadir"
                                                >
                                                    H
                                                </th>
                                                <th
                                                    className="min-w-11 border-r px-1.5 py-2 text-center font-semibold text-amber-700 dark:text-amber-400"
                                                    title="Jumlah Hari Terlambat < 15 menit (1–14 menit)"
                                                >
                                                    T&lt;15
                                                </th>
                                                <th
                                                    className="min-w-11 border-r px-1.5 py-2 text-center font-semibold text-orange-700 dark:text-orange-400"
                                                    title="Jumlah Hari Terlambat ≥ 15 menit"
                                                >
                                                    T&ge;15
                                                </th>
                                                <th
                                                    className="min-w-12 border-r px-1.5 py-2 text-center font-semibold text-amber-700 dark:text-amber-400"
                                                    title="Jumlah Hari Pulang Cepat < 4 jam (< 240 menit)"
                                                >
                                                    PC&lt;4j
                                                </th>
                                                <th
                                                    className="min-w-12 border-r px-1.5 py-2 text-center font-semibold text-rose-700 dark:text-rose-400"
                                                    title="Jumlah Hari Pulang Cepat ≥ 4 jam (≥ 240 menit)"
                                                >
                                                    PC&ge;4j
                                                </th>
                                                <th
                                                    className="min-w-9 border-r px-1.5 py-2 text-center font-semibold text-yellow-700 dark:text-yellow-400"
                                                    title="Total Scan Tidak Lengkap"
                                                >
                                                    SK
                                                </th>
                                                <th
                                                    className="min-w-9 border-r px-1.5 py-2 text-center font-semibold text-sky-700 dark:text-sky-400"
                                                    title="Total Hari Cuti"
                                                >
                                                    C
                                                </th>
                                                <th
                                                    className="min-w-9 border-r px-1.5 py-2 text-center font-semibold text-purple-700 dark:text-purple-400"
                                                    title="Total Sakit dengan Surat Dokter"
                                                >
                                                    SD
                                                </th>
                                                <th
                                                    className="min-w-9 border-r px-1.5 py-2 text-center font-semibold text-pink-700 dark:text-pink-400"
                                                    title="Total Sakit tanpa Surat Dokter"
                                                >
                                                    ST
                                                </th>
                                                <th
                                                    className="min-w-9 border-r px-1.5 py-2 text-center font-semibold text-red-700 dark:text-red-400"
                                                    title="Total Hari Alpha"
                                                >
                                                    A
                                                </th>
                                                <th
                                                    className="min-w-9 px-1.5 py-2 text-center font-semibold text-violet-700 dark:text-violet-400"
                                                    title="Jumlah Hari Berkemungkinan Lembur (Potensi OT)"
                                                >
                                                    OT
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {matriksAbsensi.map(
                                                (baris, idx) => {
                                                    const barisLainSaatPegang =
                                                        modePuzzle &&
                                                        kepingAktif !== null &&
                                                        kepingAktif.karyawan_id !==
                                                            baris.karyawan_id;

                                                    return (
                                                    <tr
                                                        key={baris.karyawan_id}
                                                        className={cn(
                                                            'group hover:bg-muted/30',
                                                            barisLainSaatPegang &&
                                                                'opacity-45',
                                                        )}
                                                    >
                                                        <td
                                                            onClick={() =>
                                                                togglePilihBarisKaryawan(
                                                                    idx,
                                                                )
                                                            }
                                                            title={
                                                                modePilih
                                                                    ? 'Klik untuk memilih/batalkan seluruh tanggal karyawan ini'
                                                                    : undefined
                                                            }
                                                            className={cn(
                                                                'sticky left-0 z-10 border-r bg-card px-3 py-2 shadow-[2px_0_4px_-2px_rgba(0,0,0,0.08)] group-hover:bg-muted/30',
                                                                modePilih &&
                                                                    'cursor-pointer hover:bg-blue-50/80 dark:hover:bg-blue-950/40',
                                                            )}
                                                        >
                                                            <div className="flex items-start gap-2">
                                                                <span className="mt-0.5 w-5 shrink-0 text-right font-mono text-[10px] text-muted-foreground">
                                                                    {idx + 1}.
                                                                </span>
                                                                <div className="min-w-0">
                                                                    <div className="truncate font-medium text-foreground">
                                                                        {
                                                                            baris.nama
                                                                        }
                                                                    </div>
                                                                    <div className="truncate text-[10px] text-muted-foreground">
                                                                        <span className="font-mono font-medium text-foreground/80">
                                                                            {
                                                                                baris.nip
                                                                            }
                                                                        </span>
                                                                        {baris.pin_absensi &&
                                                                            ` · PIN ${baris.pin_absensi}`}{' '}
                                                                        &middot;{' '}
                                                                        {
                                                                            baris.departemen
                                                                        }
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        {daftarTanggal.map(
                                                            (col, colIdx) => {
                                                                const sel =
                                                                    baris.sel[
                                                                        col
                                                                            .tanggal
                                                                    ];
                                                                const sedangTerpilih =
                                                                    selTerpilih.has(
                                                                        `${idx}:${colIdx}`,
                                                                    );

                                                                if (modePuzzle) {
                                                                    const kodePuzzle =
                                                                        sel
                                                                            ? (KODE_STATUS[
                                                                                  sel
                                                                                      .status
                                                                              ] ??
                                                                              '?')
                                                                            : null;

                                                                    const renderSlotPuzzle = (
                                                                        slot: SlotKeping,
                                                                    ) => {
                                                                        const jamVal =
                                                                            slot ===
                                                                            'masuk'
                                                                                ? sel?.jam_masuk ??
                                                                                  null
                                                                                : sel?.jam_pulang ??
                                                                                  null;
                                                                        const kunciSlot = `${baris.karyawan_id}:${col.tanggal}:${slot}`;
                                                                        const adalahKepingDipegang =
                                                                            kepingAktif !==
                                                                                null &&
                                                                            kepingAktif.karyawan_id ===
                                                                                baris.karyawan_id &&
                                                                            kepingAktif.sumber_tanggal ===
                                                                                col.tanggal &&
                                                                            kepingAktif.sumber_slot ===
                                                                                slot;
                                                                        const bolehJadiTarget =
                                                                            kepingAktif !==
                                                                                null &&
                                                                            kepingAktif.karyawan_id ===
                                                                                baris.karyawan_id &&
                                                                            !adalahKepingDipegang;
                                                                        const sedangHover =
                                                                            targetHoverPuzzle ===
                                                                                kunciSlot &&
                                                                            bolehJadiTarget;

                                                                        return (
                                                                            <div
                                                                                key={
                                                                                    slot
                                                                                }
                                                                                draggable={Boolean(
                                                                                    sel &&
                                                                                        jamVal &&
                                                                                        !memindahKeping,
                                                                                )}
                                                                                onDragStart={(
                                                                                    e,
                                                                                ) => {
                                                                                    if (
                                                                                        !sel ||
                                                                                        !jamVal
                                                                                    ) {
                                                                                        e.preventDefault();

                                                                                        return;
                                                                                    }

                                                                                    e.dataTransfer.effectAllowed =
                                                                                        'move';
                                                                                    e.dataTransfer.setData(
                                                                                        'text/plain',
                                                                                        kunciSlot,
                                                                                    );
                                                                                    setKepingAktif(
                                                                                        {
                                                                                            karyawan_id:
                                                                                                baris.karyawan_id,
                                                                                            karyawan_nama:
                                                                                                baris.nama,
                                                                                            sumber_id:
                                                                                                sel.id,
                                                                                            sumber_tanggal:
                                                                                                col.tanggal,
                                                                                            sumber_slot:
                                                                                                slot,
                                                                                            jam_label:
                                                                                                slot ===
                                                                                                    'pulang' &&
                                                                                                sel.lintas_hari
                                                                                                    ? `${jamVal} (+1)`
                                                                                                    : jamVal,
                                                                                        },
                                                                                    );
                                                                                }}
                                                                                onDragEnd={() => {
                                                                                    setKepingAktif(
                                                                                        null,
                                                                                    );
                                                                                    setTargetHoverPuzzle(
                                                                                        null,
                                                                                    );
                                                                                }}
                                                                                onDragOver={(
                                                                                    e,
                                                                                ) => {
                                                                                    if (
                                                                                        !bolehJadiTarget
                                                                                    ) {
                                                                                        return;
                                                                                    }

                                                                                    e.preventDefault();
                                                                                    e.dataTransfer.dropEffect =
                                                                                        'move';

                                                                                    if (
                                                                                        targetHoverPuzzle !==
                                                                                        kunciSlot
                                                                                    ) {
                                                                                        setTargetHoverPuzzle(
                                                                                            kunciSlot,
                                                                                        );
                                                                                    }
                                                                                }}
                                                                                onDragLeave={() => {
                                                                                    if (
                                                                                        targetHoverPuzzle ===
                                                                                        kunciSlot
                                                                                    ) {
                                                                                        setTargetHoverPuzzle(
                                                                                            null,
                                                                                        );
                                                                                    }
                                                                                }}
                                                                                onDrop={(
                                                                                    e,
                                                                                ) => {
                                                                                    e.preventDefault();

                                                                                    if (
                                                                                        !kepingAktif ||
                                                                                        !bolehJadiTarget
                                                                                    ) {
                                                                                        return;
                                                                                    }

                                                                                    eksekusiPindahKeping(
                                                                                        kepingAktif,
                                                                                        baris.karyawan_id,
                                                                                        col.tanggal,
                                                                                        slot,
                                                                                    );
                                                                                }}
                                                                                onClick={() =>
                                                                                    klikSlotPuzzle(
                                                                                        baris,
                                                                                        col.tanggal,
                                                                                        slot,
                                                                                        sel,
                                                                                    )
                                                                                }
                                                                                title={
                                                                                    jamVal
                                                                                        ? `${slot === 'masuk' ? 'Masuk' : 'Pulang'} ${jamVal}${slot === 'pulang' && sel?.lintas_hari ? ' (+1)' : ''} — seret atau klik untuk memindahkan ke slot/tanggal lain`
                                                                                        : bolehJadiTarget
                                                                                          ? `Lepas / klik di sini untuk menaruh ${kepingAktif?.jam_label} sebagai ${slot === 'masuk' ? 'Masuk' : 'Pulang'} (${formatDate(col.tanggal)})`
                                                                                          : `Slot ${slot === 'masuk' ? 'Masuk' : 'Pulang'} kosong`
                                                                                }
                                                                                className={cn(
                                                                                    'flex items-center justify-between gap-0.5 rounded border px-1 py-0.5 font-mono text-[9px] leading-none transition-all',
                                                                                    jamVal
                                                                                        ? slot ===
                                                                                          'masuk'
                                                                                            ? 'cursor-grab border-emerald-300/90 bg-white/95 text-emerald-950 shadow-[0_1px_1px_rgba(0,0,0,0.06)] active:cursor-grabbing dark:border-emerald-800 dark:bg-emerald-950/80 dark:text-emerald-100'
                                                                                            : 'cursor-grab border-sky-300/90 bg-white/95 text-sky-950 shadow-[0_1px_1px_rgba(0,0,0,0.06)] active:cursor-grabbing dark:border-sky-800 dark:bg-sky-950/80 dark:text-sky-100'
                                                                                        : 'border-dashed border-muted-foreground/30 bg-background/50 text-muted-foreground/55',
                                                                                    adalahKepingDipegang &&
                                                                                        'scale-[1.03] border-indigo-600 bg-indigo-100 ring-2 ring-indigo-500 dark:bg-indigo-900',
                                                                                    bolehJadiTarget &&
                                                                                        'cursor-pointer hover:border-indigo-500 hover:bg-indigo-50 dark:hover:bg-indigo-950/70',
                                                                                    sedangHover &&
                                                                                        'scale-[1.06] border-indigo-600 bg-indigo-100 ring-2 ring-indigo-500 dark:bg-indigo-900',
                                                                                )}
                                                                            >
                                                                                <span className="inline-flex items-center gap-0.5 font-sans text-[8px] font-bold opacity-65">
                                                                                    {jamVal && (
                                                                                        <GripVertical className="size-2 shrink-0" />
                                                                                    )}
                                                                                    {slot ===
                                                                                    'masuk'
                                                                                        ? 'M'
                                                                                        : 'P'}
                                                                                </span>
                                                                                <span className="truncate font-semibold">
                                                                                    {jamVal ??
                                                                                        '—'}
                                                                                </span>
                                                                            </div>
                                                                        );
                                                                    };

                                                                    return (
                                                                        <td
                                                                            key={
                                                                                col.tanggal
                                                                            }
                                                                            className={cn(
                                                                                'min-w-[4.4rem] border-r p-1 align-middle',
                                                                                (col.is_weekend ||
                                                                                    col.is_libur) &&
                                                                                    'bg-red-50/30 dark:bg-red-950/10',
                                                                            )}
                                                                        >
                                                                            <div
                                                                                className={cn(
                                                                                    'space-y-1 rounded-md border p-1',
                                                                                    sel
                                                                                        ? WARNA_SEL_MATRIKS[
                                                                                              sel
                                                                                                  .status
                                                                                          ]
                                                                                        : 'border-dashed border-border/60 bg-muted/20',
                                                                                )}
                                                                            >
                                                                                <div className="flex items-center justify-between gap-0.5 px-0.5 text-[9px] leading-none">
                                                                                    <span className="inline-flex items-center gap-0.5 font-bold">
                                                                                        {sel?.terkunci_manual && (
                                                                                            <Lock className="size-2 text-amber-700 dark:text-amber-300" />
                                                                                        )}
                                                                                        {kodePuzzle ??
                                                                                            '·'}
                                                                                        {sel?.lintas_hari && (
                                                                                            <span className="rounded bg-indigo-600/15 px-0.5 text-[7px] font-bold text-indigo-800 dark:text-indigo-200">
                                                                                                +1
                                                                                            </span>
                                                                                        )}
                                                                                    </span>
                                                                                    {sel && (
                                                                                        <button
                                                                                            type="button"
                                                                                            onClick={(
                                                                                                e,
                                                                                            ) => {
                                                                                                e.stopPropagation();
                                                                                                bukaEditDariSel(
                                                                                                    baris,
                                                                                                    sel,
                                                                                                );
                                                                                            }}
                                                                                            title="Buka edit lengkap"
                                                                                            className="rounded p-0.5 opacity-60 hover:bg-background/80 hover:opacity-100"
                                                                                        >
                                                                                            <Pencil className="size-2.5" />
                                                                                        </button>
                                                                                    )}
                                                                                </div>
                                                                                {renderSlotPuzzle(
                                                                                    'masuk',
                                                                                )}
                                                                                {renderSlotPuzzle(
                                                                                    'pulang',
                                                                                )}
                                                                            </div>
                                                                        </td>
                                                                    );
                                                                }

                                                                if (!sel) {
                                                                    return (
                                                                        <td
                                                                            key={
                                                                                col.tanggal
                                                                            }
                                                                            onMouseDown={(
                                                                                e,
                                                                            ) =>
                                                                                mulaiSeretSel(
                                                                                    e,
                                                                                    idx,
                                                                                    colIdx,
                                                                                )
                                                                            }
                                                                            onMouseEnter={() =>
                                                                                masukSelSaatSeret(
                                                                                    idx,
                                                                                    colIdx,
                                                                                )
                                                                            }
                                                                            className={cn(
                                                                                'border-r p-1 text-center text-muted-foreground/35',
                                                                                (col.is_weekend ||
                                                                                    col.is_libur) &&
                                                                                    'bg-red-50/35 dark:bg-red-950/15',
                                                                                sedangTerpilih &&
                                                                                    'bg-blue-500/15 ring-2 ring-blue-500 ring-inset',
                                                                            )}
                                                                        >
                                                                            {bisaKelola ||
                                                                            modePilih ? (
                                                                                <button
                                                                                    type="button"
                                                                                    onClick={(
                                                                                        e,
                                                                                    ) => {
                                                                                        if (
                                                                                            modePilih ||
                                                                                            e.shiftKey
                                                                                        ) {
                                                                                            return;
                                                                                        }

                                                                                        bukaInputManualPadaSel(
                                                                                            baris,
                                                                                            col.tanggal,
                                                                                        );
                                                                                    }}
                                                                                    title={
                                                                                        modePilih
                                                                                            ? `Pilih sel kosong ${baris.nama} (${formatDate(col.tanggal)})`
                                                                                            : `Klik untuk input keterangan / status manual ${baris.nama} (${formatDate(col.tanggal)}) — bisa tanpa jadwal shift`
                                                                                    }
                                                                                    className="flex h-8 w-full cursor-pointer items-center justify-center rounded-md text-muted-foreground/40 transition-colors hover:bg-muted/70 hover:text-primary"
                                                                                >
                                                                                    ·
                                                                                </button>
                                                                            ) : (
                                                                                '·'
                                                                            )}
                                                                        </td>
                                                                    );
                                                                }

                                                                const kode =
                                                                    KODE_STATUS[
                                                                        sel
                                                                            .status
                                                                    ] ?? '?';
                                                                const adalahSumberSalin =
                                                                    papanKlipSel?.kunciAsal.has(
                                                                        `${idx}:${colIdx}`,
                                                                    ) ?? false;

                                                                return (
                                                                    <td
                                                                        key={
                                                                            col.tanggal
                                                                        }
                                                                        onMouseDown={(
                                                                            e,
                                                                        ) =>
                                                                            mulaiSeretSel(
                                                                                e,
                                                                                idx,
                                                                                colIdx,
                                                                            )
                                                                        }
                                                                        onMouseEnter={() =>
                                                                            masukSelSaatSeret(
                                                                                idx,
                                                                                colIdx,
                                                                            )
                                                                        }
                                                                        className={cn(
                                                                            'border-r p-1 text-center align-middle',
                                                                            (col.is_weekend ||
                                                                                col.is_libur) &&
                                                                                'bg-red-50/30 dark:bg-red-950/10',
                                                                            sedangTerpilih &&
                                                                                'bg-blue-500/15',
                                                                        )}
                                                                    >
                                                                        <button
                                                                            type="button"
                                                                            disabled={
                                                                                !bisaKelola &&
                                                                                !modePilih
                                                                            }
                                                                            onClick={(
                                                                                e,
                                                                            ) => {
                                                                                if (
                                                                                    modePilih ||
                                                                                    e.shiftKey
                                                                                ) {
                                                                                    return;
                                                                                }

                                                                                bukaEditDariSel(
                                                                                    baris,
                                                                                    sel,
                                                                                );
                                                                            }}
                                                                            title={buatTooltipSel(
                                                                                baris,
                                                                                sel,
                                                                            )}
                                                                            className={cn(
                                                                                'relative flex w-full flex-col items-center justify-center rounded-md border px-1 py-1 leading-tight tabular-nums transition-all',
                                                                                WARNA_SEL_MATRIKS[
                                                                                    sel
                                                                                        .status
                                                                                ],
                                                                                (bisaKelola ||
                                                                                    modePilih) &&
                                                                                    'cursor-pointer hover:scale-[1.03] hover:shadow-xs hover:ring-1 hover:ring-primary',
                                                                                sel.konflik_cuti &&
                                                                                    'border-orange-500 ring-1 ring-orange-500/80',
                                                                                adalahSumberSalin &&
                                                                                    'border-dashed border-emerald-600 ring-2 ring-emerald-500/80',
                                                                                sedangTerpilih &&
                                                                                    'border-blue-600 ring-2 ring-blue-500',
                                                                            )}
                                                                        >
                                                                            {sel.terkunci_manual && (
                                                                                <Lock className="absolute top-0.5 left-0.5 size-2.5 text-amber-700/80 dark:text-amber-300/80" />
                                                                            )}
                                                                            {sel.konflik_cuti && (
                                                                                <span className="absolute -top-0.5 -right-0.5 size-2 rounded-full bg-orange-500 ring-1 ring-background" />
                                                                            )}
                                                                            <span className="inline-flex items-center gap-0.5 text-[11px] font-bold">
                                                                                {
                                                                                    kode
                                                                                }
                                                                                {sel.lintas_hari && (
                                                                                    <span className="rounded bg-indigo-600/15 px-0.5 text-[8px] font-bold text-indigo-800 dark:bg-indigo-400/20 dark:text-indigo-200">
                                                                                        +1
                                                                                    </span>
                                                                                )}
                                                                                {sel.potensi_ot && (
                                                                                    <span className="rounded bg-violet-600/15 px-0.5 text-[8px] font-bold text-violet-800 dark:bg-violet-400/20 dark:text-violet-200">
                                                                                        OT
                                                                                    </span>
                                                                                )}
                                                                            </span>
                                                                            {(sel.jam_masuk ||
                                                                                sel.jam_pulang) && (
                                                                                <div className="mt-0.5 w-full divide-y divide-current/15 text-[9px] leading-[1.2] opacity-85">
                                                                                    <div className="pb-0.5">
                                                                                        {sel.jam_masuk ??
                                                                                            '—'}
                                                                                    </div>
                                                                                    <div className="pt-0.5">
                                                                                        {sel.jam_pulang ??
                                                                                            '—'}
                                                                                    </div>
                                                                                </div>
                                                                            )}
                                                                        </button>
                                                                    </td>
                                                                );
                                                            },
                                                        )}
                                                        <td className="border-r px-1.5 py-2 text-center font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                                                            {baris.hadir}
                                                        </td>
                                                        <td className="border-r px-1.5 py-2 text-center text-amber-700 tabular-nums dark:text-amber-400">
                                                            {
                                                                baris.terlambat_lt_15
                                                            }
                                                        </td>
                                                        <td
                                                            className={cn(
                                                                'border-r px-1.5 py-2 text-center tabular-nums',
                                                                baris.terlambat_gte_15 >
                                                                    0
                                                                    ? 'bg-orange-50/70 font-semibold text-orange-800 dark:bg-orange-950/30 dark:text-orange-300'
                                                                    : 'text-muted-foreground/60',
                                                            )}
                                                        >
                                                            {
                                                                baris.terlambat_gte_15
                                                            }
                                                        </td>
                                                        <td className="border-r px-1.5 py-2 text-center text-amber-700 tabular-nums dark:text-amber-400">
                                                            {
                                                                baris.pulang_cepat_lt_4_jam
                                                            }
                                                        </td>
                                                        <td
                                                            className={cn(
                                                                'border-r px-1.5 py-2 text-center tabular-nums',
                                                                baris.pulang_cepat_gte_4_jam >
                                                                    0
                                                                    ? 'bg-rose-50/70 font-semibold text-rose-800 dark:bg-rose-950/30 dark:text-rose-300'
                                                                    : 'text-muted-foreground/60',
                                                            )}
                                                        >
                                                            {
                                                                baris.pulang_cepat_gte_4_jam
                                                            }
                                                        </td>
                                                        <td className="border-r px-1.5 py-2 text-center text-yellow-700 tabular-nums dark:text-yellow-400">
                                                            {
                                                                baris.scan_tidak_lengkap
                                                            }
                                                        </td>
                                                        <td className="border-r px-1.5 py-2 text-center text-sky-700 tabular-nums dark:text-sky-400">
                                                            {baris.cuti}
                                                        </td>
                                                        <td
                                                            className={cn(
                                                                'border-r px-1.5 py-2 text-center tabular-nums',
                                                                baris.sakit_dengan_surat >
                                                                    0
                                                                    ? 'bg-purple-50/70 font-semibold text-purple-800 dark:bg-purple-950/30 dark:text-purple-300'
                                                                    : 'text-muted-foreground/60',
                                                            )}
                                                        >
                                                            {
                                                                baris.sakit_dengan_surat
                                                            }
                                                        </td>
                                                        <td
                                                            className={cn(
                                                                'border-r px-1.5 py-2 text-center tabular-nums',
                                                                baris.sakit_tanpa_surat >
                                                                    0
                                                                    ? 'bg-pink-50/70 font-semibold text-pink-800 dark:bg-pink-950/30 dark:text-pink-300'
                                                                    : 'text-muted-foreground/60',
                                                            )}
                                                        >
                                                            {
                                                                baris.sakit_tanpa_surat
                                                            }
                                                        </td>
                                                        <td className="border-r px-1.5 py-2 text-center font-semibold text-red-700 tabular-nums dark:text-red-400">
                                                            {baris.alpha}
                                                        </td>
                                                        <td
                                                            className={cn(
                                                                'px-1.5 py-2 text-center tabular-nums',
                                                                baris.potensi_ot >
                                                                    0
                                                                    ? 'bg-violet-50/70 font-semibold text-violet-800 dark:bg-violet-950/30 dark:text-violet-300'
                                                                    : 'text-muted-foreground/60',
                                                            )}
                                                            title={
                                                                baris.potensi_ot >
                                                                0
                                                                    ? `${baris.potensi_ot} hari berkemungkinan OT${baris.total_menit_potensi_ot > 0 ? ` (estimasi total ${formatDurasi(baris.total_menit_potensi_ot)})` : ''}`
                                                                    : 'Tidak ada indikasi OT'
                                                            }
                                                        >
                                                            {baris.potensi_ot}
                                                        </td>
                                                    </tr>
                                                    );
                                                },
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </>
                        )}
                    </div>
                )}

                {/* TAB 2: REKAP INSENTIF PER KARYAWAN */}
                {activeTab === 'insentif' && (
                    <div className="space-y-3">
                        {!insentifBerlaku && (
                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-amber-300 bg-amber-50/90 px-3.5 py-2.5 text-xs text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                                <div className="flex items-center gap-2">
                                    <AlertTriangle className="size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                                    <span>
                                        Nominal insentif{' '}
                                        <strong>Rp 150.000</strong> hanya
                                        dihitung pada mode{' '}
                                        <strong>
                                            Buka–Tutup Periode (tgl 21 s.d. 20)
                                        </strong>
                                        . Saat ini Anda sedang melihat mode lain
                                        sehingga nominal dinonaktifkan agar
                                        tidak keliru.
                                    </span>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={aktifkanPeriode2120}
                                    className="h-7 border-amber-400 bg-background text-xs text-amber-900 hover:bg-amber-100 dark:border-amber-700 dark:text-amber-200 dark:hover:bg-amber-900/50"
                                >
                                    Gunakan Periode 21–20
                                </Button>
                            </div>
                        )}
                        <div className="overflow-hidden rounded-lg border bg-card shadow-2xs">
                            {matriksAbsensi.length === 0 ? (
                                <div className="p-10 text-center text-sm text-muted-foreground">
                                    Belum ada data absensi untuk dihitung rekap
                                    insentif pada periode ini.
                                </div>
                            ) : (
                                <>
                                    <div className="flex flex-wrap items-center justify-between gap-2 border-b bg-muted/30 px-3.5 py-2 text-xs text-muted-foreground">
                                        <span>
                                            Rekap Insentif{' '}
                                            <strong className="text-foreground">
                                                {matriksAbsensi.length} karyawan
                                            </strong>{' '}
                                            &middot; Dasar{' '}
                                            <strong className="text-foreground">
                                                Rp 150.000
                                            </strong>{' '}
                                            (1 poin toleransi &rarr; 100%, 2
                                            poin &rarr; 50% / Rp 75.000, &ge;3
                                            poin / PC&ge;4j / Sakit / Alpha /
                                            Blank hari kerja &rarr; Rp 0)
                                        </span>
                                        <span>
                                            Klik nama karyawan untuk audit
                                            detail harian
                                        </span>
                                    </div>
                                    <div className="max-h-[68vh] overflow-auto">
                                        <table className="w-full border-collapse text-left text-xs">
                                            <thead className="sticky top-0 z-10 bg-muted/95 backdrop-blur-xs">
                                                <tr className="border-b text-[11px] text-muted-foreground">
                                                    <th className="w-10 border-r px-2.5 py-2.5 text-center font-semibold">
                                                        No
                                                    </th>
                                                    <th className="min-w-48 border-r px-3 py-2.5 font-semibold">
                                                        Karyawan (NPK)
                                                    </th>
                                                    <th className="border-r px-2 py-2.5 text-center font-semibold text-emerald-700 dark:text-emerald-400">
                                                        Hadir
                                                    </th>
                                                    <th className="border-r bg-amber-50/60 px-2 py-2.5 text-center font-semibold text-amber-800 dark:bg-amber-950/30 dark:text-amber-300">
                                                        Telat &lt; 15m
                                                    </th>
                                                    <th className="border-r bg-orange-50/70 px-2 py-2.5 text-center font-semibold text-orange-800 dark:bg-orange-950/30 dark:text-orange-300">
                                                        Telat &ge; 15m
                                                    </th>
                                                    <th className="border-r bg-amber-50/60 px-2 py-2.5 text-center font-semibold text-amber-800 dark:bg-amber-950/30 dark:text-amber-300">
                                                        PC &lt; 4j
                                                    </th>
                                                    <th className="border-r bg-rose-50/70 px-2 py-2.5 text-center font-semibold text-rose-800 dark:bg-rose-950/30 dark:text-rose-300">
                                                        PC &ge; 4j
                                                    </th>
                                                    <th className="border-r px-2 py-2.5 text-center font-semibold text-yellow-700 dark:text-yellow-400">
                                                        SK
                                                    </th>
                                                    <th className="border-r px-2 py-2.5 text-center font-semibold text-sky-700 dark:text-sky-400">
                                                        Cuti
                                                    </th>
                                                    <th
                                                        className="border-r bg-purple-50/60 px-2 py-2.5 text-center font-semibold text-purple-800 dark:bg-purple-950/30 dark:text-purple-300"
                                                        title="Sakit dengan Surat Dokter"
                                                    >
                                                        Sakit (SD)
                                                    </th>
                                                    <th
                                                        className="border-r bg-pink-50/60 px-2 py-2.5 text-center font-semibold text-pink-800 dark:bg-pink-950/30 dark:text-pink-300"
                                                        title="Sakit tanpa Surat Dokter"
                                                    >
                                                        Sakit (ST)
                                                    </th>
                                                    <th className="border-r px-2 py-2.5 text-center font-semibold text-red-700 dark:text-red-400">
                                                        Alpha
                                                    </th>
                                                    <th
                                                        className="border-r px-2 py-2.5 text-center font-semibold text-red-700 dark:text-red-400"
                                                        title="Jumlah hari kerja kosong (blank) di luar Sabtu/Minggu & Hari Libur"
                                                    >
                                                        Blank
                                                    </th>
                                                    <th
                                                        className="border-r px-2 py-2.5 text-center font-semibold"
                                                        title="Poin setara telat < 15m: Telat <15m (1) + Telat ≥15m (2) + PC <4j (2)"
                                                    >
                                                        Poin
                                                    </th>
                                                    <th className="min-w-40 px-3 py-2.5 text-right font-semibold text-foreground">
                                                        Insentif (Rp)
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {matriksAbsensi.map(
                                                    (baris, idx) => (
                                                        <tr
                                                            key={
                                                                baris.karyawan_id
                                                            }
                                                            className="hover:bg-muted/30"
                                                        >
                                                            <td className="border-r px-2.5 py-2 text-center font-mono text-[11px] text-muted-foreground tabular-nums">
                                                                {idx + 1}
                                                            </td>
                                                            <td className="border-r px-3 py-2">
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        lihatHarianKaryawan(
                                                                            baris,
                                                                        )
                                                                    }
                                                                    className="text-left hover:underline"
                                                                >
                                                                    <div className="font-medium text-foreground">
                                                                        {
                                                                            baris.nama
                                                                        }
                                                                    </div>
                                                                    <div className="text-[11px] text-muted-foreground">
                                                                        <span className="font-mono font-medium text-foreground/80">
                                                                            {
                                                                                baris.nip
                                                                            }
                                                                        </span>
                                                                        {baris.pin_absensi &&
                                                                            ` · PIN ${baris.pin_absensi}`}{' '}
                                                                        &middot;{' '}
                                                                        {
                                                                            baris.departemen
                                                                        }
                                                                    </div>
                                                                </button>
                                                            </td>
                                                            <td className="border-r px-2 py-2 text-center font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                                                                {baris.hadir}
                                                            </td>
                                                            <td
                                                                className={cn(
                                                                    'border-r px-2 py-2 text-center tabular-nums',
                                                                    baris.terlambat_lt_15 >
                                                                        0
                                                                        ? 'bg-amber-50/40 font-medium text-amber-800 dark:bg-amber-950/20 dark:text-amber-300'
                                                                        : 'text-muted-foreground/50',
                                                                )}
                                                            >
                                                                {
                                                                    baris.terlambat_lt_15
                                                                }
                                                            </td>
                                                            <td
                                                                className={cn(
                                                                    'border-r px-2 py-2 text-center tabular-nums',
                                                                    baris.terlambat_gte_15 >
                                                                        0
                                                                        ? 'bg-orange-50/70 font-semibold text-orange-800 dark:bg-orange-950/35 dark:text-orange-300'
                                                                        : 'text-muted-foreground/50',
                                                                )}
                                                            >
                                                                {
                                                                    baris.terlambat_gte_15
                                                                }
                                                            </td>
                                                            <td
                                                                className={cn(
                                                                    'border-r px-2 py-2 text-center tabular-nums',
                                                                    baris.pulang_cepat_lt_4_jam >
                                                                        0
                                                                        ? 'bg-amber-50/40 font-medium text-amber-800 dark:bg-amber-950/20 dark:text-amber-300'
                                                                        : 'text-muted-foreground/50',
                                                                )}
                                                            >
                                                                {
                                                                    baris.pulang_cepat_lt_4_jam
                                                                }
                                                            </td>
                                                            <td
                                                                className={cn(
                                                                    'border-r px-2 py-2 text-center tabular-nums',
                                                                    baris.pulang_cepat_gte_4_jam >
                                                                        0
                                                                        ? 'bg-rose-50/70 font-semibold text-rose-800 dark:bg-rose-950/35 dark:text-rose-300'
                                                                        : 'text-muted-foreground/50',
                                                                )}
                                                            >
                                                                {
                                                                    baris.pulang_cepat_gte_4_jam
                                                                }
                                                            </td>
                                                            <td className="border-r px-2 py-2 text-center text-yellow-700 tabular-nums dark:text-yellow-400">
                                                                {
                                                                    baris.scan_tidak_lengkap
                                                                }
                                                            </td>
                                                            <td className="border-r px-2 py-2 text-center text-sky-700 tabular-nums dark:text-sky-400">
                                                                {baris.cuti}
                                                            </td>
                                                            <td
                                                                className={cn(
                                                                    'border-r px-2 py-2 text-center tabular-nums',
                                                                    baris.sakit_dengan_surat >
                                                                        0
                                                                        ? 'bg-purple-50/60 font-semibold text-purple-800 dark:bg-purple-950/30 dark:text-purple-300'
                                                                        : 'text-muted-foreground/50',
                                                                )}
                                                            >
                                                                {
                                                                    baris.sakit_dengan_surat
                                                                }
                                                            </td>
                                                            <td
                                                                className={cn(
                                                                    'border-r px-2 py-2 text-center tabular-nums',
                                                                    baris.sakit_tanpa_surat >
                                                                        0
                                                                        ? 'bg-pink-50/60 font-semibold text-pink-800 dark:bg-pink-950/30 dark:text-pink-300'
                                                                        : 'text-muted-foreground/50',
                                                                )}
                                                            >
                                                                {
                                                                    baris.sakit_tanpa_surat
                                                                }
                                                            </td>
                                                            <td
                                                                className={cn(
                                                                    'border-r px-2 py-2 text-center tabular-nums',
                                                                    baris.alpha >
                                                                        0
                                                                        ? 'bg-red-50/60 font-semibold text-red-700 dark:bg-red-950/30 dark:text-red-300'
                                                                        : 'text-muted-foreground/50',
                                                                )}
                                                            >
                                                                {baris.alpha}
                                                            </td>
                                                            <td
                                                                className={cn(
                                                                    'border-r px-2 py-2 text-center tabular-nums',
                                                                    baris.hari_kosong >
                                                                        0
                                                                        ? 'bg-red-50/60 font-semibold text-red-700 dark:bg-red-950/30 dark:text-red-300'
                                                                        : 'text-muted-foreground/50',
                                                                )}
                                                            >
                                                                {
                                                                    baris.hari_kosong
                                                                }
                                                            </td>
                                                            <td className="border-r px-2 py-2 text-center font-mono tabular-nums">
                                                                {
                                                                    baris.poin_insentif
                                                                }
                                                            </td>
                                                            <td
                                                                className={cn(
                                                                    'px-3 py-2 text-right tabular-nums',
                                                                    insentifBerlaku &&
                                                                        baris.insentif_status ===
                                                                            'penuh' &&
                                                                        'bg-emerald-50/50 text-emerald-900 dark:bg-emerald-950/25 dark:text-emerald-200',
                                                                    insentifBerlaku &&
                                                                        baris.insentif_status ===
                                                                            'setengah' &&
                                                                        'bg-amber-50/60 text-amber-900 dark:bg-amber-950/30 dark:text-amber-200',
                                                                    insentifBerlaku &&
                                                                        baris.insentif_status ===
                                                                            'gugur' &&
                                                                        'bg-red-50/60 text-red-900 dark:bg-red-950/30 dark:text-red-200',
                                                                    !insentifBerlaku &&
                                                                        'text-muted-foreground',
                                                                )}
                                                                title={
                                                                    baris.insentif_alasan
                                                                }
                                                            >
                                                                {insentifBerlaku &&
                                                                baris.insentif_nominal !==
                                                                    null ? (
                                                                    <>
                                                                        <div className="font-semibold whitespace-nowrap">
                                                                            {formatRupiah(
                                                                                baris.insentif_nominal,
                                                                            )}
                                                                        </div>
                                                                        <div className="text-[10px] leading-tight opacity-80">
                                                                            {
                                                                                baris.insentif_alasan
                                                                            }
                                                                        </div>
                                                                    </>
                                                                ) : (
                                                                    <>
                                                                        <div className="font-medium">
                                                                            —
                                                                        </div>
                                                                        <div className="text-[10px] leading-tight">
                                                                            Khusus
                                                                            periode
                                                                            21–20
                                                                        </div>
                                                                    </>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                            <tfoot className="sticky bottom-0 border-t bg-muted/90 font-semibold backdrop-blur-xs">
                                                <tr>
                                                    <td
                                                        colSpan={2}
                                                        className="border-r px-3 py-2 text-right text-[11px] tracking-wide text-muted-foreground uppercase"
                                                    >
                                                        Total Keseluruhan
                                                    </td>
                                                    <td className="border-r px-2 py-2 text-center text-emerald-700 tabular-nums dark:text-emerald-400">
                                                        {
                                                            totalRekapInsentif.hadir
                                                        }
                                                    </td>
                                                    <td className="border-r px-2 py-2 text-center text-amber-800 tabular-nums dark:text-amber-300">
                                                        {
                                                            totalRekapInsentif.terlambat_lt_15
                                                        }
                                                    </td>
                                                    <td className="border-r px-2 py-2 text-center text-orange-800 tabular-nums dark:text-orange-300">
                                                        {
                                                            totalRekapInsentif.terlambat_gte_15
                                                        }
                                                    </td>
                                                    <td className="border-r px-2 py-2 text-center text-amber-800 tabular-nums dark:text-amber-300">
                                                        {
                                                            totalRekapInsentif.pulang_cepat_lt_4_jam
                                                        }
                                                    </td>
                                                    <td className="border-r px-2 py-2 text-center text-rose-800 tabular-nums dark:text-rose-300">
                                                        {
                                                            totalRekapInsentif.pulang_cepat_gte_4_jam
                                                        }
                                                    </td>
                                                    <td className="border-r px-2 py-2 text-center text-yellow-700 tabular-nums dark:text-yellow-400">
                                                        {
                                                            totalRekapInsentif.scan_tidak_lengkap
                                                        }
                                                    </td>
                                                    <td className="border-r px-2 py-2 text-center text-sky-700 tabular-nums dark:text-sky-400">
                                                        {
                                                            totalRekapInsentif.cuti
                                                        }
                                                    </td>
                                                    <td className="border-r px-2 py-2 text-center text-purple-800 tabular-nums dark:text-purple-300">
                                                        {
                                                            totalRekapInsentif.sakit_dengan_surat
                                                        }
                                                    </td>
                                                    <td className="border-r px-2 py-2 text-center text-pink-800 tabular-nums dark:text-pink-300">
                                                        {
                                                            totalRekapInsentif.sakit_tanpa_surat
                                                        }
                                                    </td>
                                                    <td className="border-r px-2 py-2 text-center text-red-700 tabular-nums dark:text-red-400">
                                                        {
                                                            totalRekapInsentif.alpha
                                                        }
                                                    </td>
                                                    <td className="border-r px-2 py-2 text-center text-red-700 tabular-nums dark:text-red-400">
                                                        {
                                                            totalRekapInsentif.hari_kosong
                                                        }
                                                    </td>
                                                    <td className="border-r px-2 py-2 text-center text-muted-foreground">
                                                        —
                                                    </td>
                                                    <td className="px-3 py-2 text-right font-bold whitespace-nowrap text-emerald-800 tabular-nums dark:text-emerald-300">
                                                        {insentifBerlaku ? (
                                                            formatRupiah(
                                                                totalRekapInsentif.insentif_nominal,
                                                            )
                                                        ) : (
                                                            <span className="font-normal text-muted-foreground">
                                                                —
                                                            </span>
                                                        )}
                                                    </td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </>
                            )}
                        </div>
                    </div>
                )}

                {/* TAB 3: TABEL HARIAN DETAIL */}
                {activeTab === 'harian' && (
                    <div className="space-y-3">
                        <div className="overflow-hidden rounded-lg border bg-card shadow-2xs">
                            {absensis.data.length === 0 ? (
                                <div className="p-10 text-center text-sm text-muted-foreground">
                                    Belum ada data absensi untuk filter ini.
                                </div>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-xs">
                                        <thead>
                                            <tr className="border-b bg-muted/50 text-muted-foreground">
                                                <th className="px-3 py-2.5 font-semibold">
                                                    Tanggal
                                                </th>
                                                <th className="px-3 py-2.5 font-semibold">
                                                    Karyawan (NPK)
                                                </th>
                                                <th className="px-3 py-2.5 font-semibold">
                                                    Shift
                                                </th>
                                                <th className="px-3 py-2.5 font-semibold">
                                                    Masuk &ndash; Pulang
                                                </th>
                                                <th className="px-3 py-2.5 font-semibold">
                                                    Durasi
                                                </th>
                                                <th className="px-3 py-2.5 font-semibold">
                                                    Status &amp; Keterangan
                                                </th>
                                                <th className="px-3 py-2.5 font-semibold">
                                                    Mesin
                                                </th>
                                                {bisaKelola && (
                                                    <th className="px-3 py-2.5 text-right font-semibold">
                                                        Aksi
                                                    </th>
                                                )}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {absensis.data.map((row) => (
                                                <tr
                                                    key={row.id}
                                                    className={cn(
                                                        'transition-colors hover:bg-muted/25',
                                                        row.konflik_cuti &&
                                                            'bg-orange-50/60 dark:bg-orange-950/20',
                                                    )}
                                                >
                                                    <td className="px-3 py-2.5 whitespace-nowrap tabular-nums">
                                                        {formatDate(
                                                            row.tanggal,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2.5">
                                                        <div className="font-medium text-foreground">
                                                            {row.karyawan
                                                                ?.nama ?? '-'}
                                                        </div>
                                                        <div className="text-[11px] text-muted-foreground">
                                                            <span className="font-mono font-medium text-foreground/80">
                                                                {
                                                                    row.karyawan
                                                                        ?.nip
                                                                }
                                                            </span>
                                                            {row.pin_mesin &&
                                                                ` · PIN ${row.pin_mesin}`}{' '}
                                                            &middot;{' '}
                                                            {row.karyawan
                                                                ?.departemen
                                                                ?.nama_departemen ??
                                                                '-'}
                                                        </div>
                                                    </td>
                                                    <td className="px-3 py-2.5 whitespace-nowrap">
                                                        {row.shift ? (
                                                            <span className="font-medium">
                                                                {
                                                                    row.shift
                                                                        .nama_shift
                                                                }
                                                            </span>
                                                        ) : (
                                                            <span className="text-muted-foreground">
                                                                —
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2.5 whitespace-nowrap tabular-nums">
                                                        <div className="flex items-center gap-1">
                                                            <span>
                                                                {formatJam(
                                                                    row.jam_masuk,
                                                                )}{' '}
                                                                &ndash;{' '}
                                                                {formatJam(
                                                                    row.jam_pulang,
                                                                )}
                                                            </span>
                                                            {apakahPulangLintasHari(
                                                                row.tanggal,
                                                                row.jam_pulang,
                                                            ) && (
                                                                <span
                                                                    title="Pulang lintas hari (H+1)"
                                                                    className="rounded border border-indigo-200 bg-indigo-50 px-1 py-0.5 text-[10px] font-semibold text-indigo-800 dark:border-indigo-900 dark:bg-indigo-950 dark:text-indigo-200"
                                                                >
                                                                    +1
                                                                </span>
                                                            )}
                                                        </div>
                                                        {row.log_scan &&
                                                            row.log_scan
                                                                .length > 2 && (
                                                                <div className="text-[10px] text-muted-foreground">
                                                                    {
                                                                        row
                                                                            .log_scan
                                                                            .length
                                                                    }
                                                                    &times; tap
                                                                    mesin
                                                                </div>
                                                            )}
                                                    </td>
                                                    <td className="px-3 py-2.5 whitespace-nowrap tabular-nums">
                                                        {formatDurasi(
                                                            row.durasi_kerja_menit,
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2.5">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <StatusAbsensiBadge
                                                                status={
                                                                    row.status
                                                                }
                                                            />
                                                            {row.menit_terlambat >
                                                                0 && (
                                                                <span
                                                                    className={cn(
                                                                        'rounded px-1.5 py-0.5 text-[11px] font-medium',
                                                                        row.menit_terlambat >=
                                                                            BATAS_TELAT_RINGAN_MENIT
                                                                            ? 'bg-orange-100 text-orange-900 dark:bg-orange-950/70 dark:text-orange-300'
                                                                            : 'bg-amber-100/70 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300',
                                                                    )}
                                                                >
                                                                    +
                                                                    {
                                                                        row.menit_terlambat
                                                                    }
                                                                    m telat (
                                                                    {row.menit_terlambat >=
                                                                    BATAS_TELAT_RINGAN_MENIT
                                                                        ? '≥15m'
                                                                        : '<15m'}
                                                                    )
                                                                </span>
                                                            )}
                                                            {row.menit_pulang_cepat >
                                                                0 && (
                                                                <span
                                                                    className={cn(
                                                                        'rounded px-1.5 py-0.5 text-[11px] font-medium',
                                                                        row.menit_pulang_cepat >=
                                                                            BATAS_PULANG_CEPAT_RINGAN_MENIT
                                                                            ? 'bg-rose-100 text-rose-900 dark:bg-rose-950/70 dark:text-rose-300'
                                                                            : 'bg-orange-100/70 text-orange-800 dark:bg-orange-950/60 dark:text-orange-300',
                                                                    )}
                                                                >
                                                                    -
                                                                    {formatDurasi(
                                                                        row.menit_pulang_cepat,
                                                                    )}{' '}
                                                                    plg cepat (
                                                                    {row.menit_pulang_cepat >=
                                                                    BATAS_PULANG_CEPAT_RINGAN_MENIT
                                                                        ? '≥4j'
                                                                        : '<4j'}
                                                                    )
                                                                </span>
                                                            )}
                                                            {row.konflik_cuti && (
                                                                <Badge className="border-orange-300 bg-orange-100 text-[10px] text-orange-800 dark:border-orange-800 dark:bg-orange-950 dark:text-orange-300">
                                                                    Konflik Cuti
                                                                </Badge>
                                                            )}
                                                            {row.potensi_ot && (
                                                                <Badge
                                                                    title={
                                                                        row.keterangan_ot ??
                                                                        'Berkemungkinan Lembur (OT)'
                                                                    }
                                                                    className="gap-1 border-violet-300 bg-violet-100 text-[10px] text-violet-900 dark:border-violet-800 dark:bg-violet-950 dark:text-violet-200"
                                                                >
                                                                    <Clock className="size-2.5" />
                                                                    Potensi OT
                                                                </Badge>
                                                            )}
                                                        </div>
                                                        {(row.keterangan ||
                                                            row.keterangan_ot ||
                                                            row.pengajuan_cuti) && (
                                                            <div className="mt-1 flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground">
                                                                {row.potensi_ot &&
                                                                    row.keterangan_ot && (
                                                                        <span className="font-medium text-violet-800 dark:text-violet-300">
                                                                            OT:{' '}
                                                                            {
                                                                                row.keterangan_ot
                                                                            }
                                                                        </span>
                                                                    )}
                                                                {row.keterangan && (
                                                                    <span>
                                                                        {
                                                                            row.keterangan
                                                                        }
                                                                    </span>
                                                                )}
                                                                {row.pengajuan_cuti && (
                                                                    <Link
                                                                        href={PengajuanCutiController.show.url(
                                                                            row
                                                                                .pengajuan_cuti
                                                                                .id,
                                                                        )}
                                                                        className="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                                                                    >
                                                                        <Link2 className="size-3" />
                                                                        Lihat
                                                                        Cuti
                                                                    </Link>
                                                                )}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2.5 whitespace-nowrap text-muted-foreground">
                                                        {LABEL_MEREK[
                                                            row.merek_mesin
                                                        ] ?? row.merek_mesin}
                                                    </td>
                                                    {bisaKelola && (
                                                        <td className="px-3 py-2.5 text-right whitespace-nowrap">
                                                            <div className="inline-flex items-center gap-1">
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    className="h-7 gap-1 px-2 text-xs"
                                                                    onClick={() =>
                                                                        bukaEditDariHarian(
                                                                            row,
                                                                        )
                                                                    }
                                                                >
                                                                    <Pencil className="size-3" />
                                                                    Edit
                                                                </Button>
                                                                {row.status ===
                                                                    'alpha' &&
                                                                    !row.pengajuan_cuti && (
                                                                        <Button
                                                                            size="sm"
                                                                            variant="ghost"
                                                                            className="h-7 gap-1 px-2 text-xs"
                                                                            asChild
                                                                        >
                                                                            <Link
                                                                                href={inputCutiCreate.url(
                                                                                    {
                                                                                        query: {
                                                                                            karyawan_id:
                                                                                                row.karyawan_id,
                                                                                            tanggal:
                                                                                                row.tanggal,
                                                                                        },
                                                                                    },
                                                                                )}
                                                                            >
                                                                                <UserPen className="size-3" />
                                                                                Catat
                                                                                Cuti
                                                                            </Link>
                                                                        </Button>
                                                                    )}
                                                            </div>
                                                        </td>
                                                    )}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>

                        <Pagination
                            links={absensis.links}
                            perPage={absensis.per_page}
                        />
                    </div>
                )}

                {/* TAB 3: RIWAYAT IMPORT & MEMORI PEMETAAN */}
                {activeTab === 'riwayat' && (
                    <div className="space-y-3">
                        <div className="overflow-hidden rounded-lg border bg-card">
                            <div className="border-b bg-muted/40 px-3.5 py-2.5 text-xs font-semibold">
                                Riwayat Batch Import Excel
                            </div>
                            {riwayatImport.length === 0 ? (
                                <p className="p-8 text-center text-sm text-muted-foreground">
                                    Belum ada riwayat import.
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-xs">
                                        <thead>
                                            <tr className="border-b bg-muted/30 text-muted-foreground">
                                                <th className="px-3.5 py-2.5 font-semibold">
                                                    Waktu Import
                                                </th>
                                                <th className="px-3.5 py-2.5 font-semibold">
                                                    File &amp; Catatan
                                                </th>
                                                <th className="px-3.5 py-2.5 font-semibold">
                                                    Merek / Format
                                                </th>
                                                <th className="px-3.5 py-2.5 font-semibold">
                                                    Periode
                                                </th>
                                                <th className="px-3.5 py-2.5 text-right font-semibold">
                                                    Tersimpan
                                                </th>
                                                <th className="px-3.5 py-2.5 font-semibold">
                                                    Diimpor Oleh
                                                </th>
                                                {bisaKelola && (
                                                    <th className="px-3.5 py-2.5 text-right font-semibold">
                                                        Aksi
                                                    </th>
                                                )}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {riwayatImport.map((batch) => (
                                                <tr
                                                    key={batch.id}
                                                    className="hover:bg-muted/20"
                                                >
                                                    <td className="px-3.5 py-2.5 whitespace-nowrap text-muted-foreground tabular-nums">
                                                        {formatDateTime(
                                                            batch.created_at,
                                                        )}
                                                    </td>
                                                    <td className="px-3.5 py-2.5">
                                                        <div className="font-medium">
                                                            {batch.nama_file}
                                                        </div>
                                                        {batch.catatan && (
                                                            <div className="text-[11px] text-muted-foreground">
                                                                {batch.catatan}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 whitespace-nowrap">
                                                        <Badge variant="secondary">
                                                            {LABEL_MEREK[
                                                                batch
                                                                    .merek_mesin
                                                            ] ??
                                                                batch.merek_mesin}
                                                        </Badge>{' '}
                                                        <span className="text-muted-foreground">
                                                            {LABEL_FORMAT[
                                                                batch
                                                                    .format_laporan
                                                            ] ??
                                                                batch.format_laporan}
                                                        </span>
                                                    </td>
                                                    <td className="px-3.5 py-2.5 whitespace-nowrap tabular-nums">
                                                        {batch.periode_mulai &&
                                                        batch.periode_selesai
                                                            ? `${formatDate(batch.periode_mulai)} – ${formatDate(batch.periode_selesai)}`
                                                            : '—'}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-right font-semibold text-emerald-700 tabular-nums dark:text-emerald-400">
                                                        {batch.jumlah_tersimpan}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 whitespace-nowrap text-muted-foreground">
                                                        {batch.diimpor_oleh
                                                            ?.name ?? '—'}
                                                    </td>
                                                    {bisaKelola && (
                                                        <td className="px-3.5 py-2.5 text-right">
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-7 gap-1 px-2 text-xs text-destructive hover:bg-destructive/10 hover:text-destructive"
                                                                onClick={() =>
                                                                    void hapusBatch(
                                                                        batch,
                                                                    )
                                                                }
                                                            >
                                                                <Trash2 className="size-3" />
                                                                Hapus
                                                            </Button>
                                                        </td>
                                                    )}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>

                        {bisaKelola && (
                            <div className="overflow-hidden rounded-lg border bg-card">
                                <div className="border-b bg-muted/40 px-3.5 py-2.5 text-xs font-semibold">
                                    Memori Pemetaan Nama / PIN Mesin
                                </div>
                                {pemetaanTersimpan.length === 0 ? (
                                    <p className="p-6 text-center text-sm text-muted-foreground">
                                        Belum ada memori pemetaan manual.
                                    </p>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-xs">
                                            <thead>
                                                <tr className="border-b bg-muted/30 text-muted-foreground">
                                                    <th className="px-3.5 py-2.5 font-semibold">
                                                        PIN di Mesin
                                                    </th>
                                                    <th className="px-3.5 py-2.5 font-semibold">
                                                        Nama di Mesin
                                                    </th>
                                                    <th className="px-3.5 py-2.5 font-semibold">
                                                        Karyawan di Website
                                                    </th>
                                                    <th className="px-3.5 py-2.5 text-right font-semibold">
                                                        Aksi
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {pemetaanTersimpan.map((p) => (
                                                    <tr
                                                        key={p.id}
                                                        className="hover:bg-muted/20"
                                                    >
                                                        <td className="px-3.5 py-2.5 font-mono">
                                                            {p.pin_mesin ?? '—'}
                                                        </td>
                                                        <td className="px-3.5 py-2.5">
                                                            {p.nama_di_mesin ??
                                                                '—'}
                                                        </td>
                                                        <td className="px-3.5 py-2.5">
                                                            <span className="font-medium">
                                                                {p.karyawan
                                                                    ?.nama ??
                                                                    '-'}
                                                            </span>{' '}
                                                            <span className="font-mono text-muted-foreground">
                                                                (
                                                                {
                                                                    p.karyawan
                                                                        ?.nip
                                                                }
                                                                )
                                                            </span>
                                                        </td>
                                                        <td className="px-3.5 py-2.5 text-right">
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                className="h-7 px-2 text-xs text-destructive hover:bg-destructive/10 hover:text-destructive"
                                                                onClick={() =>
                                                                    void hapusPemetaan(
                                                                        p,
                                                                    )
                                                                }
                                                            >
                                                                Hapus
                                                            </Button>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                )}

                {bisaKelola && (
                    <AbsensiEditDialog
                        item={editingItem}
                        karyawans={karyawans}
                        shifts={shifts}
                        opsiStatus={opsiStatus}
                        onClose={() => setEditingItem(null)}
                    />
                )}
            </div>
        </>
    );
}

AbsensiIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Absensi', href: absensiIndex() },
    ],
};
