import type { JenisKelamin, Karyawan } from './auth';

export type Departemen = {
    id: number;
    nama_departemen: string;
    kode: string;
    karyawans_count?: number;
};

export type Jabatan = {
    id: number;
    nama_jabatan: string;
    karyawans_count?: number;
};

export type JenisCuti = {
    id: number;
    nama_jenis: string;
    kuota_default: number | null;
    masa_kerja_minimal_bulan: number | null;
    khusus_gender: JenisKelamin | null;
    keterangan: string | null;
};

export type AlasanCuti = {
    id: number;
    jenis_cuti_id: number;
    nama_alasan: string;
    jumlah_hari: number | null;
    keterangan: string | null;
    jenis_cuti?: JenisCuti;
};

export type Shift = {
    id: number;
    nama_shift: string;
    jam_mulai: string;
    jam_selesai: string;
    jam_selesai_jumat: string | null;
};

export type PosKerja = {
    id: number;
    nama_pos: string;
    keterangan: string | null;
    urutan?: number;
    jadwal_shifts_count?: number;
};

export type StatusPengajuan =
    'pending' | 'disetujui' | 'ditolak' | 'dibatalkan' | 'ditampung';
export type StatusApproval = 'pending' | 'disetujui' | 'ditolak' | 'dibatalkan';

export type SaldoCuti = {
    id: number;
    karyawan_id: number;
    jenis_cuti_id: number;
    tahun: number;
    periode_ke: number | null;
    periode_mulai: string | null;
    periode_selesai: string | null;
    kuota: number | null;
    terpakai: number;
    sisa: number | null;
    ditutup_pada: string | null;
    catatan: string | null;
    diubah_oleh_id: number | null;
    diubah_pada: string | null;
    karyawan?: Karyawan;
    jenis_cuti?: JenisCuti;
    diubah_oleh?: Karyawan;
};

export type PengajuanCuti = {
    id: number;
    karyawan_id: number;
    jenis_cuti_id: number;
    alasan_cuti_id: number | null;
    cuti_massal_id: number | null;
    siap_diproses?: boolean;
    tanggal_mulai: string;
    tanggal_selesai: string;
    jumlah_hari: number;
    jumlah_hari_kalender: number;
    alasan: string;
    status: StatusPengajuan;
    tanggal_pengajuan: string;
    lampiran: string | null;
    is_mendadak: boolean;
    alasan_mendadak: string | null;
    karyawan?: Karyawan;
    jenis_cuti?: JenisCuti;
    alasan_cuti?: AlasanCuti;
    approvals?: Approval[];
    cuti_massal?: CutiMassal;
};

export type StatusCutiMassal = 'aktif' | 'dibatalkan';

export type CutiMassalDilewati = {
    karyawan_id: number;
    nama: string;
    alasan: string;
};

export type CutiMassal = {
    id: number;
    jenis_cuti_id: number;
    tanggal_mulai: string;
    tanggal_selesai: string;
    jumlah_hari: number;
    jumlah_hari_kalender: number;
    alasan: string;
    dibuat_oleh_id: number;
    jumlah_karyawan: number;
    dilewati: CutiMassalDilewati[] | null;
    status: StatusCutiMassal;
    dibatalkan_oleh_id: number | null;
    dibatalkan_pada: string | null;
    catatan_pembatalan: string | null;
    jenis_cuti?: JenisCuti;
    dibuat_oleh?: Karyawan;
    dibatalkan_oleh?: Karyawan;
    pengajuan_cutis?: PengajuanCuti[];
};

export type KaryawanEligiblePreview = {
    karyawan: Karyawan;
    saldo: SaldoCuti | null;
    akan_minus: boolean;
    akan_dapat_bonus: boolean;
    akan_ditampung: boolean;
    dari_cuti_besar: number;
};

export type HariLibur = {
    id: number;
    tanggal: string;
    keterangan: string;
    sumber: 'nasional' | 'perusahaan';
};

export type RiwayatSaldoCuti = {
    id: number;
    karyawan_id: number;
    jenis_cuti_id: number;
    periode_ke: number;
    periode_mulai: string;
    periode_selesai: string;
    kuota: number;
    terpakai: number;
    sisa: number;
    karyawan?: Karyawan;
    jenis_cuti?: JenisCuti;
};

export type StatusKompensasiCuti = 'menunggu_diproses' | 'diproses';

