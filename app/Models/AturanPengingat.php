<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AturanPengingat extends Model
{
    protected $table = 'aturan_pengingat';

    protected $fillable = [
        'nama',
        'offset_hari',
        'jam_kirim',
        'frekuensi_maks',
        'kanal',
        'template_pesan',
        'is_aktif',
    ];

    protected function casts(): array
    {
        return [
            'offset_hari' => 'integer',
            'frekuensi_maks' => 'integer',
            'is_aktif' => 'boolean',
        ];
    }
}
