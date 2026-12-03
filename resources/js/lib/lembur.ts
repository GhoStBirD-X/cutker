import type { Shift } from '@/types';

export const LEMBUR_STEP_JAM = 0.5;
export const LEMBUR_MAX_JAM = 12;

export const BATAS_LEMBUR_HARIAN_HARI_KERJA = 4; // PP 35/2021 Ps. 26 ayat (1)
export const BATAS_LEMBUR_MINGGUAN_HARI_KERJA = 18; // PP 35/2021 Ps. 26 ayat (1)
export const BATAS_HAK_MAKAN_LEMBUR = 4; // PP 35/2021 Ps. 29 ayat (1) huruf c
export const ISTIRAHAT_SEBELUM_LEMBUR_MENIT = 15;
export const JAM_SHIFT_HARI_LIBUR = 8; // 1 shift penuh di Sabtu/Minggu/Tanggal Merah = 8 jam = 17 TUL

export const PRESET_JAM_LEMBUR = [0.5, 1, 1.5, 2, 3, 4, 8] as const;

export type RincianTul = {
    tahap: string;
    jam: number;
    pengali: number;
    poin: number;
};

export type HasilHitungTul = {
    jenisHari: 'hari_kerja' | 'libur';
    jamLembur: number;
    poinTul: number;
    rincian: RincianTul[];
    melebihiBatasHarian: boolean;
    berhakMakan: boolean;
};

export type RentangLembur = {
    istirahatMulai: string;
    istirahatSelesai: string;
    istirahatMenit: number;
    mulai: string;
    selesai: string;
    lewatHari: boolean;
    pakaiJamJumat: boolean;
};

export function parseJamLembur(jam: string | number | null | undefined): number {
    if (jam === null || jam === undefined || jam === '') {
        return 0;
    }

    const normalized =
        typeof jam === 'string' ? jam.trim().replace(',', '.') : jam;
    const num = Number(normalized);

    if (Number.isNaN(num) || num <= 0) {
        return 0;
    }

    return Math.round(num * 100) / 100;
}

export function jamKeMenit(jam: string | number | null | undefined): number {
    const jamVal = parseJamLembur(jam);

    if (jamVal <= 0) {
        return 0;
    }

    return Math.round(jamVal * 60);
}

export function formatJamValue(jam: number): string {
    if (jam <= 0) {
        return '';
    }

    return Number(jam.toFixed(2)).toString();
}

export function formatMenitPanjang(menit: number): string {
    if (menit <= 0) {
        return 'Tidak lembur';
    }

    const jam = Math.floor(menit / 60);
    const sisaMenit = menit % 60;

    if (jam === 0) {
        return `${sisaMenit} menit`;
    }

    if (sisaMenit === 0) {
        return `${jam} jam`;
    }

    return `${jam} jam ${sisaMenit} menit`;
}

export function formatMenitRingkas(menit: number): string {
    if (menit <= 0) {
        return '';
    }

    const jam = Math.floor(menit / 60);
    const sisaMenit = menit % 60;

    if (jam === 0) {
        return `${sisaMenit} mnt`;
    }

    if (sisaMenit === 0) {
        return `${jam}j`;
    }

    return `${jam}j ${sisaMenit}m`;
}

export function formatDurasiLembur(
    jam: string | number | null | undefined,
    ringkas = false,
): string {
    const menit = jamKeMenit(jam);

    if (menit <= 0) {
        return '';
    }

    return ringkas ? formatMenitRingkas(menit) : formatMenitPanjang(menit);
}

function parseTanggal(tanggal: string): Date | null {
    const parts = tanggal.slice(0, 10).split('-').map(Number);

    if (parts.length !== 3 || parts.some((n) => Number.isNaN(n))) {
        return null;
    }

    return new Date(parts[0], parts[1] - 1, parts[2]);
}

export function isHariJumat(tanggal?: string | null): boolean {
    if (!tanggal) {
        return false;
    }

    const d = parseTanggal(tanggal);

    return d !== null && d.getDay() === 5;
}

export function isAkhirPekan(tanggal: string): boolean {
    const d = parseTanggal(tanggal);

    if (!d) {
        return false;
    }

    const day = d.getDay();

    return day === 0 || day === 6;
}

