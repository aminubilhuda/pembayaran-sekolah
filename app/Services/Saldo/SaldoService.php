<?php

namespace App\Services\Saldo;

use App\Models\SaldoMutasi;
use App\Models\SaldoSiswa;
use App\Services\Audit\AuditService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaldoService
{
    public function __construct(private AuditService $audit) {}

    public function getSaldo(int $siswaId): int
    {
        return (int) (SaldoSiswa::where('siswa_id', $siswaId)->value('saldo') ?? 0);
    }

    public function credit(
        int $siswaId,
        int $nominal,
        string $keterangan,
        ?int $pembayaranId = null,
        ?int $tagihanId = null,
        ?int $userId = null,
        string $tipe = 'MASUK'
    ): SaldoMutasi {
        if ($nominal <= 0) {
            throw new InvalidArgumentException('Nominal saldo masuk harus lebih dari 0.');
        }

        return DB::transaction(function () use ($siswaId, $nominal, $keterangan, $pembayaranId, $tagihanId, $userId, $tipe) {
            $saldoRow = SaldoSiswa::firstOrCreate(['siswa_id' => $siswaId], ['saldo' => 0]);
            $saldoRow = SaldoSiswa::where('id', $saldoRow->id)->lockForUpdate()->firstOrFail();

            $sebelum = (int) $saldoRow->saldo;
            $setelah = $sebelum + $nominal;

            $saldoRow->update(['saldo' => $setelah]);

            $mutasi = SaldoMutasi::create([
                'siswa_id' => $siswaId,
                'tipe' => $tipe,
                'nominal' => $nominal,
                'saldo_sebelum' => $sebelum,
                'saldo_setelah' => $setelah,
                'pembayaran_id' => $pembayaranId,
                'tagihan_id' => $tagihanId,
                'keterangan' => $keterangan,
                'dibuat_oleh' => $userId ?? Auth::id(),
                'waktu' => now(),
            ]);

            $this->audit->log('SALDO_' . $tipe, 'saldo_siswa', $saldoRow->id, ['saldo' => $sebelum], [
                'saldo' => $setelah,
                'nominal' => $nominal,
                'keterangan' => $keterangan,
            ], $userId);

            return $mutasi;
        });
    }

    public function debit(
        int $siswaId,
        int $nominal,
        string $keterangan,
        ?int $pembayaranId = null,
        ?int $userId = null,
        string $tipe = 'PAKAI'
    ): SaldoMutasi {
        if ($nominal <= 0) {
            throw new InvalidArgumentException('Nominal pemakaian saldo harus lebih dari 0.');
        }

        return DB::transaction(function () use ($siswaId, $nominal, $keterangan, $pembayaranId, $userId, $tipe) {
            $saldoRow = SaldoSiswa::where('siswa_id', $siswaId)->lockForUpdate()->first();
            $sebelum = (int) ($saldoRow?->saldo ?? 0);

            if ($nominal > $sebelum) {
                throw new InvalidArgumentException('Saldo siswa tidak mencukupi. Saldo tersedia: Rp ' . number_format($sebelum, 0, ',', '.'));
            }

            $setelah = $sebelum - $nominal;
            $saldoRow->update(['saldo' => $setelah]);

            $mutasi = SaldoMutasi::create([
                'siswa_id' => $siswaId,
                'tipe' => $tipe,
                'nominal' => -$nominal,
                'saldo_sebelum' => $sebelum,
                'saldo_setelah' => $setelah,
                'pembayaran_id' => $pembayaranId,
                'keterangan' => $keterangan,
                'dibuat_oleh' => $userId ?? Auth::id(),
                'waktu' => now(),
            ]);

            $this->audit->log('SALDO_' . $tipe, 'saldo_siswa', $saldoRow->id, ['saldo' => $sebelum], [
                'saldo' => $setelah,
                'nominal' => -$nominal,
                'keterangan' => $keterangan,
            ], $userId);

            return $mutasi;
        });
    }

    public function refund(
        int $siswaId,
        int $nominal,
        string $metodeRefund,
        string $alasan,
        ?string $buktiPath = null,
        ?int $userId = null
    ): SaldoMutasi {
        if ($nominal <= 0) {
            throw new InvalidArgumentException('Nominal refund harus lebih dari 0.');
        }
        if (! in_array($metodeRefund, ['TUNAI', 'TRANSFER'], true)) {
            throw new InvalidArgumentException('Metode refund harus TUNAI atau TRANSFER.');
        }

        return DB::transaction(function () use ($siswaId, $nominal, $metodeRefund, $alasan, $buktiPath, $userId) {
            $saldoRow = SaldoSiswa::where('siswa_id', $siswaId)->lockForUpdate()->first();
            $sebelum = (int) ($saldoRow?->saldo ?? 0);

            if ($nominal > $sebelum) {
                throw new InvalidArgumentException('Nominal refund melebihi saldo siswa yang tersedia.');
            }

            $setelah = $sebelum - $nominal;
            $saldoRow->update(['saldo' => $setelah]);

            $mutasi = SaldoMutasi::create([
                'siswa_id' => $siswaId,
                'tipe' => 'REFUND',
                'nominal' => -$nominal,
                'saldo_sebelum' => $sebelum,
                'saldo_setelah' => $setelah,
                'metode_refund' => $metodeRefund,
                'bukti_path' => $buktiPath,
                'keterangan' => $alasan,
                'dibuat_oleh' => $userId ?? Auth::id(),
                'waktu' => now(),
            ]);

            $this->audit->log('SALDO_REFUND', 'saldo_siswa', $saldoRow->id, ['saldo' => $sebelum], [
                'saldo' => $setelah,
                'nominal_refund' => $nominal,
                'metode_refund' => $metodeRefund,
                'alasan' => $alasan,
                'bukti_path' => $buktiPath,
            ], $userId);

            return $mutasi;
        });
    }
}
