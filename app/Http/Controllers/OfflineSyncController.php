<?php

namespace App\Http\Controllers;

use App\Models\OrangTua;
use App\Models\Pembayaran;
use App\Models\RekeningSekolah;
use App\Models\SekolahProfil;
use App\Models\Siswa;
use App\Models\Tagihan;
use App\Models\TahunPelajaran;
use App\Services\Pembayaran\PembayaranService;
use App\Services\Support\FormatHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class OfflineSyncController extends Controller
{
    /**
     * Health check + session/CSRF token refresh before syncing queued offline payments.
     */
    public function ping(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()
            ->json([
                'authenticated' => true,
                'user_id' => $user->id,
                'username' => $user->username,
                'name' => $user->name,
                'role' => $user->primaryRole(),
                'is_staff' => $user->isStaff(),
                'csrf_token' => csrf_token(),
                'server_time' => now()->toIso8601String(),
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /**
     * Download compact offline snapshot scoped strictly by RBAC.
     */
    public function snapshot(Request $request): JsonResponse
    {
        $user = $request->user();
        $rekeningList = RekeningSekolah::where('is_aktif', true)
            ->orderByDesc('is_default')
            ->get(['id', 'bank', 'no_rekening', 'atas_nama', 'is_default']);

        if ($user->hasAnyRole(['admin', 'bendahara', 'waka_kesiswaan', 'kepala_sekolah', 'wali_kelas'])) {
            $accessibleIds = $user->accessibleSiswaIds();
            $tahunAktif = TahunPelajaran::aktif();
            $sekolah = SekolahProfil::first();

            $students = Siswa::with([
                'jurusan',
                'saldoSiswa',
                'riwayatKelas' => fn ($rq) => $rq
                    ->when($tahunAktif, fn ($tq) => $tq->where('tahun_id', $tahunAktif->id))
                    ->with('kelas'),
                'tagihan' => fn ($tq) => $tq
                    ->with(['jenisTagihan', 'tahun'])
                    ->belumLunas()
                    ->orderBy('jatuh_tempo')
                    ->orderBy('bulan_ke'),
            ])
                ->when(is_array($accessibleIds), fn ($q) => $q->whereIn('id', $accessibleIds))
                ->orderBy('nama')
                ->get()
                ->map(function (Siswa $s) {
                    $kelas = $s->riwayatKelas->sortByDesc('semester_id')->first()?->kelas?->nama_kelas ?? '-';
                    $bills = $s->tagihan->map(fn (Tagihan $t) => [
                        'id' => $t->id,
                        'kode_komponen' => $t->jenisTagihan?->kode ?? '-',
                        'komponen' => $t->jenisTagihan?->nama ?? '-',
                        'berulang' => (bool) ($t->jenisTagihan?->berulang || strtoupper($t->jenisTagihan?->kode ?? '') === 'SPP'),
                        'tahun' => $t->tahun?->label ?? '-',
                        'bulan_ke' => $t->bulan_ke,
                        'keterangan' => $t->keterangan,
                        'nominal_awal' => (int) $t->nominal_awal,
                        'potongan' => (int) $t->potongan,
                        'nominal_tagihan' => (int) $t->nominal_tagihan,
                        'terbayar' => (int) $t->terbayar,
                        'sisa' => (int) $t->sisa,
                        'jatuh_tempo' => FormatHelper::tanggal($t->jatuh_tempo),
                        'is_jatuh_tempo' => $t->is_jatuh_tempo,
                        'hari_terlambat' => $t->hari_terlambat,
                    ])->values();

                    return [
                        'id' => $s->id,
                        'nis' => $s->nis ?? '',
                        'nisn' => $s->nisn ?? '',
                        'nama' => $s->nama,
                        'nama_lower' => mb_strtolower($s->nama),
                        'status' => $s->status,
                        'kelas' => $kelas,
                        'jurusan' => $s->jurusan?->nama ?? '-',
                        'saldo' => (int) ($s->saldoSiswa?->saldo ?? 0),
                        'total_kurang' => (int) $bills->sum('sisa'),
                        'bills' => $bills->all(),
                    ];
                })
                ->values();

            return response()
                ->json([
                    'scope' => 'staff',
                    'snapshot_at' => now()->toIso8601String(),
                    'user_id' => $user->id,
                    'sekolah' => [
                        'nama' => $sekolah?->nama_sekolah ?? 'SMK Abdi Negara Tuban',
                        'alamat' => $sekolah?->alamat_lengkap ?? 'Tuban, Jawa Timur',
                    ],
                    'rekening_list' => $rekeningList,
                    'students' => $students,
                ])
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
        }

        // Portal user (siswa / orang_tua): strict row-level RBAC scoping
        $accessibleIds = $user->accessibleSiswaIds() ?? [];
        $children = Siswa::with(['jurusan', 'saldoSiswa', 'orangTua'])
            ->whereIn('id', $accessibleIds)
            ->orderBy('nama')
            ->get();

        $childrenPayload = [];
        $tagihanBySiswa = [];
        $pembayaranBySiswa = [];
        $orangTuaBySiswa = [];

        foreach ($children as $child) {
            $tagihan = Tagihan::with(['jenisTagihan', 'tahun'])
                ->where('siswa_id', $child->id)
                ->aktif()
                ->orderBy('jatuh_tempo')
                ->get()
                ->map(fn (Tagihan $t) => [
                    'id' => $t->id,
                    'komponen' => $t->jenisTagihan?->nama ?? '-',
                    'keterangan' => $t->keterangan,
                    'nominal_awal' => (int) $t->nominal_awal,
                    'potongan' => (int) $t->potongan,
                    'is_gratis' => (bool) $t->is_gratis,
                    'nominal_tagihan' => (int) $t->nominal_tagihan,
                    'terbayar' => (int) $t->terbayar,
                    'sisa' => (int) $t->sisa,
                    'jatuh_tempo' => FormatHelper::tanggal($t->jatuh_tempo),
                    'hari_terlambat' => $t->hari_terlambat,
                    'status' => $t->status_tampil,
                ])
                ->values();

            $pembayaran = Pembayaran::with(['alokasi.tagihan', 'rekening'])
                ->where('siswa_id', $child->id)
                ->orderByDesc('tanggal')
                ->limit(30)
                ->get()
                ->map(fn (Pembayaran $p) => [
                    'id' => $p->id,
                    'nomor_kuitansi' => $p->nomor_kuitansi,
                    'tanggal' => FormatHelper::tanggal($p->tanggal) . ' ' . $p->tanggal->format('H:i'),
                    'metode' => $p->metode,
                    'total' => (int) $p->total,
                    'status' => $p->status,
                    'alasan_tolak' => $p->alasan_tolak,
                    'rekening' => $p->rekening ? ($p->rekening->bank . ' - ' . $p->rekening->no_rekening) : null,
                    'rincian' => $p->alokasi->map(fn ($a) => $a->tagihan?->keterangan)->filter()->implode(', '),
                ])
                ->values();

            $childrenPayload[] = [
                'id' => $child->id,
                'nis' => $child->nis,
                'nama' => $child->nama,
                'kelas' => $child->kelasAktif()?->nama_kelas ?? '-',
                'jurusan' => $child->jurusan?->nama ?? '-',
                'saldo' => (int) ($child->saldoSiswa?->saldo ?? 0),
                'total_kurang' => (int) $tagihan->sum('sisa'),
                'total_tunggakan' => (int) $tagihan->where('hari_terlambat', '>', 0)->sum('sisa'),
            ];
            $tagihanBySiswa[$child->id] = $tagihan;
            $pembayaranBySiswa[$child->id] = $pembayaran;
            $orangTuaBySiswa[$child->id] = $child->orangTua->map(fn (OrangTua $o) => [
                'id' => $o->id,
                'hubungan' => $o->hubungan,
                'nama' => $o->nama,
                'kontak' => FormatHelper::maskPhone($o->kontak_aktif),
                'terima_notifikasi' => $o->terima_notifikasi,
            ])->values();
        }

        return response()
            ->json([
                'scope' => 'portal',
                'snapshot_at' => now()->toIso8601String(),
                'user_id' => $user->id,
                'children' => $childrenPayload,
                'tagihan_by_siswa' => $tagihanBySiswa,
                'pembayaran_by_siswa' => $pembayaranBySiswa,
                'orang_tua_by_siswa' => $orangTuaBySiswa,
                'rekening_list' => $rekeningList,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /**
     * Synchronize one queued offline cash payment idempotently using client_uuid.
     */
    public function syncPayment(Request $request, PembayaranService $pembayaranService): JsonResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'string', 'min:8', 'max:64'],
            'siswa_id' => ['required', 'integer', 'exists:siswa,id'],
            'alokasi' => ['required', 'array', 'min:1'],
            'alokasi.*.tagihan_id' => ['required', 'integer', 'exists:tagihan,id'],
            'alokasi.*.nominal' => ['required', 'integer', 'min:1'],
            'uang_diterima' => ['required', 'integer', 'min:1'],
            'simpan_kelebihan_ke_saldo' => ['boolean'],
            'paid_at_client' => ['required', 'date'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $catatan = trim((string) ($data['catatan'] ?? ''));
        if (! str_contains($catatan, '[Sinkron Offline]')) {
            $catatan = $catatan !== '' ? "{$catatan} [Sinkron Offline]" : '[Sinkron Offline]';
        }

        try {
            $pembayaran = $pembayaranService->create([
                'client_uuid' => $data['client_uuid'],
                'siswa_id' => $data['siswa_id'],
                'metode' => 'TUNAI',
                'alokasi' => $data['alokasi'],
                'nominal_saldo' => 0,
                'uang_diterima' => $data['uang_diterima'],
                'simpan_kelebihan_ke_saldo' => (bool) ($data['simpan_kelebihan_ke_saldo'] ?? false),
                'paid_at_client' => $data['paid_at_client'],
                'langsung_setujui' => true,
                'catatan' => $catatan,
            ], $request->user()->id);

            return response()->json([
                'status' => 'BERHASIL',
                'client_uuid' => $data['client_uuid'],
                'pembayaran_id' => $pembayaran->id,
                'nomor_kuitansi' => $pembayaran->nomor_kuitansi,
                'total' => (int) $pembayaran->total,
                'kembalian' => (int) $pembayaran->kembalian,
                'synced_at' => ($pembayaran->synced_from_offline_at ?? now())->toIso8601String(),
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => 'KONFLIK',
                'client_uuid' => $data['client_uuid'],
                'message' => $e->getMessage(),
            ]);
        }
    }
}