export function isHariLibur(
    tanggal: string,
    hariLiburDates?: ReadonlySet<string> | readonly string[],
): boolean {
    if (isAkhirPekan(tanggal)) {
        return true;
    }

    if (!hariLiburDates) {
        return false;
    }

    const dateKey = tanggal.slice(0, 10);

    if (Array.isArray(hariLiburDates)) {
        return hariLiburDates.includes(dateKey);
    }

    return (hariLiburDates as ReadonlySet<string>).has(dateKey);
}

export function awalMingguIso(tanggal: string): string {
    const d = parseTanggal(tanggal);

    if (!d) {
        return tanggal.slice(0, 10);
    }

    const day = d.getDay();
    const diff = day === 0 ? -6 : 1 - day;
    const senin = new Date(d);
    senin.setDate(d.getDate() + diff);

    return `${senin.getFullYear()}-${String(senin.getMonth() + 1).padStart(2, '0')}-${String(senin.getDate()).padStart(2, '0')}`;
}

export function isJamJumatAktif(
    shift: Pick<Shift, 'jam_selesai' | 'jam_selesai_jumat'>,
    tanggal?: string | null,
): boolean {
    return Boolean(
        isHariJumat(tanggal) &&
            shift.jam_selesai_jumat &&
            shift.jam_selesai_jumat !== shift.jam_selesai,
    );
}

export function getJamSelesaiShift(
    shift: Pick<Shift, 'jam_selesai' | 'jam_selesai_jumat'>,
    tanggal?: string | null,
): string {
    if (isHariJumat(tanggal) && shift.jam_selesai_jumat) {
        return shift.jam_selesai_jumat;
    }

    return shift.jam_selesai;
}

export function formatJamShift(
    shift: Pick<Shift, 'jam_mulai' | 'jam_selesai' | 'jam_selesai_jumat'>,
    tanggal?: string | null,
    pemisah = '-',
): string {
    return `${shift.jam_mulai}${pemisah}${getJamSelesaiShift(shift, tanggal)}`;
}

export function hitungRentangLembur(
    shift:
        | Pick<Shift, 'jam_selesai' | 'jam_selesai_jumat'>
        | null
        | undefined,
    tanggal: string | null | undefined,
    jamLembur: string | number | null | undefined,
): RentangLembur | null {
    const menit = jamKeMenit(jamLembur);

    if (!shift || menit <= 0) {
        return null;
    }

    const istirahatMulai = getJamSelesaiShift(shift, tanggal);
    const [jamAwal, menitAwal] = istirahatMulai.split(':').map(Number);

    if (Number.isNaN(jamAwal) || Number.isNaN(menitAwal)) {
        return null;
    }

    const mulaiLemburTotal =
        jamAwal * 60 + menitAwal + ISTIRAHAT_SEBELUM_LEMBUR_MENIT;
    const mulaiLemburNormalized = mulaiLemburTotal % 1440;
    const mulai = `${String(Math.floor(mulaiLemburNormalized / 60)).padStart(2, '0')}:${String(mulaiLemburNormalized % 60).padStart(2, '0')}`;

    const totalMenit = mulaiLemburTotal + menit;
    const lewatHari = totalMenit >= 1440;
    const menitNormalized = totalMenit % 1440;
    const selesai = `${String(Math.floor(menitNormalized / 60)).padStart(2, '0')}:${String(menitNormalized % 60).padStart(2, '0')}`;

    return {
        istirahatMulai,
        istirahatSelesai: mulai,
        istirahatMenit: ISTIRAHAT_SEBELUM_LEMBUR_MENIT,
        mulai,
        selesai,
        lewatHari,
        pakaiJamJumat: isJamJumatAktif(shift, tanggal),
    };
}

function roundDecimal(val: number, digits = 4): number {
    const factor = 10 ** digits;

    return Math.round(val * factor) / factor;
}

export type HasilHitungTulJadwal = HasilHitungTul & {
    jamTambahan: number;
    otomatisShiftLibur: boolean;
};

/**
 * Hitung poin TUL (Tarif Upah Lembur):
 * - Hari kerja biasa: Jam ke-1 = 1,5x, Jam ke-2 dst. = 2x
 * - Sabtu/Minggu/Tanggal Merah: Jam ke-1 s/d ke-7 = 2x, Jam ke-8 = 3x (8 jam = 17 TUL), Jam ke-9 dst. = 4x
 */
