<?php

namespace App\Http\Controllers;

use App\Models\Pembayaran;
use App\Models\PengaturanKuitansi;
use App\Models\PenutupanKas;
use App\Models\RekeningSekolah;
use App\Models\SekolahProfil;
use App\Models\Siswa;
use App\Models\Tagihan;
use App\Models\TahunPelajaran;
use App\Services\Kuitansi\KuitansiService;
use App\Services\Pembayaran\PembayaranService;
use App\Services\Saldo\SaldoService;
use App\Services\Support\FormatHelper;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class PembayaranController extends Controller
{
    public function __construct(
        private PembayaranService $pembayaranService,
        private SaldoService $saldoService,
        private KuitansiService $kuitansiService
    ) {}

    public function index(Request $request): Response
    {
        $status = $request->string('status')->toString();
        $metode = $request->string('metode')->toString();
        $search = trim($request->string('search')->toString());
        $dari = $request->string('dari')->toString();
        $sampai = $request->string('sampai')->toString();

        $query = Pembayaran::with(['siswa', 'rekening', 'penginput', 'verifikator', 'alokasi.tagihan'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($metode !== '', fn ($q) => $q->where('metode', $metode))
            ->when($dari !== '', fn ($q) => $q->whereDate('tanggal', '>=', $dari))
            ->when($sampai !== '', fn ($q) => $q->whereDate('tanggal', '<=', $sampai))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('nomor_kuitansi', 'like', "%{$search}%")
                ->orWhere('no_referensi', 'like', "%{$search}%")
                ->orWhereHas('siswa', fn ($sq) => $sq->where('nama', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"))))
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        $payments = $query->paginate(20)->withQueryString()->through(fn (Pembayaran $p) => [
            'id' => $p->id,
            'nomor_kuitansi' => $p->nomor_kuitansi,
            'siswa_id' => $p->siswa_id,
            'siswa_nama' => $p->siswa?->nama ?? '-',
            'nis' => $p->siswa?->nis ?? '-',
            'tanggal' => FormatHelper::tanggal($p->tanggal) . ' ' . $p->tanggal->format('H:i'),
            'metode' => $p->metode,
            'total' => (int) $p->total,
            'nominal_tunai' => (int) $p->nominal_tunai,
            'nominal_transfer' => (int) $p->nominal_transfer,
            'nominal_saldo' => (int) $p->nominal_saldo,
            'kelebihan_ke_saldo' => (int) $p->kelebihan_ke_saldo,
            'rekening' => $p->rekening ? ($p->rekening->bank . ' (' . $p->rekening->no_rekening . ')') : null,
            'no_referensi' => $p->no_referensi,
            'has_bukti' => (bool) $p->bukti_path,
            'status' => $p->status,
            'alasan_tolak' => $p->alasan_tolak,
            'alasan_void' => $p->alasan_void,
            'petugas' => $p->penginput?->name ?? '-',
            'rincian' => $p->alokasi->map(fn ($a) => [
                'tagihan' => $a->tagihan?->keterangan ?? '-',
                'nominal' => (int) $a->nominal,
            ]),
        ]);

        // Daily cash closing summary for today
        $today = Carbon::today()->toDateString();
        $todayAgg = Pembayaran::whereDate('tanggal', $today)
            ->where('status', 'DISETUJUI')
            ->selectRaw('COALESCE(SUM(nominal_tunai),0) as tunai, COALESCE(SUM(nominal_transfer),0) as transfer, COALESCE(SUM(nominal_saldo),0) as saldo, COUNT(*) as cnt')
            ->first();

        $closings = PenutupanKas::with('petugas')
            ->orderByDesc('tanggal')
            ->limit(10)
            ->get()
            ->map(fn (PenutupanKas $c) => [
                'id' => $c->id,
                'tanggal' => FormatHelper::tanggal($c->tanggal),
                'petugas' => $c->petugas?->name ?? '-',
                'tunai_sistem' => (int) $c->total_tunai_sistem,
                'tunai_fisik' => (int) $c->total_tunai_fisik,
                'selisih' => (int) $c->selisih,
                'transfer' => (int) $c->total_transfer,
                'jumlah_transaksi' => $c->jumlah_transaksi,
                'catatan' => $c->catatan,
            ]);

        return Inertia::render('Pembayaran/Index', [
            'payments' => $payments,
            'filters' => [
                'status' => $status,
                'metode' => $metode,
                'search' => $search,
                'dari' => $dari,
                'sampai' => $sampai,
            ],
            'pendingCount' => Pembayaran::where('status', 'MENUNGGU_VERIFIKASI')->count(),
            'todaySummary' => [
                'tanggal' => $today,
                'tunai' => (int) ($todayAgg->tunai ?? 0),
                'transfer' => (int) ($todayAgg->transfer ?? 0),
                'saldo' => (int) ($todayAgg->saldo ?? 0),
                'jumlah' => (int) ($todayAgg->cnt ?? 0),
            ],
            'closings' => $closings,
        ]);
    }

    /**
     * Cashier POS page: search student -> select unpaid bills -> partial/multi-bill -> Tunai/Transfer/Saldo (FR-PAY-01..06, FR-PAY-14).
     */
    public function create(Request $request): Response
    {
        $selectedSiswaId = $request->integer('siswa_id') ?: null;
        $selectedSiswa = $selectedSiswaId ? $this->buildStudentBillingPayload($selectedSiswaId) : null;

        return Inertia::render('Pembayaran/Create', [
            'selectedSiswa' => $selectedSiswa,
            'rekeningList' => RekeningSekolah::where('is_aktif', true)->orderByDesc('is_default')->get(),
            'kuitansiConfig' => PengaturanKuitansi::current(),
        ]);
    }

    public function searchSiswa(Request $request): JsonResponse
    {
        $q = trim($request->string('q')->toString());
        $tahunAktif = TahunPelajaran::aktif();

        $students = Siswa::with([
            'jurusan',
            'saldoSiswa',
            'riwayatKelas' => fn ($rq) => $rq->when($tahunAktif, fn ($tq) => $tq->where('tahun_id', $tahunAktif->id))->with('kelas'),
        ])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('nama', 'like', "%{$q}%")
                ->orWhere('nis', 'like', "%{$q}%")
                ->orWhere('nisn', 'like', "%{$q}%")))
            ->orderBy('nama')
            ->limit(15)
            ->get()
            ->map(fn (Siswa $s) => [
                'id' => $s->id,
                'nis' => $s->nis,
                'nama' => $s->nama,
                'status' => $s->status,
                'kelas' => $s->riwayatKelas->sortByDesc('semester_id')->first()?->kelas?->nama_kelas ?? '-',
                'saldo' => (int) ($s->saldoSiswa?->saldo ?? 0),
                'total_kurang' => (int) Tagihan::aktif()->where('siswa_id', $s->id)->sum('sisa'),
            ]);

        return response()->json($students);
    }

    public function studentBills(Siswa $siswa): JsonResponse
    {
        return response()->json($this->buildStudentBillingPayload($siswa->id));
    }

    private function buildStudentBillingPayload(int $siswaId): ?array
    {
        $siswa = Siswa::with(['jurusan', 'saldoSiswa'])->find($siswaId);
        if (! $siswa) {
            return null;
        }

        $bills = Tagihan::with(['jenisTagihan', 'tahun'])
            ->where('siswa_id', $siswa->id)
            ->belumLunas()
            ->orderBy('jatuh_tempo')
            ->orderBy('bulan_ke')
            ->get()
            ->map(fn (Tagihan $t) => [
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
            ])
            ->values();

        return [
            'id' => $siswa->id,
            'nis' => $siswa->nis,
            'nama' => $siswa->nama,
            'status' => $siswa->status,
            'kelas' => $siswa->kelasAktif()?->nama_kelas ?? '-',
            'jurusan' => $siswa->jurusan?->nama ?? '-',
            'saldo' => (int) ($siswa->saldoSiswa?->saldo ?? 0),
            'bills' => $bills,
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'siswa_id' => ['required', 'exists:siswa,id'],
            'metode' => ['required', 'in:TUNAI,TRANSFER,SALDO,CAMPURAN'],
            'alokasi' => ['required', 'array', 'min:1'],
            'alokasi.*.tagihan_id' => ['required', 'integer', 'exists:tagihan,id'],
            'alokasi.*.nominal' => ['required', 'integer', 'min:1'],
            'nominal_saldo' => ['nullable', 'integer', 'min:0'],
            'uang_diterima' => ['nullable', 'integer', 'min:0'],
            'simpan_kelebihan_ke_saldo' => ['boolean'],
            'rekening_id' => ['nullable', 'exists:rekening_sekolah,id'],
            'tanggal_transfer' => ['nullable', 'date'],
            'no_referensi' => ['nullable', 'string', 'max:100'],
            'bukti' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'catatan' => ['nullable', 'string', 'max:500'],
            'langsung_setujui' => ['boolean'],
        ]);

        if ($request->hasFile('bukti')) {
            $data['bukti_path'] = $request->file('bukti')->store('bukti', 'local');
        }

        try {
            $pembayaran = $this->pembayaranService->create($data, $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = "Pembayaran {$pembayaran->nomor_kuitansi} sebesar " . FormatHelper::rupiah($pembayaran->total) . ' berhasil dicatat.';
        if ($pembayaran->kembalian > 0) {
            $msg .= ' Kembalian: ' . FormatHelper::rupiah($pembayaran->kembalian) . '.';
        }

        return redirect()->route('pembayaran.create', ['siswa_id' => $pembayaran->siswa_id])
            ->with('success', $msg)
            ->with('kuitansi_id', $pembayaran->id);
    }

    public function approve(Request $request, Pembayaran $pembayaran): RedirectResponse
    {
        try {
            $this->pembayaranService->approveTransfer($pembayaran, $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Transfer {$pembayaran->nomor_kuitansi} disetujui dan tagihan telah diperbarui.");
    }

    public function reject(Request $request, Pembayaran $pembayaran): RedirectResponse
    {
        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:255'],
        ]);

        try {
            $this->pembayaranService->rejectTransfer($pembayaran, $data['alasan'], $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Transfer {$pembayaran->nomor_kuitansi} ditolak.");
    }

    public function void(Request $request, Pembayaran $pembayaran): RedirectResponse
    {
        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:255'],
        ]);

        try {
            $this->pembayaranService->voidPayment($pembayaran, $data['alasan'], $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Pembayaran {$pembayaran->nomor_kuitansi} berhasil di-void.");
    }

    public function refundSaldo(Request $request, Siswa $siswa): RedirectResponse
    {
        $data = $request->validate([
            'nominal' => ['required', 'integer', 'min:1'],
            'metode_refund' => ['required', 'in:TUNAI,TRANSFER'],
            'alasan' => ['required', 'string', 'max:255'],
            'bukti' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $buktiPath = $request->hasFile('bukti')
            ? $request->file('bukti')->store('refund', 'local')
            : null;

        try {
            $this->saldoService->refund(
                $siswa->id,
                (int) $data['nominal'],
                $data['metode_refund'],
                $data['alasan'],
                $buktiPath,
                $request->user()->id
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Refund saldo sebesar ' . FormatHelper::rupiah($data['nominal']) . ' berhasil dicatat.');
    }

    public function closeCash(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'total_tunai_fisik' => ['required', 'integer', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $closing = $this->pembayaranService->closeDailyCash(
            $data['tanggal'],
            (int) $data['total_tunai_fisik'],
            $data['catatan'] ?? null,
            $request->user()->id
        );

        return back()->with('success', 'Penutupan kas tanggal ' . FormatHelper::tanggal($closing->tanggal) . ' tersimpan (Selisih: ' . FormatHelper::rupiah($closing->selisih) . ').');
    }

    public function bukti(Request $request, Pembayaran $pembayaran)
    {
        $user = $request->user();
        if (! $user->hasPermissionTo('pembayaran.lihat') && ! $user->canAccessSiswa($pembayaran->siswa_id)) {
            abort(403);
        }

        if (! $pembayaran->bukti_path || ! Storage::disk('local')->exists($pembayaran->bukti_path)) {
            abort(404, 'File bukti transfer tidak ditemukan.');
        }

        return response()->file(Storage::disk('local')->path($pembayaran->bukti_path));
    }

    public function kuitansi(Request $request, Pembayaran $pembayaran)
    {
        $user = $request->user();
        if (! $user->hasPermissionTo('pembayaran.kuitansi') && ! $user->hasPermissionTo('pembayaran.lihat')) {
            abort(403);
        }
        if ($user->isPortalUser() && ! $user->canAccessSiswa($pembayaran->siswa_id)) {
            abort(403);
        }

        $paper = $request->string('paper')->toString() ?: null;
        $download = $request->boolean('download');
        $pdf = $this->kuitansiService->generatePdf($pembayaran, $paper, true);
        $filename = str_replace('/', '-', $pembayaran->nomor_kuitansi) . '.pdf';

        return $download ? $pdf->download($filename) : $pdf->stream($filename);
    }

    public function verifyPublic(string $token)
    {
        $pembayaran = Pembayaran::with(['siswa', 'alokasi.tagihan'])
            ->where('verification_token', $token)
            ->firstOrFail();

        return view('verifikasi-kuitansi', [
            'pembayaran' => $pembayaran,
            'sekolah' => SekolahProfil::first(),
        ]);
    }
}
