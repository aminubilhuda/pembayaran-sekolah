<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengaturan', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->string('group', 50)->default('umum')->index();
            $table->string('label')->nullable();
            $table->timestamps();
        });

        Schema::create('pengaturan_kuitansi', function (Blueprint $table) {
            $table->id();
            $table->string('format_nomor', 100)->default('KWT/{TAHUN}/{BULAN}/{URUT}');
            $table->enum('ukuran_kertas', ['A5_LANDSCAPE', 'A4', 'THERMAL_80'])->default('A5_LANDSCAPE');
            $table->json('opsi_json')->nullable();
            $table->text('footer')->nullable();
            $table->string('nama_penandatangan')->nullable();
            $table->string('jabatan_penandatangan')->default('Bendahara Sekolah');
            $table->timestamps();
        });

        Schema::create('aturan_pengingat', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 120);
            $table->integer('offset_hari'); // -7, -3, -1, 0, 7, 14
            $table->string('jam_kirim', 10)->default('08:00');
            $table->unsignedTinyInteger('frekuensi_maks')->default(3);
            $table->enum('kanal', ['IN_APP', 'WHATSAPP', 'BOTH'])->default('BOTH');
            $table->text('template_pesan');
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();
        });

        Schema::create('notifikasi_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('siswa_id')->nullable()->constrained('siswa')->nullOnDelete();
            $table->string('penerima_kontak', 60)->nullable();
            $table->enum('kanal', ['IN_APP', 'WHATSAPP'])->default('IN_APP')->index();
            $table->string('judul');
            $table->text('pesan');
            $table->json('payload_json')->nullable();
            $table->enum('status', ['PENDING', 'TERKIRIM', 'GAGAL', 'DIBACA'])->default('TERKIRIM')->index();
            $table->text('error_message')->nullable();
            $table->unsignedTinyInteger('retry_count')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
        });

        Schema::create('sync_log', function (Blueprint $table) {
            $table->id();
            $table->string('tipe', 40)->default('FULL');
            $table->enum('pemicu', ['MANUAL', 'JADWAL'])->default('MANUAL');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('mulai')->useCurrent();
            $table->timestamp('selesai')->nullable();
            $table->json('ringkasan_json')->nullable();
            $table->enum('status', ['BERJALAN', 'BERHASIL', 'GAGAL'])->default('BERJALAN')->index();
            $table->text('error')->nullable();
        });

        Schema::create('backup_log', function (Blueprint $table) {
            $table->id();
            $table->enum('tipe', ['OTOMATIS', 'MANUAL', 'PRE_RESTORE'])->default('MANUAL');
            $table->string('file_path')->nullable();
            $table->unsignedBigInteger('ukuran')->default(0);
            $table->string('checksum', 128)->nullable();
            $table->enum('status', ['BERHASIL', 'GAGAL'])->default('BERHASIL');
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->text('catatan')->nullable();
            $table->timestamp('waktu')->useCurrent()->index();
        });

        Schema::create('audit_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('aksi', 80)->index();
            $table->string('entitas', 80)->index();
            $table->unsignedBigInteger('entitas_id')->nullable()->index();
            $table->json('sebelum_json')->nullable();
            $table->json('sesudah_json')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('waktu')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
        Schema::dropIfExists('backup_log');
        Schema::dropIfExists('sync_log');
        Schema::dropIfExists('notifikasi_log');
        Schema::dropIfExists('aturan_pengingat');
        Schema::dropIfExists('pengaturan_kuitansi');
        Schema::dropIfExists('pengaturan');
    }
};
