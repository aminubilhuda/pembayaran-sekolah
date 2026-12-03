<?php

namespace App\Services\Laporan;

use App\Models\JenisTagihan;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\Pembayaran;
use App\Models\PembayaranAlokasi;
use App\Models\RekeningSekolah;
use App\Models\SekolahProfil;
use App\Models\Semester;
use App\Models\Tagihan;
use App\Models\TahunPelajaran;
use App\Services\Support\FormatHelper;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class LaporanService
{
    /**
     * Unified report query engine covering FR-LAP-01..13.
     */
    public function buildReport(string $tipe, array $filters = []): array
    {
        $tahunId = ! empty($filters['tahun_id']) ? (int) $filters['tahun_id'] : TahunPelajaran::aktif()?->id;
        $semesterId = ! empty($filters['semester_id']) ? (int) $filters['semester_id'] : null;
        $kelasId = ! empty($filters['kelas_id']) ? (int) $filters['kelas_id'] : null;
        $jurusanId = ! empty($filters['jurusan_id']) ? (int) $filters['jurusan_id'] : null;
        $jenisId = ! empty($filters['jenis_tagihan_id']) ? (int) $filters['jenis_tagihan_id'] : null;
        $metode = ! empty($filters['metode']) ? strtoupper($filters['metode']) : null;
        $petugasId = ! empty($filters['petugas_id']) ? (int) $filters['petugas_id'] : null;
        $statusSiswa = ! empty($filters['status_siswa']) ? strtoupper($filters['status_siswa']) : null;

        return match ($tipe) {
            'harian' => $this->laporanPenerimaanPeriode('Laporan Penerimaan Harian', $this->resolveDayRange($filters['tanggal'] ?? now()->toDateString()), $metode, $jenisId, $petugasId),
            'mingguan' => $this->laporanPenerimaanPeriode('Laporan Penerimaan Mingguan', $this->resolveWeekRange($filters['tanggal'] ?? now()->toDateString()), $metode, $jenisId, $petugasId),
            'bulanan' => $this->laporanPenerimaanPeriode('Laporan Penerimaan Bulanan', $this->resolveMonthRange($filters['bulan'] ?? now()->format('Y-m')), $metode, $jenisId, $petugasId),
            'per_kelas' => $this->laporanPerKelas($tahunId, $semesterId, $jurusanId, $kelasId),
            'per_jurusan' => $this->laporanPerJurusan($tahunId, $semesterId),
            'per_tahun' => $this->laporanPerTahun($tahunId),
            'per_semester' => $this->laporanPerSemester($tahunId, $semesterId),
            'tunggakan' => $this->laporanTunggakan($tahunId, $semesterId, $jurusanId, $kelasId, $jenisId, $statusSiswa),
            'komponen' => $this->laporanPerKomponen($tahunId, $semesterId),
            'metode' => $this->laporanPerMetode($filters['dari'] ?? now()->startOfMonth()->toDateString(), $filters['sampai'] ?? now()->toDateString()),
            'gratis_potongan' => $this->laporanGratisPotongan($tahunId, $jurusanId, $kelasId),
            'piutang' => $this->laporanPiutang($tahunId, $semesterId),
            default => $this->laporanPenerimaanPeriode('Laporan Penerimaan Harian', $this->resolveDayRange(now()->toDateString()), $metode, $jenisId, $petugasId),
        };
    }

    private function resolveDayRange(string $tanggal): array
    {
        $d = Carbon::parse($tanggal);

        return [$d->copy()->startOfDay(), $d->copy()->endOfDay(), FormatHelper::tanggal($d, true)];
    }

    private function resolveWeekRange(string $tanggal): array
    {
        $d = Carbon::parse($tanggal);
        $start = $d->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $end = $d->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay();

        return [$start, $end, FormatHelper::tanggal($start) . ' s.d. ' . FormatHelper::tanggal($end)];
    }

    private function resolveMonthRange(string $ym): array
    {
        $start = Carbon::parse($ym . '-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return [$start, $end, $start->translatedFormat('F Y')];
    }

    private function laporanPenerimaanPeriode(string $judul, array $range, ?string $metode, ?int $jenisId, ?int $petugasId): array
    {
        [$start, $end, $periodeLabel] = $range;

        $q = Pembayaran::with(['siswa', 'alokasi.tagihan.jenisTagihan', 'rekening', 'penginput'])
            ->where('status', 'DISETUJUI')
            ->whereBetween('tanggal', [$start, $end])
            ->orderByDesc('tanggal');

        if ($metode) {
            $q->where('metode', $metode);
        }
        if ($petugasId) {
            $q->where('diinput_oleh', $petugasId);
        }
        if ($jenisId) {
            $q->whereHas('alokasi.tagihan', fn ($tq) => $tq->where('jenis_tagihan_id', $jenisId));
        }

        $items = $q->get();

        $rows = $items->map(function (Pembayaran $p) {
            $rincian = $p->alokasi->map(fn ($a) => $a->tagihan?->keterangan)->filter()->implode(', ');

            return [
                'tanggal' => FormatHelper::tanggal($p->tanggal) . ' ' . $p->tanggal->format('H:i'),
                'nomor_kuitansi' => $p->nomor_kuitansi,
                'siswa' => $p->siswa?->nama . ' (' . ($p->siswa?->nis ?? '-') . ')',
                'rincian' => $rincian ?: '-',
                'metode' => $p->metode,
                'petugas' => $p->penginput?->name ?? '-',
                'nominal' => (int) $p->total,
            ];
        })->values()->all();

        $totalDiterima = (int) $items->sum('total');
        $totalTagihanTerkait = (int) $items->sum('total_dialokasikan');

        return [
            'judul' => $judul,
            'periode' => $periodeLabel,
            'summary' => [
                'total_tagihan' => $totalTagihanTerkait,
                'total_diterima' => $totalDiterima,
                'total_kurang' => 0,
                'jumlah_transaksi' => $items->count(),
                'tunai' => (int) $items->sum('nominal_tunai'),
                'transfer' => (int) $items->sum('nominal_transfer'),
                'saldo' => (int) $items->sum('nominal_saldo'),
            ],
            'columns' => ['Tanggal', 'No. Kuitansi', 'Siswa', 'Rincian Pembayaran', 'Metode', 'Petugas', 'Total'],
            'keys' => ['tanggal', 'nomor_kuitansi', 'siswa', 'rincian', 'metode', 'petugas', 'nominal'],
            'money_keys' => ['nominal'],
            'rows' => $rows,
        ];
    }

    private function laporanPerKelas(?int $tahunId, ?int $semesterId, ?int $jurusanId, ?int $kelasId): array
    {
        $q = Kelas::with(['jurusan', 'tahun', 'semester'])->orderBy('tingkat')->orderBy('nama_kelas');
        if ($tahunId) {
            $q->where('tahun_id', $tahunId);
        }
        if ($semesterId) {
            $q->where('semester_id', $semesterId);
        }
        if ($jurusanId) {
            $q->where('jurusan_id', $jurusanId);
        }
        if ($kelasId) {
            $q->where('id', $kelasId);
        }

        $kelasList = $q->get();
        $rows = [];
        $sumTagihan = 0;
        $sumTerbayar = 0;
        $sumKurang = 0;

        foreach ($kelasList as $k) {
            $siswaIds = $k->siswaKelas()->pluck('siswa_id');
            $billQuery = Tagihan::aktif()->whereIn('siswa_id', $siswaIds);
            if ($tahunId) {
                $billQuery->where('tahun_id', $tahunId);
            }
            if ($semesterId) {
                $billQuery->where('semester_id', $semesterId);
            }

            $agg = $billQuery->selectRaw('COALESCE(SUM(nominal_tagihan),0) as t, COALESCE(SUM(terbayar),0) as b, COALESCE(SUM(sisa),0) as s')->first();
            $t = (int) ($agg->t ?? 0);
            $b = (int) ($agg->b ?? 0);
            $s = (int) ($agg->s ?? 0);
            $pct = $t > 0 ? round(($b / $t) * 100, 1) : 100;

            $sumTagihan += $t;
            $sumTerbayar += $b;
            $sumKurang += $s;

            $rows[] = [
                'kelas' => $k->nama_kelas,
                'jurusan' => $k->jurusan?->nama ?? '-',
                'wali' => $k->wali_nama ?? '-',
                'jumlah_siswa' => $siswaIds->count(),
                'total_tagihan' => $t,
                'total_terbayar' => $b,
                'total_kurang' => $s,
                'persen_lunas' => $pct . '%',
            ];
        }

        $txCount = Pembayaran::where('status', 'DISETUJUI')->count();

        return [
            'judul' => 'Laporan Keuangan per Kelas',
            'periode' => TahunPelajaran::find($tahunId)?->label ?? 'Semua Tahun',
            'summary' => [
                'total_tagihan' => $sumTagihan,
                'total_diterima' => $sumTerbayar,
                'total_kurang' => $sumKurang,
                'jumlah_transaksi' => $txCount,
            ],
            'columns' => ['Kelas', 'Jurusan', 'Wali Kelas', 'Siswa', 'Total Tagihan', 'Terbayar', 'Kurang', 'Lunas'],
            'keys' => ['kelas', 'jurusan', 'wali', 'jumlah_siswa', 'total_tagihan', 'total_terbayar', 'total_kurang', 'persen_lunas'],
            'money_keys' => ['total_tagihan', 'total_terbayar', 'total_kurang'],
            'rows' => $rows,
        ];
    }

    private function laporanPerJurusan(?int $tahunId, ?int $semesterId): array
    {
        $jurusanList = Jurusan::orderBy('nama')->get();
        $rows = [];
        $sumTagihan = 0;
        $sumTerbayar = 0;
        $sumKurang = 0;

        foreach ($jurusanList as $j) {
            $siswaIds = $j->siswa()->pluck('id');
            $q = Tagihan::aktif()->whereIn('siswa_id', $siswaIds);
            if ($tahunId) {
                $q->where('tahun_id', $tahunId);
            }
            if ($semesterId) {
                $q->where('semester_id', $semesterId);
            }
            $agg = $q->selectRaw('COALESCE(SUM(nominal_tagihan),0) as t, COALESCE(SUM(terbayar),0) as b, COALESCE(SUM(sisa),0) as s')->first();
            $t = (int) ($agg->t ?? 0);
            $b = (int) ($agg->b ?? 0);
            $s = (int) ($agg->s ?? 0);
            $sumTagihan += $t;
            $sumTerbayar += $b;
            $sumKurang += $s;

            $rows[] = [
                'jurusan' => $j->nama,
                'jumlah_siswa' => $siswaIds->count(),
                'total_tagihan' => $t,
                'total_terbayar' => $b,
                'total_kurang' => $s,
                'persen' => ($t > 0 ? round(($b / $t) * 100, 1) : 100) . '%',
            ];
        }

        return [
            'judul' => 'Laporan Keuangan per Jurusan',
            'periode' => TahunPelajaran::find($tahunId)?->label ?? 'Semua Tahun',
            'summary' => [
                'total_tagihan' => $sumTagihan,
                'total_diterima' => $sumTerbayar,
                'total_kurang' => $sumKurang,
                'jumlah_transaksi' => Pembayaran::where('status', 'DISETUJUI')->count(),
            ],
            'columns' => ['Jurusan', 'Jumlah Siswa', 'Total Tagihan', 'Terbayar', 'Kurang', 'Persentase'],
            'keys' => ['jurusan', 'jumlah_siswa', 'total_tagihan', 'total_terbayar', 'total_kurang', 'persen'],
            'money_keys' => ['total_tagihan', 'total_terbayar', 'total_kurang'],
            'rows' => $rows,
        ];
    }

    private function laporanPerTahun(?int $tahunId): array
    {
        $tahunList = $tahunId ? TahunPelajaran::where('id', $tahunId)->get() : TahunPelajaran::orderByDesc('id')->get();
        $rows = [];
        $sumT = 0;
        $sumB = 0;
        $sumS = 0;

        foreach ($tahunList as $tp) {
            $agg = Tagihan::aktif()->where('tahun_id', $tp->id)
                ->selectRaw('COALESCE(SUM(nominal_tagihan),0) as t, COALESCE(SUM(terbayar),0) as b, COALESCE(SUM(sisa),0) as s, COUNT(*) as cnt')
                ->first();
            $t = (int) ($agg->t ?? 0);
            $b = (int) ($agg->b ?? 0);
            $s = (int) ($agg->s ?? 0);
            $sumT += $t;
            $sumB += $b;
            $sumS += $s;

            $rows[] = [
                'tahun' => $tp->label,
                'status' => $tp->is_ditutup ? 'Ditutup' : ($tp->is_aktif ? 'Aktif' : 'Arsip'),
                'jumlah_tagihan' => (int) ($agg->cnt ?? 0),
                'total_tagihan' => $t,
                'total_terbayar' => $b,
                'total_kurang' => $s,
            ];
        }

        return [
            'judul' => 'Laporan per Tahun Pelajaran',
            'periode' => $tahunId ? (TahunPelajaran::find($tahunId)?->label ?? '-') : 'Seluruh Tahun Pelajaran',
            'summary' => [
                'total_tagihan' => $sumT,
                'total_diterima' => $sumB,
                'total_kurang' => $sumS,
                'jumlah_transaksi' => Pembayaran::where('status', 'DISETUJUI')->count(),
            ],
            'columns' => ['Tahun Pelajaran', 'Status', 'Jml Tagihan', 'Total Tagihan', 'Terbayar', 'Kurang'],
            'keys' => ['tahun', 'status', 'jumlah_tagihan', 'total_tagihan', 'total_terbayar', 'total_kurang'],
            'money_keys' => ['total_tagihan', 'total_terbayar', 'total_kurang'],
            'rows' => $rows,
        ];
    }

    private function laporanPerSemester(?int $tahunId, ?int $semesterId): array
    {
        $semesters = $semesterId ? Semester::where('id', $semesterId)->get() : Semester::orderBy('id')->get();
        $rows = [];
        $sumT = 0;
        $sumB = 0;
        $sumS = 0;

        foreach ($semesters as $sem) {
            $q = Tagihan::aktif()->where('semester_id', $sem->id);
            if ($tahunId) {
                $q->where('tahun_id', $tahunId);
            }
            $agg = $q->selectRaw('COALESCE(SUM(nominal_tagihan),0) as t, COALESCE(SUM(terbayar),0) as b, COALESCE(SUM(sisa),0) as s, COUNT(*) as cnt')->first();
            $t = (int) ($agg->t ?? 0);
            $b = (int) ($agg->b ?? 0);
            $s = (int) ($agg->s ?? 0);
            $sumT += $t;
            $sumB += $b;
            $sumS += $s;

            $rows[] = [
                'semester' => 'Semester ' . $sem->nama,
                'jumlah_tagihan' => (int) ($agg->cnt ?? 0),
                'total_tagihan' => $t,
                'total_terbayar' => $b,
                'total_kurang' => $s,
            ];
        }

        return [
            'judul' => 'Laporan per Semester',
            'periode' => TahunPelajaran::find($tahunId)?->label ?? 'Semua Tahun',
            'summary' => [
                'total_tagihan' => $sumT,
                'total_diterima' => $sumB,
                'total_kurang' => $sumS,
                'jumlah_transaksi' => Pembayaran::where('status', 'DISETUJUI')->count(),
            ],
            'columns' => ['Semester', 'Jumlah Tagihan', 'Total Tagihan', 'Terbayar', 'Kurang'],
            'keys' => ['semester', 'jumlah_tagihan', 'total_tagihan', 'total_terbayar', 'total_kurang'],
            'money_keys' => ['total_tagihan', 'total_terbayar', 'total_kurang'],
            'rows' => $rows,
        ];
    }

    private function laporanTunggakan(?int $tahunId, ?int $semesterId, ?int $jurusanId, ?int $kelasId, ?int $jenisId, ?string $statusSiswa): array
    {
        $q = Tagihan::with(['siswa.jurusan', 'jenisTagihan', 'kelasSnapshot'])
            ->menunggak()
            ->orderBy('jatuh_tempo');

        if ($tahunId) {
            $q->where('tahun_id', $tahunId);
        }
        if ($semesterId) {
            $q->where('semester_id', $semesterId);
        }
        if ($jenisId) {
            $q->where('jenis_tagihan_id', $jenisId);
        }
        if ($kelasId) {
            $q->where('kelas_snapshot_id', $kelasId);
        }
        if ($jurusanId) {
            $q->whereHas('siswa', fn ($sq) => $sq->where('jurusan_id', $jurusanId));
        }
        if ($statusSiswa === 'ALUMNI') {
            $q->whereHas('siswa', fn ($sq) => $sq->whereIn('status', ['LULUS', 'PINDAH', 'KELUAR', 'TIDAK_AKTIF']));
        } elseif ($statusSiswa) {
            $q->whereHas('siswa', fn ($sq) => $sq->where('status', $statusSiswa));
        }

        $bills = $q->get();
        $rows = $bills->map(function (Tagihan $b) {
            $days = $b->hari_terlambat;
            $bucket = $days <= 30 ? '0–30 hari' : ($days <= 60 ? '31–60 hari' : ($days <= 90 ? '61–90 hari' : '>90 hari'));

            return [
                'siswa' => $b->siswa?->nama ?? '-',
                'nis' => $b->siswa?->nis ?? '-',
                'status_siswa' => $b->siswa?->status ?? '-',
                'kelas' => $b->kelasSnapshot?->nama_kelas ?? '-',
                'tagihan' => $b->keterangan,
                'jatuh_tempo' => FormatHelper::tanggal($b->jatuh_tempo),
                'umur' => $days . ' hari (' . $bucket . ')',
                'sisa' => (int) $b->sisa,
            ];
        })->values()->all();

        return [
            'judul' => $statusSiswa === 'ALUMNI' ? 'Laporan Tunggakan Siswa Lulus / Alumni' : 'Laporan Tunggakan Siswa',
            'periode' => 'Per ' . FormatHelper::tanggal(now(), true),
            'summary' => [
                'total_tagihan' => (int) $bills->sum('nominal_tagihan'),
                'total_diterima' => (int) $bills->sum('terbayar'),
                'total_kurang' => (int) $bills->sum('sisa'),
                'jumlah_transaksi' => $bills->count(),
            ],
            'columns' => ['Nama Siswa', 'NIS', 'Status', 'Kelas', 'Tagihan', 'Jatuh Tempo', 'Umur Tunggakan', 'Sisa Tunggakan'],
            'keys' => ['siswa', 'nis', 'status_siswa', 'kelas', 'tagihan', 'jatuh_tempo', 'umur', 'sisa'],
            'money_keys' => ['sisa'],
            'rows' => $rows,
        ];
    }

    private function laporanPerKomponen(?int $tahunId, ?int $semesterId): array
    {
        $components = JenisTagihan::orderBy('id')->get();
        $rows = [];
        $sumT = 0;
        $sumB = 0;
        $sumS = 0;

        foreach ($components as $c) {
            $q = Tagihan::aktif()->where('jenis_tagihan_id', $c->id);
            if ($tahunId) {
                $q->where('tahun_id', $tahunId);
            }
            if ($semesterId) {
                $q->where('semester_id', $semesterId);
            }
            $agg = $q->selectRaw('COALESCE(SUM(nominal_tagihan),0) as t, COALESCE(SUM(terbayar),0) as b, COALESCE(SUM(sisa),0) as s, COUNT(*) as cnt')->first();
            $t = (int) ($agg->t ?? 0);
            $b = (int) ($agg->b ?? 0);
            $s = (int) ($agg->s ?? 0);
            $sumT += $t;
            $sumB += $b;
            $sumS += $s;

            $rows[] = [
                'kode' => $c->kode,
                'komponen' => $c->nama,
                'jumlah_tagihan' => (int) ($agg->cnt ?? 0),
                'total_tagihan' => $t,
                'total_terbayar' => $b,
                'total_kurang' => $s,
            ];
        }

        return [
            'judul' => 'Rekapitulasi per Komponen Biaya',
            'periode' => TahunPelajaran::find($tahunId)?->label ?? 'Semua Tahun',
            'summary' => [
                'total_tagihan' => $sumT,
                'total_diterima' => $sumB,
                'total_kurang' => $sumS,
                'jumlah_transaksi' => PembayaranAlokasi::count(),
            ],
            'columns' => ['Kode', 'Komponen Biaya', 'Jml Tagihan', 'Total Tagihan', 'Terbayar', 'Kurang'],
            'keys' => ['kode', 'komponen', 'jumlah_tagihan', 'total_tagihan', 'total_terbayar', 'total_kurang'],
            'money_keys' => ['total_tagihan', 'total_terbayar', 'total_kurang'],
            'rows' => $rows,
        ];
    }

    private function laporanPerMetode(string $dari, string $sampai): array
    {
        $start = Carbon::parse($dari)->startOfDay();
        $end = Carbon::parse($sampai)->endOfDay();

        $payments = Pembayaran::with('rekening')
            ->where('status', 'DISETUJUI')
            ->whereBetween('tanggal', [$start, $end])
            ->get();

        $rows = [];
        $rows[] = [
            'kanal' => 'Tunai (Kas Bendahara)',
            'rekening' => '-',
            'transaksi' => $payments->where('nominal_tunai', '>', 0)->count(),
            'total' => (int) $payments->sum('nominal_tunai'),
        ];

        $rekenings = RekeningSekolah::withTrashed()->get();
        foreach ($rekenings as $rek) {
            $sub = $payments->where('rekening_id', $rek->id);
            if ($sub->isEmpty()) {
                continue;
            }
            $rows[] = [
                'kanal' => 'Transfer Bank (' . $rek->bank . ')',
                'rekening' => $rek->no_rekening . ' a.n. ' . $rek->atas_nama,
                'transaksi' => $sub->count(),
                'total' => (int) $sub->sum('nominal_transfer'),
            ];
        }

        $rows[] = [
            'kanal' => 'Pemakaian Saldo Siswa',
            'rekening' => 'Buku Besar Saldo',
            'transaksi' => $payments->where('nominal_saldo', '>', 0)->count(),
            'total' => (int) $payments->sum('nominal_saldo'),
        ];

        $totalDiterima = (int) $payments->sum('total');

        return [
            'judul' => 'Rekapitulasi per Metode & Rekening',
            'periode' => FormatHelper::tanggal($start) . ' s.d. ' . FormatHelper::tanggal($end),
            'summary' => [
                'total_tagihan' => (int) $payments->sum('total_dialokasikan'),
                'total_diterima' => $totalDiterima,
                'total_kurang' => 0,
                'jumlah_transaksi' => $payments->count(),
            ],
            'columns' => ['Metode / Kanal', 'Rekening Tujuan', 'Jumlah Transaksi', 'Total Nominal'],
            'keys' => ['kanal', 'rekening', 'transaksi', 'total'],
            'money_keys' => ['total'],
            'rows' => $rows,
        ];
    }

    private function laporanGratisPotongan(?int $tahunId, ?int $jurusanId, ?int $kelasId): array
    {
        $q = Tagihan::with(['siswa', 'jenisTagihan', 'kelasSnapshot', 'pemberiPotongan'])
            ->where(fn ($w) => $w->where('is_gratis', true)->orWhere('potongan', '>', 0))
            ->orderByDesc('potongan_waktu');

        if ($tahunId) {
            $q->where('tahun_id', $tahunId);
        }
        if ($kelasId) {
            $q->where('kelas_snapshot_id', $kelasId);
        }
        if ($jurusanId) {
            $q->whereHas('siswa', fn ($sq) => $sq->where('jurusan_id', $jurusanId));
        }

        $bills = $q->get();
        $rows = $bills->map(fn (Tagihan $b) => [
            'siswa' => $b->siswa?->nama . ' (' . ($b->siswa?->nis ?? '-') . ')',
            'kelas' => $b->kelasSnapshot?->nama_kelas ?? '-',
            'tagihan' => $b->keterangan,
            'jenis' => $b->is_gratis ? 'GRATIS' : 'POTONGAN',
            'nominal_awal' => (int) $b->nominal_awal,
            'potongan' => (int) ($b->is_gratis ? $b->nominal_awal : $b->potongan),
            'harus_bayar' => (int) $b->nominal_tagihan,
            'alasan' => $b->alasan_potongan ?: '-',
            'penginput' => $b->pemberiPotongan?->name ?? '-',
        ])->values()->all();

        $totalPotongan = (int) $bills->sum(fn ($b) => $b->is_gratis ? $b->nominal_awal : $b->potongan);

        return [
            'judul' => 'Laporan Tagihan Gratis & Potongan',
            'periode' => TahunPelajaran::find($tahunId)?->label ?? 'Semua Tahun',
            'summary' => [
                'total_tagihan' => (int) $bills->sum('nominal_awal'),
                'total_diterima' => $totalPotongan, // total nilai keringanan yang diberikan
                'total_kurang' => (int) $bills->sum('sisa'),
                'jumlah_transaksi' => $bills->count(),
            ],
            'columns' => ['Siswa', 'Kelas', 'Tagihan', 'Tipe', 'Nominal Asli', 'Nilai Gratis/Potongan', 'Harus Bayar', 'Alasan', 'Penginput'],
            'keys' => ['siswa', 'kelas', 'tagihan', 'jenis', 'nominal_awal', 'potongan', 'harus_bayar', 'alasan', 'penginput'],
            'money_keys' => ['nominal_awal', 'potongan', 'harus_bayar'],
            'rows' => $rows,
        ];
    }

    private function laporanPiutang(?int $tahunId, ?int $semesterId): array
    {
        $q = Tagihan::with(['siswa', 'kelasSnapshot', 'jenisTagihan'])
            ->belumLunas()
            ->orderBy('jatuh_tempo');
        if ($tahunId) {
            $q->where('tahun_id', $tahunId);
        }
        if ($semesterId) {
            $q->where('semester_id', $semesterId);
        }

        $bills = $q->get();
        $rows = $bills->map(fn (Tagihan $b) => [
            'siswa' => $b->siswa?->nama ?? '-',
            'kelas' => $b->kelasSnapshot?->nama_kelas ?? '-',
            'tagihan' => $b->keterangan,
            'jatuh_tempo' => FormatHelper::tanggal($b->jatuh_tempo),
            'status' => $b->status_tampil,
            'nominal_tagihan' => (int) $b->nominal_tagihan,
            'terbayar' => (int) $b->terbayar,
            'piutang' => (int) $b->sisa,
        ])->values()->all();

        return [
            'judul' => 'Laporan Piutang Sekolah (Total Tagihan − Terbayar)',
            'periode' => TahunPelajaran::find($tahunId)?->label ?? 'Semua Tahun',
            'summary' => [
                'total_tagihan' => (int) $bills->sum('nominal_tagihan'),
                'total_diterima' => (int) $bills->sum('terbayar'),
                'total_kurang' => (int) $bills->sum('sisa'),
                'jumlah_transaksi' => $bills->count(),
            ],
            'columns' => ['Siswa', 'Kelas', 'Tagihan', 'Jatuh Tempo', 'Status', 'Tagihan', 'Terbayar', 'Sisa Piutang'],
            'keys' => ['siswa', 'kelas', 'tagihan', 'jatuh_tempo', 'status', 'nominal_tagihan', 'terbayar', 'piutang'],
            'money_keys' => ['nominal_tagihan', 'terbayar', 'piutang'],
            'rows' => $rows,
        ];
    }

    public function exportPdf(array $report)
    {
        $sekolah = SekolahProfil::first();
        $pdf = Pdf::loadView('pdf.laporan', [
            'report' => $report,
            'sekolah' => $sekolah,
            'dicetakPada' => FormatHelper::tanggal(now(), true) . ' ' . now()->format('H:i') . ' WIB',
        ]);
        $pdf->setPaper('a4', count($report['columns']) > 6 ? 'landscape' : 'portrait');

        return $pdf;
    }

    public function exportExcel(array $report): string
    {
        $sekolah = SekolahProfil::first();
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Laporan');

        $colCount = max(1, count($report['columns']));
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colCount);

        $sheet->setCellValue('A1', $sekolah?->nama_sekolah ?? 'SMK ABDI NEGARA TUBAN');
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $sheet->setCellValue('A2', $report['judul'] . ' — ' . $report['periode']);
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(11);

        $sheet->setCellValue('A3', sprintf(
            'Total Tagihan: %s | Total Diterima: %s | Total Kurang: %s | Jumlah Item/Transaksi: %d',
            FormatHelper::rupiah($report['summary']['total_tagihan'] ?? 0),
            FormatHelper::rupiah($report['summary']['total_diterima'] ?? 0),
            FormatHelper::rupiah($report['summary']['total_kurang'] ?? 0),
            $report['summary']['jumlah_transaksi'] ?? 0
        ));
        $sheet->mergeCells("A3:{$lastCol}3");

        // Header row at row 5
        foreach ($report['columns'] as $idx => $colLabel) {
            $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1) . '5';
            $sheet->setCellValue($cell, $colLabel);
        }
        $sheet->getStyle("A5:{$lastCol}5")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $moneyKeys = $report['money_keys'] ?? [];
        $rowNum = 6;
        foreach ($report['rows'] as $row) {
            foreach ($report['keys'] as $idx => $key) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
                $val = $row[$key] ?? '';
                $sheet->setCellValue($colLetter . $rowNum, $val);
                if (in_array($key, $moneyKeys, true)) {
                    $sheet->getStyle($colLetter . $rowNum)->getNumberFormat()->setFormatCode('#,##0');
                    $sheet->getStyle($colLetter . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
            }
            $rowNum++;
        }

        if ($rowNum > 6) {
            $sheet->getStyle("A5:{$lastCol}" . ($rowNum - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        }
        for ($i = 1; $i <= $colCount; $i++) {
            $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }

        $tmpPath = storage_path('app/private/exports/' . uniqid('laporan_', true) . '.xlsx');
        if (! is_dir(dirname($tmpPath))) {
            mkdir(dirname($tmpPath), 0755, true);
        }
        (new Xlsx($spreadsheet))->save($tmpPath);

        return $tmpPath;
    }
}
