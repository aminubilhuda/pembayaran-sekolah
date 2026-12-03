<?php

namespace App\Console\Commands;

use App\Services\Erapor\EraporSyncService;
use Illuminate\Console\Command;

class EraporSyncCommand extends Command
{
    protected $signature = 'erapor:sync {--pemicu=JADWAL : MANUAL atau JADWAL} {--skip-detail : Lewati pengambilan detail orang tua}';

    protected $description = 'Sinkronisasi data master (sekolah, periode, jurusan, rombel, siswa, wali) dari E-Rapor SMKAN';

    public function handle(EraporSyncService $syncService): int
    {
        $this->info('Memulai sinkronisasi E-Rapor SMKAN...');
        $log = $syncService->syncAll(
            pemicu: strtoupper((string) $this->option('pemicu')),
            syncOrangTuaDetail: ! (bool) $this->option('skip-detail')
        );

        if ($log->status === 'BERHASIL') {
            $this->info('Sinkronisasi berhasil: ' . json_encode($log->ringkasan_json));

            return self::SUCCESS;
        }

        $this->error('Sinkronisasi gagal: ' . $log->error);

        return self::FAILURE;
    }
}
