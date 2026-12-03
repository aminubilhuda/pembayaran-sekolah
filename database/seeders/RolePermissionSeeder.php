<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public const PERMISSIONS = [
        // Dashboard
        'dashboard.lihat',

        // Kelas & Siswa
        'kelas.lihat',
        'kelas.ekspor',
        'siswa.lihat',
        'siswa.ubah_status',

        // Tarif & Komponen (Master)
        'jenis_tagihan.lihat',
        'jenis_tagihan.kelola',
        'tarif.lihat',
        'tarif.kelola',
        'tarif.terapkan_ulang',

        // Tagihan & Gratis/Potongan
        'tagihan.lihat',
        'tagihan.generate',
        'tagihan.ubah',
        'tagihan.batal',
        'tagihan.gratis_potongan',

        // Pembayaran & Kas
        'pembayaran.lihat',
        'pembayaran.buat',
        'pembayaran.verifikasi',
        'pembayaran.void',
        'pembayaran.kuitansi',
        'kas.tutup',

        // Saldo & Refund
        'saldo.lihat',
        'saldo.refund',

        // Tunggakan & Write-off
        'tunggakan.lihat',
        'tunggakan.ekspor',
        'tunggakan.write_off',

        // Laporan
        'laporan.lihat',
        'laporan.ekspor',

        // Notifikasi & Pengingat
        'notifikasi.lihat',
        'notifikasi.kirim',
        'notifikasi.kelola',

        // E-Rapor Sync
        'erapor.lihat',
        'erapor.sync',

        // Pengaturan & User
        'pengaturan.lihat',
        'pengaturan.ubah',
        'pengguna.lihat',
        'pengguna.kelola',

        // Backup & Restore
        'backup.lihat',
        'backup.buat',
        'backup.restore',

        // Audit Log
        'audit.lihat',
        'audit.ekspor',

        // Portal Siswa / Orang Tua
        'portal.lihat',
        'portal.bayar_transfer',
    ];

    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $rolePermissions = [
            'admin' => self::PERMISSIONS,

            'bendahara' => [
                'dashboard.lihat',
                'kelas.lihat',
                'kelas.ekspor',
                'siswa.lihat',
                'jenis_tagihan.lihat',
                'tarif.lihat', // Bendahara tidak dapat mengubah tarif dasar master (PRD §2)
                'tagihan.lihat',
                'tagihan.generate',
                'tagihan.ubah',
                'tagihan.batal',
                'tagihan.gratis_potongan',
                'pembayaran.lihat',
                'pembayaran.buat',
                'pembayaran.verifikasi',
                'pembayaran.void',
                'pembayaran.kuitansi',
                'kas.tutup',
                'saldo.lihat',
                'saldo.refund',
                'tunggakan.lihat',
                'tunggakan.ekspor',
                'laporan.lihat',
                'laporan.ekspor',
                'notifikasi.lihat',
                'notifikasi.kirim',
                'erapor.lihat',
                'pengguna.lihat',
                'audit.lihat',
            ],

            'waka_kesiswaan' => [
                'dashboard.lihat',
                'kelas.lihat',
                'kelas.ekspor',
                'siswa.lihat',
                'tagihan.lihat',
                'tunggakan.lihat',
                'tunggakan.ekspor',
                'laporan.lihat',
                'laporan.ekspor',
                'notifikasi.lihat',
            ],

            'kepala_sekolah' => [
                'dashboard.lihat',
                'kelas.lihat',
                'kelas.ekspor',
                'siswa.lihat',
                'tagihan.lihat',
                'pembayaran.lihat',
                'tunggakan.lihat',
                'tunggakan.ekspor',
                'tunggakan.write_off',
                'laporan.lihat',
                'laporan.ekspor',
                'notifikasi.lihat',
                'audit.lihat',
            ],

            'wali_kelas' => [
                'dashboard.lihat',
                'kelas.lihat',
                'siswa.lihat',
                'tunggakan.lihat',
                'notifikasi.lihat',
            ],

            'siswa' => [
                'portal.lihat',
                'portal.bayar_transfer',
                'pembayaran.kuitansi',
                'notifikasi.lihat',
            ],

            'orang_tua' => [
                'portal.lihat',
                'portal.bayar_transfer',
                'pembayaran.kuitansi',
                'notifikasi.lihat',
            ],
        ];

        foreach ($rolePermissions as $roleName => $perms) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($perms);
        }
    }
}
