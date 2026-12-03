<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Siswa extends Model
{
    use SoftDeletes;

    protected $table = 'siswa';

    protected $fillable = [
        'erapor_siswa_id',
        'nis',
        'nisn',
        'nik',
        'nama',
        'jenis_kelamin',
        'agama',
        'tempat_lahir',
        'tanggal_lahir',
        'kontak',
        'alamat',
        'jurusan_id',
        'foto_path',
        'status',
        'tahun_lulus',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_lahir' => 'date',
            'last_synced_at' => 'datetime',
        ];
    }

    public function jurusan(): BelongsTo
    {
        return $this->belongsTo(Jurusan::class, 'jurusan_id');
    }

    public function riwayatKelas(): HasMany
    {
        return $this->hasMany(SiswaKelas::class, 'siswa_id');
    }

    public function kelasAktif(?int $tahunId = null, ?int $semesterId = null): ?Kelas
    {
        $query = $this->riwayatKelas()->with('kelas.jurusan');
        if ($tahunId) {
            $query->where('tahun_id', $tahunId);
        }
        if ($semesterId) {
            $query->where('semester_id', $semesterId);
        }

        return $query->orderByDesc('tahun_id')->orderByDesc('semester_id')->first()?->kelas;
    }

    public function orangTua(): HasMany
    {
        return $this->hasMany(OrangTua::class, 'siswa_id');
    }

    public function tagihan(): HasMany
    {
        return $this->hasMany(Tagihan::class, 'siswa_id');
    }

    public function pembayaran(): HasMany
    {
        return $this->hasMany(Pembayaran::class, 'siswa_id');
    }

    public function saldoSiswa(): HasOne
    {
        return $this->hasOne(SaldoSiswa::class, 'siswa_id');
    }

    public function saldoMutasi(): HasMany
    {
        return $this->hasMany(SaldoMutasi::class, 'siswa_id');
    }

    public function akunSiswa(): HasOne
    {
        return $this->hasOne(User::class, 'siswa_id');
    }

    public function akunOrangTua(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'orang_tua_user_siswa', 'siswa_id', 'user_id')
            ->withPivot('hubungan')
            ->withTimestamps();
    }

    public function getSaldoAttribute(): int
    {
        return (int) ($this->saldoSiswa?->saldo ?? 0);
    }

    public function preferredParentContact(): ?string
    {
        $ortu = $this->orangTua
            ->where('terima_notifikasi', true)
            ->sortBy(fn ($o) => match ($o->hubungan) {
                'AYAH' => 1,
                'IBU' => 2,
                default => 3,
            });

        foreach ($ortu as $o) {
            $phone = $o->kontak_override ?: $o->kontak;
            if ($phone) {
                return $phone;
            }
        }

        return $this->kontak;
    }
}
