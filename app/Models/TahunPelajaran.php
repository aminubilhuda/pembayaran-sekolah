<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TahunPelajaran extends Model
{
    protected $table = 'tahun_pelajaran';

    protected $fillable = [
        'erapor_id',
        'label',
        'is_aktif',
        'is_ditutup',
        'ditutup_pada',
        'ditutup_oleh',
    ];

    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
            'is_ditutup' => 'boolean',
            'ditutup_pada' => 'datetime',
        ];
    }

    public function kelas(): HasMany
    {
        return $this->hasMany(Kelas::class, 'tahun_id');
    }

    public function tagihan(): HasMany
    {
        return $this->hasMany(Tagihan::class, 'tahun_id');
    }

    public function tarif(): HasMany
    {
        return $this->hasMany(Tarif::class, 'tahun_id');
    }

    public function penutup(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditutup_oleh');
    }

    /**
     * Extract start calendar year from label like "2026/2027" => 2026.
     */
    public function startYear(): int
    {
        if (preg_match('/(\d{4})/', $this->label, $m)) {
            return (int) $m[1];
        }

        return (int) now()->year;
    }

    public static function aktif(): ?self
    {
        return static::where('is_aktif', true)->first() ?? static::orderByDesc('id')->first();
    }
}
