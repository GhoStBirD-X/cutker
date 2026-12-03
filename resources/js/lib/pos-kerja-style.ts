export type PosKerjaStyle = {
    borderClass: string;
    printBgClass: string;
};

/**
 * Warna aksen kelompok pos kerja terinspirasi blok warna pada Daftar Shift
 * pabrik, agar leader mudah memindai grup Machining, Cleaning, Final,
 * Buffing, QC, dan Support/Pimpinan.
 */
export function getPosKerjaStyle(namaPos: string): PosKerjaStyle {
    const lower = namaPos.toLowerCase();

    if (lower.startsWith('machining')) {
        return {
            borderClass: 'border-l-amber-500',
            printBgClass: 'bg-amber-50/70',
        };
    }

    if (lower.startsWith('cleaning')) {
        return {
            borderClass: 'border-l-sky-500',
            printBgClass: 'bg-sky-50/70',
        };
    }

    if (lower.startsWith('final')) {
        return {
            borderClass: 'border-l-cyan-500',
            printBgClass: 'bg-cyan-50/70',
        };
    }

    if (lower.startsWith('buf.1')) {
        return {
            borderClass: 'border-l-emerald-500',
            printBgClass: 'bg-emerald-50/70',
        };
    }

    if (lower.startsWith('buffing 2')) {
        return {
            borderClass: 'border-l-rose-500',
            printBgClass: 'bg-rose-50/70',
        };
    }

    if (lower.startsWith('buffing')) {
        return {
            borderClass: 'border-l-orange-500',
            printBgClass: 'bg-orange-50/70',
        };
    }

    if (
        lower.startsWith('repair') ||
        lower.startsWith('check') ||
        lower.startsWith('leakage') ||
        lower.startsWith('qc')
    ) {
        return {
            borderClass: 'border-l-violet-500',
            printBgClass: 'bg-violet-50/60',
        };
    }

    return {
        borderClass: 'border-l-slate-400',
        printBgClass: 'bg-slate-50/60',
    };
}
