<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupLog extends Model
{
    protected $table = 'backup_log';

    public $timestamps = false;

    protected $fillable = [
        'tipe',
        'file_path',
        'ukuran',
        'checksum',
        'status',
        'dibuat_oleh',
        'catatan',
        'waktu',
    ];

    protected function casts(): array
    {
        return [
            'ukuran' => 'integer',
            'waktu' => 'datetime',
        ];
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }
}
