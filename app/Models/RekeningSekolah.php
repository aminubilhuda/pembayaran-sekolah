<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class RekeningSekolah extends Model
{
    use SoftDeletes;

    protected $table = 'rekening_sekolah';

    protected $fillable = [
        'bank',
        'no_rekening',
        'atas_nama',
        'is_aktif',
        'is_default',
        'qris_path',
    ];

    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
            'is_default' => 'boolean',
        ];
    }
}
