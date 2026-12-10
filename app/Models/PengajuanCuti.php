<?php

namespace App\Models;

use App\Enums\StatusApproval;
use App\Enums\StatusPengajuan;
use App\Observers\PengajuanCutiObserver;
use App\Services\ApprovalService;
use Database\Factories\PengajuanCutiFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $karyawan_id
 * @property int $jenis_cuti_id
 * @property int|null $alasan_cuti_id
 * @property int|null $cuti_massal_id
 * @property Carbon $tanggal_mulai
 * @property Carbon $tanggal_selesai
 * @property int $jumlah_hari
 * @property int $jumlah_hari_kalender
 * @property int $bonus_kuota_kontrak_pertama
 * @property string $alasan
 * @property StatusPengajuan $status
 * @property Carbon $tanggal_pengajuan
 * @property string|null $lampiran
 * @property bool $is_mendadak
 * @property string|null $alasan_mendadak
 */
#[ObservedBy(PengajuanCutiObserver::class)]
#[Fillable([
    'karyawan_id',
    'jenis_cuti_id',
    'alasan_cuti_id',
    'cuti_massal_id',
    'tanggal_mulai',
    'tanggal_selesai',
    'jumlah_hari',
    'jumlah_hari_kalender',
    'bonus_kuota_kontrak_pertama',
    'alasan',
    'status',
    'tanggal_pengajuan',
    'lampiran',
    'is_mendadak',
    'alasan_mendadak',
])]
class PengajuanCuti extends Model
{
    /** @use HasFactory<PengajuanCutiFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'tanggal_pengajuan' => 'datetime',
            'status' => StatusPengajuan::class,
            'is_mendadak' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Karyawan, $this>
     */
    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }

    /**
     * @return BelongsTo<JenisCuti, $this>
     */
    public function jenisCuti(): BelongsTo
    {
        return $this->belongsTo(JenisCuti::class);
    }

    /**
     * @return BelongsTo<AlasanCuti, $this>
     */
    public function alasanCuti(): BelongsTo
    {
        return $this->belongsTo(AlasanCuti::class);
    }

    /**
     * @return HasMany<Approval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class);
    }

    /**
     * @return BelongsTo<CutiMassal, $this>
     */
    public function cutiMassal(): BelongsTo
    {
        return $this->belongsTo(CutiMassal::class);
    }

    /**
     * Ringkasan singkat tahap approval saat ini untuk laporan dan ekspor.
     */
    public function ringkasanTahapApproval(): string
    {
        if ($this->status === StatusPengajuan::Ditampung) {
            return 'Belum masuk approval (Ditampung)';
        }

        if ($this->cuti_massal_id !== null) {
            return 'Cuti Massal (otomatis)';
        }

        $approvals = $this->approvals->sortBy('level')->values();

        if ($this->status === StatusPengajuan::Pending) {
            $pending = $approvals->firstWhere('status', StatusApproval::Pending);

            if (! $pending) {
                return 'Menunggu approval';
            }

            $levelLabel = ApprovalService::namaLevel($pending->level);

            if ($pending->level === ApprovalService::LEVEL_KEPALA_BAGIAN && $pending->approver) {
                return "Menunggu {$levelLabel} ({$pending->approver->nama})";
            }

            return "Menunggu {$levelLabel}";
        }

        if ($this->status === StatusPengajuan::Ditolak) {
            $ditolak = $approvals->firstWhere('status', StatusApproval::Ditolak);

            if (! $ditolak) {
                return 'Ditolak';
            }

            $levelLabel = ApprovalService::namaLevel($ditolak->level);
            $nama = $ditolak->approver?->nama;

            return $nama ? "Ditolak {$levelLabel} ({$nama})" : "Ditolak {$levelLabel}";
        }

        if ($this->status === StatusPengajuan::Dibatalkan) {
            return 'Dibatalkan pengaju';
        }

        if ($approvals->isEmpty()) {
            return 'Disetujui otomatis';
        }

        $terakhir = $approvals->last();

        if ($approvals->count() === 1 && $terakhir->level === ApprovalService::LEVEL_HRD) {
            $nama = $terakhir->approver?->nama;

            return $nama ? "Dicatat HRD ({$nama})" : 'Dicatat HRD';
        }

        $levelSelesai = $approvals
            ->where('status', StatusApproval::Disetujui)
            ->map(fn (Approval $approval): string => ApprovalService::namaLevel($approval->level))
            ->implode(' → ');

        return $levelSelesai !== '' ? "Selesai ({$levelSelesai})" : 'Disetujui';
    }
}
