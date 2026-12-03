<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 80)->unique()->after('name');
            $table->string('email')->nullable()->change();
            $table->boolean('is_active')->default(true)->after('password');
            $table->boolean('must_change_password')->default(false)->after('is_active');
            $table->foreignId('siswa_id')->nullable()->after('must_change_password')->constrained('siswa')->nullOnDelete();
            $table->unsignedBigInteger('erapor_user_id')->nullable()->after('siswa_id')->index();
            $table->string('kontak', 30)->nullable()->after('erapor_user_id');
            $table->timestamp('last_login_at')->nullable()->after('kontak');
        });

        Schema::create('orang_tua_user_siswa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('siswa_id')->constrained('siswa')->cascadeOnDelete();
            $table->string('hubungan', 20)->default('WALI');
            $table->timestamps();

            $table->unique(['user_id', 'siswa_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orang_tua_user_siswa');
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['siswa_id']);
            $table->dropColumn([
                'username',
                'is_active',
                'must_change_password',
                'siswa_id',
                'erapor_user_id',
                'kontak',
                'last_login_at',
            ]);
        });
    }
};
