<?php

namespace App\Http\Controllers;

use App\Models\JenisTagihan;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\Pengaturan;
use App\Models\Tagihan;
use App\Models\TahunPelajaran;
use App\Services\Audit\AuditService;
use App\Services\Laporan\LaporanService;
use App\Services\Support\FormatHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TunggakanController extends Controller
{
    public function __construct(
        private LaporanService $laporan,
        private AuditService $audit
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tahunId = $request->integer('tahun_id') ?: null;
        $jurusanId = $request->integer('jurusan_id') ?: null;
        $kelasId = $request->integer('kelas_id') ?: null;
        $jenisId = $request->integer('jenis_tagihan_id') ?: null;
        $statusSiswa = $request->string('status_siswa')->toString();
        $aging = $request->string('aging')->toString();
        $search = trim($request->string('search')->toString());
        $accessibleIds = $user->accessibleSiswaIds();

        $query = Tagihan::with(['siswa.jurusan', 'jenisTagihan', 'kelasSnapshot', 'tahun'])
            ->menunggak()
            ->when($accessibleIds !== null, fn ($q) => $q->whereIn('siswa_id', $accessibleIds))
            ->when($tahunId, fn ($q) => $q->where('tahun_id', $tahunId))
            ->when($kelasId, fn ($q) => $q->where('kelas_snapshot_id', $kelasId))
            ->when($jenisId, fn ($q) => $q->where('jenis_tagihan_id', $jenisId))
            ->when($jurusanId, fn ($q) => $q->whereHas('siswa', fn ($sq) => $sq->where('jurusan_id', $jurusanId)))
            ->when($statusSiswa === 'ALUMNI', fn ($q) => $q->whereHas('siswa', fn ($sq) => $sq->whereIn('status', ['LULUS', 'PINDAH', 'KELUAR', 'TIDAK_AKTIF'])))
            ->when($statusSiswa !== '' && $statusSiswa !== 'ALUMNI', fn ($q) => $q->whereHas('siswa', fn ($sq) => $sq->where('status', $statusSiswa)))
            ->when($search !== '', fn ($q) => $q->whereHas('siswa', fn ($sq) => $sq->where('nama', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%")))
            ->orderBy('jatuh_tempo');

        $allForBuckets = (clone $query)->get();

        // Aging buckets (FR-TNG-01)
        $buckets = [
            '0_30' => ['label' => '0–30 Hari', 'count' => 0, 'total' => 0],
            '31_60' => ['label' => '31–60 Hari', 'count' => 0, 'total' => 0],
            '61_90' => ['label' => '61–90 Hari', 'count' => 0, 'total' => 0],
            'gt_90' => ['label' => '> 90 Hari', 'count' => 0, 'total' => 0],
        ];
        foreach ($allForBuckets as $b) {
            $d = $b->hari_terlambat;
            $key = $d <= 30 ? '0_30' : ($d <= 60 ? '31_60' : ($d <= 90 ? '61_90' : 'gt_90'));
            $buckets[$key]['count']++;
            $buckets[$key]['total'] += (int) $b->sisa;
        }

        if ($aging === '0_30') {
            $query->whereDate('jatuh_tempo', '>=', now()->subDays(30));
        } elseif ($aging === '31_60') {
            $query->whereBetween('jatuh_tempo', [now()->subDays(60)->toDateString(), now()->subDays(31)->toDateString()]);
        } elseif ($aging === '61_90') {
            $query->whereBetween('jatuh_tempo', [now()->subDays(90)->toDateString(), now()->subDays(61)->toDateString()]);
        } elseif ($aging === 'gt_90') {
            $query->whereDate('jatuh_tempo', '<', now()->subDays(90));
        }

        $limitKartuUjian = max(1, Pengaturan::getInt('kartu_ujian_tunggakan_bulan_flag', 3));

        // Count overdue SPP per student for kartu ujian flag (FR-TNG-04)
        $sppJenisIds = JenisTagihan::where('berulang', true)->orWhere('kode', 'SPP')->pluck('id')->all();
        $sppOverdueCounts = Tagihan::menunggak()
            ->when(! empty($sppJenisIds), fn ($q) => $q->whereIn('jenis_tagihan_id', $sppJenisIds))
            ->selectRaw('siswa_id, COUNT(*) as cnt')
            ->groupBy('siswa_id')
            ->pluck('cnt', 'siswa_id');

        $items = $query->paginate(25)->withQueryString()->through(function (Tagihan $t) use ($sppOverdueCounts, $limitKartuUjian) {
            $sppMenunggak = (int) ($sppOverdueCounts[$t->siswa_id] ?? 0);

            return [
                'id' => $t->id,
                'siswa_id' => $t->siswa_id,
                'siswa_nama' => $t->siswa?->nama ?? '-',
                'nis' => $t->siswa?->nis ?? '-',
                'status_siswa' => $t->siswa?->status ?? '-',
                'kelas' => $t->kelasSnapshot?->nama_kelas ?? '-',
                'komponen' => $t->jenisTagihan?->nama ?? '-',
                'tahun' => $t->tahun?->label ?? '-',
                'keterangan' => $t->keterangan,
                'jatuh_tempo' => FormatHelper::tanggal($t->jatuh_tempo),
                'hari_terlambat' => $t->hari_terlambat,
                'sisa' => (int) $t->sisa,
                'flag_kartu_ujian' => $sppMenunggak >= $limitKartuUjian,
                'spp_menunggak_count' => $sppMenunggak,
            ];
        });

        return Inertia::render('Tunggakan/Index', [
            'items' => $items,
            'buckets' => $buckets,
            'summary' => [
                'total_tunggakan' => (int) $allForBuckets->sum('sisa'),
                'total_item' => $allForBuckets->count(),
                'total_siswa' => $allForBuckets->pluck('siswa_id')->unique()->count(),
                'total_alumni' => $allForBuckets->filter(fn ($b) => in_array($b->siswa?->status, ['LULUS', 'PINDAH', 'KELUAR', 'TIDAK_AKTIF'], true))->sum('sisa'),
                'batas_flag_ujian' => $limitKartuUjian,
            ],
            'filters' => [
                'tahun_id' => $tahunId,
                'jurusan_id' => $jurusanId,
                'kelas_id' => $kelasId,
                'jenis_tagihan_id' => $jenisId,
                'status_siswa' => $statusSiswa,
                'aging' => $aging,
                'search' => $search,
            ],
            'tahunList' => TahunPelajaran::orderByDesc('id')->get(['id', 'label']),
            'jurusanList' => Jurusan::orderBy('nama')->get(['id', 'nama']),
            'kelasList' => Kelas::orderBy('nama_kelas')->get(['id', 'nama_kelas']),
            'jenisList' => JenisTagihan::orderBy('id')->get(['id', 'nama']),
        ]);
    }

    public function writeOff(Request $request, Tagihan $tagihan): RedirectResponse
    {
        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:255'],
        ]);

        if (! in_array($tagihan->status, ['BELUM_BAYAR', 'SEBAGIAN'], true)) {
            return back()->with('error', 'Tagihan tidak dalam status menunggak.');
        }

        $before = $tagihan->only(['status', 'sisa']);
        $tagihan->update([
            'status' => 'WRITE_OFF',
            'sisa' => 0,
            'write_off_alasan' => $data['alasan'],
            'write_off_oleh' => $request->user()->id,
            'write_off_disetujui_oleh' => $request->user()->id,
            'write_off_waktu' => now(),
        ]);

        $this->audit->log('TAGIHAN_WRITE_OFF', 'tagihan', $tagihan->id, $before, [
            'status' => 'WRITE_OFF',
            'alasan' => $data['alasan'],
        ]);

        return back()->with('success', 'Tunggakan berhasil dihapusbukukan (write-off) dengan jejak audit.');
    }

    public function export(Request $request)
    {
        $format = $request->string('format', 'excel')->toString();
        $report = $this->laporan->buildReport('tunggakan', $request->all());

        if ($format === 'pdf') {
            return $this->laporan->exportPdf($report)->download('laporan-tunggakan.pdf');
        }

        $path = $this->laporan->exportExcel($report);

        return response()->download($path, 'laporan-tunggakan.xlsx')->deleteFileAfterSend();
    }
}
