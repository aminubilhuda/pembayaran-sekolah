<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pembayaran', function (Blueprint $table) {
            $table->id();
            $table->string('nomor_kuitansi', 60)->unique();
            $table->string('verification_token', 64)->unique();
            $table->foreignId('siswa_id')->constrained('siswa')->restrictOnDelete();
            $table->dateTime('tanggal')->index();
            $table->enum('metode', ['TUNAI', 'TRANSFER', 'SALDO', 'CAMPURAN'])->index();

            $table->unsignedBigInteger('total'); // total pembayaran bersih yang diterima/dipakai
            $table->unsignedBigInteger('total_dialokasikan')->default(0);
            $table->unsignedBigInteger('nominal_tunai')->default(0);
            $table->unsignedBigInteger('nominal_transfer')->default(0);
            $table->unsignedBigInteger('nominal_saldo')->default(0);
            $table->unsignedBigInteger('uang_diterima')->default(0);
            $table->unsignedBigInteger('kembalian')->default(0);
            $table->unsignedBigInteger('kelebihan_ke_saldo')->default(0);

            $table->foreignId('rekening_id')->nullable()->constrained('rekening_sekolah')->nullOnDelete();
            $table->date('tanggal_transfer')->nullable();
            $table->string('no_referensi', 100)->nullable()->unique();
            $table->string('bukti_path')->nullable();

            $table->enum('status', ['MENUNGGU_VERIFIKASI', 'DISETUJUI', 'DITOLAK', 'VOID'])
                ->default('DISETUJUI')
                ->index();

            $table->foreignId('diinput_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('diverifikasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diverifikasi_pada')->nullable();
            $table->string('alasan_tolak')->nullable();

            $table->foreignId('void_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('void_pada')->nullable();
            $table->string('alasan_void')->nullable();

            $table->unsignedInteger('print_count')->default(0);
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->index(['siswa_id', 'status']);
            $table->index(['tanggal', 'status', 'metode']);
        });

        Schema::create('pembayaran_alokasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pembayaran_id')->constrained('pembayaran')->cascadeOnDelete();
            $table->foreignId('tagihan_id')->constrained('tagihan')->restrictOnDelete();
            $table->unsignedBigInteger('nominal');
            $table->timestamps();

            $table->index(['pembayaran_id', 'tagihan_id']);
        });

        Schema::create('saldo_siswa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('siswa_id')->unique()->constrained('siswa')->cascadeOnDelete();
            $table->unsignedBigInteger('saldo')->default(0);
            $table->timestamps();
        });

        Schema::create('saldo_mutasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
            $table->enum('tipe', ['MASUK', 'PAKAI', 'REFUND', 'KOREKSI'])->index();
            $table->bigInteger('nominal'); // positif untuk masuk, negatif/absolut jelas di tipe
            $table->unsignedBigInteger('saldo_sebelum')->default(0);
            $table->unsignedBigInteger('saldo_setelah')->default(0);
            $table->foreignId('pembayaran_id')->nullable()->constrained('pembayaran')->nullOnDelete();
            $table->foreignId('tagihan_id')->nullable()->constrained('tagihan')->nullOnDelete();
            $table->enum('metode_refund', ['TUNAI', 'TRANSFER'])->nullable();
            $table->string('bukti_path')->nullable();
            $table->string('keterangan')->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('waktu')->useCurrent()->index();
        });

        Schema::create('penutupan_kas', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal')->index();
            $table->foreignId('petugas_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('total_tunai_sistem')->default(0);
            $table->unsignedBigInteger('total_tunai_fisik')->default(0);
            $table->bigInteger('selisih')->default(0);
            $table->unsignedBigInteger('total_transfer')->default(0);
            $table->unsignedBigInteger('total_saldo')->default(0);
            $table->unsignedInteger('jumlah_transaksi')->default(0);
            $table->text('catatan')->nullable();
            $table->enum('status', ['DITUTUP', 'REVISI'])->default('DITUTUP');
            $table->timestamps();

            $table->unique(['tanggal', 'petugas_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penutupan_kas');
        Schema::dropIfExists('saldo_mutasi');
        Schema::dropIfExists('saldo_siswa');
        Schema::dropIfExists('pembayaran_alokasi');
        Schema::dropIfExists('pembayaran');
    }
};
