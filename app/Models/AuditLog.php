<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    protected $table = 'audit_log';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'aksi',
        'entitas',
        'entitas_id',
        'sebelum_json',
        'sesudah_json',
        'ip',
        'user_agent',
        'waktu',
    ];

    protected function casts(): array
    {
        return [
            'sebelum_json' => 'array',
            'sesudah_json' => 'array',
            'waktu' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
