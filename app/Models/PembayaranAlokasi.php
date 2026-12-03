<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PembayaranAlokasi extends Model
{
    protected $table = 'pembayaran_alokasi';

    protected $fillable = [
        'pembayaran_id',
        'tagihan_id',
        'nominal',
    ];

    protected function casts(): array
    {
        return [
            'nominal' => 'integer',
        ];
    }

    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class, 'pembayaran_id');
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(Tagihan::class, 'tagihan_id');
    }
}