export type KompensasiCuti = {
    id: number;
    karyawan_id: number;
    jenis_cuti_id: number;
    riwayat_saldo_cuti_id: number | null;
    jumlah_hari: number;
    rate_per_hari: string | null;
    total_rupiah: string | null;
    status: StatusKompensasiCuti;
    diproses_oleh_id: number | null;
    diproses_pada: string | null;
    catatan: string | null;
    karyawan?: Karyawan;
    jenis_cuti?: JenisCuti;
    diproses_oleh?: Karyawan;
    riwayat_saldo_cuti?: RiwayatSaldoCuti | null;
};

export type StatusKonfirmasiKontrak =
    'menunggu' | 'diperpanjang' | 'tidak_diperpanjang' | 'diangkat_tetap';

export type KonfirmasiKontrakCuti = {
    id: number;
    karyawan_id: number;
    saldo_cuti_id: number;
    periode_ke: number;
    tanggal_batas: string;
    tanggal_mulai_baru: string | null;
    /** Posisi kontrak yang berakhir dalam siklus K1–K5. */
    urutan_kontrak: number;
    status: StatusKonfirmasiKontrak;
    /** Konfirmasi susulan untuk kontrak yang telanjur melewati K5 (perintah kontrak:tinjau-siklus). */
    tinjauan_siklus: boolean;
    /** Keputusan bisa ditarik lewat tombol "Batalkan Keputusan". */
    bisa_dibatalkan?: boolean;
    dikonfirmasi_oleh_id: number | null;
    dikonfirmasi_pada: string | null;
    catatan: string | null;
    karyawan?: Karyawan;
    saldo_cuti?: SaldoCuti;
    dikonfirmasi_oleh?: Karyawan;
};

export type Approval = {
    id: number;
    pengajuan_cuti_id: number;
    approver_id: number | null;
    level: number;
    status: StatusApproval;
    tanggal_approval: string | null;
    catatan: string | null;
    approver?: Karyawan | null;
    pengajuan_cuti?: PengajuanCuti;
};

export type AppNotification = {
    id: string;
    data: {
        message: string;
        pengajuan_cuti_id?: number;
        [key: string]: unknown;
    };
    read_at: string | null;
    created_at: string;
};

export type StatusIzinLembur = 'pending' | 'disetujui' | 'ditolak';

export type IzinLembur = {
    id: number;
    jadwal_shift_id: number | null;
    lembur_id?: number | null;
    karyawan_id: number;
    tanggal: string;
    shift_id: number;
    pos_kerja_id: number | null;
    jam_lembur: string;
    catatan_lembur: string | null;
    alasan: string;
    pengganti_usulan_id: number | null;
    pengganti_id: number | null;
    status: StatusIzinLembur;
    diproses_oleh_id: number | null;
    diproses_pada: string | null;
    catatan_approval: string | null;
    created_at: string;
    karyawan?: Karyawan;
    shift?: Shift;
    pos_kerja?: PosKerja | null;
    pengganti_usulan?: Karyawan | null;
    pengganti?: Karyawan | null;
    diproses_oleh?: Karyawan | null;
};

export type PesertaOjt = {
    id: number;
    nama: string;
    simbol: string | null;
    departemen_id: number | null;
    departemen?: { id: number; nama_departemen: string } | null;
    tanggal_mulai: string;
    tanggal_selesai: string;
    aktif: boolean;
    masih_aktif?: boolean;
    catatan: string | null;
};

export type TemplateJadwalShiftItem = {
    id: number;
    template_jadwal_shift_id: number;
    karyawan_id: number | null;
    peserta_ojt_id: number | null;
    shift_id: number;
    pos_kerja_id: number | null;
    karyawan?: Pick<Karyawan, 'id' | 'nama' | 'nip' | 'simbol'> | null;
    peserta_ojt?: Pick<PesertaOjt, 'id' | 'nama' | 'simbol'> | null;
    pos_kerja?: Pick<PosKerja, 'id' | 'nama_pos'> | null;
};

export type TemplateJadwalShift = {
    id: number;
    nama: string;
    keterangan: string | null;
    items_count: number;
    items?: TemplateJadwalShiftItem[];
    created_at?: string;
};

