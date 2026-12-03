<?php

namespace App\Http\Controllers;

use App\Models\JenisTagihan;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\Tagihan;
use App\Models\TahunPelajaran;
use App\Services\Laporan\LaporanService;
use App\Services\Notifikasi\NotifikasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class KelasController extends Controller
{
    public function __construct(
        private LaporanService $laporan,
        private NotifikasiService $notifikasi
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $tahunId = $request->integer('tahun_id') ?: TahunPelajaran::aktif()?->id;
        $semesterId = $request->integer('semester_id') ?: Semester::aktif()?->id;
        $jurusanId = $request->integer('jurusan_id') ?: null;
        $tingkat = $request->string('tingkat')->toString() ?: null;

        $query = Kelas::with(['jurusan', 'tahun', 'semester'])
            ->when($tahunId, fn ($q) => $q->where('tahun_id', $tahunId))
            ->when($semesterId, fn ($q) => $q->where('semester_id', $semesterId))
            ->when($jurusanId, fn ($q) => $q->where('jurusan_id', $jurusanId))
            ->when($tingkat, fn ($q) => $q->where('tingkat', $tingkat))
            ->when($user->hasRole('wali_kelas') && $user->erapor_user_id, fn ($q) => $q->where('wali_user_id_erapor', $user->erapor_user_id))
            ->orderBy('tingkat')
            ->orderBy('nama_kelas');

        $kelasList = $query->get()->map(function (Kelas $k) use ($tahunId) {
            $siswaIds = $k->siswaKelas()->pluck('siswa_id');

            $billQ = Tagihan::aktif()
                ->whereIn('siswa_id', $siswaIds)
                ->when($tahunId, fn ($q) => $q->where('tahun_id', $tahunId));

            $agg = (clone $billQ)->selectRaw('
                COALESCE(SUM(nominal_tagihan), 0) as total_tagihan,
                COALESCE(SUM(terbayar), 0) as total_terbayar,
                COALESCE(SUM(sisa), 0) as total_kurang
            ')->first();

            $menunggakSiswa = (int) Tagihan::menunggak()
                ->whereIn('siswa_id', $siswaIds)
                ->when($tahunId, fn ($q) => $q->where('tahun_id', $tahunId))
                ->distinct('siswa_id')
                ->count('siswa_id');

            $totalTagihan = (int) ($agg->total_tagihan ?? 0);
            $totalTerbayar = (int) ($agg->total_terbayar ?? 0);
            $totalKurang = (int) ($agg->total_kurang ?? 0);

            return [
                'id' => $k->id,
                'nama_kelas' => $k->nama_kelas,
                'tingkat' => $k->tingkat,
                'tingkat_abjad' => $k->tingkat_abjad,
                'jurusan' => $k->jurusan?->nama ?? '-',
                'wali_nama' => $k->wali_nama ?? '-',
                'wali_kontak' => $k->wali_kontak,
                'jumlah_siswa' => $siswaIds->count(),
                'siswa_menunggak' => $menunggakSiswa,
                'total_tagihan' => $totalTagihan,
                'total_terbayar' => $totalTerbayar,
                'total_kurang' => $totalKurang,
                'persen_lunas' => $totalTagihan > 0 ? round(($totalTerbayar / $totalTagihan) * 100, 1) : 100,
            ];
        });

        return Inertia::render('Kelas/Index', [
            'kelasList' => $kelasList,
            'filters' => [
                'tahun_id' => $tahunId,
                'semester_id' => $semesterId,
                'jurusan_id' => $jurusanId,
                'tingkat' => $tingkat,
            ],
            'tahunList' => TahunPelajaran::orderByDesc('id')->get(['id', 'label', 'is_aktif']),
            'semesterList' => Semester::orderBy('id')->get(['id', 'nama', 'is_aktif']),
            'jurusanList' => Jurusan::orderBy('nama')->get(['id', 'kode', 'nama']),
        ]);
    }

    public function show(Request $request, Kelas $kelas): Response
    {
        $user = $request->user();
        if ($user->hasRole('wali_kelas') && $user->erapor_user_id && (int) $kelas->wali_user_id_erapor !== (int) $user->erapor_user_id) {
            abort(403, 'Anda hanya dapat melihat kelas yang Anda ampu.');
        }

        $tahunId = $request->integer('tahun_id') ?: $kelas->tahun_id;
        $kelas->load(['jurusan', 'tahun', 'semester']);

        $siswaIds = $kelas->siswaKelas()->pluck('siswa_id');
        $students = Siswa::with([
            'tagihan' => fn ($q) => $q->aktif()->when($tahunId, fn ($tq) => $tq->where('tahun_id', $tahunId))->with('jenisTagihan'),
        ])
            ->whereIn('id', $siswaIds)
            ->orderBy('nama')
            ->get();

        // Component summary across class (FR-KLS-03)
        $jenisList = JenisTagihan::orderBy('id')->get();
        $komponenBreakdown = $jenisList->map(function (JenisTagihan $j) use ($students) {
            $bills = $students->flatMap->tagihan->where('jenis_tagihan_id', $j->id);

            return [
                'kode' => $j->kode,
                'nama' => $j->nama,
                'total' => (int) $bills->sum('nominal_tagihan'),
                'terbayar' => (int) $bills->sum('terbayar'),
                'kurang' => (int) $bills->sum('sisa'),
            ];
        })->filter(fn ($r) => $r['total'] > 0 || $r['kurang'] > 0)->values();

        // Student rows + 12-month SPP Matrix (FR-KLS-04, FR-KLS-06) — supports multiple recurring SPP types
        $recurringJenisIds = $jenisList
            ->filter(fn (JenisTagihan $j) => $j->berulang || strtoupper($j->kode) === 'SPP')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $siswaRows = $students->map(function (Siswa $s) use ($recurringJenisIds) {
            $bills = $s->tagihan;
            $totalTagihan = (int) $bills->sum('nominal_tagihan');
            $totalTerbayar = (int) $bills->sum('terbayar');
            $totalKurang = (int) $bills->sum('sisa');
            $overdueBills = $bills->filter(fn (Tagihan $b) => $b->is_jatuh_tempo);

            // 12-month SPP matrix (bulan_ke 1..12)
            $sppMatrix = [];
            for ($m = 1; $m <= 12; $m++) {
                $monthBills = $bills->filter(
                    fn (Tagihan $b) => in_array((int) $b->jenis_tagihan_id, $recurringJenisIds, true) && (int) $b->bulan_ke === $m
                );
                if ($monthBills->isEmpty()) {
                    $sppMatrix[$m] = ['status' => 'KOSONG', 'label' => '-'];
                } else {
                    $totalMonthNom = (int) $monthBills->sum('nominal_tagihan');
                    $totalMonthSisa = (int) $monthBills->sum('sisa');
                    $totalMonthPaid = (int) $monthBills->sum('terbayar');
                    $hasOverdue = $monthBills->contains(fn (Tagihan $b) => $b->is_jatuh_tempo);
                    $allGratis = $monthBills->every(fn (Tagihan $b) => $b->status === 'GRATIS');

                    if ($allGratis) {
                        $statusTampil = 'GRATIS';
                    } elseif ($totalMonthSisa === 0) {
                        $statusTampil = 'LUNAS';
                    } elseif ($totalMonthPaid > 0) {
                        $statusTampil = 'SEBAGIAN';
                    } elseif ($hasOverdue) {
                        $statusTampil = 'MENUNGGAK';
                    } else {
                        $statusTampil = 'BELUM_JATUH_TEMPO';
                    }

                    $sppMatrix[$m] = [
                        'id' => $monthBills->first()->id,
                        'status' => $statusTampil,
                        'nominal' => $totalMonthNom,
                        'sisa' => $totalMonthSisa,
                    ];
                }
            }

            return [
                'id' => $s->id,
                'nis' => $s->nis,
                'nama' => $s->nama,
                'status_siswa' => $s->status,
                'total_tagihan' => $totalTagihan,
                'total_terbayar' => $totalTerbayar,
                'total_kurang' => $totalKurang,
                'jumlah_menunggak' => $overdueBills->count(),
                'status_bayar' => $totalKurang === 0 ? 'LUNAS' : ($overdueBills->isNotEmpty() ? 'MENUNGGAK' : 'BELUM_LUNAS'),
                'spp_matrix' => $sppMatrix,
                'rincian_kurang' => $bills->where('sisa', '>', 0)->map(fn (Tagihan $b) => [
                    'id' => $b->id,
                    'komponen' => $b->jenisTagihan?->nama ?? '-',
                    'keterangan' => $b->keterangan,
                    'nominal' => (int) $b->nominal_tagihan,
                    'terbayar' => (int) $b->terbayar,
                    'sisa' => (int) $b->sisa,
                    'jatuh_tempo' => $b->jatuh_tempo?->format('d M Y'),
                    'hari_terlambat' => $b->hari_terlambat,
                ])->values(),
            ];
        })->values();

        // Acceptance Criterion #7: Class total kurang MUST match exact sum of students' kurang
        $sumTagihan = (int) $siswaRows->sum('total_tagihan');
        $sumTerbayar = (int) $siswaRows->sum('total_terbayar');
        $sumKurang = (int) $siswaRows->sum('total_kurang');

        return Inertia::render('Kelas/Show', [
            'kelas' => [
                'id' => $kelas->id,
                'nama_kelas' => $kelas->nama_kelas,
                'tingkat' => $kelas->tingkat_abjad ?: $kelas->tingkat,
                'jurusan' => $kelas->jurusan?->nama ?? '-',
                'tahun' => $kelas->tahun?->label ?? '-',
                'semester' => $kelas->semester?->nama ?? '-',
                'wali_nama' => $kelas->wali_nama ?? '-',
                'wali_kontak' => $kelas->wali_kontak,
                'total_tagihan' => $sumTagihan,
                'total_terbayar' => $sumTerbayar,
                'total_kurang' => $sumKurang,
                'persen_lunas' => $sumTagihan > 0 ? round(($sumTerbayar / $sumTagihan) * 100, 1) : 100,
                'jumlah_siswa' => $siswaRows->count(),
            ],
            'komponenBreakdown' => $komponenBreakdown,
            'siswaRows' => $siswaRows,
            'bulanHeaders' => Tagihan::BULAN_MAP,
        ]);
    }

    public function export(Request $request, Kelas $kelas)
    {
        $format = $request->string('format', 'excel')->toString();
        $report = $this->laporan->buildReport('tunggakan', [
            'tahun_id' => $kelas->tahun_id,
            'kelas_id' => $kelas->id,
        ]);
        $report['judul'] = 'Daftar Kekurangan Pembayaran — ' . $kelas->nama_kelas;

        if ($format === 'pdf') {
            return $this->laporan->exportPdf($report)->download('tunggakan-' . str_replace(' ', '-', strtolower($kelas->nama_kelas)) . '.pdf');
        }

        $path = $this->laporan->exportExcel($report);

        return response()->download($path, 'tunggakan-' . str_replace(' ', '-', strtolower($kelas->nama_kelas)) . '.xlsx')->deleteFileAfterSend();
    }

    public function sendBulkReminder(Request $request, Kelas $kelas): RedirectResponse
    {
        $data = $request->validate([
            'template' => ['nullable', 'string', 'max:1000'],
            'kanal' => ['in:IN_APP,WHATSAPP,BOTH'],
        ]);

        $siswaIds = $kelas->siswaKelas()->pluck('siswa_id')->all();
        $template = $data['template'] ?: 'Yth. Orang Tua/Wali {nama_siswa} ({kelas}), terdapat tunggakan pembayaran ({tagihan}) sebesar {nominal}. Mohon dapat segera diselesaikan. Info: {link}';

        $sent = $this->notifikasi->sendBulkArrearsReminder($siswaIds, $template, $data['kanal'] ?? 'BOTH');

        return back()->with('success', "Pengingat tunggakan telah diproses untuk {$sent} siswa menunggak di kelas {$kelas->nama_kelas}.");
    }
}
