<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

class RunBackupCommand extends Command
{
    protected $signature = 'sipay:backup {--tipe=OTOMATIS : OTOMATIS atau MANUAL}';

    protected $description = 'Membuat backup database MySQL dan file unggahan terverifikasi checksum SHA-256';

    public function handle(BackupService $backupService): int
    {
        $this->info('Menjalankan backup SIPAY SMKAN...');
        $log = $backupService->createBackup(strtoupper((string) $this->option('tipe')));
        $this->info("Backup selesai: {$log->file_path} ({$log->ukuran} bytes)");

        return self::SUCCESS;
    }
}