export type JadwalShift = {
    id: number;
    karyawan_id: number | null;
    peserta_ojt_id: number | null;
    shift_id: number;
    pos_kerja_id: number | null;
    tanggal: string;
    jam_lembur: string | null;
    catatan_lembur: string | null;
    cuti_pending?: boolean;
    karyawan?: Karyawan | null;
    peserta_ojt?: PesertaOjt | null;
    shift?: Shift;
    pos_kerja?: PosKerja | null;
};

export type Lembur = {
    id: number;
    karyawan_id: number;
    tanggal: string;
    shift_id: number;
    pos_kerja_id: number | null;
    jam_lembur: string;
    catatan: string | null;
    karyawan?: Karyawan;
    shift?: Shift;
    pos_kerja?: PosKerja | null;
};

export type MerekMesinAbsensi =
    'zkteco' | 'fingerspot' | 'solution' | 'hikvision' | 'lainnya';

export type FormatLaporanAbsensi = 'log_scan' | 'rekap_harian' | 'matriks_usb';

export type StatusAbsensi =
    | 'hadir'
    | 'terlambat'
    | 'pulang_cepat'
    | 'terlambat_pulang_cepat'
    | 'scan_tidak_lengkap'
    | 'cuti'
    | 'sakit_dengan_surat'
    | 'sakit_tanpa_surat'
    | 'libur'
    | 'alpha';

export type StatusInsentifAbsensi = 'penuh' | 'setengah' | 'gugur';

export type Absensi = {
    id: number;
    karyawan_id: number;
    import_absensi_id: number | null;
    tanggal: string;
    pin_mesin: string | null;
    nama_di_mesin: string | null;
    merek_mesin: MerekMesinAbsensi;
    jam_masuk: string | null;
    jam_pulang: string | null;
    durasi_kerja_menit: number | null;
    log_scan: string[] | null;
    jadwal_shift_id: number | null;
    shift_id: number | null;
    pengajuan_cuti_id: number | null;
    konflik_cuti: boolean;
    terkunci_manual?: boolean;
    status: StatusAbsensi;
    menit_terlambat: number;
    menit_pulang_cepat: number;
    keterangan: string | null;
    potensi_ot?: boolean;
    menit_potensi_ot?: number;
    tipe_potensi_ot?: TipePotensiOt | null;
    keterangan_ot?: string | null;
    jam_lembur_terjadwal?: number;
    karyawan?: Karyawan;
    shift?: Shift | null;
    pengajuan_cuti?: {
        id: number;
        jenis_cuti_id: number;
        status: StatusPengajuan;
        tanggal_mulai: string;
        tanggal_selesai: string;
        cuti_massal_id: number | null;
        jenis_cuti?: { id: number; nama_jenis: string } | null;
    } | null;
};

export type ImportAbsensi = {
    id: number;
    nama_file: string;
    merek_mesin: MerekMesinAbsensi;
    format_laporan: FormatLaporanAbsensi;
    periode_mulai: string | null;
    periode_selesai: string | null;
    toleransi_terlambat_menit: number;
    total_baris_mentah: number;
    jumlah_tersimpan: number;
    jumlah_tidak_cocok: number;
    jumlah_gagal: number;
    diimpor_oleh_id: number | null;
    catatan: string | null;
    created_at: string;
    diimpor_oleh?: { id: number; name: string } | null;
};

export type PemetaanAbsensiKaryawan = {
    id: number;
    karyawan_id: number;
    pin_mesin: string | null;
    nama_di_mesin: string | null;
    nama_normalisasi: string | null;
    merek_mesin: MerekMesinAbsensi | null;
    created_at: string;
    karyawan?: { id: number; nip: string; nama: string } | null;
    dibuat_oleh?: { id: number; name: string } | null;
};

export type TipePotensiOt =
    | 'akhir_pekan'
    | 'hari_libur'
    | 'pulang_lebih'
    | 'masuk_awal'
    | 'masuk_dan_pulang'
    | 'durasi_panjang'
    | 'terjadwal';

export type KategoriInsentifAbsensi =
    | 'terlambat_lt_15'
    | 'terlambat_gte_15'
    | 'pulang_cepat_lt_4_jam'
    | 'pulang_cepat_gte_4_jam';

