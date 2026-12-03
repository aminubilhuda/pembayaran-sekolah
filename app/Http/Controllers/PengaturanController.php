<?php

namespace App\Http\Controllers;

use App\Models\AturanPengingat;
use App\Models\AuditLog;
use App\Models\BackupLog;
use App\Models\Kelas;
use App\Models\NotifikasiLog;
use App\Models\Pengaturan;
use App\Models\PengaturanKuitansi;
use App\Models\RekeningSekolah;
use App\Models\SekolahProfil;
use App\Models\SyncLog;
use App\Models\TahunPelajaran;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Backup\BackupService;
use App\Services\Erapor\EraporClient;
use App\Services\Erapor\EraporSyncService;
use App\Services\Notifikasi\NotifikasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class PengaturanController extends Controller
{
    public function __construct(
        private EraporClient $eraporClient,
        private EraporSyncService $eraporSync,
        private BackupService $backupService,
        private AuditService $audit,
        private NotifikasiService $notifikasi
    ) {}

    public function index(): Response
    {
        $rawKey = $this->eraporClient->getApiKey();
        $waToken = Pengaturan::getValue('wa_gateway_token');

        return Inertia::render('Pengaturan/Index', [
            'sekolah' => SekolahProfil::first(),
            'tahunList' => TahunPelajaran::orderByDesc('id')->get(),
            'rekeningList' => RekeningSekolah::orderByDesc('is_default')->get(),
            'kuitansi' => PengaturanKuitansi::current(),
            'erapor' => [
                'url' => $this->eraporClient->getBaseUrl(),
                'api_key_masked' => Pengaturan::maskSecret($rawKey),
                'has_key' => $rawKey !== '',
                'schedule' => Pengaturan::getValue('erapor_sync_schedule', '02:00'),
            ],
            'policy' => [
                'spp_due_day' => Pengaturan::getInt('spp_due_day', 10),
                'auto_deduct_saldo' => Pengaturan::getBool('auto_deduct_saldo', false),
                'allow_partial_payment' => Pengaturan::getBool('allow_partial_payment', true),
                'kartu_ujian_tunggakan_bulan_flag' => Pengaturan::getInt('kartu_ujian_tunggakan_bulan_flag', 3),
                'wa_gateway_url' => Pengaturan::getValue('wa_gateway_url', ''),
                'wa_gateway_token_masked' => Pengaturan::maskSecret($waToken),
                'backup_schedule' => Pengaturan::getValue('backup_schedule', '01:00'),
                'backup_retention_count' => Pengaturan::getInt('backup_retention_count', 14),
            ],
            'syncLogs' => SyncLog::with('user')->orderByDesc('mulai')->limit(15)->get()->map(fn (SyncLog $s) => [
                'id' => $s->id,
                'tipe' => $s->tipe,
                'pemicu' => $s->pemicu,
                'user' => $s->user?->name ?? 'Scheduler',
                'mulai' => $s->mulai?->format('d M Y H:i:s'),
                'selesai' => $s->selesai?->format('d M Y H:i:s'),
                'status' => $s->status,
                'ringkasan' => $s->ringkasan_json,
                'error' => $s->error,
            ]),
            'aturanPengingat' => AturanPengingat::orderBy('offset_hari')->get(),
            'backupLogs' => BackupLog::with('pembuat')->orderByDesc('waktu')->limit(20)->get()->map(fn (BackupLog $b) => [
                'id' => $b->id,
                'tipe' => $b->tipe,
                'file_path' => $b->file_path,
                'ukuran_kb' => round($b->ukuran / 1024, 2),
                'checksum' => $b->checksum ? substr($b->checksum, 0, 16) . '...' : null,
                'status' => $b->status,
                'pembuat' => $b->pembuat?->name ?? 'Scheduler',
                'catatan' => $b->catatan,
                'waktu' => $b->waktu->format('d M Y H:i'),
            ]),
            'users' => User::with('roles')
                ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['siswa', 'orang_tua']))
                ->orderBy('name')
                ->get()
                ->map(function (User $u) {
                    $kelasDiampu = $u->erapor_user_id
                        ? Kelas::where('wali_user_id_erapor', $u->erapor_user_id)
                            ->orderByDesc('tahun_id')
                            ->pluck('nama_kelas')
                            ->unique()
                            ->values()
                            ->all()
                        : [];

                    return [
                        'id' => $u->id,
                        'name' => $u->name,
                        'username' => $u->username,
                        'email' => $u->email,
                        'role' => $u->primaryRole(),
                        'erapor_user_id' => $u->erapor_user_id,
                        'kelas_diampu' => $kelasDiampu,
                        'is_active' => $u->is_active,
                        'last_login_at' => $u->last_login_at?->format('d M Y H:i'),
                    ];
                }),
            'roles' => Role::whereNotIn('name', ['siswa', 'orang_tua'])->pluck('name'),
            'waliKelasOptions' => Kelas::whereNotNull('wali_user_id_erapor')
                ->select('wali_user_id_erapor', 'wali_nama', 'nama_kelas')
                ->orderBy('nama_kelas')
                ->get()
                ->groupBy('wali_user_id_erapor')
                ->map(fn ($rows, $id) => [
                    'erapor_user_id' => (int) $id,
                    'nama' => $rows->first()->wali_nama,
                    'kelas' => $rows->pluck('nama_kelas')->unique()->implode(', '),
                ])
                ->values(),
        ]);
    }

    public function updateSekolah(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kop_surat' => ['nullable', 'string', 'max:500'],
            'footer_laporan' => ['nullable', 'string', 'max:500'],
        ]);

        $sekolah = SekolahProfil::first();
        if ($sekolah) {
            $sekolah->update($data);
        }

        return back()->with('success', 'Pengaturan kop dan footer sekolah diperbarui.');
    }

    public function closeTahun(Request $request, TahunPelajaran $tahun): RedirectResponse
    {
        $tahun->update([
            'is_ditutup' => true,
            'ditutup_pada' => now(),
            'ditutup_oleh' => $request->user()->id,
        ]);

        $this->audit->log('TAHUN_TUTUP', 'tahun_pelajaran', $tahun->id, null, ['label' => $tahun->label]);

        return back()->with('success', "Tahun pelajaran {$tahun->label} berhasil ditutup.");
    }

    public function activateTahun(TahunPelajaran $tahun): RedirectResponse
    {
        TahunPelajaran::query()->update(['is_aktif' => false]);
        $tahun->update(['is_aktif' => true]);

        return back()->with('success', "Tahun pelajaran kerja aktif diubah ke {$tahun->label}.");
    }

    public function storeRekening(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bank' => ['required', 'string', 'max:100'],
            'no_rekening' => ['required', 'string', 'max:60'],
            'atas_nama' => ['required', 'string', 'max:150'],
            'is_default' => ['boolean'],
        ]);

        if (! empty($data['is_default'])) {
            RekeningSekolah::query()->update(['is_default' => false]);
        }

        RekeningSekolah::create(array_merge($data, ['is_aktif' => true]));

        return back()->with('success', 'Rekening sekolah berhasil ditambahkan.');
    }

    public function toggleRekening(RekeningSekolah $rekening): RedirectResponse
    {
        $rekening->update(['is_aktif' => ! $rekening->is_aktif]);

        return back()->with('success', 'Status rekening diperbarui.');
    }

    public function updateKuitansi(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'format_nomor' => ['required', 'string', 'max:100'],
            'ukuran_kertas' => ['required', 'in:A5_LANDSCAPE,A4,THERMAL_80'],
            'footer' => ['nullable', 'string', 'max:500'],
            'nama_penandatangan' => ['nullable', 'string', 'max:120'],
            'jabatan_penandatangan' => ['nullable', 'string', 'max:120'],
            'opsi_json' => ['nullable', 'array'],
        ]);

        $cfg = PengaturanKuitansi::current();
        $cfg->update($data);

        return back()->with('success', 'Pengaturan kuitansi diperbarui.');
    }

    public function updatePolicy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'spp_due_day' => ['required', 'integer', 'min:1', 'max:28'],
            'auto_deduct_saldo' => ['required', 'boolean'],
            'allow_partial_payment' => ['required', 'boolean'],
            'kartu_ujian_tunggakan_bulan_flag' => ['required', 'integer', 'min:1', 'max:12'],
            'wa_gateway_url' => ['nullable', 'string', 'max:255'],
            'wa_gateway_token' => ['nullable', 'string', 'max:255'],
            'backup_retention_count' => ['required', 'integer', 'min:3', 'max:90'],
        ]);

        Pengaturan::setValue('spp_due_day', $data['spp_due_day'], false, 'tagihan');
        Pengaturan::setValue('auto_deduct_saldo', $data['auto_deduct_saldo'] ? 'true' : 'false', false, 'pembayaran');
        Pengaturan::setValue('allow_partial_payment', $data['allow_partial_payment'] ? 'true' : 'false', false, 'pembayaran');
        Pengaturan::setValue('kartu_ujian_tunggakan_bulan_flag', $data['kartu_ujian_tunggakan_bulan_flag'], false, 'tunggakan');
        Pengaturan::setValue('wa_gateway_url', $data['wa_gateway_url'] ?? '', false, 'notifikasi');
        if (! empty($data['wa_gateway_token'])) {
            Pengaturan::setValue('wa_gateway_token', $data['wa_gateway_token'], true, 'notifikasi');
        }
        Pengaturan::setValue('backup_retention_count', $data['backup_retention_count'], false, 'backup');

        $this->audit->log('PENGATURAN_UBAH', 'pengaturan', null, null, $request->except(['wa_gateway_token']));

        return back()->with('success', 'Kebijakan sistem & integrasi berhasil disimpan.');
    }

    public function updateErapor(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'erapor_api_url' => ['required', 'url'],
            'erapor_api_key' => ['nullable', 'string', 'max:255'],
            'erapor_sync_schedule' => ['nullable', 'string', 'max:10'],
        ]);

        Pengaturan::setValue('erapor_api_url', $data['erapor_api_url'], false, 'erapor');
        if (! empty($data['erapor_api_key'])) {
            Pengaturan::setValue('erapor_api_key', $data['erapor_api_key'], true, 'erapor');
        }
        if (! empty($data['erapor_sync_schedule'])) {
            Pengaturan::setValue('erapor_sync_schedule', $data['erapor_sync_schedule'], false, 'erapor');
        }

        return back()->with('success', 'Kredensial integrasi E-Rapor diperbarui.');
    }

    public function testErapor(): JsonResponse
    {
        try {
            return response()->json($this->eraporClient->testConnection());
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function syncErapor(Request $request): RedirectResponse|JsonResponse
    {
        // Tandai sinkronisasi lama yang menggantung (>15 menit tanpa update) sebagai gagal
        SyncLog::where('status', 'BERJALAN')
            ->where('updated_at', '<', now()->subMinutes(15))
            ->update([
                'status' => 'GAGAL',
                'selesai' => now(),
                'error' => 'Proses sinkronisasi sebelumnya terhenti atau melewati batas waktu.',
            ]);

        // Jika sudah ada sinkronisasi yang sedang berjalan, kembalikan ID-nya agar UI ikut memantau
        $running = SyncLog::where('status', 'BERJALAN')->orderByDesc('id')->first();
        if ($running) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'async' => true,
                    'sync_log_id' => $running->id,
                    'status' => 'BERJALAN',
                    'message' => 'Sinkronisasi E-Rapor sedang berjalan di latar belakang.',
                    'ringkasan' => $running->ringkasan_json,
                ], 202);
            }

            return back()->with('warning', 'Sinkronisasi E-Rapor sedang berjalan di latar belakang.');
        }

        // Jalankan di background CLI agar tidak terkena timeout PHP-FPM / Nginx 502 di hosting
        if ($this->canSpawnBackgroundProcess()) {
            $log = SyncLog::create([
                'tipe' => 'FULL',
                'pemicu' => 'MANUAL',
                'user_id' => $request->user()->id,
                'mulai' => now(),
                'status' => 'BERJALAN',
                'ringkasan_json' => [
                    'persen' => 5,
                    'tahap' => 'MEMULAI',
                    'pesan' => 'Menjalankan proses sinkronisasi E-Rapor di latar belakang...',
                ],
            ]);

            $this->spawnEraporSyncBackground($log->id, (int) $request->user()->id);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'async' => true,
                    'sync_log_id' => $log->id,
                    'status' => 'BERJALAN',
                    'message' => 'Sinkronisasi E-Rapor dimulai di latar belakang.',
                    'ringkasan' => $log->ringkasan_json,
                ], 202);
            }

            return back()->with('success', 'Sinkronisasi E-Rapor dimulai di latar belakang.');
        }

        $log = $this->eraporSync->syncAll('MANUAL', $request->user()->id);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => $log->status === 'BERHASIL',
                'async' => false,
                'sync_log_id' => $log->id,
                'status' => $log->status,
                'message' => $log->status === 'BERHASIL'
                    ? 'Sinkronisasi E-Rapor selesai.'
                    : ('Sinkronisasi E-Rapor gagal: ' . $log->error),
                'ringkasan' => $log->ringkasan_json,
                'error' => $log->error,
            ], $log->status === 'BERHASIL' ? 200 : 422);
        }

        if ($log->status === 'BERHASIL') {
            return back()->with('success', 'Sinkronisasi E-Rapor selesai.');
        }

        return back()->with('error', 'Sinkronisasi E-Rapor gagal: ' . $log->error);
    }

    public function syncStatus(Request $request): JsonResponse
    {
        $id = $request->integer('id') ?: null;
        $latest = $id
            ? SyncLog::with('user')->find($id)
            : SyncLog::with('user')->orderByDesc('id')->first();

        if (! $latest) {
            return response()->json(['status' => 'IDLE']);
        }

        if ($latest->status === 'BERJALAN' && $latest->updated_at && $latest->updated_at->lt(now()->subMinutes(15))) {
            $latest->update([
                'status' => 'GAGAL',
                'selesai' => now(),
                'error' => 'Proses sinkronisasi tidak merespons lebih dari 15 menit. Cek storage/logs/laravel-*.log.',
            ]);
            $latest->refresh();
        }

        return response()->json([
            'id' => $latest->id,
            'status' => $latest->status,
            'mulai' => $latest->mulai?->format('d M Y H:i:s'),
            'selesai' => $latest->selesai?->format('d M Y H:i:s'),
            'ringkasan' => $latest->ringkasan_json,
            'error' => $latest->error,
        ]);
    }

    private function canSpawnBackgroundProcess(): bool
    {
        if (app()->runningUnitTests()) {
            return false;
        }
        if (! function_exists('exec')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return ! in_array('exec', $disabled, true);
    }

    private function resolvePhpCliBinary(): string
    {
        $candidates = [];
        if (defined('PHP_BINARY') && PHP_BINARY) {
            // Pada PHP-FPM aaPanel: /www/server/php/84/sbin/php-fpm -> /www/server/php/84/bin/php
            if (str_contains(strtolower(PHP_BINARY), 'fpm')) {
                $candidates[] = dirname(dirname(PHP_BINARY)) . '/bin/php';
            } else {
                $candidates[] = PHP_BINARY;
            }
            $candidates[] = dirname(PHP_BINARY) . '/php';
        }
        $candidates[] = '/usr/bin/php';

        foreach ($candidates as $path) {
            if ($path && @is_executable($path) && ! str_contains(strtolower($path), 'fpm')) {
                return $path;
            }
        }

        return 'php';
    }

    private function spawnEraporSyncBackground(int $syncLogId, int $userId): void
    {
        $php = $this->resolvePhpCliBinary();
        $artisan = base_path('artisan');
        $logFile = storage_path('logs/erapor-sync-bg.log');

        if (PHP_OS_FAMILY === 'Windows') {
            $cmd = sprintf(
                'start /B "" %s %s erapor:sync --pemicu=MANUAL --user-id=%d --sync-log-id=%d > %s 2>&1',
                escapeshellarg($php),
                escapeshellarg($artisan),
                $userId,
                $syncLogId,
                escapeshellarg($logFile)
            );
            @pclose(@popen($cmd, 'r'));

            return;
        }

        $cmd = sprintf(
            'nohup %s %s erapor:sync --pemicu=MANUAL --user-id=%d --sync-log-id=%d > %s 2>&1 < /dev/null &',
            escapeshellarg($php),
            escapeshellarg($artisan),
            $userId,
            $syncLogId,
            escapeshellarg($logFile)
        );
        @exec($cmd);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'max:80', 'unique:users,username'],
            'email' => ['nullable', 'email', 'max:120'],
            'role' => ['required', 'in:admin,bendahara,waka_kesiswaan,kepala_sekolah,wali_kelas'],
            'password' => ['required', 'string', 'min:8'],
            'erapor_user_id' => ['nullable', 'integer'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'] ?? null,
            'password' => Hash::make($data['password']),
            'is_active' => true,
            'must_change_password' => true,
            'erapor_user_id' => $data['role'] === 'wali_kelas' ? ($data['erapor_user_id'] ?? null) : null,
        ]);
        $user->syncRoles([$data['role']]);

        $this->audit->log('USER_TAMBAH', 'users', $user->id, null, ['username' => $user->username, 'role' => $data['role']]);

        return back()->with('success', "Pengguna {$user->name} berhasil ditambahkan.");
    }

    public function resetUserPassword(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:6'],
        ]);

        $user->update([
            'password' => Hash::make($data['password']),
            'must_change_password' => true,
        ]);

        $this->audit->log('USER_RESET_PASSWORD', 'users', $user->id, null, ['username' => $user->username]);

        return back()->with('success', "Password {$user->name} berhasil direset.");
    }

    public function toggleAturanPengingat(AturanPengingat $aturan): RedirectResponse
    {
        $aturan->update(['is_aktif' => ! $aturan->is_aktif]);

        return back()->with('success', 'Status aturan pengingat diperbarui.');
    }

    public function createBackup(Request $request): RedirectResponse
    {
        try {
            $log = $this->backupService->createBackup('MANUAL', $request->user()->id, 'Backup manual oleh Admin');

            return back()->with('success', "Backup berhasil dibuat: {$log->file_path}");
        } catch (\Throwable $e) {
            return back()->with('error', 'Backup gagal: ' . $e->getMessage());
        }
    }

    public function downloadBackup(BackupLog $backup)
    {
        $path = $this->backupService->getFullPath($backup);
        if (! file_exists($path)) {
            return back()->with('error', 'File backup tidak ditemukan.');
        }

        return response()->download($path);
    }

    public function restoreBackup(Request $request, BackupLog $backup): RedirectResponse
    {
        $request->validate([
            'konfirmasi' => ['required', 'in:RESTORE'],
        ]);

        try {
            $this->backupService->restore($backup, $request->user()->id);

            return back()->with('success', 'Restore database berhasil diselesaikan (backup keamanan pre-restore telah dibuat otomatis).');
        } catch (\Throwable $e) {
            return back()->with('error', 'Restore gagal: ' . $e->getMessage());
        }
    }

    public function auditLogs(Request $request): Response
    {
        $aksi = $request->string('aksi')->toString();
        $entitas = $request->string('entitas')->toString();

        $logs = AuditLog::with('user')
            ->when($aksi !== '', fn ($q) => $q->where('aksi', 'like', "%{$aksi}%"))
            ->when($entitas !== '', fn ($q) => $q->where('entitas', $entitas))
            ->orderByDesc('waktu')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (AuditLog $a) => [
                'id' => $a->id,
                'user' => $a->user?->name ?? 'Sistem',
                'aksi' => $a->aksi,
                'entitas' => $a->entitas,
                'entitas_id' => $a->entitas_id,
                'sebelum' => $a->sebelum_json,
                'sesudah' => $a->sesudah_json,
                'ip' => $a->ip,
                'waktu' => $a->waktu->format('d M Y H:i:s'),
            ]);

        return Inertia::render('Audit/Index', [
            'logs' => $logs,
            'filters' => [
                'aksi' => $aksi,
                'entitas' => $entitas,
            ],
        ]);
    }
}
