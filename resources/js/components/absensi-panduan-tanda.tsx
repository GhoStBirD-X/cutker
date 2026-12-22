import { ChevronDown, HelpCircle } from 'lucide-react';
import { useState } from 'react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { cn } from '@/lib/utils';

type ItemKode = {
    kode: string;
    nama: string;
    deskripsi: string;
    kelas: string;
};

const DAFTAR_KODE_STATUS: ItemKode[] = [
    {
        kode: 'H',
        nama: 'Hadir',
        deskripsi:
            'Scan masuk dan pulang lengkap, tepat waktu sesuai jadwal shift (atau di dalam batas toleransi keterlambatan).',
        kelas: 'bg-emerald-50 text-emerald-900 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-200 dark:border-emerald-900',
    },
    {
        kode: 'T',
        nama: 'Terlambat',
        deskripsi:
            'Scan lengkap, tetapi jam masuk melewati jam mulai shift melebihi batas toleransi.',
        kelas: 'bg-amber-50 text-amber-900 border-amber-200 dark:bg-amber-950/50 dark:text-amber-200 dark:border-amber-900',
    },
    {
        kode: 'PC',
        nama: 'Pulang Cepat',
        deskripsi:
            'Scan lengkap, tetapi jam pulang lebih awal dari jam selesai shift (termasuk jam selesai khusus hari Jumat).',
        kelas: 'bg-amber-50 text-amber-900 border-amber-200 dark:bg-amber-950/50 dark:text-amber-200 dark:border-amber-900',
    },
    {
        kode: 'TP',
        nama: 'Terlambat & Pulang Cepat',
        deskripsi:
            'Jam masuk terlambat sekaligus jam pulang lebih awal dari jadwal shift.',
        kelas: 'bg-orange-50 text-orange-900 border-orange-200 dark:bg-orange-950/50 dark:text-orange-200 dark:border-orange-900',
    },
    {
        kode: 'SK',
        nama: 'Scan Tidak Lengkap',
        deskripsi:
            'Hanya ada 1 scan (lupa absen masuk atau pulang), atau terdeteksi 2× scan berdekatan di zona yang sama tanpa pasangan pulang/masuk.',
        kelas: 'bg-yellow-50 text-yellow-900 border-yellow-200 dark:bg-yellow-950/50 dark:text-yellow-200 dark:border-yellow-900',
    },
    {
        kode: 'C',
        nama: 'Cuti',
        deskripsi:
            'Tidak ada scan karena karyawan memiliki pengajuan cuti berstatus Disetujui (termasuk Cuti Massal & Input Cuti HRD).',
        kelas: 'bg-sky-50 text-sky-900 border-sky-200 dark:bg-sky-950/50 dark:text-sky-200 dark:border-sky-900',
    },
    {
        kode: 'SD',
        nama: 'Sakit (Surat Dokter)',
        deskripsi:
            'Izin sakit yang disertai surat keterangan dokter. Memengaruhi insentif kehadiran (insentif gugur).',
        kelas: 'bg-purple-50 text-purple-900 border-purple-200 dark:bg-purple-950/50 dark:text-purple-200 dark:border-purple-900',
    },
    {
        kode: 'ST',
        nama: 'Sakit (Tanpa Surat)',
        deskripsi:
            'Izin sakit tanpa surat keterangan dokter. Memengaruhi insentif kehadiran (insentif gugur).',
        kelas: 'bg-pink-50 text-pink-900 border-pink-200 dark:bg-pink-950/50 dark:text-pink-200 dark:border-pink-900',
    },
    {
        kode: 'L',
        nama: 'Libur',
        deskripsi:
            'Tanggal merupakan Hari Libur nasional/perusahaan dan karyawan tidak dijadwalkan shift.',
        kelas: 'bg-muted text-muted-foreground border-border',
    },
    {
        kode: 'A',
        nama: 'Alpha',
        deskripsi:
            'Karyawan terjadwal shift pada tanggal tersebut tetapi tidak ada scan dan tidak memiliki cuti yang disetujui.',
        kelas: 'bg-red-50 text-red-900 border-red-200 dark:bg-red-950/50 dark:text-red-200 dark:border-red-900',
    },
];