export function hitungTul(
    jamLembur: string | number | null | undefined,
    tanggal: string,
    hariLiburDates?: ReadonlySet<string> | readonly string[],
): HasilHitungTul {
    const jam = parseJamLembur(jamLembur);
    const libur = isHariLibur(tanggal, hariLiburDates);
    const rincian: RincianTul[] = [];
    let totalPoin = 0;

    if (jam > 0) {
        if (libur) {
            const jam1sd7 = Math.min(jam, 7);

            if (jam1sd7 > 0) {
                const poin = roundDecimal(jam1sd7 * 2);
                rincian.push({
                    tahap: 'Jam ke-1 s/d ke-7',
                    jam: roundDecimal(jam1sd7, 2),
                    pengali: 2,
                    poin,
                });
                totalPoin += poin;
            }

            const jam8 = Math.max(0, Math.min(jam - 7, 1));

            if (jam8 > 0) {
                const poin = roundDecimal(jam8 * 3);
                rincian.push({
                    tahap: 'Jam ke-8',
                    jam: roundDecimal(jam8, 2),
                    pengali: 3,
                    poin,
                });
                totalPoin += poin;
            }

            const jam9Plus = Math.max(0, jam - 8);

            if (jam9Plus > 0) {
                const poin = roundDecimal(jam9Plus * 4);
                rincian.push({
                    tahap: 'Jam ke-9 dst.',
                    jam: roundDecimal(jam9Plus, 2),
                    pengali: 4,
                    poin,
                });
                totalPoin += poin;
            }
        } else {
            const jam1 = Math.min(jam, 1);

            if (jam1 > 0) {
                const poin = roundDecimal(jam1 * 1.5);
                rincian.push({
                    tahap: 'Jam ke-1',
                    jam: roundDecimal(jam1, 2),
                    pengali: 1.5,
                    poin,
                });
                totalPoin += poin;
            }

            const jam2Plus = Math.max(0, jam - 1);

            if (jam2Plus > 0) {
                const poin = roundDecimal(jam2Plus * 2);
                rincian.push({
                    tahap: 'Jam ke-2 dst.',
                    jam: roundDecimal(jam2Plus, 2),
                    pengali: 2,
                    poin,
                });
                totalPoin += poin;
            }
        }
    }

    return {
        jenisHari: libur ? 'libur' : 'hari_kerja',
        jamLembur: jam,
        poinTul: roundDecimal(totalPoin),
        rincian,
        melebihiBatasHarian: !libur && jam > BATAS_LEMBUR_HARIAN_HARI_KERJA,
        berhakMakan: jam >= BATAS_HAK_MAKAN_LEMBUR,
    };
}

/**
 * Hitung poin TUL untuk sebuah jadwal shift:
 * Pada Sabtu, Minggu, atau Tanggal Merah, jadwal shift otomatis dihitung
 * 1 shift penuh (8 jam = 17 TUL), ditambah kolom jam_lembur jika diisi.
 */
export function hitungTulJadwal(
    jamLemburTambahan: string | number | null | undefined,
    tanggal: string,
    hariLiburDates?: ReadonlySet<string> | readonly string[],
): HasilHitungTulJadwal {
    const libur = isHariLibur(tanggal, hariLiburDates);
    const tambahan = parseJamLembur(jamLemburTambahan);
    const jamEfektif = libur
        ? roundDecimal(JAM_SHIFT_HARI_LIBUR + tambahan, 2)
        : tambahan;

    return {
        ...hitungTul(jamEfektif, tanggal, hariLiburDates),
        jamTambahan: tambahan,
        otomatisShiftLibur: libur,
    };
}

export function adaLemburJadwal(
    jamLemburTambahan: string | number | null | undefined,
    tanggal: string,
    hariLiburDates?: ReadonlySet<string> | readonly string[],
): boolean {
    return (
        isHariLibur(tanggal, hariLiburDates) ||
        parseJamLembur(jamLemburTambahan) > 0
    );
}

export function formatAngkaId(nilai: number, maxFractionDigits = 3): string {
    return new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: maxFractionDigits,
    }).format(nilai);
}

export function formatPoinTul(poin: number): string {
    return `${formatAngkaId(poin)} TUL`;
}
