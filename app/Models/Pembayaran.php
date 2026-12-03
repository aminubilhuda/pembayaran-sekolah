<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pembayaran extends Model
{
    protected $table = 'pembayaran';

    protected $fillable = [
        'nomor_kuitansi',
        'verification_token',
        'client_uuid',
        'siswa_id',
        'tanggal',
        'metode',
        'total',
        'total_dialokasikan',
        'nominal_tunai',
        'nominal_transfer',
        'nominal_saldo',
        'uang_diterima',
        'kembalian',
        'kelebihan_ke_saldo',
        'rekening_id',
        'tanggal_transfer',
        'no_referensi',
        'bukti_path',
        'status',
        'diinput_oleh',
        'diverifikasi_oleh',
        'diverifikasi_pada',
        'alasan_tolak',
        'void_oleh',
        'void_pada',
        'alasan_void',
        'print_count',
        'catatan',
        'synced_from_offline_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'datetime',
            'tanggal_transfer' => 'date',
            'diverifikasi_pada' => 'datetime',
            'void_pada' => 'datetime',
            'synced_from_offline_at' => 'datetime',
            'total' => 'integer',
            'total_dialokasikan' => 'integer',
            'nominal_tunai' => 'integer',
            'nominal_transfer' => 'integer',
            'nominal_saldo' => 'integer',
            'uang_diterima' => 'integer',
            'kembalian' => 'integer',
            'kelebihan_ke_saldo' => 'integer',
            'print_count' => 'integer',
        ];
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }

    public function rekening(): BelongsTo
    {
        return $this->belongsTo(RekeningSekolah::class, 'rekening_id');
    }

    public function penginput(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diinput_oleh');
    }

    public function verifikator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diverifikasi_oleh');
    }

    public function pembatal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'void_oleh');
    }

    public function alokasi(): HasMany
    {
        return $this->hasMany(PembayaranAlokasi::class, 'pembayaran_id');
    }

    public function saldoMutasi(): HasMany
    {
        return $this->hasMany(SaldoMutasi::class, 'pembayaran_id');
    }
}
