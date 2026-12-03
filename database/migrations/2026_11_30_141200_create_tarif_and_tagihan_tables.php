<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rekening_sekolah', function (Blueprint $table) {
            $table->id();
            $table->string('bank', 100);
            $table->string('no_rekening', 60);
            $table->string('atas_nama');
            $table->boolean('is_aktif')->default(true);
            $table->boolean('is_default')->default(false);
            $table->string('qris_path')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('jenis_tagihan', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama', 120);
            $table->text('deskripsi')->nullable();
            $table->boolean('berulang')->default(false); // true hanya untuk SPP
            $table->boolean('is_aktif')->default(true);
            $table->foreignId('rekening_default_id')->nullable()->constrained('rekening_sekolah')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tarif', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jenis_tagihan_id')->constrained('jenis_tagihan')->cascadeOnDelete();
            $table->foreignId('tahun_id')->constrained('tahun_pelajaran')->cascadeOnDelete();
            $table->enum('scope', ['DEFAULT', 'JURUSAN', 'TINGKAT_JURUSAN', 'KELAS'])->index();
            $table->foreignId('jurusan_id')->nullable()->constrained('jurusan')->nullOnDelete();
            $table->string('tingkat', 10)->nullable(); // 10, 11, 12
            $table->foreignId('kelas_id')->nullable()->constrained('kelas')->nullOnDelete();
            $table->unsignedBigInteger('nominal'); // Integer Rupiah
            $table->date('berlaku_mulai')->nullable();
            $table->date('berlaku_sampai')->nullable();
            $table->boolean('is_aktif')->default(true);
            $table->timestamps();

            $table->index(['jenis_tagihan_id', 'tahun_id', 'scope'], 'tarif_lookup_idx');
        });

        Schema::create('tarif_riwayat', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tarif_id')->constrained('tarif')->cascadeOnDelete();
            $table->unsignedBigInteger('nilai_lama');
            $table->unsignedBigInteger('nilai_baru');
            $table->foreignId('diubah_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->string('alasan')->nullable();
            $table->timestamp('waktu')->useCurrent();
        });

        Schema::create('batch_generate', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jenis_tagihan_id')->constrained('jenis_tagihan')->cascadeOnDelete();
            $table->foreignId('tahun_id')->constrained('tahun_pelajaran')->cascadeOnDelete();
            $table->string('judul')->nullable();
            $table->json('parameter_json')->nullable();
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('jumlah_dibuat')->default(0);
            $table->unsignedInteger('jumlah_dilewati')->default(0);
            $table->unsignedBigInteger('total_nominal')->default(0);
            $table->timestamp('waktu')->useCurrent();
        });

        Schema::create('tagihan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
            $table->foreignId('jenis_tagihan_id')->constrained('jenis_tagihan')->restrictOnDelete();
            $table->foreignId('tahun_id')->constrained('tahun_pelajaran')->restrictOnDelete();
            $table->foreignId('semester_id')->nullable()->constrained('semester')->nullOnDelete();
            $table->unsignedTinyInteger('bulan_ke')->nullable(); // 1=Jul .. 12=Jun
            $table->unsignedTinyInteger('bulan_ke_key')->default(0); // 0 if non-monthly, else 1..12 for unique index
            $table->string('keterangan');
            $table->string('keterangan_key', 120)->default('DEFAULT');

            $table->unsignedBigInteger('nominal_awal');
            $table->boolean('is_gratis')->default(false);
            $table->unsignedBigInteger('potongan')->default(0);
            $table->string('alasan_potongan')->nullable();
            $table->foreignId('potongan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('potongan_waktu')->nullable();

            $table->unsignedBigInteger('nominal_tagihan'); // 0 jika gratis, else nominal_awal - potongan
            $table->unsignedBigInteger('terbayar')->default(0);
            $table->unsignedBigInteger('sisa'); // nominal_tagihan - terbayar

            $table->date('jatuh_tempo')->index();
            $table->enum('status', ['BELUM_BAYAR', 'SEBAGIAN', 'LUNAS', 'GRATIS', 'DIBATALKAN', 'WRITE_OFF'])
                ->default('BELUM_BAYAR')
                ->index();

            $table->foreignId('kelas_snapshot_id')->nullable()->constrained('kelas')->nullOnDelete();
            $table->foreignId('tarif_ref_id')->nullable()->constrained('tarif')->nullOnDelete();
            $table->string('tarif_sumber_label', 150)->nullable();
            $table->foreignId('batch_id')->nullable()->constrained('batch_generate')->nullOnDelete();

            $table->string('alasan_batal')->nullable();
            $table->foreignId('dibatalkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('dibatalkan_waktu')->nullable();

            $table->string('write_off_alasan')->nullable();
            $table->foreignId('write_off_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('write_off_disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('write_off_waktu')->nullable();

            $table->timestamps();

            $table->unique(
                ['siswa_id', 'jenis_tagihan_id', 'tahun_id', 'bulan_ke_key', 'keterangan_key'],
                'tagihan_idempoten_unique'
            );
            $table->index(['siswa_id', 'status']);
            $table->index(['tahun_id', 'status', 'jatuh_tempo']);
            $table->index(['kelas_snapshot_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tagihan');
        Schema::dropIfExists('batch_generate');
        Schema::dropIfExists('tarif_riwayat');
        Schema::dropIfExists('tarif');
        Schema::dropIfExists('jenis_tagihan');
        Schema::dropIfExists('rekening_sekolah');
    }
};
