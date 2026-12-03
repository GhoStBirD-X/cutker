export const LEMBUR_STEP_MENIT = 45;
export const LEMBUR_MAX_MENIT = 12 * 60; // 720 menit = 12 jam (16 x 45 menit)

/**
 * Daftar seluruh opsi durasi lembur kelipatan 45 menit dari 45 menit s/d 12 jam.
 */
export const OPSI_LEMBUR_45_MENIT: {
    menit: number;
    jamValue: string;
    label: string;
    shortLabel: string;
}[] = Array.from({ length: LEMBUR_MAX_MENIT / LEMBUR_STEP_MENIT }, (_, idx) => {
    const menit = (idx + 1) * LEMBUR_STEP_MENIT;
    const jam = menit / 60;
    const jamValue = Number(jam.toFixed(2)).toString();

    return {
        menit,
        jamValue,
        label: formatMenitPanjang(menit),
        shortLabel: formatMenitRingkas(menit),
    };
});

export function jamKeMenit(jam: string | number | null | undefined): number {
    if (jam === null || jam === undefined || jam === '') {
        return 0;
    }

    const num = Number(jam);

    if (Number.isNaN(num) || num <= 0) {
        return 0;
    }

    return Math.round(num * 60);
}

export function menitKeJamValue(menit: number): string {
    if (menit <= 0) {
        return '';
    }

    return Number((menit / 60).toFixed(2)).toString();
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
