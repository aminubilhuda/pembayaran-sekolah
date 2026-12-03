<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrangTua extends Model
{
    protected $table = 'orang_tua';

    protected $fillable = [
        'siswa_id',
        'hubungan',
        'nama',
        'nik',
        'tahun_lahir',
        'pendidikan',
        'pekerjaan',
        'kontak',
        'kontak_override',
        'terima_notifikasi',
        'kode_keluarga',
    ];

    protected function casts(): array
    {
        return [
            'terima_notifikasi' => 'boolean',
        ];
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }

    public function getKontakAktifAttribute(): ?string
    {
        return $this->kontak_override ?: $this->kontak;
    }
}
