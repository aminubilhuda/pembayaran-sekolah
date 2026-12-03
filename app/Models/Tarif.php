<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tarif extends Model
{
    protected $table = 'tarif';

    protected $fillable = [
        'jenis_tagihan_id',
        'tahun_id',
        'scope',
        'jurusan_id',
        'tingkat',
        'kelas_id',
        'nominal',
        'berlaku_mulai',
        'berlaku_sampai',
        'is_aktif',
    ];

    protected function casts(): array
    {
        return [
            'nominal' => 'integer',
            'berlaku_mulai' => 'date',
            'berlaku_sampai' => 'date',
            'is_aktif' => 'boolean',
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

    public function jurusan(): BelongsTo
    {
        return $this->belongsTo(Jurusan::class, 'jurusan_id');
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id');
    }

    public function riwayat(): HasMany
    {
        return $this->hasMany(TarifRiwayat::class, 'tarif_id')->orderByDesc('waktu');
    }

    public function sumberLabel(): string
    {
        return match ($this->scope) {
            'KELAS' => 'Tarif Kelas ' . ($this->kelas?->nama_kelas ?? '#'.$this->kelas_id),
            'TINGKAT_JURUSAN' => 'Tarif Tingkat ' . $this->tingkat . ' ' . ($this->jurusan?->kode ?: $this->jurusan?->nama ?? ''),
            'JURUSAN' => 'Tarif Jurusan ' . ($this->jurusan?->nama ?? '#'.$this->jurusan_id),
            default => 'Tarif Default Komponen',
        };
    }
}
