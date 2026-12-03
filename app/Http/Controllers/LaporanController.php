<?php

namespace App\Http\Controllers;

use App\Models\JenisTagihan;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\Semester;
use App\Models\TahunPelajaran;
use App\Models\User;
use App\Services\Laporan\LaporanService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LaporanController extends Controller
{
    public function __construct(private LaporanService $laporan) {}

    public function index(Request $request): Response
    {
        $tipe = $request->string('tipe', 'harian')->toString();
        $filters = [
            'tanggal' => $request->string('tanggal', now()->toDateString())->toString(),
            'bulan' => $request->string('bulan', now()->format('Y-m'))->toString(),
            'dari' => $request->string('dari', now()->startOfMonth()->toDateString())->toString(),
            'sampai' => $request->string('sampai', now()->toDateString())->toString(),
            'tahun_id' => $request->integer('tahun_id') ?: TahunPelajaran::aktif()?->id,
            'semester_id' => $request->integer('semester_id') ?: null,
            'jurusan_id' => $request->integer('jurusan_id') ?: null,
            'kelas_id' => $request->integer('kelas_id') ?: null,
            'jenis_tagihan_id' => $request->integer('jenis_tagihan_id') ?: null,
            'metode' => $request->string('metode')->toString() ?: null,
            'petugas_id' => $request->integer('petugas_id') ?: null,
            'status_siswa' => $request->string('status_siswa')->toString() ?: null,
        ];

        $report = $this->laporan->buildReport($tipe, $filters);

        return Inertia::render('Laporan/Index', [
            'tipe' => $tipe,
            'filters' => $filters,
            'report' => $report,
            'tahunList' => TahunPelajaran::orderByDesc('id')->get(['id', 'label']),
            'semesterList' => Semester::orderBy('id')->get(['id', 'nama']),
            'jurusanList' => Jurusan::orderBy('nama')->get(['id', 'nama']),
            'kelasList' => Kelas::orderBy('nama_kelas')->get(['id', 'nama_kelas']),
            'jenisList' => JenisTagihan::orderBy('id')->get(['id', 'nama']),
            'petugasList' => User::role(['admin', 'bendahara'])->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function export(Request $request)
    {
        $tipe = $request->string('tipe', 'harian')->toString();
        $format = $request->string('format', 'pdf')->toString();
        $report = $this->laporan->buildReport($tipe, $request->all());

        if ($format === 'excel') {
            $path = $this->laporan->exportExcel($report);

            return response()->download($path, "laporan-{$tipe}.xlsx")->deleteFileAfterSend();
        }

        return $this->laporan->exportPdf($report)->download("laporan-{$tipe}.pdf");
    }
}
