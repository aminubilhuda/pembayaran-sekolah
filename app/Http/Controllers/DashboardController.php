<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BackupLog;
use App\Models\JenisTagihan;
use App\Models\Kelas;
use App\Models\Pembayaran;
use App\Models\PembayaranAlokasi;
use App\Models\Siswa;
use App\Models\SyncLog;
use App\Models\Tagihan;
use App\Models\TahunPelajaran;
use App\Services\Support\FormatHelper;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user->isPortalUser()) {
            return redirect()->route('portal.index');
        }

        $tahunAktif = TahunPelajaran::aktif();
        $today = Carbon::today();
        $startOfMonth = $today->copy()->startOfMonth();
        $accessibleSiswaIds = $user->accessibleSiswaIds();

        // Scope queries for wali_kelas if needed
        $tagihanScope = fn ($q) => $accessibleSiswaIds !== null ? $q->whereIn('siswa_id', $accessibleSiswaIds) : $q;
        $bayarScope = fn ($q) => $accessibleSiswaIds !== null ? $q->whereIn('siswa_id', $accessibleSiswaIds) : $q;

        // 1. 4 KPI Cards (PELIO-inspired)
        $penerimaanHariIni = (int) $bayarScope(Pembayaran::where('status', 'DISETUJUI')->whereDate('tanggal', $today))->sum('total');
        $penerimaanTunaiHariIni = (int) $bayarScope(Pembayaran::where('status', 'DISETUJUI')->whereDate('tanggal', $today))->sum('nominal_tunai');
        $penerimaanTransferHariIni = (int) $bayarScope(Pembayaran::where('status', 'DISETUJUI')->whereDate('tanggal', $today))->sum('nominal_transfer');

        $penerimaanBulanIni = (int) $bayarScope(
            Pembayaran::where('status', 'DISETUJUI')->whereBetween('tanggal', [$startOfMonth, now()])
        )->sum('total');

        $totalTagihanAktif = (int) $tagihanScope(
            Tagihan::aktif()->when($tahunAktif, fn ($q) => $q->where('tahun_id', $tahunAktif->id))
        )->sum('nominal_tagihan');

        $totalTunggakan = (int) $tagihanScope(Tagihan::menunggak())->sum('sisa');
        $jumlahSiswaMenunggak = (int) $tagihanScope(Tagihan::menunggak())->distinct('siswa_id')->count('siswa_id');

        $menungguVerifikasi = (int) $bayarScope(Pembayaran::where('status', 'MENUNGGU_VERIFIKASI'))->count();
        $menungguVerifikasiNominal = (int) $bayarScope(Pembayaran::where('status', 'MENUNGGU_VERIFIKASI'))->sum('total');

        // 2. Grafik Pemasukan 6 Bulan Terakhir
        $chartLabels = [];
        $chartTunai = [];
        $chartTransfer = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = now()->subMonths($i);
            $chartLabels[] = $m->translatedFormat('M Y');
            $monthQ = $bayarScope(
                Pembayaran::where('status', 'DISETUJUI')
                    ->whereYear('tanggal', $m->year)
                    ->whereMonth('tanggal', $m->month)
            );
            $chartTunai[] = (int) (clone $monthQ)->sum('nominal_tunai');
            $chartTransfer[] = (int) (clone $monthQ)->sum('nominal_transfer');
        }

        // 3. Ringkasan per Komponen Biaya
        $komponenSummary = JenisTagihan::orderBy('id')->get()->map(function (JenisTagihan $j) use ($tahunAktif, $tagihanScope) {
            $q = $tagihanScope(
                Tagihan::aktif()
                    ->where('jenis_tagihan_id', $j->id)
                    ->when($tahunAktif, fn ($tq) => $tq->where('tahun_id', $tahunAktif->id))
            );
            $agg = $q->selectRaw('COALESCE(SUM(nominal_tagihan),0) as total, COALESCE(SUM(terbayar),0) as terbayar, COALESCE(SUM(sisa),0) as kurang')->first();
            $total = (int) ($agg->total ?? 0);
            $terbayar = (int) ($agg->terbayar ?? 0);

            return [
                'kode' => $j->kode,
                'nama' => $j->nama,
                'total' => $total,
                'terbayar' => $terbayar,
                'kurang' => (int) ($agg->kurang ?? 0),
                'persen' => $total > 0 ? round(($terbayar / $total) * 100, 1) : 100,
            ];
        })->values();

        // 4. Transaksi Terbaru
        $recentPayments = $bayarScope(
            Pembayaran::with(['siswa', 'alokasi.tagihan'])
                ->orderByDesc('tanggal')
                ->limit(7)
        )->get()->map(fn (Pembayaran $p) => [
            'id' => $p->id,
            'nomor_kuitansi' => $p->nomor_kuitansi,
            'siswa_id' => $p->siswa_id,
            'siswa_nama' => $p->siswa?->nama ?? '-',
            'nis' => $p->siswa?->nis ?? '-',
            'tanggal' => FormatHelper::tanggal($p->tanggal) . ' ' . $p->tanggal->format('H:i'),
            'metode' => $p->metode,
            'total' => (int) $p->total,
            'status' => $p->status,
            'ringkasan' => $p->alokasi->pluck('tagihan.keterangan')->filter()->take(2)->implode(', '),
        ]);

        // 5. Kelas dengan Tunggakan Terbesar
        $topArrearsClasses = Kelas::with('jurusan')
            ->when($tahunAktif, fn ($q) => $q->where('tahun_id', $tahunAktif->id))
            ->when($user->hasRole('wali_kelas') && $user->erapor_user_id, fn ($q) => $q->where('wali_user_id_erapor', $user->erapor_user_id))
            ->get()
            ->map(function (Kelas $k) {
                $siswaIds = $k->siswaKelas()->pluck('siswa_id');
                $kurang = (int) Tagihan::menunggak()->whereIn('siswa_id', $siswaIds)->sum('sisa');
                $menunggakSiswa = (int) Tagihan::menunggak()->whereIn('siswa_id', $siswaIds)->distinct('siswa_id')->count('siswa_id');

                return [
                    'id' => $k->id,
                    'nama_kelas' => $k->nama_kelas,
                    'jurusan' => $k->jurusan?->nama ?? '-',
                    'wali_nama' => $k->wali_nama ?? '-',
                    'jumlah_siswa' => $siswaIds->count(),
                    'siswa_menunggak' => $menunggakSiswa,
                    'total_kurang' => $kurang,
                ];
            })
            ->sortByDesc('total_kurang')
            ->take(5)
            ->values();

        // 6. Antrean Verifikasi Transfer
        $pendingTransfers = $user->hasPermissionTo('pembayaran.verifikasi')
            ? Pembayaran::with(['siswa', 'rekening'])
                ->where('status', 'MENUNGGU_VERIFIKASI')
                ->orderBy('created_at')
                ->limit(5)
                ->get()
                ->map(fn (Pembayaran $p) => [
                    'id' => $p->id,
                    'nomor_kuitansi' => $p->nomor_kuitansi,
                    'siswa_nama' => $p->siswa?->nama ?? '-',
                    'total' => (int) $p->total,
                    'bank' => $p->rekening?->bank ?? '-',
                    'tanggal' => FormatHelper::tanggal($p->created_at),
                ])
            : collect();

        // 7. Aktivitas Terbaru & Status Operasional Admin
        $recentActivities = AuditLog::with('user')
            ->orderByDesc('waktu')
            ->limit(6)
            ->get()
            ->map(fn (AuditLog $a) => [
                'id' => $a->id,
                'aksi' => $a->aksi,
                'entitas' => $a->entitas,
                'user' => $a->user?->name ?? 'Sistem',
                'waktu' => $a->waktu->diffForHumans(),
            ]);

        $lastSync = SyncLog::orderByDesc('mulai')->first();
        $lastBackup = BackupLog::orderByDesc('waktu')->first();
        $gratisPotonganAgg = Tagihan::where(fn ($q) => $q->where('is_gratis', true)->orWhere('potongan', '>', 0))
            ->when($tahunAktif, fn ($q) => $q->where('tahun_id', $tahunAktif->id))
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(CASE WHEN is_gratis = 1 THEN nominal_awal ELSE potongan END), 0) as total_nilai')
            ->first();

        return Inertia::render('Dashboard/Index', [
            'kpis' => [
                'penerimaan_hari_ini' => $penerimaanHariIni,
                'tunai_hari_ini' => $penerimaanTunaiHariIni,
                'transfer_hari_ini' => $penerimaanTransferHariIni,
                'penerimaan_bulan_ini' => $penerimaanBulanIni,
                'total_tagihan_aktif' => $totalTagihanAktif,
                'total_tunggakan' => $totalTunggakan,
                'jumlah_siswa_menunggak' => $jumlahSiswaMenunggak,
                'menunggu_verifikasi' => $menungguVerifikasi,
                'menunggu_verifikasi_nominal' => $menungguVerifikasiNominal,
                'total_siswa_aktif' => Siswa::where('status', 'AKTIF')->count(),
                'total_kelas' => Kelas::when($tahunAktif, fn ($q) => $q->where('tahun_id', $tahunAktif->id))->count(),
                'keringanan_jumlah' => (int) ($gratisPotonganAgg->jumlah ?? 0),
                'keringanan_nilai' => (int) ($gratisPotonganAgg->total_nilai ?? 0),
            ],
            'chart' => [
                'labels' => $chartLabels,
                'tunai' => $chartTunai,
                'transfer' => $chartTransfer,
            ],
            'komponenSummary' => $komponenSummary,
            'recentPayments' => $recentPayments,
            'topArrearsClasses' => $topArrearsClasses,
            'pendingTransfers' => $pendingTransfers,
            'recentActivities' => $recentActivities,
            'systemHealth' => [
                'last_sync' => $lastSync ? [
                    'status' => $lastSync->status,
                    'waktu' => $lastSync->mulai->format('d M Y H:i'),
                ] : null,
                'last_backup' => $lastBackup ? [
                    'status' => $lastBackup->status,
                    'waktu' => $lastBackup->waktu->format('d M Y H:i'),
                    'file' => $lastBackup->file_path,
                ] : null,
            ],
        ]);
    }
}
