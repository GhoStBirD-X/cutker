export type PosKerjaStyle = {
    borderClass: string;
    printBgClass: string;
};

/**
 * Warna aksen kelompok pos kerja disesuaikan dengan kode warna produk/line
 * pada Daftar Shift pabrik (Book2.xlsx):
 * - CG 2DP / CG 54: biru muda
 * - CG 63 / CG 063: oranye/peach
 * - CG BYW: hijau
 * - Machining CG line 63 / line 01 & Buffing Outer Tube: amber
 * - After paint / Repair paint: kuning
 * - Machining CG line BYW: abu-abu
 */
export function getPosKerjaStyle(namaPos: string): PosKerjaStyle {
    const lower = namaPos.toLowerCase();

    if (lower === 'machining cg line byw') {
        return {
            borderClass: 'border-l-neutral-400',
            printBgClass: 'bg-neutral-200/80',
        };
    }

    if (
        lower === 'machining cg line 63' ||
        lower === 'machining cg line 01' ||
        lower === 'buffing outer tube'
    ) {
        return {
            borderClass: 'border-l-amber-500',
            printBgClass: 'bg-amber-200/80',
        };
    }

    if (lower.includes('after paint') || lower.startsWith('repair')) {
        return {
            borderClass: 'border-l-yellow-400',
            printBgClass: 'bg-yellow-200/80',
        };
    }

    if (lower.startsWith('check material')) {
        return {
            borderClass: 'border-l-slate-300',
            printBgClass: 'bg-white',
        };
    }

    if (lower.includes('cg 2dp') || lower.includes('cg 54')) {
        return {
            borderClass: 'border-l-sky-400',
            printBgClass: 'bg-sky-100/90',
        };
    }

    if (lower.includes('cg 63') || lower.includes('cg 063')) {
        return {
            borderClass: 'border-l-orange-400',
            printBgClass: 'bg-orange-100/90',
        };
    }

    if (lower.includes('cg byw')) {
        return {
            borderClass: 'border-l-lime-500',
            printBgClass: 'bg-lime-200/70',
        };
    }

    return {
        borderClass: 'border-l-slate-300',
        printBgClass: 'bg-white',
    };
}
