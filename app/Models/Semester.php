<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Semester extends Model
{
    protected $table = 'semester';

    protected $fillable = [
        'erapor_id',
        'nama',
        'is_aktif',
    ];

    protected function casts(): array
    {
        return [
            'is_aktif' => 'boolean',
        ];
    }

    public static function aktif(): ?self
    {
        return static::where('is_aktif', true)->first() ?? static::orderBy('id')->first();
    }
}
