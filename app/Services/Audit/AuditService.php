<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

class AuditService
{
    public function log(
        string $aksi,
        string $entitas,
        ?int $entitasId = null,
        ?array $sebelum = null,
        ?array $sesudah = null,
        ?int $userId = null
    ): AuditLog {
        $request = app()->bound('request') ? request() : null;

        return AuditLog::create([
            'user_id' => $userId ?? Auth::id(),
            'aksi' => $aksi,
            'entitas' => $entitas,
            'entitas_id' => $entitasId,
            'sebelum_json' => $sebelum,
            'sesudah_json' => $sesudah,
            'ip' => $request?->ip(),
            'user_agent' => $request ? substr((string) $request->userAgent(), 0, 250) : null,
            'waktu' => now(),
        ]);
    }
}
