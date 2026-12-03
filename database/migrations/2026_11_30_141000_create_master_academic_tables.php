<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sekolah_profil', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('erapor_id')->nullable()->unique();
            $table->string('npsn', 30)->nullable();
            $table->string('nss', 50)->nullable();
            $table->string('nama_sekolah');
            $table->string('status_sekolah', 50)->nullable();
            $table->string('yayasan')->nullable();
            $table->json('alamat_json')->nullable();
            $table->json('kontak_json')->nullable();
            $table->string('kepala_sekolah_nama')->nullable();
            $table->string('kepala_sekolah_nip', 50)->nullable();
            $table->string('logo_path')->nullable();
            $table->text('kop_surat')->nullable();
            $table->text('footer_laporan')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tahun_pelajaran', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('erapor_id')->nullable()->unique();
            $table->string('label', 30); // e.g. 2026/2027
            $table->boolean('is_aktif')->default(false)->index();
            $table->boolean('is_ditutup')->default(false);
            $table->timestamp('ditutup_pada')->nullable();
            $table->foreignId('ditutup_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('semester', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('erapor_id')->nullable()->unique();
            $table->string('nama', 30); // Ganjil / Genap
            $table->boolean('is_aktif')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('jurusan', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('erapor_id')->nullable()->unique();
            $table->string('kode', 20)->nullable();
            $table->string('nama');
            $table->text('deskripsi')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('kelas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('erapor_kelas_id')->nullable();
            $table->string('nama_kelas', 100);
            $table->string('tingkat', 10)->nullable(); // 10, 11, 12
            $table->string('tingkat_abjad', 10)->nullable(); // X, XI, XII
            $table->foreignId('jurusan_id')->nullable()->constrained('jurusan')->nullOnDelete();
            $table->foreignId('tahun_id')->constrained('tahun_pelajaran')->cascadeOnDelete();
            $table->foreignId('semester_id')->constrained('semester')->cascadeOnDelete();
            $table->unsignedBigInteger('wali_user_id_erapor')->nullable()->index();
            $table->string('wali_nama')->nullable();
            $table->string('wali_nip', 50)->nullable();
            $table->string('wali_kontak', 30)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['erapor_kelas_id', 'tahun_id', 'semester_id'], 'kelas_erapor_periode_unique');
            $table->index(['tahun_id', 'semester_id', 'jurusan_id']);
        });

        Schema::create('siswa', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('erapor_siswa_id')->nullable()->unique();
            $table->string('nis', 50)->nullable()->index();
            $table->string('nisn', 50)->nullable()->index();
            $table->string('nik', 50)->nullable();
            $table->string('nama')->index();
            $table->string('jenis_kelamin', 20)->nullable();
            $table->string('agama', 30)->nullable();
            $table->string('tempat_lahir', 100)->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->string('kontak', 30)->nullable();
            $table->text('alamat')->nullable();
            $table->foreignId('jurusan_id')->nullable()->constrained('jurusan')->nullOnDelete();
            $table->string('foto_path')->nullable();
            $table->enum('status', ['AKTIF', 'LULUS', 'PINDAH', 'KELUAR', 'TIDAK_AKTIF'])->default('AKTIF')->index();
            $table->unsignedSmallInteger('tahun_lulus')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('siswa_kelas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
            $table->foreignId('kelas_id')->constrained('kelas')->cascadeOnDelete();
            $table->foreignId('tahun_id')->constrained('tahun_pelajaran')->cascadeOnDelete();
            $table->foreignId('semester_id')->constrained('semester')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['siswa_id', 'tahun_id', 'semester_id'], 'siswa_kelas_periode_unique');
            $table->index(['kelas_id', 'tahun_id']);
        });

        Schema::create('orang_tua', function (Blueprint $table) {
            $table->id();
            $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
            $table->enum('hubungan', ['AYAH', 'IBU', 'WALI']);
            $table->string('nama')->nullable();
            $table->string('nik', 50)->nullable();
            $table->string('tahun_lahir', 10)->nullable();
            $table->string('pendidikan', 100)->nullable();
            $table->string('pekerjaan', 100)->nullable();
            $table->string('kontak', 30)->nullable()->index();
            $table->string('kontak_override', 30)->nullable();
            $table->boolean('terima_notifikasi')->default(true);
            $table->string('kode_keluarga', 50)->nullable()->index();
            $table->timestamps();

            $table->unique(['siswa_id', 'hubungan'], 'orang_tua_siswa_hubungan_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orang_tua');
        Schema::dropIfExists('siswa_kelas');
        Schema::dropIfExists('siswa');
        Schema::dropIfExists('kelas');
        Schema::dropIfExists('jurusan');
        Schema::dropIfExists('semester');
        Schema::dropIfExists('tahun_pelajaran');
        Schema::dropIfExists('sekolah_profil');
    }
};
