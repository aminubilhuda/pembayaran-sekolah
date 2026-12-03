<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BatchGenerate extends Model
{
    protected $table = 'batch_generate';

    public $timestamps = false;

    protected $fillable = [
        'jenis_tagihan_id',
        'tahun_id',
        'judul',
        'parameter_json',
        'dibuat_oleh',
        'jumlah_dibuat',
        'jumlah_dilewati',
        'total_nominal',
        'waktu',
    ];

    protected function casts(): array
    {
        return [
            'parameter_json' => 'array',
            'jumlah_dibuat' => 'integer',
            'jumlah_dilewati' => 'integer',
            'total_nominal' => 'integer',
            'waktu' => 'datetime',
        ];
    }

    public function jenisTagihan(): BelongsTo
    {
        return $this->belongsTo(JenisTagihan::class, 'jenis_tagihan_id');
    }

    public function tahun(): BelongsTo
    {
        return $this->belongsTo(TahunPelajaran::class, 'tahun_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function tagihan(): HasMany
    {
        return $this->hasMany(Tagihan::class, 'batch_id');
    }
}
