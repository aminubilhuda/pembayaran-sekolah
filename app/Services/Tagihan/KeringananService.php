<?php

namespace App\Services\Tagihan;

use App\Models\Tagihan;
use App\Services\Audit\AuditService;
use App\Services\Saldo\SaldoService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class KeringananService
{
    public function __construct(
        private SaldoService $saldoService,
        private AuditService $audit
    ) {}

    /**
     * Apply Gratis or nominal Potongan directly on a tagihan (PRD §3.9).
     * - No approval flow required (Bendahara / Admin).
     * - Alasan is optional.
     * - Potongan cannot exceed nominal_awal.
     * - If terbayar > new nominal_tagihan, surplus automatically goes to saldo_siswa!
     */
    public function apply(
        Tagihan $tagihan,
        bool $isGratis,
        int $potongan = 0,
        ?string $alasan = null,
        ?int $userId = null
    ): array {
        if (in_array($tagihan->status, ['DIBATALKAN', 'WRITE_OFF'], true)) {
            throw new InvalidArgumentException('Tagihan yang dibatalkan atau write-off tidak dapat diubah.');
        }

        if ($potongan < 0) {
            throw new InvalidArgumentException('Potongan tidak boleh negatif.');
        }

        if (! $isGratis && $potongan > (int) $tagihan->nominal_awal) {
            throw new InvalidArgumentException('Potongan tidak boleh melebihi nominal awal tagihan (Rp ' . number_format($tagihan->nominal_awal, 0, ',', '.') . ').');
        }

        return DB::transaction(function () use ($tagihan, $isGratis, $potongan, $alasan, $userId) {
            $tagihan = Tagihan::where('id', $tagihan->id)->lockForUpdate()->firstOrFail();

            $before = $tagihan->only([
                'nominal_awal', 'is_gratis', 'potongan', 'alasan_potongan',
                'nominal_tagihan', 'terbayar', 'sisa', 'status',
            ]);

            $effectiveGratis = $isGratis || ($potongan === (int) $tagihan->nominal_awal && $tagihan->nominal_awal > 0);
            $effectivePotongan = $effectiveGratis ? (int) $tagihan->nominal_awal : $potongan;
            $nominalBaru = $effectiveGratis ? 0 : max(0, (int) $tagihan->nominal_awal - $effectivePotongan);

            $selisihKeSaldo = 0;
            if ((int) $tagihan->terbayar > $nominalBaru) {
                $selisihKeSaldo = (int) $tagihan->terbayar - $nominalBaru;
                $tagihan->terbayar = $nominalBaru;

                $this->saldoService->credit(
                    siswaId: $tagihan->siswa_id,
                    nominal: $selisihKeSaldo,
                    keterangan: sprintf(
                        'Kelebihan bayar akibat %s pada tagihan %s',
                        $effectiveGratis ? 'gratis' : 'potongan',
                        $tagihan->keterangan
                    ),
                    tagihanId: $tagihan->id,
                    userId: $userId
                );
            }

            $tagihan->is_gratis = $effectiveGratis;
            $tagihan->potongan = $effectivePotongan;
            $tagihan->alasan_potongan = $alasan ?: null;
            $tagihan->potongan_oleh = ($effectiveGratis || $effectivePotongan > 0) ? ($userId ?? Auth::id()) : null;
            $tagihan->potongan_waktu = ($effectiveGratis || $effectivePotongan > 0) ? now() : null;
            $tagihan->recalculateStatus();
            $tagihan->save();

            $after = $tagihan->only([
                'nominal_awal', 'is_gratis', 'potongan', 'alasan_potongan',
                'nominal_tagihan', 'terbayar', 'sisa', 'status',
            ]);

            $this->audit->log(
                $effectiveGratis ? 'TAGIHAN_GRATIS' : ($effectivePotongan > 0 ? 'TAGIHAN_POTONGAN' : 'TAGIHAN_RESET_KERINGANAN'),
                'tagihan',
                $tagihan->id,
                $before,
                array_merge($after, ['selisih_ke_saldo' => $selisihKeSaldo]),
                $userId
            );

            return [
                'tagihan' => $tagihan->fresh(),
                'selisih_ke_saldo' => $selisihKeSaldo,
            ];
        });
    }

    /**
     * Bulk apply Gratis / Potongan across multiple tagihan IDs (FR-TGH-13).
     */
    public function applyBulk(
        array $tagihanIds,
        bool $isGratis,
        int $potongan = 0,
        ?string $alasan = null,
        ?int $userId = null
    ): array {
        return DB::transaction(function () use ($tagihanIds, $isGratis, $potongan, $alasan, $userId) {
            $updated = 0;
            $totalKeSaldo = 0;

            $bills = Tagihan::whereIn('id', $tagihanIds)
                ->whereNotIn('status', ['DIBATALKAN', 'WRITE_OFF'])
                ->get();

            foreach ($bills as $bill) {
                $res = $this->apply($bill, $isGratis, $potongan, $alasan, $userId);
                $updated++;
                $totalKeSaldo += $res['selisih_ke_saldo'];
            }

            return [
                'jumlah_diperbarui' => $updated,
                'total_ke_saldo' => $totalKeSaldo,
            ];
        });
    }
}
