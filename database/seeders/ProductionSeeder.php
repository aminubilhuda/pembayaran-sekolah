<?php

namespace Database\Seeders;

use App\Models\AturanPengingat;
use App\Models\JenisTagihan;
use App\Models\Pengaturan;
use App\Models\PengaturanKuitansi;
use App\Models\SekolahProfil;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Profil sekolah awal (akan diperbarui otomatis saat sinkronisasi E-Rapor pertama)
        SekolahProfil::firstOrCreate(
            ['erapor_id' => 1],
            [
                'nama_sekolah' => 'SMK Abdi Negara Tuban',
                'status_sekolah' => 'Swasta',
                'kop_surat' => 'SMK ABDI NEGARA TUBAN',
                'footer_laporan' => 'Dokumen resmi dicetak melalui SIPAY SMKAN.',
            ]
        );

        // 2. Pengaturan default aplikasi (tanpa kredensial sensitif)
        Pengaturan::firstOrCreate(['key' => 'erapor_api_url'], [
            'value' => config('sipay.erapor.url', 'https://km.smkan.sch.id/api/v1'),
            'is_encrypted' => false,
            'group' => 'erapor',
            'label' => 'URL API E-Rapor',
        ]);
        Pengaturan::firstOrCreate(['key' => 'erapor_sync_schedule'], [
            'value' => '02:00',
            'is_encrypted' => false,
            'group' => 'erapor',
            'label' => 'Jadwal Sinkron Harian',
        ]);
        Pengaturan::firstOrCreate(['key' => 'spp_due_day'], [
            'value' => '10',
            'is_encrypted' => false,
            'group' => 'tagihan',
            'label' => 'Tanggal Jatuh Tempo SPP',
        ]);
        Pengaturan::firstOrCreate(['key' => 'auto_deduct_saldo'], [
            'value' => 'false',
            'is_encrypted' => false,
            'group' => 'pembayaran',
            'label' => 'Pemotongan Otomatis Saldo ke Tagihan Baru',
        ]);
        Pengaturan::firstOrCreate(['key' => 'allow_partial_payment'], [
            'value' => 'true',
            'is_encrypted' => false,
            'group' => 'pembayaran',
            'label' => 'Izinkan Pembayaran Parsial',
        ]);
        Pengaturan::firstOrCreate(['key' => 'kartu_ujian_tunggakan_bulan_flag'], [
            'value' => '3',
            'is_encrypted' => false,
            'group' => 'tunggakan',
            'label' => 'Batas Bulan Flag Kartu Ujian',
        ]);
        Pengaturan::firstOrCreate(['key' => 'backup_schedule'], [
            'value' => '01:00',
            'is_encrypted' => false,
            'group' => 'backup',
            'label' => 'Jadwal Backup Harian',
        ]);
        Pengaturan::firstOrCreate(['key' => 'backup_retention_count'], [
            'value' => '14',
            'is_encrypted' => false,
            'group' => 'backup',
            'label' => 'Retensi Backup Harian',
        ]);

        PengaturanKuitansi::current();

        // 3. Master Komponen Biaya Standar (PRD §3.2)
        $jenisList = [
            ['kode' => 'SPP', 'nama' => 'SPP Bulanan', 'berulang' => true, 'deskripsi' => 'Sumbangan Pembinaan Pendidikan bulanan (Juli–Juni, jatuh tempo tgl 10)'],
            ['kode' => 'DU', 'nama' => 'Daftar Ulang', 'berulang' => false, 'deskripsi' => 'Biaya daftar ulang tahunan'],
            ['kode' => 'SERAGAM', 'nama' => 'Seragam Sekolah', 'berulang' => false, 'deskripsi' => 'Paket seragam sekolah & praktik'],
            ['kode' => 'LKS', 'nama' => 'LKS / Modul', 'berulang' => false, 'deskripsi' => 'Lembar Kerja Siswa & modul pembelajaran'],
            ['kode' => 'UJIAN', 'nama' => 'Ujian (PTS/PAS/UKK)', 'berulang' => false, 'deskripsi' => 'Biaya penyelenggaraan ujian'],
            ['kode' => 'KI', 'nama' => 'Kunjungan Industri', 'berulang' => false, 'deskripsi' => 'Kegiatan kunjungan industri siswa'],
            ['kode' => 'CUSTOM', 'nama' => 'Tagihan Custom', 'berulang' => false, 'deskripsi' => 'Tagihan insidental khusus'],
        ];

        foreach ($jenisList as $j) {
            JenisTagihan::firstOrCreate(
                ['kode' => $j['kode']],
                array_merge($j, ['is_aktif' => true])
            );
        }

        // 4. Aturan Pengingat Jatuh Tempo Default (FR-NTF-03)
        if (AturanPengingat::count() === 0) {
            $aturan = [
                ['nama' => 'Pengingat H-7 Jatuh Tempo', 'offset_hari' => -7, 'kanal' => 'BOTH', 'template_pesan' => 'Yth. Orang Tua/Wali {nama_siswa} ({kelas}), tagihan {tagihan} sebesar {nominal} akan jatuh tempo pada {jatuh_tempo}. Info: {link}'],
                ['nama' => 'Pengingat H-3 Jatuh Tempo', 'offset_hari' => -3, 'kanal' => 'BOTH', 'template_pesan' => 'Pengingat H-3: Tagihan {tagihan} ananda {nama_siswa} ({kelas}) sebesar {nominal} jatuh tempo {jatuh_tempo}. Cek: {link}'],
                ['nama' => 'Pengingat H-1 Jatuh Tempo', 'offset_hari' => -1, 'kanal' => 'BOTH', 'template_pesan' => 'Besok jatuh tempo ({jatuh_tempo}): Tagihan {tagihan} ananda {nama_siswa} sebesar {nominal}.'],
                ['nama' => 'Pengingat Hari-H Jatuh Tempo', 'offset_hari' => 0, 'kanal' => 'BOTH', 'template_pesan' => 'Hari ini batas jatuh tempo {tagihan} ananda {nama_siswa} ({kelas}) sebesar {nominal}. Terima kasih.'],
                ['nama' => 'Pengingat Tunggakan +7 Hari', 'offset_hari' => 7, 'kanal' => 'BOTH', 'template_pesan' => 'Tagihan {tagihan} ananda {nama_siswa} ({kelas}) sebesar {nominal} telah melewati jatuh tempo {jatuh_tempo}. Mohon segera diselesaikan.'],
            ];
            foreach ($aturan as $a) {
                AturanPengingat::create(array_merge($a, ['jam_kirim' => '08:00', 'frekuensi_maks' => 3, 'is_aktif' => true]));
            }
        }

        // 5. Satu akun Administrator tunggal (wajib ganti password pada login pertama)
        $adminPassword = trim((string) config('sipay.admin_initial_password', '')) ?: 'abdira';

        $admin = User::firstOrCreate(
            ['username' => 'abdira'],
            [
                'name' => 'Administrator TU',
                'email' => 'admin@smkan.sch.id',
                'password' => Hash::make($adminPassword),
                'is_active' => true,
                'must_change_password' => true,
            ]
        );

        // Perbaiki otomatis jika sebelumnya ter-seed dengan password kosong akibat .env kosong
        if ($admin->must_change_password && Hash::check('', $admin->password)) {
            $admin->update([
                'password' => Hash::make($adminPassword),
                'is_active' => true,
            ]);
        }

        $admin->syncRoles(['admin']);
    }
}
