<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\KelasController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\OfflineSyncController;
use App\Http\Controllers\PembayaranController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\SiswaController;
use App\Http\Controllers\TagihanController;
use App\Http\Controllers\TarifController;
use App\Http\Controllers\TunggakanController;
use Illuminate\Support\Facades\Route;

// Public verification endpoint for receipt QR Code
Route::get('/verifikasi-kuitansi/{token}', [PembayaranController::class, 'verifyPublic'])
    ->name('kuitansi.verify');

// Guest auth routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

// Authenticated routes
Route::middleware(['auth', 'password.changed'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/ganti-password', [AuthController::class, 'showChangePassword'])->name('password.force');
    Route::post('/ganti-password', [AuthController::class, 'updatePassword'])->name('password.force.update');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Portal Siswa & Orang Tua
    Route::prefix('portal')->name('portal.')->group(function () {
        Route::get('/', [PortalController::class, 'index'])->name('index');
        Route::post('/transfer', [PortalController::class, 'submitTransfer'])->name('transfer');
        Route::patch('/preferensi/{orangTua}', [PortalController::class, 'updatePreferensi'])->name('preferensi');
    });

    // Notifikasi In-App & Retry WhatsApp
    Route::get('/notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
    Route::post('/notifikasi/baca-semua', [NotifikasiController::class, 'markAllRead'])->name('notifikasi.read-all');
    Route::post('/notifikasi/jalankan-pengingat', [NotifikasiController::class, 'runReminders'])
        ->middleware('permission:notifikasi.kirim')
        ->name('notifikasi.run-reminders');
    Route::post('/notifikasi/retry-wa', [NotifikasiController::class, 'retryWhatsapp'])
        ->middleware('permission:notifikasi.kirim')
        ->name('notifikasi.retry-wa');

    // Offline Sync & Local Snapshot API
    Route::get('/api/offline/ping', [OfflineSyncController::class, 'ping'])->name('offline.ping');
    Route::get('/api/offline/snapshot', [OfflineSyncController::class, 'snapshot'])->name('offline.snapshot');
    Route::post('/pembayaran/sync-offline', [OfflineSyncController::class, 'syncPayment'])
        ->middleware('permission:pembayaran.buat')
        ->name('pembayaran.sync-offline');

    // Kuitansi & Bukti (scoped inside controller for portal/staff)
    Route::get('/pembayaran/{pembayaran}/kuitansi', [PembayaranController::class, 'kuitansi'])->name('pembayaran.kuitansi');
    Route::get('/pembayaran/{pembayaran}/bukti', [PembayaranController::class, 'bukti'])->name('pembayaran.bukti');

    // Kelas & Tunggakan Kelas
    Route::middleware('permission:kelas.lihat')->group(function () {
        Route::get('/kelas', [KelasController::class, 'index'])->name('kelas.index');
        Route::get('/kelas/{kelas}', [KelasController::class, 'show'])->name('kelas.show');
        Route::get('/kelas/{kelas}/export', [KelasController::class, 'export'])->name('kelas.export');
        Route::post('/kelas/{kelas}/ingatkan', [KelasController::class, 'sendBulkReminder'])
            ->middleware('permission:notifikasi.kirim')
            ->name('kelas.remind');
    });

    // Siswa
    Route::middleware('permission:siswa.lihat')->group(function () {
        Route::get('/siswa', [SiswaController::class, 'index'])->name('siswa.index');
        Route::get('/siswa/{siswa}', [SiswaController::class, 'show'])->name('siswa.show');
        Route::patch('/siswa/{siswa}/status', [SiswaController::class, 'updateStatus'])
            ->middleware('permission:siswa.ubah_status')
            ->name('siswa.status');
        Route::post('/siswa/konfirmasi-massal', [SiswaController::class, 'bulkConfirmStatus'])
            ->middleware('permission:siswa.ubah_status')
            ->name('siswa.bulk-status');
        Route::patch('/orang-tua/{orangTua}/kontak', [SiswaController::class, 'updateOrangTuaKontak'])
            ->middleware('permission:siswa.ubah_status|pembayaran.buat')
            ->name('orang-tua.kontak');
    });

    // Tarif & Komponen Biaya (Master - Admin only for changes)
    Route::middleware('permission:tarif.lihat')->group(function () {
        Route::get('/tarif', [TarifController::class, 'index'])->name('tarif.index');
        Route::get('/tarif/simulasi', [TarifController::class, 'simulate'])->name('tarif.simulate');
        Route::post('/tarif/jenis', [TarifController::class, 'storeJenis'])
            ->middleware('permission:jenis_tagihan.kelola')
            ->name('tarif.jenis.store');
        Route::patch('/tarif/jenis/{jenis}', [TarifController::class, 'updateJenis'])
            ->middleware('permission:jenis_tagihan.kelola')
            ->name('tarif.jenis.update');
        Route::post('/tarif', [TarifController::class, 'storeTarif'])
            ->middleware('permission:tarif.kelola')
            ->name('tarif.store');
        Route::patch('/tarif/{tarif}', [TarifController::class, 'updateTarif'])
            ->middleware('permission:tarif.kelola')
            ->name('tarif.update');
        Route::get('/tarif/{tarif}/preview-reapply', [TarifController::class, 'previewReapply'])
            ->middleware('permission:tarif.terapkan_ulang')
            ->name('tarif.preview-reapply');
        Route::post('/tarif/{tarif}/reapply', [TarifController::class, 'reapply'])
            ->middleware('permission:tarif.terapkan_ulang')
            ->name('tarif.reapply');
        Route::post('/tarif/salin-tahun', [TarifController::class, 'copyYear'])
            ->middleware('permission:tarif.kelola')
            ->name('tarif.copy-year');
    });

    // Tagihan & Gratis/Potongan
    Route::middleware('permission:tagihan.lihat')->group(function () {
        Route::get('/tagihan', [TagihanController::class, 'index'])->name('tagihan.index');
        Route::post('/tagihan/preview', [TagihanController::class, 'preview'])
            ->middleware('permission:tagihan.generate')
            ->name('tagihan.preview');
        Route::post('/tagihan/generate', [TagihanController::class, 'generate'])
            ->middleware('permission:tagihan.generate')
            ->name('tagihan.generate');
        Route::post('/tagihan/{tagihan}/keringanan', [TagihanController::class, 'applyKeringanan'])
            ->middleware('permission:tagihan.gratis_potongan')
            ->name('tagihan.keringanan');
        Route::post('/tagihan/keringanan-massal', [TagihanController::class, 'applyKeringananBulk'])
            ->middleware('permission:tagihan.gratis_potongan')
            ->name('tagihan.keringanan-bulk');
        Route::patch('/tagihan/{tagihan}/nominal', [TagihanController::class, 'updateNominal'])
            ->middleware('permission:tagihan.ubah')
            ->name('tagihan.nominal');
        Route::post('/tagihan/{tagihan}/batal', [TagihanController::class, 'cancel'])
            ->middleware('permission:tagihan.batal')
            ->name('tagihan.cancel');
        Route::post('/tagihan/batal-massal', [TagihanController::class, 'cancelBulk'])
            ->middleware('permission:tagihan.batal')
            ->name('tagihan.cancel-bulk');
        Route::post('/tagihan/batch/{batch}/batal', [TagihanController::class, 'cancelBatch'])
            ->middleware('permission:tagihan.batal')
            ->name('tagihan.cancel-batch');
    });

    // Pembayaran, POS Kasir, Verifikasi Transfer, Void, Refund Saldo & Tutup Kas
    Route::middleware('permission:pembayaran.lihat')->group(function () {
        Route::get('/pembayaran', [PembayaranController::class, 'index'])->name('pembayaran.index');
        Route::get('/pembayaran/kasir', [PembayaranController::class, 'create'])
            ->middleware('permission:pembayaran.buat')
            ->name('pembayaran.create');
        Route::get('/pembayaran/cari-siswa', [PembayaranController::class, 'searchSiswa'])
            ->middleware('permission:pembayaran.buat')
            ->name('pembayaran.search-siswa');
        Route::get('/pembayaran/siswa/{siswa}/tagihan', [PembayaranController::class, 'studentBills'])
            ->middleware('permission:pembayaran.buat')
            ->name('pembayaran.student-bills');
        Route::post('/pembayaran', [PembayaranController::class, 'store'])
            ->middleware('permission:pembayaran.buat')
            ->name('pembayaran.store');
        Route::post('/pembayaran/{pembayaran}/setujui', [PembayaranController::class, 'approve'])
            ->middleware('permission:pembayaran.verifikasi')
            ->name('pembayaran.approve');
        Route::post('/pembayaran/{pembayaran}/tolak', [PembayaranController::class, 'reject'])
            ->middleware('permission:pembayaran.verifikasi')
            ->name('pembayaran.reject');
        Route::post('/pembayaran/{pembayaran}/void', [PembayaranController::class, 'void'])
            ->middleware('permission:pembayaran.void')
            ->name('pembayaran.void');
        Route::post('/pembayaran/tutup-kas', [PembayaranController::class, 'closeCash'])
            ->middleware('permission:kas.tutup')
            ->name('pembayaran.close-cash');
        Route::post('/saldo/{siswa}/refund', [PembayaranController::class, 'refundSaldo'])
            ->middleware('permission:saldo.refund')
            ->name('saldo.refund');
    });

    // Tunggakan & Write-Off
    Route::middleware('permission:tunggakan.lihat')->group(function () {
        Route::get('/tunggakan', [TunggakanController::class, 'index'])->name('tunggakan.index');
        Route::get('/tunggakan/export', [TunggakanController::class, 'export'])->name('tunggakan.export');
        Route::post('/tunggakan/{tagihan}/write-off', [TunggakanController::class, 'writeOff'])
            ->middleware('permission:tunggakan.write_off')
            ->name('tunggakan.write-off');
    });

    // Laporan Keuangan
    Route::middleware('permission:laporan.lihat')->group(function () {
        Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
        Route::get('/laporan/export', [LaporanController::class, 'export'])
            ->middleware('permission:laporan.ekspor')
            ->name('laporan.export');
    });

    // Pengaturan, E-Rapor Sync, Backup/Restore, User & Audit Log
    Route::middleware('permission:pengaturan.lihat')->group(function () {
        Route::get('/pengaturan', [PengaturanController::class, 'index'])->name('pengaturan.index');
        Route::patch('/pengaturan/sekolah', [PengaturanController::class, 'updateSekolah'])
            ->middleware('permission:pengaturan.ubah')->name('pengaturan.sekolah');
        Route::post('/pengaturan/tahun/{tahun}/aktifkan', [PengaturanController::class, 'activateTahun'])
            ->middleware('permission:pengaturan.ubah')->name('pengaturan.tahun.activate');
        Route::post('/pengaturan/tahun/{tahun}/tutup', [PengaturanController::class, 'closeTahun'])
            ->middleware('permission:pengaturan.ubah')->name('pengaturan.tahun.close');
        Route::post('/pengaturan/rekening', [PengaturanController::class, 'storeRekening'])
            ->middleware('permission:pengaturan.ubah')->name('pengaturan.rekening.store');
        Route::patch('/pengaturan/rekening/{rekening}/toggle', [PengaturanController::class, 'toggleRekening'])
            ->middleware('permission:pengaturan.ubah')->name('pengaturan.rekening.toggle');
        Route::patch('/pengaturan/kuitansi', [PengaturanController::class, 'updateKuitansi'])
            ->middleware('permission:pengaturan.ubah')->name('pengaturan.kuitansi');
        Route::patch('/pengaturan/kebijakan', [PengaturanController::class, 'updatePolicy'])
            ->middleware('permission:pengaturan.ubah')->name('pengaturan.policy');
        Route::patch('/pengaturan/erapor', [PengaturanController::class, 'updateErapor'])
            ->middleware('permission:pengaturan.ubah')->name('pengaturan.erapor');
        Route::post('/pengaturan/erapor/tes', [PengaturanController::class, 'testErapor'])
            ->middleware('permission:erapor.sync')->name('pengaturan.erapor.test');
        Route::post('/pengaturan/erapor/sync', [PengaturanController::class, 'syncErapor'])
            ->middleware('permission:erapor.sync')->name('pengaturan.erapor.sync');
        Route::get('/pengaturan/erapor/sync-status', [PengaturanController::class, 'syncStatus'])
            ->middleware('permission:erapor.lihat')->name('pengaturan.erapor.status');
        Route::post('/pengaturan/pengguna', [PengaturanController::class, 'storeUser'])
            ->middleware('permission:pengguna.kelola')->name('pengaturan.users.store');
        Route::post('/pengaturan/pengguna/{user}/reset-password', [PengaturanController::class, 'resetUserPassword'])
            ->middleware('permission:pengguna.kelola')->name('pengaturan.users.reset-password');
        Route::patch('/pengaturan/pengingat/{aturan}/toggle', [PengaturanController::class, 'toggleAturanPengingat'])
            ->middleware('permission:notifikasi.kelola')->name('pengaturan.pengingat.toggle');
    });

    Route::middleware('permission:backup.lihat')->group(function () {
        Route::post('/pengaturan/backup', [PengaturanController::class, 'createBackup'])
            ->middleware('permission:backup.buat')->name('pengaturan.backup.create');
        Route::get('/pengaturan/backup/{backup}/download', [PengaturanController::class, 'downloadBackup'])
            ->name('pengaturan.backup.download');
        Route::post('/pengaturan/backup/{backup}/restore', [PengaturanController::class, 'restoreBackup'])
            ->middleware('permission:backup.restore')->name('pengaturan.backup.restore');
    });

    Route::get('/audit-log', [PengaturanController::class, 'auditLogs'])
        ->middleware('permission:audit.lihat')
        ->name('audit.index');
});
