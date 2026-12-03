<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaldoMutasi extends Model
{
    protected $table = 'saldo_mutasi';

    public $timestamps = false;

    protected $fillable = [
        'siswa_id',
        'tipe',
        'nominal',
        'saldo_sebelum',
        'saldo_setelah',
        'pembayaran_id',
        'tagihan_id',
        'metode_refund',
        'bukti_path',
        'keterangan',
        'dibuat_oleh',
        'waktu',
    ];

    protected function casts(): array
    {
        return [
            'nominal' => 'integer',
            'saldo_sebelum' => 'integer',
            'saldo_setelah' => 'integer',
            'waktu' => 'datetime',
        ];
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }

    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class, 'pembayaran_id');
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(Tagihan::class, 'tagihan_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }
}
