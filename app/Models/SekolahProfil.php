<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SekolahProfil extends Model
{
    protected $table = 'sekolah_profil';

    protected $fillable = [
        'erapor_id',
        'npsn',
        'nss',
        'nama_sekolah',
        'status_sekolah',
        'yayasan',
        'alamat_json',
        'kontak_json',
        'kepala_sekolah_nama',
        'kepala_sekolah_nip',
        'logo_path',
        'kop_surat',
        'footer_laporan',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'alamat_json' => 'array',
            'kontak_json' => 'array',
            'synced_at' => 'datetime',
        ];
    }

    public function getAlamatLengkapAttribute(): string
    {
        $a = $this->alamat_json ?? [];
        $parts = array_filter([
            $a['jalan'] ?? null,
            isset($a['desa']) && $a['desa'] ? 'Desa/Kel. ' . $a['desa'] : null,
            isset($a['kecamatan']) && $a['kecamatan'] ? 'Kec. ' . $a['kecamatan'] : null,
            $a['kabupaten'] ?? null,
            $a['provinsi'] ?? null,
            $a['kode_pos'] ?? null,
        ]);

        return implode(', ', $parts) ?: 'Tuban, Jawa Timur';
    }
}