export function AbsensiPanduanTanda({ bisaKelola }: { bisaKelola: boolean }) {
    const [terbuka, setTerbuka] = useState(false);

    return (
        <Collapsible open={terbuka} onOpenChange={setTerbuka}>
            <div className="rounded-lg border bg-card">
                <div className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                    <div className="flex flex-wrap items-center gap-1.5 text-[11px]">
                        <span className="mr-1 font-medium text-muted-foreground">
                            Tanda:
                        </span>
                        {DAFTAR_KODE_STATUS.map((item) => (
                            <span
                                key={item.kode}
                                className={cn(
                                    'inline-flex items-center gap-1 rounded border px-1.5 py-0.5',
                                    item.kelas,
                                )}
                                title={item.deskripsi}
                            >
                                <strong className="font-bold">
                                    {item.kode}
                                </strong>
                                <span className="hidden opacity-85 sm:inline">
                                    {item.nama}
                                </span>
                            </span>
                        ))}
                        <span
                            className="inline-flex items-center gap-1 rounded border border-indigo-200 bg-indigo-50 px-1.5 py-0.5 text-indigo-800 dark:border-indigo-900 dark:bg-indigo-950/50 dark:text-indigo-200"
                            title="Lintas hari: jam pulang tercatat pada hari berikutnya (H+1), mis. Shift 3 Malam atau lembur Shift 2 lewat 00:00."
                        >
                            <strong className="font-bold">+1</strong>
                            <span className="hidden opacity-85 sm:inline">
                                Lintas Hari
                            </span>
                        </span>
                        <span
                            className="inline-flex items-center gap-1 rounded border border-violet-300 bg-violet-50 px-1.5 py-0.5 text-violet-800 dark:border-violet-800 dark:bg-violet-950/50 dark:text-violet-200"
                            title="Berkemungkinan Lembur (OT): hadir di akhir pekan/hari libur, pulang ≥ 45 menit setelah jam selesai shift, masuk awal ≥ 45 menit dengan kelebihan durasi, atau durasi kerja ≥ 9,5 jam."
                        >
                            <strong className="font-bold">OT</strong>
                            <span className="hidden opacity-85 sm:inline">
                                Potensi OT
                            </span>
                        </span>
                        <span
                            className="inline-flex items-center gap-1 rounded border border-orange-400 bg-orange-50 px-1.5 py-0.5 text-orange-900 dark:border-orange-800 dark:bg-orange-950/50 dark:text-orange-200"
                            title="Karyawan tercatat scan hadir padahal memiliki cuti disetujui pada tanggal tersebut."
                        >
                            <span className="size-1.5 rounded-full bg-orange-500" />
                            <span className="hidden sm:inline">
                                Konflik Cuti
                            </span>
                        </span>
                    </div>

                    <CollapsibleTrigger asChild>
                        <button
                            type="button"
                            className="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-primary hover:bg-muted/60"
                        >
                            <HelpCircle className="size-3.5" />
                            <span>
                                {terbuka
                                    ? 'Tutup Penjelasan'
                                    : 'Penjelasan Tanda'}
                            </span>
                            <ChevronDown
                                className={cn(
                                    'size-3.5 transition-transform',
                                    terbuka && 'rotate-180',
                                )}
                            />
                        </button>
                    </CollapsibleTrigger>
                </div>

                <CollapsibleContent className="border-t bg-muted/20 px-3.5 py-3 text-xs">
                    <div className="grid gap-4 lg:grid-cols-2">
                        {/* Kolom 1: Penjelasan Kode Status */}
                        <div className="space-y-2">
                            <p className="font-semibold text-foreground">
                                Arti Kode Status Kehadiran
                            </p>
                            <div className="grid gap-1.5 sm:grid-cols-2">
                                {DAFTAR_KODE_STATUS.map((item) => (
                                    <div
                                        key={item.kode}
                                        className="flex items-start gap-2 rounded-md border bg-background p-2"
                                    >
                                        <span
                                            className={cn(
                                                'mt-0.5 inline-flex w-7 shrink-0 items-center justify-center rounded border py-0.5 text-[11px] font-bold',
                                                item.kelas,
                                            )}
                                        >
                                            {item.kode}
                                        </span>
                                        <div className="min-w-0">
                                            <div className="font-medium text-foreground">
                                                {item.nama}
                                            </div>
                                            <p className="text-[11px] leading-snug text-muted-foreground">
                                                {item.deskripsi}
                                            </p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>

                        {/* Kolom 2: Penjelasan Simbol & Penanda Tambahan */}
                        <div className="space-y-2">
                            <p className="font-semibold text-foreground">
                                Arti Simbol, Warna Kolom, &amp; Cara Baca Sel
                            </p>
                            <div className="space-y-1.5">
                                <div className="flex items-start gap-2.5 rounded-md border bg-background p-2">
                                    <span className="mt-0.5 inline-flex shrink-0 items-center rounded border border-indigo-200 bg-indigo-50 px-1.5 py-0.5 text-[10px] font-bold text-indigo-800 dark:border-indigo-900 dark:bg-indigo-950/60 dark:text-indigo-200">
                                        +1
                                    </span>
                                    <div>
                                        <div className="font-medium">
                                            Pulang Lintas Hari (Shift 3 &amp;
                                            Lembur Shift 2)
                                        </div>
                                        <p className="text-[11px] text-muted-foreground">
                                            Menandakan jam pulang tercatat pada
                                            hari berikutnya (H+1), misalnya
                                            Shift 3 masuk <code>22:55</code>{' '}
                                            pulang <code>07:35 (+1)</code> atau
                                            lembur Shift 2 masuk{' '}
                                            <code>14:55</code> pulang{' '}
                                            <code>01:30 (+1)</code>.
                                        </p>
                                    </div>
                                </div>

                                <div className="flex items-start gap-2.5 rounded-md border bg-background p-2">
                                    <span className="mt-0.5 inline-flex shrink-0 items-center rounded border border-emerald-200 bg-emerald-50 px-1.5 py-0.5 text-[10px] font-bold text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200">
                                        3S
                                    </span>
                                    <div>
                                        <div className="font-medium">
                                            Penalaran 3 Shift &amp; Geser Jam
                                            (Masuk Awal – Pulang Awal)
                                        </div>
                                        <p className="text-[11px] text-muted-foreground">
                                            Jika karyawan masuk &ge; 45 menit
                                            lebih awal dan pulang &le; 3 jam
                                            lebih awal (mis.{' '}
                                            <code>05:30 – 14:30</code> pada
                                            Shift 1) dengan durasi shift
                                            terpenuhi, sistem otomatis
                                            mengompensasinya sebagai{' '}
                                            <strong>Hadir</strong> dengan
                                            catatan geser jam. Jika jadwal shift
                                            berbeda dengan jam kerja aktual
                                            (mis. tukar ke Shift Malam), sistem
                                            juga mengenali shift aktualnya agar
                                            tidak salah dianggap Shift 1 lupa
                                            absen.
                                        </p>
                                    </div>
                                </div>

                                <div className="flex items-start gap-2.5 rounded-md border bg-background p-2">
                                    <span className="mt-0.5 inline-flex shrink-0 items-center rounded border border-violet-300 bg-violet-50 px-1.5 py-0.5 text-[10px] font-bold text-violet-800 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-200">
                                        OT
                                    </span>
                                    <div>
                                        <div className="font-medium">
                                            Berkemungkinan Lembur (Potensi OT)
                                        </div>
                                        <p className="text-[11px] text-muted-foreground">
                                            Muncul jika karyawan hadir pada{' '}
                                            <strong>
                                                akhir pekan / hari libur
                                            </strong>
                                            , pulang &ge; 45 menit lebih lama
                                            dari jam selesai shift, masuk awal
                                            &ge; 45 menit dengan kelebihan
                                            durasi kerja (bukan geser jam), atau
                                            durasi kerja &ge; 9,5 jam tanpa
                                            shift. Arahkan kursor ke sel untuk
                                            melihat estimasi durasi &amp; status
                                            penugasan lembur di sistem.
                                        </p>
                                    </div>
                                </div>

                                <div className="flex items-start gap-2.5 rounded-md border bg-background p-2">
                                    <span className="mt-0.5 inline-flex shrink-0 items-center gap-1 rounded border border-orange-500 bg-orange-50 px-1.5 py-0.5 text-[10px] font-bold text-orange-900 dark:bg-orange-950/60 dark:text-orange-200">
                                        <span className="size-1.5 rounded-full bg-orange-500" />
                                        H
                                    </span>
                                    <div>
                                        <div className="font-medium">
                                            Bingkai &amp; Titik Oranye (Konflik
                                            Cuti)
                                        </div>
                                        <p className="text-[11px] text-muted-foreground">
                                            Karyawan tercatat melakukan scan di
                                            mesin padahal di sistem memiliki{' '}
                                            <strong>Cuti Disetujui</strong> pada
                                            tanggal tersebut. Sistem tidak
                                            mengubah saldo cuti otomatis agar
                                            HRD bisa memverifikasi dulu.
                                        </p>
                                    </div>
                                </div>

                                <div className="flex items-start gap-2.5 rounded-md border bg-background p-2">
                                    <span className="mt-0.5 inline-flex shrink-0 items-center rounded border border-red-200 bg-red-50 px-1.5 py-0.5 text-[10px] font-semibold text-red-700 dark:border-red-900 dark:bg-red-950/50 dark:text-red-300">
                                        Sab / Min
                                    </span>
                                    <div>
                                        <div className="font-medium">
                                            Kolom Tanggal Berlatar Merah Muda
                                        </div>
                                        <p className="text-[11px] text-muted-foreground">
                                            Menandakan hari akhir pekan (Sabtu /
                                            Minggu) atau Hari Libur yang
                                            terdaftar di Master Hari Libur.
                                        </p>
                                    </div>
                                </div>

                                <div className="flex items-start gap-2.5 rounded-md border bg-background p-2">
                                    <span className="mt-0.5 inline-flex w-7 shrink-0 items-center justify-center rounded border bg-muted/40 py-0.5 text-xs font-semibold text-muted-foreground">
                                        ·
                                    </span>
                                    <div>
                                        <div className="font-medium">
                                            Tanda Titik (Kosong) &amp; Angka Jam
                                            di Sel
                                        </div>
                                        <p className="text-[11px] text-muted-foreground">
                                            Tanda <code>·</code> berarti belum
                                            ada data scan maupun jadwal pada
                                            tanggal tersebut. Baris atas jam di
                                            sel adalah <strong>Masuk</strong>,
                                            baris bawah adalah{' '}
                                            <strong>Pulang</strong>.
                                            {bisaKelola &&
                                                ' Klik sel mana saja untuk melihat riwayat scan asli mesin & mengedit datanya.'}
                                        </p>
                                    </div>
                                </div>

                                <div className="rounded-md border bg-background p-2">
                                    <div className="mb-1.5 font-medium">
                                        Kategori Rekap Insentif (Kolom Ringkasan
                                        &amp; Tab Rekap Insentif)
                                    </div>
                                    <div className="grid gap-1 text-[11px] text-muted-foreground sm:grid-cols-2">
                                        <div className="flex items-center gap-1.5">
                                            <span className="inline-flex rounded border border-amber-200 bg-amber-50 px-1.5 py-0.5 font-semibold text-amber-800 dark:border-amber-900 dark:bg-amber-950/60 dark:text-amber-300">
                                                T&lt;15
                                            </span>
                                            <span>
                                                Telat kurang dari 15 menit
                                                (1–14m)
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-1.5">
                                            <span className="inline-flex rounded border border-orange-300 bg-orange-50 px-1.5 py-0.5 font-semibold text-orange-800 dark:border-orange-900 dark:bg-orange-950/60 dark:text-orange-300">
                                                T&ge;15
                                            </span>
                                            <span>
                                                Telat 15 menit atau lebih
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-1.5">
                                            <span className="inline-flex rounded border border-amber-200 bg-amber-50 px-1.5 py-0.5 font-semibold text-amber-800 dark:border-amber-900 dark:bg-amber-950/60 dark:text-amber-300">
                                                PC&lt;4j
                                            </span>
                                            <span>
                                                Plg cepat kurang dari 4 jam
                                                (&lt; 240m)
                                            </span>
                                        </div>
                                        <div className="flex items-center gap-1.5">
                                            <span className="inline-flex rounded border border-rose-300 bg-rose-50 px-1.5 py-0.5 font-semibold text-rose-800 dark:border-rose-900 dark:bg-rose-950/60 dark:text-rose-300">
                                                PC&ge;4j
                                            </span>
                                            <span>
                                                Plg cepat 4 jam atau lebih (&ge;
                                                240m)
                                            </span>
                                        </div>
                                    </div>
                                    <div className="mt-2 border-t pt-2 text-[11px] text-muted-foreground">
                                        <div className="font-medium text-foreground">
                                            Ketentuan Insentif Kehadiran (Rp
                                            150.000 / Periode 21–20):
                                        </div>
                                        <ul className="mt-1 list-disc space-y-0.5 pl-4">
                                            <li>
                                                <strong>
                                                    Penuh (Rp 150.000)
                                                </strong>
                                                : 0 pelanggaran atau toleransi
                                                1&times; Telat &lt; 15m (1
                                                poin).
                                            </li>
                                            <li>
                                                <strong>
                                                    Potong 50% (Rp 75.000)
                                                </strong>
                                                : 2 poin — yaitu 2&times; Telat
                                                &lt; 15m, atau 1&times; Telat
                                                &ge; 15m (setara 2&times;), atau
                                                1&times; Plg Cepat &lt; 4j
                                                (setara 2&times;).
                                            </li>
                                            <li>
                                                <strong>Gugur (Rp 0)</strong>:
                                                &ge; 3 poin, atau minimal
                                                1&times; Plg Cepat &ge; 4j,
                                                Sakit (SD/ST), Alpha, maupun ada
                                                sel kosong (
                                                <strong>Blank</strong>) pada
                                                hari kerja di luar Sabtu/Minggu
                                                &amp; Hari Libur.
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </CollapsibleContent>
            </div>
        </Collapsible>
    );
}