export type RekapAbsensiKaryawan = {
    karyawan_id: number;
    nip: string;
    pin_absensi: string | null;
    nama: string;
    departemen: string;
    total_hari: number;
    hadir: number;
    terlambat: number;
    terlambat_lt_15: number;
    terlambat_gte_15: number;
    pulang_cepat: number;
    pulang_cepat_lt_4_jam: number;
    pulang_cepat_gte_4_jam: number;
    scan_tidak_lengkap: number;
    cuti: number;
    sakit_dengan_surat: number;
    sakit_tanpa_surat: number;
    libur: number;
    alpha: number;
    hari_kosong: number;
    konflik_cuti: number;
    potensi_ot: number;
    total_menit_potensi_ot: number;
    total_menit_terlambat: number;
    total_menit_pulang_cepat: number;
    total_menit_kerja: number;
    poin_insentif: number;
    insentif_persen: number | null;
    insentif_nominal: number | null;
    insentif_status: StatusInsentifAbsensi | null;
    insentif_alasan: string;
};

export type ModePeriode = 'bulanan' | 'periode_21_20' | 'custom';

export type KolomTanggalPeriode = {
    tanggal: string;
    angka: string;
    hari: string;
    bulan_singkat: string;
    is_weekend: boolean;
    is_libur: boolean;
};

export type SelAbsensiMatriks = {
    id: number;
    karyawan_id: number;
    tanggal: string;
    pin_mesin: string | null;
    nama_di_mesin: string | null;
    merek_mesin: MerekMesinAbsensi;
    jam_masuk: string | null;
    jam_pulang: string | null;
    lintas_hari: boolean;
    log_scan: string[];
    durasi_kerja_menit: number | null;
    shift_id: number | null;
    shift_nama: string | null;
    status: StatusAbsensi;
    menit_terlambat: number;
    menit_pulang_cepat: number;
    konflik_cuti: boolean;
    terkunci_manual?: boolean;
    keterangan: string | null;
    pengajuan_cuti_id: number | null;
    jenis_cuti_nama: string | null;
    potensi_ot: boolean;
    menit_potensi_ot: number;
    tipe_potensi_ot: TipePotensiOt | null;
    keterangan_ot: string | null;
    jam_lembur_terjadwal: number;
};

export type BarisMatriksAbsensi = RekapAbsensiKaryawan & {
    sel: Record<string, SelAbsensiMatriks>;
};

export type AbsensiPratinjauUnmatched = {
    kunci: string;
    pin: string | null;
    nama_mesin: string | null;
    jumlah_baris: number;
    peringatan: string | null;
    saran: {
        karyawan_id: number;
        nip: string;
        nama: string;
        departemen: string | null;
        skor: number;
        alasan: string;
    }[];
};

export type AbsensiPratinjauSampel = {
    karyawan_id: number;
    karyawan_nip: string;
    karyawan_nama: string;
    departemen_nama: string | null;
    sumber_cocok: string;
    tanggal: string;
    pin_mesin: string | null;
    nama_di_mesin: string | null;
    merek_mesin: MerekMesinAbsensi;
    jam_masuk: string | null;
    jam_pulang: string | null;
    durasi_kerja_menit: number | null;
    log_scan: string[];
    shift_nama: string | null;
    jenis_cuti_nama: string | null;
    konflik_cuti: boolean;
    status: StatusAbsensi;
    menit_terlambat: number;
    menit_pulang_cepat: number;
    keterangan: string | null;
};

export type AbsensiPratinjau = {
    token: string;
    nama_file: string;
    sheets: { index: number; title: string; row_count: number }[];
    sheet_index: number;
    header_row: number;
    headers: { index: number; label: string; normalized: string }[];
    peta_kolom: Record<string, number | null>;
    merek_mesin: MerekMesinAbsensi;
    merek_label: string;
    format_laporan: FormatLaporanAbsensi;
    format_label: string;
    urutan_tanggal: 'dmy' | 'mdy';
    toleransi_terlambat_menit: number;
    sertakan_alpha_dan_cuti: boolean;
    periode_mulai: string | null;
    periode_selesai: string | null;
    total_baris_mentah: number;
    total_siap_simpan: number;
    jumlah_tidak_cocok: number;
    jumlah_gagal: number;
    jumlah_konflik_cuti: number;
    ringkasan_status: Record<string, number>;
    unmatched: AbsensiPratinjauUnmatched[];
    sampel: AbsensiPratinjauSampel[];
    failures: { row: number; errors: string[] }[];
};
