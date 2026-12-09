import type { JadwalShift } from '@/types';

export type JadwalPesertaInfo = {
    nama: string;
    simbol: string | null;
    nip: string | null;
    isOjt: boolean;
    isNonaktif: boolean;
    key: string;
};

export function jadwalPesertaInfo(jadwal: JadwalShift): JadwalPesertaInfo {
    if (jadwal.peserta_ojt) {
        return {
            nama: jadwal.peserta_ojt.nama,
            simbol: jadwal.peserta_ojt.simbol,
            nip: null,
            isOjt: true,
            isNonaktif: jadwal.peserta_ojt.aktif === false,
            key: `ojt-${jadwal.peserta_ojt.id}`,
        };
    }

    return {
        nama: jadwal.karyawan?.nama ?? 'Karyawan',
        simbol: jadwal.karyawan?.simbol ?? null,
        nip: jadwal.karyawan?.nip ?? null,
        isOjt: false,
        isNonaktif: jadwal.karyawan?.status === 'nonaktif',
        key: `k-${jadwal.karyawan_id ?? jadwal.id}`,
    };
}
