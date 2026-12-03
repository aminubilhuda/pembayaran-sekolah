<?php

namespace App\Console\Commands;

use App\Models\SyncLog;
use App\Services\Erapor\EraporSyncService;
use Illuminate\Console\Command;

class EraporSyncCommand extends Command
{
    protected $signature = 'erapor:sync
        {--pemicu=JADWAL : MANUAL atau JADWAL}
        {--skip-detail : Lewati pengambilan detail orang tua}
        {--user-id= : ID pengguna pemicu sinkronisasi}
        {--sync-log-id= : ID SyncLog yang sudah dibuat oleh controller}';

    protected $description = 'Sinkronisasi data master (sekolah, periode, jurusan, rombel, siswa, wali) dari E-Rapor SMKAN';

    public function handle(EraporSyncService $syncService): int
    {
        $this->info('Memulai sinkronisasi E-Rapor SMKAN...');

        $userId = $this->option('user-id') !== null && $this->option('user-id') !== ''
            ? (int) $this->option('user-id')
            : null;
        $syncLogId = $this->option('sync-log-id') !== null && $this->option('sync-log-id') !== ''
            ? (int) $this->option('sync-log-id')
            : null;
        $existingLog = $syncLogId ? SyncLog::find($syncLogId) : null;

        $log = $syncService->syncAll(
            pemicu: strtoupper((string) $this->option('pemicu')),
            userId: $userId,
            syncOrangTuaDetail: ! (bool) $this->option('skip-detail'),
            existingLog: $existingLog
        );

        if ($log->status === 'BERHASIL') {
            $this->info('Sinkronisasi berhasil: ' . json_encode($log->ringkasan_json));

            return self::SUCCESS;
        }

        $this->error('Sinkronisasi gagal: ' . $log->error);

        return self::FAILURE;
    }
}
