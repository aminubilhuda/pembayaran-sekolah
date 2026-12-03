<?php

namespace App\Services\Backup;

use App\Models\BackupLog;
use App\Models\Pengaturan;
use App\Services\Audit\AuditService;
use App\Services\Notifikasi\NotifikasiService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

class BackupService
{
    public function __construct(
        private AuditService $audit,
        private NotifikasiService $notifikasi
    ) {}

    public function createBackup(string $tipe = 'MANUAL', ?int $userId = null, ?string $catatan = null): BackupLog
    {
        $backupDir = config('sipay.backup.path', storage_path('app/private/backups'));
        File::ensureDirectoryExists($backupDir);

        $timestamp = now()->format('Ymd_His');
        $sqlFile = $backupDir . DIRECTORY_SEPARATOR . "db_{$timestamp}.sql";
        $zipFile = $backupDir . DIRECTORY_SEPARATOR . "sipay_backup_{$tipe}_{$timestamp}.zip";

        try {
            $this->dumpDatabase($sqlFile);

            $zip = new ZipArchive();
            if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Gagal membuat arsip ZIP backup.');
            }

            $zip->addFile($sqlFile, 'database.sql');

            // Include private uploaded bukti transfer & school logos
            $dirsToInclude = [
                'uploads/bukti' => storage_path('app/private/bukti'),
                'uploads/refund' => storage_path('app/private/refund'),
                'uploads/public' => storage_path('app/public'),
            ];

            foreach ($dirsToInclude as $zipPrefix => $dirPath) {
                if (is_dir($dirPath)) {
                    foreach (File::allFiles($dirPath) as $file) {
                        $zip->addFile($file->getRealPath(), $zipPrefix . '/' . $file->getRelativePathname());
                    }
                }
            }

            $zip->close();
            @unlink($sqlFile);

            $size = filesize($zipFile) ?: 0;
            $checksum = hash_file('sha256', $zipFile);

            $log = BackupLog::create([
                'tipe' => $tipe,
                'file_path' => basename($zipFile),
                'ukuran' => $size,
                'checksum' => $checksum,
                'status' => 'BERHASIL',
                'dibuat_oleh' => $userId ?? Auth::id(),
                'catatan' => $catatan,
                'waktu' => now(),
            ]);

            $this->applyRetentionPolicy();

            $this->audit->log('BACKUP_BUAT', 'backup_log', $log->id, null, [
                'tipe' => $tipe,
                'file' => $log->file_path,
                'ukuran' => $size,
                'checksum' => $checksum,
            ], $userId);

            $this->notifikasi->notifyRole(
                'admin',
                'Backup Database Berhasil',
                sprintf('Backup %s (%s, %.2f KB) berhasil dibuat.', $tipe, $log->file_path, $size / 1024)
            );

            return $log;
        } catch (Throwable $e) {
            @unlink($sqlFile);
            @unlink($zipFile);

            $log = BackupLog::create([
                'tipe' => $tipe,
                'file_path' => null,
                'ukuran' => 0,
                'checksum' => null,
                'status' => 'GAGAL',
                'dibuat_oleh' => $userId ?? Auth::id(),
                'catatan' => $e->getMessage(),
                'waktu' => now(),
            ]);

            $this->notifikasi->notifyRole(
                'admin',
                'Backup Database GAGAL',
                'Proses backup gagal: ' . $e->getMessage()
            );

            throw $e;
        }
    }

    /**
     * Admin-only restore with automatic pre-restore safety backup & checksum verification (FR-BCK-04).
     */
    public function restore(BackupLog $backupLog, ?int $userId = null): void
    {
        $backupDir = config('sipay.backup.path', storage_path('app/private/backups'));
        $zipPath = $backupDir . DIRECTORY_SEPARATOR . $backupLog->file_path;

        if (! $backupLog->file_path || ! file_exists($zipPath)) {
            throw new RuntimeException('File backup tidak ditemukan di penyimpanan.');
        }

        // Verify SHA-256 checksum integrity (FR-BCK-06)
        if ($backupLog->checksum) {
            $currentHash = hash_file('sha256', $zipPath);
            if (! hash_equals($backupLog->checksum, $currentHash)) {
                throw new RuntimeException('Verifikasi integritas checksum backup gagal! File mungkin rusak.');
            }
        }

        // 1. Create automatic safety backup BEFORE restore
        $this->createBackup('PRE_RESTORE', $userId, 'Safety backup otomatis sebelum restore #' . $backupLog->id);

        $tmpDir = $backupDir . DIRECTORY_SEPARATOR . 'restore_tmp_' . uniqid();
        File::ensureDirectoryExists($tmpDir);

        try {
            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                throw new RuntimeException('Gagal membuka file arsip backup.');
            }
            $zip->extractTo($tmpDir);
            $zip->close();

            $sqlFile = $tmpDir . DIRECTORY_SEPARATOR . 'database.sql';
            if (! file_exists($sqlFile)) {
                throw new RuntimeException('File database.sql tidak ditemukan di dalam arsip backup.');
            }

            $this->importDatabase($sqlFile);

            // Restore uploaded files if present
            if (is_dir($tmpDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'bukti')) {
                File::copyDirectory($tmpDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'bukti', storage_path('app/private/bukti'));
            }
            if (is_dir($tmpDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'refund')) {
                File::copyDirectory($tmpDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'refund', storage_path('app/private/refund'));
            }

            $this->audit->log('BACKUP_RESTORE', 'backup_log', $backupLog->id, null, [
                'restored_file' => $backupLog->file_path,
                'checksum' => $backupLog->checksum,
            ], $userId);
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function verifyChecksum(BackupLog $backupLog): bool
    {
        $backupDir = config('sipay.backup.path', storage_path('app/private/backups'));
        $zipPath = $backupDir . DIRECTORY_SEPARATOR . $backupLog->file_path;
        if (! $backupLog->file_path || ! file_exists($zipPath) || ! $backupLog->checksum) {
            return false;
        }

        return hash_equals($backupLog->checksum, hash_file('sha256', $zipPath));
    }

    public function getFullPath(BackupLog $backupLog): string
    {
        return config('sipay.backup.path', storage_path('app/private/backups')) . DIRECTORY_SEPARATOR . $backupLog->file_path;
    }

    private function applyRetentionPolicy(): void
    {
        $maxKeep = max(3, Pengaturan::getInt('backup_retention_count', 14));
        $oldLogs = BackupLog::where('status', 'BERHASIL')
            ->where('tipe', 'OTOMATIS')
            ->orderByDesc('waktu')
            ->skip($maxKeep)
            ->take(100)
            ->get();

        $backupDir = config('sipay.backup.path', storage_path('app/private/backups'));
        foreach ($oldLogs as $old) {
            if ($old->file_path && file_exists($backupDir . DIRECTORY_SEPARATOR . $old->file_path)) {
                @unlink($backupDir . DIRECTORY_SEPARATOR . $old->file_path);
            }
            $old->delete();
        }
    }

    private function resolveBinary(string $name): string
    {
        $dir = trim((string) config('sipay.backup.mysql_binary_dir', ''));
        if ($dir !== '') {
            $ext = DIRECTORY_SEPARATOR === '\\' ? '.exe' : '';
            $candidate = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name . $ext;
            if (file_exists($candidate)) {
                return $candidate;
            }
        }

        return $name;
    }

    private function dumpDatabase(string $outputFile): void
    {
        $conn = config('database.connections.' . config('database.default'));
        $bin = $this->resolveBinary('mysqldump');

        $args = [
            $bin,
            '--host=' . ($conn['host'] ?? '127.0.0.1'),
            '--port=' . ($conn['port'] ?? '3306'),
            '--user=' . ($conn['username'] ?? 'root'),
            '--single-transaction',
            '--quick',
            '--routines',
            '--result-file=' . $outputFile,
            $conn['database'],
        ];

        $env = [];
        if (! empty($conn['password'])) {
            $env['MYSQL_PWD'] = (string) $conn['password'];
        }

        $process = new Process($args, null, $env, null, 180);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('mysqldump gagal: ' . $process->getErrorOutput());
        }
    }

    private function importDatabase(string $sqlFile): void
    {
        $conn = config('database.connections.' . config('database.default'));
        $bin = $this->resolveBinary('mysql');

        $args = [
            $bin,
            '--host=' . ($conn['host'] ?? '127.0.0.1'),
            '--port=' . ($conn['port'] ?? '3306'),
            '--user=' . ($conn['username'] ?? 'root'),
            $conn['database'],
        ];

        $env = [];
        if (! empty($conn['password'])) {
            $env['MYSQL_PWD'] = (string) $conn['password'];
        }

        $process = new Process($args, null, $env, file_get_contents($sqlFile), 180);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('mysql restore gagal: ' . $process->getErrorOutput());
        }
    }
}
