<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncLog extends Model
{
    protected $table = 'sync_log';

    public $timestamps = false;

    protected $fillable = [
        'tipe',
        'pemicu',
        'user_id',
        'mulai',
        'selesai',
        'ringkasan_json',
        'status',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'mulai' => 'datetime',
            'selesai' => 'datetime',
            'ringkasan_json' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
