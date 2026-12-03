<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Kelas extends Model
{
    use SoftDeletes;

    protected $table = 'kelas';

    protected $fillable = [
        'erapor_kelas_id',
        'nama_kelas',
        'tingkat',
        'tingkat_abjad',
        'jurusan_id',
        'tahun_id',
        'semester_id',
        'wali_user_id_erapor',
        'wali_nama',
        'wali_nip',
        'wali_kontak',
    ];

    public function jurusan(): BelongsTo
    {
        return $this->belongsTo(Jurusan::class, 'jurusan_id');
    }

    public function tahun(): BelongsTo
    {
        return $this->belongsTo(TahunPelajaran::class, 'tahun_id');
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class, 'semester_id');
    }

    public function siswaKelas(): HasMany
    {
        return $this->hasMany(SiswaKelas::class, 'kelas_id');
    }

    public function siswa(): BelongsToMany
    {
        return $this->belongsToMany(Siswa::class, 'siswa_kelas', 'kelas_id', 'siswa_id')
            ->withPivot(['tahun_id', 'semester_id'])
            ->withTimestamps();
    }

    public function tagihanSnapshot(): HasMany
    {
        return $this->hasMany(Tagihan::class, 'kelas_snapshot_id');
    }
}
