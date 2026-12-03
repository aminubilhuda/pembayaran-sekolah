<?php

namespace App\Services\Pembayaran;

use App\Models\Pembayaran;
use App\Models\PembayaranAlokasi;
use App\Models\PengaturanKuitansi;
use App\Models\PenutupanKas;
use App\Models\Siswa;
use App\Models\Tagihan;
use App\Services\Audit\AuditService;
use App\Services\Notifikasi\NotifikasiService;
use App\Services\Saldo\SaldoService;
use App\Services\Support\FormatHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class PembayaranService
{
    public function __construct(
        private SaldoService $saldoService,
        private AuditService $audit,
        private NotifikasiService $notifikasi
    ) {}

    /**
     * Generate atomic unique receipt number matching configurable format (FR-KWT-01).
     */
    public function generateNomorKuitansi(?Carbon $date = null): string
    {
        $date = $date ?? now();
        $cfg = PengaturanKuitansi::current();
        $format = $cfg->format_nomor ?: 'KWT/{TAHUN}/{BULAN}/{URUT}';

        $tahun = $date->format('Y');
        $bulan = $date->format('m');

        $prefixCheck = str_replace(
            ['{TAHUN}', '{BULAN}', '{URUT}'],
            [$tahun, $bulan, ''],
            $format
        );

        $countThisMonth = Pembayaran::whereYear('tanggal', $date->year)
            ->whereMonth('tanggal', $date->month)
            ->lockForUpdate()
            ->count();

        $seq = $countThisMonth + 1;
        do {
            $nomor = str_replace(
                ['{TAHUN}', '{BULAN}', '{URUT}'],
                [$tahun, $bulan, str_pad((string) $seq, 4, '0', STR_PAD_LEFT)],
                $format
            );
            $seq++;
        } while (Pembayaran::where('nomor_kuitansi', $nomor)->exists());

        return $nomor;
    }

    /**
     * Create a payment transaction (multi-bill, partial on any component, Tunai / Transfer / Saldo / Campuran).
     *
     * @param  array{
     *   siswa_id: int,
     *   metode: string,
     *   alokasi: array<int, array{tagihan_id: int, nominal: int}>,
     *   nominal_saldo?: int,
     *   uang_diterima?: int,
     *   simpan_kelebihan_ke_saldo?: bool,
     *   rekening_id?: ?int,
     *   tanggal_transfer?: ?string,
     *   no_referensi?: ?string,
     *   bukti_path?: ?string,
     *   tanggal?: ?string,
     *   client_uuid?: ?string,
     *   paid_at_client?: ?string,
     *   catatan?: ?string,
     *   langsung_setujui?: bool
     * }  $data
     */
    public function create(array $data, ?int $userId = null): Pembayaran
    {
        $clientUuid = ! empty($data['client_uuid']) ? trim((string) $data['client_uuid']) : null;
        if ($clientUuid !== null) {
            $existingByUuid = Pembayaran::with(['alokasi.tagihan', 'siswa'])
                ->where('client_uuid', $clientUuid)
                ->first();
            if ($existingByUuid) {
                return $existingByUuid;
            }
        }

        $syncedFromOfflineAt = null;
        if (! empty($data['paid_at_client'])) {
            $paidAtClient = Carbon::parse((string) $data['paid_at_client'])
                ->setTimezone((string) config('app.timezone', 'Asia/Jakarta'));

            if ($paidAtClient->gt(now()->addMinutes(5))) {
                throw new InvalidArgumentException(
                    'Waktu transaksi offline tidak valid (lebih cepat > 5 menit dari waktu server). Periksa jam komputer kasir.'
                );
            }
            if ($paidAtClient->lt(now()->subDays(30))) {
                throw new InvalidArgumentException(
                    'Transaksi offline sudah kedaluwarsa (> 30 hari). Silakan verifikasi dan input ulang secara manual.'
                );
            }

            $data['tanggal'] = $paidAtClient->toDateTimeString();
            $syncedFromOfflineAt = now();
        } elseif ($clientUuid !== null) {
            $syncedFromOfflineAt = now();
        }

        $siswa = Siswa::findOrFail($data['siswa_id']);
        $metode = strtoupper($data['metode'] ?? 'TUNAI');
        $alokasiInput = array_values(array_filter(
            $data['alokasi'] ?? [],
            fn ($row) => isset($row['tagihan_id']) && (int) ($row['nominal'] ?? 0) > 0
        ));

        if (empty($alokasiInput)) {
            throw new InvalidArgumentException('Pilih minimal satu tagihan dengan nominal pembayaran > 0.');
        }

        if ($metode === 'TRANSFER' && empty($data['bukti_path'])) {
            throw new InvalidArgumentException('Bukti transfer wajib diunggah untuk metode Transfer.');
        }

        if (! empty($data['no_referensi'])) {
            $dupRef = Pembayaran::where('no_referensi', $data['no_referensi'])
                ->whereNotIn('status', ['DITOLAK', 'VOID'])
                ->exists();
            if ($dupRef) {
                throw new InvalidArgumentException('Nomor referensi transfer sudah pernah digunakan.');
            }
        }

        $langsungSetujui = (bool) ($data['langsung_setujui'] ?? ($metode !== 'TRANSFER'));
        if ($metode === 'SALDO') {
            $langsungSetujui = true;
        }

        return DB::transaction(function () use ($siswa, $metode, $alokasiInput, $data, $langsungSetujui, $userId, $clientUuid, $syncedFromOfflineAt) {
            if ($clientUuid !== null) {
                $dupInLock = Pembayaran::with(['alokasi.tagihan', 'siswa'])
                    ->where('client_uuid', $clientUuid)
                    ->lockForUpdate()
                    ->first();
                if ($dupInLock) {
                    return $dupInLock;
                }
            }

            // Lock all target tagihan rows in consistent ID order to prevent deadlock & double payment
            $tagihanIds = collect($alokasiInput)->pluck('tagihan_id')->map(fn ($v) => (int) $v)->unique()->sort()->values()->all();
            $lockedBills = Tagihan::with('tahun')
                ->whereIn('id', $tagihanIds)
                ->where('siswa_id', $siswa->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($lockedBills->count() !== count($tagihanIds)) {
                throw new InvalidArgumentException('Sebagian tagihan tidak valid atau bukan milik siswa tersebut.');
            }

            $totalDialokasikan = 0;
            $validatedAllocations = [];
            foreach ($alokasiInput as $row) {
                $tId = (int) $row['tagihan_id'];
                $nom = (int) $row['nominal'];
                /** @var Tagihan $bill */
                $bill = $lockedBills[$tId];

                if ($clientUuid !== null && $bill->tahun?->is_ditutup) {
                    throw new InvalidArgumentException(
                        "Tahun pelajaran {$bill->tahun->label} sudah ditutup; transaksi offline tidak dapat disinkronkan."
                    );
                }

                if (! in_array($bill->status, ['BELUM_BAYAR', 'SEBAGIAN'], true) || $bill->sisa <= 0) {
                    throw new InvalidArgumentException("Tagihan '{$bill->keterangan}' sudah lunas atau tidak aktif.");
                }
                if ($nom > $bill->sisa) {
                    throw new InvalidArgumentException(
                        "Nominal alokasi untuk '{$bill->keterangan}' (Rp " . number_format($nom, 0, ',', '.') .
                        ') melebihi sisa tagihan (Rp ' . number_format($bill->sisa, 0, ',', '.') . ').'
                    );
                }
                $validatedAllocations[] = ['tagihan' => $bill, 'nominal' => $nom];
                $totalDialokasikan += $nom;
            }

            $nominalSaldo = max(0, (int) ($data['nominal_saldo'] ?? 0));
            $simpanKelebihanKeSaldo = (bool) ($data['simpan_kelebihan_ke_saldo'] ?? false);

            if ($metode === 'SALDO') {
                $nominalSaldo = $totalDialokasikan;
            }

            if ($nominalSaldo > $totalDialokasikan) {
                throw new InvalidArgumentException('Pemakaian saldo tidak boleh melebihi total alokasi tagihan.');
            }

            if ($nominalSaldo > 0) {
                $saldoTersedia = $this->saldoService->getSaldo($siswa->id);
                if ($nominalSaldo > $saldoTersedia) {
                    throw new InvalidArgumentException('Saldo siswa tidak mencukupi (tersedia: ' . FormatHelper::rupiah($saldoTersedia) . ').');
                }
            }

            $sisaBayarLain = $totalDialokasikan - $nominalSaldo;
            $uangDiterima = (int) ($data['uang_diterima'] ?? $sisaBayarLain);

            $nominalTunai = 0;
            $nominalTransfer = 0;
            $kembalian = 0;
            $kelebihanKeSaldo = 0;

            if ($metode === 'TUNAI' || ($metode === 'CAMPURAN' && empty($data['bukti_path']))) {
                if ($uangDiterima < $sisaBayarLain) {
                    throw new InvalidArgumentException('Uang diterima lebih kecil dari total pembayaran tunai.');
                }
                $excess = $uangDiterima - $sisaBayarLain;
                if ($excess > 0 && $simpanKelebihanKeSaldo) {
                    $kelebihanKeSaldo = $excess;
                    $kembalian = 0;
                    $nominalTunai = $uangDiterima;
                } else {
                    $kembalian = $excess;
                    $nominalTunai = $sisaBayarLain;
                }
                if ($nominalSaldo > 0 && $nominalTunai > 0) {
                    $metode = 'CAMPURAN';
                }
            } elseif ($metode === 'TRANSFER' || ($metode === 'CAMPURAN' && ! empty($data['bukti_path']))) {
                $nominalTransfer = max($sisaBayarLain, $uangDiterima);
                if ($nominalTransfer > $sisaBayarLain) {
                    $kelebihanKeSaldo = $nominalTransfer - $sisaBayarLain;
                }
                if ($nominalSaldo > 0 && $nominalTransfer > 0) {
                    $metode = 'CAMPURAN';
                }
            }

            $totalPembayaran = $totalDialokasikan + $kelebihanKeSaldo;
            $tanggal = ! empty($data['tanggal']) ? Carbon::parse($data['tanggal']) : now();
            $status = $langsungSetujui ? 'DISETUJUI' : 'MENUNGGU_VERIFIKASI';

            $pembayaran = Pembayaran::create([
                'nomor_kuitansi' => $this->generateNomorKuitansi($tanggal),
                'verification_token' => Str::random(40),
                'client_uuid' => $clientUuid,
                'siswa_id' => $siswa->id,
                'tanggal' => $tanggal,
                'metode' => $metode,
                'total' => $totalPembayaran,
                'total_dialokasikan' => $totalDialokasikan,
                'nominal_tunai' => $nominalTunai,
                'nominal_transfer' => $nominalTransfer,
                'nominal_saldo' => $nominalSaldo,
                'uang_diterima' => $uangDiterima,
                'kembalian' => $kembalian,
                'kelebihan_ke_saldo' => $kelebihanKeSaldo,
                'rekening_id' => $data['rekening_id'] ?? null,
                'tanggal_transfer' => $data['tanggal_transfer'] ?? null,
                'no_referensi' => $data['no_referensi'] ?? null,
                'bukti_path' => $data['bukti_path'] ?? null,
                'status' => $status,
                'diinput_oleh' => $userId ?? Auth::id(),
                'diverifikasi_oleh' => $langsungSetujui ? ($userId ?? Auth::id()) : null,
                'diverifikasi_pada' => $langsungSetujui ? now() : null,
                'catatan' => $data['catatan'] ?? null,
                'synced_from_offline_at' => $syncedFromOfflineAt,
            ]);

            foreach ($validatedAllocations as $item) {
                PembayaranAlokasi::create([
                    'pembayaran_id' => $pembayaran->id,
                    'tagihan_id' => $item['tagihan']->id,
                    'nominal' => $item['nominal'],
                ]);
            }

            if ($langsungSetujui) {
                $this->applyFinancialEffects($pembayaran, $validatedAllocations, $userId);
                $this->notifikasi->notifySiswaAndParents(
                    $siswa,
                    'Pembayaran Diterima — ' . $pembayaran->nomor_kuitansi,
                    sprintf(
                        'Pembayaran sebesar %s untuk %s telah diterima (%s). Kuitansi: %s.',
                        FormatHelper::rupiah($pembayaran->total),
                        $siswa->nama,
                        $pembayaran->metode,
                        $pembayaran->nomor_kuitansi
                    ),
                    ['pembayaran_id' => $pembayaran->id, 'nomor_kuitansi' => $pembayaran->nomor_kuitansi]
                );
            } else {
                // Pending transfer verification -> notify Bendahara
                $this->notifikasi->notifyRole(
                    'bendahara',
                    'Bukti Transfer Baru Menunggu Verifikasi',
                    sprintf(
                        '%s mengajukan pembayaran transfer sebesar %s (%s).',
                        $siswa->nama,
                        FormatHelper::rupiah($pembayaran->total),
                        $pembayaran->nomor_kuitansi
                    ),
                    $siswa->id,
                    ['pembayaran_id' => $pembayaran->id]
                );
            }

            $this->audit->log('PEMBAYARAN_BUAT', 'pembayaran', $pembayaran->id, null, [
                'nomor_kuitansi' => $pembayaran->nomor_kuitansi,
                'siswa_id' => $siswa->id,
                'metode' => $pembayaran->metode,
                'total' => $pembayaran->total,
                'kelebihan_ke_saldo' => $pembayaran->kelebihan_ke_saldo,
                'status' => $pembayaran->status,
            ], $userId);

            return $pembayaran->load(['siswa', 'alokasi.tagihan.jenisTagihan', 'rekening', 'penginput']);
        });
    }

    /**
     * Approve pending Transfer payment (FR-PAY-07).
     */
    public function approveTransfer(Pembayaran $pembayaran, ?int $userId = null): Pembayaran
    {
        return DB::transaction(function () use ($pembayaran, $userId) {
            $pembayaran = Pembayaran::where('id', $pembayaran->id)
                ->with(['alokasi', 'siswa'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($pembayaran->status !== 'MENUNGGU_VERIFIKASI') {
                throw new InvalidArgumentException('Hanya pembayaran berstatus MENUNGGU_VERIFIKASI yang dapat disetujui.');
            }

            $tagihanIds = $pembayaran->alokasi->pluck('tagihan_id')->sort()->values()->all();
            $lockedBills = Tagihan::whereIn('id', $tagihanIds)->lockForUpdate()->get()->keyBy('id');

            $allocItems = [];
            foreach ($pembayaran->alokasi as $alloc) {
                $bill = $lockedBills[$alloc->tagihan_id];
                if ($alloc->nominal > $bill->sisa) {
                    throw new InvalidArgumentException(
                        "Tagihan '{$bill->keterangan}' telah berubah sisanya. Tolak transfer ini atau sesuaikan tagihan."
                    );
                }
                $allocItems[] = ['tagihan' => $bill, 'nominal' => (int) $alloc->nominal];
            }

            $before = $pembayaran->only(['status', 'diverifikasi_oleh']);

            $pembayaran->update([
                'status' => 'DISETUJUI',
                'diverifikasi_oleh' => $userId ?? Auth::id(),
                'diverifikasi_pada' => now(),
            ]);

            $this->applyFinancialEffects($pembayaran, $allocItems, $userId);

            $this->notifikasi->notifySiswaAndParents(
                $pembayaran->siswa,
                'Transfer Disetujui — ' . $pembayaran->nomor_kuitansi,
                sprintf(
                    'Pembayaran transfer sebesar %s telah diverifikasi dan disetujui. Kuitansi %s kini tersedia.',
                    FormatHelper::rupiah($pembayaran->total),
                    $pembayaran->nomor_kuitansi
                ),
                ['pembayaran_id' => $pembayaran->id]
            );

            $this->audit->log('PEMBAYARAN_SETUJUI', 'pembayaran', $pembayaran->id, $before, [
                'status' => 'DISETUJUI',
                'diverifikasi_oleh' => $pembayaran->diverifikasi_oleh,
            ], $userId);

            return $pembayaran->fresh(['siswa', 'alokasi.tagihan', 'verifikator']);
        });
    }

    /**
     * Reject pending Transfer payment (FR-PAY-07). Bills remain untouched!
     */
    public function rejectTransfer(Pembayaran $pembayaran, string $alasan, ?int $userId = null): Pembayaran
    {
        if (trim($alasan) === '') {
            throw new InvalidArgumentException('Alasan penolakan transfer wajib diisi.');
        }

        return DB::transaction(function () use ($pembayaran, $alasan, $userId) {
            $pembayaran = Pembayaran::where('id', $pembayaran->id)->with('siswa')->lockForUpdate()->firstOrFail();

            if ($pembayaran->status !== 'MENUNGGU_VERIFIKASI') {
                throw new InvalidArgumentException('Hanya pembayaran berstatus MENUNGGU_VERIFIKASI yang dapat ditolak.');
            }

            $before = $pembayaran->only(['status']);
            $pembayaran->update([
                'status' => 'DITOLAK',
                'diverifikasi_oleh' => $userId ?? Auth::id(),
                'diverifikasi_pada' => now(),
                'alasan_tolak' => $alasan,
            ]);

            $this->notifikasi->notifySiswaAndParents(
                $pembayaran->siswa,
                'Transfer Ditolak — ' . $pembayaran->nomor_kuitansi,
                sprintf(
                    'Pengajuan pembayaran transfer sebesar %s ditolak. Alasan: %s. Silakan unggah ulang bukti yang valid.',
                    FormatHelper::rupiah($pembayaran->total),
                    $alasan
                ),
                ['pembayaran_id' => $pembayaran->id, 'alasan' => $alasan]
            );

            $this->audit->log('PEMBAYARAN_TOLAK', 'pembayaran', $pembayaran->id, $before, [
                'status' => 'DITOLAK',
                'alasan_tolak' => $alasan,
            ], $userId);

            return $pembayaran->fresh();
        });
    }

    /**
     * Void an approved payment with mandatory reason & full financial reversal (FR-PAY-09).
     */
    public function voidPayment(Pembayaran $pembayaran, string $alasan, ?int $userId = null): Pembayaran
    {
        if (trim($alasan) === '') {
            throw new InvalidArgumentException('Alasan pembatalan (void) wajib diisi.');
        }

        return DB::transaction(function () use ($pembayaran, $alasan, $userId) {
            $pembayaran = Pembayaran::where('id', $pembayaran->id)
                ->with(['alokasi', 'siswa'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($pembayaran->status !== 'DISETUJUI') {
                throw new InvalidArgumentException('Hanya pembayaran berstatus DISETUJUI yang dapat di-void.');
            }

            $before = $pembayaran->only(['status', 'total', 'nomor_kuitansi']);

            // Reverse tagihan allocations
            $tagihanIds = $pembayaran->alokasi->pluck('tagihan_id')->sort()->values()->all();
            $lockedBills = Tagihan::whereIn('id', $tagihanIds)->lockForUpdate()->get()->keyBy('id');

            foreach ($pembayaran->alokasi as $alloc) {
                if (isset($lockedBills[$alloc->tagihan_id])) {
                    $bill = $lockedBills[$alloc->tagihan_id];
                    $bill->terbayar = max(0, (int) $bill->terbayar - (int) $alloc->nominal);
                    $bill->recalculateStatus();
                    $bill->save();
                }
            }

            // Reverse saldo used (refund back to saldo_siswa)
            if ($pembayaran->nominal_saldo > 0) {
                $this->saldoService->credit(
                    siswaId: $pembayaran->siswa_id,
                    nominal: (int) $pembayaran->nominal_saldo,
                    keterangan: 'Pengembalian saldo akibat void kuitansi ' . $pembayaran->nomor_kuitansi,
                    pembayaranId: $pembayaran->id,
                    userId: $userId,
                    tipe: 'KOREKSI'
                );
            }

            // Reverse overpayment that had gone to saldo
            if ($pembayaran->kelebihan_ke_saldo > 0) {
                $saldoTersedia = $this->saldoService->getSaldo($pembayaran->siswa_id);
                $potong = min($saldoTersedia, (int) $pembayaran->kelebihan_ke_saldo);
                if ($potong > 0) {
                    $this->saldoService->debit(
                        siswaId: $pembayaran->siswa_id,
                        nominal: $potong,
                        keterangan: 'Pembatalan kelebihan bayar akibat void kuitansi ' . $pembayaran->nomor_kuitansi,
                        pembayaranId: $pembayaran->id,
                        userId: $userId,
                        tipe: 'KOREKSI'
                    );
                }
            }

            $pembayaran->update([
                'status' => 'VOID',
                'void_oleh' => $userId ?? Auth::id(),
                'void_pada' => now(),
                'alasan_void' => $alasan,
            ]);

            $this->audit->log('PEMBAYARAN_VOID', 'pembayaran', $pembayaran->id, $before, [
                'status' => 'VOID',
                'alasan_void' => $alasan,
            ], $userId);

            return $pembayaran->fresh();
        });
    }

    /**
     * Daily cash closing reconciliation (FR-PAY-13).
     */
    public function closeDailyCash(string $tanggal, int $tunaiFisik, ?string $catatan = null, ?int $petugasId = null): PenutupanKas
    {
        $petugasId = $petugasId ?? Auth::id();
        $date = Carbon::parse($tanggal)->toDateString();

        $summary = Pembayaran::whereDate('tanggal', $date)
            ->where('status', 'DISETUJUI')
            ->selectRaw('
                COALESCE(SUM(nominal_tunai), 0) as tunai,
                COALESCE(SUM(nominal_transfer), 0) as transfer,
                COALESCE(SUM(nominal_saldo), 0) as saldo,
                COUNT(*) as jumlah
            ')
            ->first();

        $tunaiSistem = (int) ($summary->tunai ?? 0);
        $selisih = $tunaiFisik - $tunaiSistem;

        $closing = PenutupanKas::updateOrCreate(
            ['tanggal' => $date, 'petugas_id' => $petugasId],
            [
                'total_tunai_sistem' => $tunaiSistem,
                'total_tunai_fisik' => $tunaiFisik,
                'selisih' => $selisih,
                'total_transfer' => (int) ($summary->transfer ?? 0),
                'total_saldo' => (int) ($summary->saldo ?? 0),
                'jumlah_transaksi' => (int) ($summary->jumlah ?? 0),
                'catatan' => $catatan,
                'status' => 'DITUTUP',
            ]
        );

        $this->audit->log('PENUTUPAN_KAS', 'penutupan_kas', $closing->id, null, $closing->toArray(), $petugasId);

        return $closing;
    }

    private function applyFinancialEffects(Pembayaran $pembayaran, array $allocItems, ?int $userId): void
    {
        // 1. Deduct saldo if used
        if ($pembayaran->nominal_saldo > 0) {
            $this->saldoService->debit(
                siswaId: $pembayaran->siswa_id,
                nominal: (int) $pembayaran->nominal_saldo,
                keterangan: 'Pembayaran tagihan via saldo (' . $pembayaran->nomor_kuitansi . ')',
                pembayaranId: $pembayaran->id,
                userId: $userId,
                tipe: 'PAKAI'
            );
        }

        // 2. Apply allocations to bills
        foreach ($allocItems as $item) {
            /** @var Tagihan $bill */
            $bill = $item['tagihan'];
            $bill->terbayar = (int) $bill->terbayar + (int) $item['nominal'];
            $bill->recalculateStatus();
            $bill->save();
        }

        // 3. Credit overpayment into saldo_siswa
        if ($pembayaran->kelebihan_ke_saldo > 0) {
            $this->saldoService->credit(
                siswaId: $pembayaran->siswa_id,
                nominal: (int) $pembayaran->kelebihan_ke_saldo,
                keterangan: 'Kelebihan pembayaran kuitansi ' . $pembayaran->nomor_kuitansi,
                pembayaranId: $pembayaran->id,
                userId: $userId,
                tipe: 'MASUK'
            );
        }
    }
}
