<?php

namespace App\Services\Tarif;

use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\Tagihan;
use App\Models\Tarif;
use App\Models\TarifRiwayat;
use App\Services\Audit\AuditService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TarifResolverService
{
    public function __construct(private AuditService $audit) {}

    /**
     * Resolve effective tarif strictly following PRD §3.3 priority:
     * 1. KELAS (rombel)
     * 2. TINGKAT_JURUSAN (tingkat + jurusan)
     * 3. JURUSAN
     * 4. DEFAULT komponen
     *
     * @return array{nominal: int, tarif_id: ?int, scope: string, sumber_label: string}
     */
    public function resolveForSiswa(
        Siswa $siswa,
        int $jenisTagihanId,
        int $tahunId,
        ?Kelas $kelas = null,
        ?Carbon $asOf = null
    ): array {
        $kelas = $kelas ?? $siswa->kelasAktif($tahunId);
        $jurusanId = $kelas?->jurusan_id ?? $siswa->jurusan_id;
        $tingkat = $kelas?->tingkat;
        $date = ($asOf ?? Carbon::today())->toDateString();

        $candidates = Tarif::with(['kelas', 'jurusan'])
            ->where('jenis_tagihan_id', $jenisTagihanId)
            ->where('tahun_id', $tahunId)
            ->where('is_aktif', true)
            ->where(fn ($q) => $q->whereNull('berlaku_mulai')->orWhereDate('berlaku_mulai', '<=', $date))
            ->where(fn ($q) => $q->whereNull('berlaku_sampai')->orWhereDate('berlaku_sampai', '>=', $date))
            ->get();

        // Priority 1: KELAS
        if ($kelas) {
            $match = $candidates->first(
                fn (Tarif $t) => $t->scope === 'KELAS' && (int) $t->kelas_id === (int) $kelas->id
            );
            if ($match) {
                return $this->formatResolved($match);
            }
        }

        // Priority 2: TINGKAT_JURUSAN
        if ($tingkat && $jurusanId) {
            $match = $candidates->first(
                fn (Tarif $t) => $t->scope === 'TINGKAT_JURUSAN'
                    && (string) $t->tingkat === (string) $tingkat
                    && (int) $t->jurusan_id === (int) $jurusanId
            );
            if ($match) {
                return $this->formatResolved($match);
            }
        }

        // Priority 3: JURUSAN
        if ($jurusanId) {
            $match = $candidates->first(
                fn (Tarif $t) => $t->scope === 'JURUSAN' && (int) $t->jurusan_id === (int) $jurusanId
            );
            if ($match) {
                return $this->formatResolved($match);
            }
        }

        // Priority 4: DEFAULT
        $match = $candidates->first(fn (Tarif $t) => $t->scope === 'DEFAULT');
        if ($match) {
            return $this->formatResolved($match);
        }

        return [
            'nominal' => 0,
            'tarif_id' => null,
            'scope' => 'NONE',
            'sumber_label' => 'Tarif belum diatur',
        ];
    }

    private function formatResolved(Tarif $tarif): array
    {
        return [
            'nominal' => (int) $tarif->nominal,
            'tarif_id' => $tarif->id,
            'scope' => $tarif->scope,
            'sumber_label' => $tarif->sumberLabel(),
        ];
    }

    public function updateNominal(Tarif $tarif, int $nominalBaru, ?string $alasan = null, ?int $userId = null): Tarif
    {
        return DB::transaction(function () use ($tarif, $nominalBaru, $alasan, $userId) {
            $nilaiLama = (int) $tarif->nominal;
            $before = $tarif->toArray();

            $tarif->update(['nominal' => $nominalBaru]);

            TarifRiwayat::create([
                'tarif_id' => $tarif->id,
                'nilai_lama' => $nilaiLama,
                'nilai_baru' => $nominalBaru,
                'diubah_oleh' => $userId ?? Auth::id(),
                'alasan' => $alasan ?: 'Perubahan nominal tarif',
                'waktu' => now(),
            ]);

            $this->audit->log('TARIF_UBAH', 'tarif', $tarif->id, $before, $tarif->fresh()->toArray(), $userId);

            return $tarif->fresh();
        });
    }

    /**
     * Preview impact of re-applying a tarif to unpaid bills (BELUM_BAYAR only).
     */
    public function previewReapplyToUnpaid(Tarif $tarif): array
    {
        $bills = Tagihan::with(['siswa', 'kelasSnapshot'])
            ->where('jenis_tagihan_id', $tarif->jenis_tagihan_id)
            ->where('tahun_id', $tarif->tahun_id)
            ->where('status', 'BELUM_BAYAR')
            ->where('terbayar', 0)
            ->get();

        $affected = [];
        foreach ($bills as $bill) {
            $resolved = $this->resolveForSiswa($bill->siswa, $tarif->jenis_tagihan_id, $tarif->tahun_id, $bill->kelasSnapshot);
            if ((int) $resolved['tarif_id'] === (int) $tarif->id && (int) $bill->nominal_awal !== (int) $tarif->nominal) {
                $affected[] = [
                    'tagihan_id' => $bill->id,
                    'siswa_nama' => $bill->siswa->nama,
                    'keterangan' => $bill->keterangan,
                    'nominal_lama' => (int) $bill->nominal_awal,
                    'nominal_baru' => (int) $tarif->nominal,
                ];
            }
        }

        return [
            'jumlah_terdampak' => count($affected),
            'selisih_total' => array_sum(array_map(fn ($r) => $r['nominal_baru'] - $r['nominal_lama'], $affected)),
            'sampel' => array_slice($affected, 0, 20),
        ];
    }

    /**
     * Explicitly apply updated tarif to unpaid bills (FR-TRF-07).
     */
    public function applyToUnpaid(Tarif $tarif, ?int $userId = null): int
    {
        return DB::transaction(function () use ($tarif, $userId) {
            $bills = Tagihan::with(['siswa', 'kelasSnapshot'])
                ->where('jenis_tagihan_id', $tarif->jenis_tagihan_id)
                ->where('tahun_id', $tarif->tahun_id)
                ->where('status', 'BELUM_BAYAR')
                ->where('terbayar', 0)
                ->lockForUpdate()
                ->get();

            $updatedCount = 0;
            foreach ($bills as $bill) {
                $resolved = $this->resolveForSiswa($bill->siswa, $tarif->jenis_tagihan_id, $tarif->tahun_id, $bill->kelasSnapshot);
                if ((int) $resolved['tarif_id'] !== (int) $tarif->id) {
                    continue;
                }
                if ((int) $bill->nominal_awal === (int) $tarif->nominal) {
                    continue;
                }

                $before = $bill->only(['nominal_awal', 'potongan', 'nominal_tagihan', 'sisa', 'tarif_ref_id']);
                $bill->nominal_awal = (int) $tarif->nominal;
                if ($bill->potongan > $bill->nominal_awal) {
                    $bill->potongan = $bill->nominal_awal;
                }
                $bill->tarif_ref_id = $tarif->id;
                $bill->tarif_sumber_label = $tarif->sumberLabel();
                $bill->recalculateStatus();
                $bill->save();

                $this->audit->log(
                    'TARIF_TERAPKAN_ULANG',
                    'tagihan',
                    $bill->id,
                    $before,
                    $bill->only(['nominal_awal', 'potongan', 'nominal_tagihan', 'sisa', 'tarif_ref_id']),
                    $userId
                );
                $updatedCount++;
            }

            return $updatedCount;
        });
    }

    /**
     * Copy tariffs from a previous academic year to a target year (FR-TRF-09).
     */
    public function copyFromYear(int $sourceTahunId, int $targetTahunId, ?int $userId = null): int
    {
        return DB::transaction(function () use ($sourceTahunId, $targetTahunId, $userId) {
            $sources = Tarif::with('kelas')
                ->where('tahun_id', $sourceTahunId)
                ->where('is_aktif', true)
                ->get();

            $copied = 0;
            foreach ($sources as $src) {
                $targetKelasId = null;
                if ($src->scope === 'KELAS' && $src->kelas) {
                    $targetKelas = Kelas::where('tahun_id', $targetTahunId)
                        ->where('nama_kelas', $src->kelas->nama_kelas)
                        ->first();
                    if (! $targetKelas) {
                        continue;
                    }
                    $targetKelasId = $targetKelas->id;
                }

                $exists = Tarif::where('jenis_tagihan_id', $src->jenis_tagihan_id)
                    ->where('tahun_id', $targetTahunId)
                    ->where('scope', $src->scope)
                    ->where('jurusan_id', $src->jurusan_id)
                    ->where('tingkat', $src->tingkat)
                    ->where('kelas_id', $targetKelasId)
                    ->exists();

                if ($exists) {
                    continue;
                }

                $newTarif = Tarif::create([
                    'jenis_tagihan_id' => $src->jenis_tagihan_id,
                    'tahun_id' => $targetTahunId,
                    'scope' => $src->scope,
                    'jurusan_id' => $src->jurusan_id,
                    'tingkat' => $src->tingkat,
                    'kelas_id' => $targetKelasId,
                    'nominal' => $src->nominal,
                    'berlaku_mulai' => now()->toDateString(),
                    'is_aktif' => true,
                ]);

                TarifRiwayat::create([
                    'tarif_id' => $newTarif->id,
                    'nilai_lama' => 0,
                    'nilai_baru' => $src->nominal,
                    'diubah_oleh' => $userId ?? Auth::id(),
                    'alasan' => 'Disalin dari tahun pelajaran ID #' . $sourceTahunId,
                    'waktu' => now(),
                ]);

                $copied++;
            }

            $this->audit->log('TARIF_SALIN_TAHUN', 'tarif', null, null, [
                'source_tahun_id' => $sourceTahunId,
                'target_tahun_id' => $targetTahunId,
                'copied' => $copied,
            ], $userId);

            return $copied;
        });
    }
}
