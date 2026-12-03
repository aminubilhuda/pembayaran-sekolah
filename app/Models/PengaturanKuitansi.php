<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PengaturanKuitansi extends Model
{
    protected $table = 'pengaturan_kuitansi';

    protected $fillable = [
        'format_nomor',
        'ukuran_kertas',
        'opsi_json',
        'footer',
        'nama_penandatangan',
        'jabatan_penandatangan',
    ];

    protected function casts(): array
    {
        return [
            'opsi_json' => 'array',
        ];
    }

    public static function current(): self
    {
        return static::firstOrCreate([], [
            'format_nomor' => config('sipay.defaults.kuitansi_format', 'KWT/{TAHUN}/{BULAN}/{URUT}'),
            'ukuran_kertas' => config('sipay.defaults.kuitansi_paper', 'A5_LANDSCAPE'),
            'opsi_json' => [
                'tampilkan_logo' => true,
                'tampilkan_kop' => true,
                'tampilkan_terbilang' => true,
                'tampilkan_qr' => true,
                'tampilkan_saldo' => true,
                'posisi_ttd' => 'kanan',
            ],
            'footer' => 'Simpan kuitansi ini sebagai bukti pembayaran sah. Pembayaran yang sudah masuk tidak dapat dikembalikan kecuali melalui mekanisme refund saldo resmi sekolah.',
            'nama_penandatangan' => null,
            'jabatan_penandatangan' => 'Bendahara Sekolah',
        ]);
    }
}
