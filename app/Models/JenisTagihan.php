<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class JenisTagihan extends Model
{
    use SoftDeletes;

    protected $table = 'jenis_tagihan';

    protected $fillable = [
        'kode',
        'nama',
        'deskripsi',
        'berulang',
        'is_aktif',
        'rekening_default_id',
    ];

    protected function casts(): array
    {
        return [
            'berulang' => 'boolean',
            'is_aktif' => 'boolean',
        ];
    }

    public function rekeningDefault(): BelongsTo
    {
        return $this->belongsTo(RekeningSekolah::class, 'rekening_default_id');
    }

    public function tarif(): HasMany
    {
        return $this->hasMany(Tarif::class, 'jenis_tagihan_id');
    }

    public function tagihan(): HasMany
    {
        return $this->hasMany(Tagihan::class, 'jenis_tagihan_id');
    }
}
