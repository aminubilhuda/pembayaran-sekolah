<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tagihan extends Model
{
    protected $table = 'tagihan';

    public const BULAN_MAP = [
        1 => ['nama' => 'Juli', 'singkat' => 'Jul', 'kalender' => 7, 'offset_tahun' => 0, 'semester' => 1],
        2 => ['nama' => 'Agustus', 'singkat' => 'Agu', 'kalender' => 8, 'offset_tahun' => 0, 'semester' => 1],
        3 => ['nama' => 'September', 'singkat' => 'Sep', 'kalender' => 9, 'offset_tahun' => 0, 'semester' => 1],
        4 => ['nama' => 'Oktober', 'singkat' => 'Okt', 'kalender' => 10, 'offset_tahun' => 0, 'semester' => 1],
        5 => ['nama' => 'November', 'singkat' => 'Nov', 'kalender' => 11, 'offset_tahun' => 0, 'semester' => 1],
        6 => ['nama' => 'Desember', 'singkat' => 'Des', 'kalender' => 12, 'offset_tahun' => 0, 'semester' => 1],
        7 => ['nama' => 'Januari', 'singkat' => 'Jan', 'kalender' => 1, 'offset_tahun' => 1, 'semester' => 2],
        8 => ['nama' => 'Februari', 'singkat' => 'Feb', 'kalender' => 2, 'offset_tahun' => 1, 'semester' => 2],
        9 => ['nama' => 'Maret', 'singkat' => 'Mar', 'kalender' => 3, 'offset_tahun' => 1, 'semester' => 2],
        10 => ['nama' => 'April', 'singkat' => 'Apr', 'kalender' => 4, 'offset_tahun' => 1, 'semester' => 2],
        11 => ['nama' => 'Mei', 'singkat' => 'Mei', 'kalender' => 5, 'offset_tahun' => 1, 'semester' => 2],
        12 => ['nama' => 'Juni', 'singkat' => 'Jun', 'kalender' => 6, 'offset_tahun' => 1, 'semester' => 2],
    ];

    protected $fillable = [
        'siswa_id',
        'jenis_tagihan_id',
        'tahun_id',
        'semester_id',
        'bulan_ke',
        'bulan_ke_key',
        'keterangan',
        'keterangan_key',
        'nominal_awal',
        'is_gratis',
        'potongan',
        'alasan_potongan',
        'potongan_oleh',
        'potongan_waktu',
        'nominal_tagihan',
        'terbayar',
        'sisa',
        'jatuh_tempo',
        'status',
        'kelas_snapshot_id',
        'tarif_ref_id',
        'tarif_sumber_label',
        'batch_id',
        'alasan_batal',
        'dibatalkan_oleh',
        'dibatalkan_waktu',
        'write_off_alasan',
        'write_off_oleh',
        'write_off_disetujui_oleh',
        'write_off_waktu',
    ];

    protected $appends = [
        'is_jatuh_tempo',
        'hari_terlambat',
        'status_tampil',
    ];

    protected function casts(): array
    {
        return [
            'bulan_ke' => 'integer',
            'bulan_ke_key' => 'integer',
            'nominal_awal' => 'integer',
            'is_gratis' => 'boolean',
            'potongan' => 'integer',
            'potongan_waktu' => 'datetime',
            'nominal_tagihan' => 'integer',
            'terbayar' => 'integer',
            'sisa' => 'integer',
            'jatuh_tempo' => 'date',
            'dibatalkan_waktu' => 'datetime',
            'write_off_waktu' => 'datetime',
        ];
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }

    public function jenisTagihan(): BelongsTo
    {
        return $this->belongsTo(JenisTagihan::class, 'jenis_tagihan_id');
    }

    public function tahun(): BelongsTo
    {
        return $this->belongsTo(TahunPelajaran::class, 'tahun_id');
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class, 'semester_id');
    }

    public function kelasSnapshot(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_snapshot_id');
    }

    public function tarifRef(): BelongsTo
    {
        return $this->belongsTo(Tarif::class, 'tarif_ref_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BatchGenerate::class, 'batch_id');
    }

    public function pemberiPotongan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'potongan_oleh');
    }

    public function alokasi(): HasMany
    {
        return $this->hasMany(PembayaranAlokasi::class, 'tagihan_id');
    }

    public function getIsJatuhTempoAttribute(): bool
    {
        if (! in_array($this->status, ['BELUM_BAYAR', 'SEBAGIAN'], true)) {
            return false;
        }

        if (! $this->jatuh_tempo) {
            return false;
        }

        return Carbon::today()->greaterThan($this->jatuh_tempo);
    }

    public function getHariTerlambatAttribute(): int
    {
        if (! $this->is_jatuh_tempo) {
            return 0;
        }

        return (int) $this->jatuh_tempo->diffInDays(Carbon::today());
    }

    public function getStatusTampilAttribute(): string
    {
        if ($this->is_jatuh_tempo && $this->status === 'BELUM_BAYAR') {
            return 'JATUH_TEMPO';
        }

        return $this->status;
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->whereNotIn('status', ['DIBATALKAN', 'WRITE_OFF']);
    }

    public function scopeBelumLunas(Builder $query): Builder
    {
        return $query->whereIn('status', ['BELUM_BAYAR', 'SEBAGIAN'])->where('sisa', '>', 0);
    }

    public function scopeMenunggak(Builder $query): Builder
    {
        return $query->belumLunas()->whereDate('jatuh_tempo', '<', Carbon::today());
    }

    public function recalculateStatus(): void
    {
        if (in_array($this->status, ['DIBATALKAN', 'WRITE_OFF'], true)) {
            return;
        }

        if ($this->is_gratis) {
            $this->nominal_tagihan = 0;
            $this->sisa = 0;
            $this->status = 'GRATIS';

            return;
        }

        $this->nominal_tagihan = max(0, (int) $this->nominal_awal - (int) $this->potongan);
        $this->sisa = max(0, $this->nominal_tagihan - (int) $this->terbayar);

        if ($this->nominal_tagihan === 0) {
            $this->status = 'GRATIS';
        } elseif ($this->sisa === 0 && $this->terbayar >= $this->nominal_tagihan) {
            $this->status = 'LUNAS';
        } elseif ($this->terbayar > 0) {
            $this->status = 'SEBAGIAN';
        } else {
            $this->status = 'BELUM_BAYAR';
        }
    }
}
