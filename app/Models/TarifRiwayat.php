<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TarifRiwayat extends Model
{
    protected $table = 'tarif_riwayat';

    public $timestamps = false;

    protected $fillable = [
        'tarif_id',
        'nilai_lama',
        'nilai_baru',
        'diubah_oleh',
        'alasan',
        'waktu',
    ];

    protected function casts(): array
    {
        return [
            'nilai_lama' => 'integer',
            'nilai_baru' => 'integer',
            'waktu' => 'datetime',
        ];
    }

    public function tarif(): BelongsTo
    {
        return $this->belongsTo(Tarif::class, 'tarif_id');
    }

    public function pengubah(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diubah_oleh');
    }
}
