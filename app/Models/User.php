<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'is_active',
        'must_change_password',
        'siswa_id',
        'erapor_user_id',
        'kontak',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }

    public function anak(): BelongsToMany
    {
        return $this->belongsToMany(Siswa::class, 'orang_tua_user_siswa', 'user_id', 'siswa_id')
            ->withPivot('hubungan')
            ->withTimestamps();
    }

    public function notifikasiLogs(): HasMany
    {
        return $this->hasMany(NotifikasiLog::class, 'user_id');
    }

    public function primaryRole(): string
    {
        return $this->getRoleNames()->first() ?? 'siswa';
    }

    public function isStaff(): bool
    {
        return $this->hasAnyRole(['admin', 'bendahara', 'waka_kesiswaan', 'kepala_sekolah', 'wali_kelas']);
    }

    public function isPortalUser(): bool
    {
        return $this->hasAnyRole(['siswa', 'orang_tua']) && ! $this->isStaff();
    }

    /**
     * Row-level authorization helper for student financial data.
     */
    public function canAccessSiswa(int $siswaId): bool
    {
        if ($this->hasAnyRole(['admin', 'bendahara', 'waka_kesiswaan', 'kepala_sekolah'])) {
            return true;
        }

        if ($this->hasRole('wali_kelas') && $this->erapor_user_id) {
            return SiswaKelas::where('siswa_id', $siswaId)
                ->whereHas('kelas', fn ($q) => $q->where('wali_user_id_erapor', $this->erapor_user_id))
                ->exists();
        }

        if ($this->hasRole('siswa') && (int) $this->siswa_id === $siswaId) {
            return true;
        }

        if ($this->hasRole('orang_tua')) {
            return $this->anak()->where('siswa.id', $siswaId)->exists();
        }

        return false;
    }

    /**
     * Return accessible student IDs for portal / wali kelas scoping.
     * Returns null when user can access all students.
     */
    public function accessibleSiswaIds(): ?array
    {
        if ($this->hasAnyRole(['admin', 'bendahara', 'waka_kesiswaan', 'kepala_sekolah'])) {
            return null;
        }

        if ($this->hasRole('wali_kelas') && $this->erapor_user_id) {
            return SiswaKelas::whereHas('kelas', fn ($q) => $q->where('wali_user_id_erapor', $this->erapor_user_id))
                ->pluck('siswa_id')
                ->unique()
                ->values()
                ->all();
        }

        $ids = [];
        if ($this->hasRole('siswa') && $this->siswa_id) {
            $ids[] = (int) $this->siswa_id;
        }
        if ($this->hasRole('orang_tua')) {
            $ids = array_merge($ids, $this->anak()->pluck('siswa.id')->map(fn ($v) => (int) $v)->all());
        }

        return array_values(array_unique($ids));
    }
}
