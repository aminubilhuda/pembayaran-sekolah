<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenutupanKas extends Model
{
    protected $table = 'penutupan_kas';

    protected $fillable = [
        'tanggal',
        'petugas_id',
        'total_tunai_sistem',
        'total_tunai_fisik',
        'selisih',
        'total_transfer',
        'total_saldo',
        'jumlah_transaksi',
        'catatan',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'total_tunai_sistem' => 'integer',
            'total_tunai_fisik' => 'integer',
            'selisih' => 'integer',
            'total_transfer' => 'integer',
            'total_saldo' => 'integer',
            'jumlah_transaksi' => 'integer',
        ];
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }
}
