<?php

namespace App\Services\Tagihan;

use App\Models\BatchGenerate;
use App\Models\JenisTagihan;
use App\Models\Pengaturan;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\Tagihan;
use App\Models\TahunPelajaran;
use App\Services\Audit\AuditService;
use App\Services\Saldo\SaldoService;
use App\Services\Tarif\TarifResolverService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class TagihanGeneratorService
{
    public function __construct(
        private TarifResolverService $tarifResolver,
        private SaldoService $saldoService,
        private AuditService $audit
    ) {}

    /**
     * Resolve target active students based on filter scope.
     *
     * @param  array{target_type: string, jurusan_id?: ?int, jurusan_ids?: array<int>, tingkat?: ?string, kelas_id?: ?int, siswa_ids?: array<int>}  $params
     * @return Collection<int, Siswa>
     */
    public function resolveTargetSiswa(array $params, int $tahunId): Collection
    {
        $query = Siswa::query()
            ->with(['jurusan', 'riwayatKelas' => fn ($q) => $q->where('tahun_id', $tahunId)->with('kelas.jurusan')]);

        $targetType = $params['target_type'] ?? 'SEMUA';

        if ($targetType === 'SISWA') {
            if (empty($params['siswa_ids'])) {
                return collect();
            }
            $query->whereIn('id', $params['siswa_ids']);
        } else {
            $query->where('status', 'AKTIF');

            if ($targetType === 'JURUSAN') {
                $jurusanIds = ! empty($params['jurusan_ids'])
                    ? array_values(array_map('intval', $params['jurusan_ids']))
                    : (! empty($params['jurusan_id']) ? [(int) $params['jurusan_id']] : []);

                if (empty($jurusanIds)) {
                    return collect();
                }
                $query->whereIn('jurusan_id', $jurusanIds);
            } elseif ($targetType === 'TINGKAT' && ! empty($params['tingkat'])) {
                $query->whereHas('riwayatKelas', fn ($q) => $q->where('tahun_id', $tahunId)
                    ->whereHas('kelas', fn ($kq) => $kq->where('tingkat', $params['tingkat'])));
            } elseif ($targetType === 'KELAS' && ! empty($params['kelas_id'])) {
                $query->whereHas('riwayatKelas', fn ($q) => $q->where('tahun_id', $tahunId)
                    ->where('kelas_id', $params['kelas_id']));
            }
        }

        return $query->orderBy('nama')->get();
    }

    /**
     * Build preview of bills to be generated without persisting (FR-TGH-04).
     */
    public function preview(array $params): array
    {
        $tahun = TahunPelajaran::findOrFail($params['tahun_id']);
        if ($tahun->is_ditutup) {
            throw new InvalidArgumentException('Tahun pelajaran ' . $tahun->label . ' sudah ditutup.');
        }

        $jenis = JenisTagihan::findOrFail($params['jenis_tagihan_id']);
        $students = $this->resolveTargetSiswa($params, $tahun->id);
        $isSpp = $jenis->berulang || strtoupper($jenis->kode) === 'SPP';

        $bulanList = $isSpp
            ? array_values(array_map('intval', $params['bulan_list'] ?? range(1, 12)))
            : [0];

        $customLabel = trim((string) ($params['keterangan'] ?? ''));
        $customNominal = isset($params['nominal_custom']) && $params['nominal_custom'] !== '' && $params['nominal_custom'] !== null
            ? (int) $params['nominal_custom']
            : null;

        $dueDay = max(1, min(28, Pengaturan::getInt('spp_due_day', 10)));
        $startYear = $tahun->startYear();

        $akanDibuat = 0;
        $sudahAda = 0;
        $tanpaTarif = 0;
        $totalNominal = 0;
        $sampel = [];

        foreach ($students as $siswa) {
            $kelas = $siswa->riwayatKelas->sortByDesc('semester_id')->first()?->kelas;

            foreach ($bulanList as $bulanKe) {
                $keterangan = $isSpp
                    ? $this->buildSppLabel($bulanKe, $startYear, $jenis)
                    : ($customLabel ?: ($jenis->nama . ' ' . $tahun->label));

                $keteranganKey = $isSpp ? 'SPP' : Str::upper(Str::slug($keterangan, '_'));
                $bulanKey = $isSpp ? $bulanKe : 0;

                $exists = Tagihan::where('siswa_id', $siswa->id)
                    ->where('jenis_tagihan_id', $jenis->id)
                    ->where('tahun_id', $tahun->id)
                    ->where('bulan_ke_key', $bulanKey)
                    ->where('keterangan_key', $keteranganKey)
                    ->exists();

                if ($exists) {
                    $sudahAda++;
                    continue;
                }

                if ($customNominal !== null && $customNominal > 0) {
                    $nominal = $customNominal;
                    $sumber = 'Nominal Manual';
                } else {
                    $resolved = $this->tarifResolver->resolveForSiswa($siswa, $jenis->id, $tahun->id, $kelas);
                    $nominal = $resolved['nominal'];
                    $sumber = $resolved['sumber_label'];
                }

                if ($nominal <= 0) {
                    $tanpaTarif++;
                    continue;
                }

                $jatuhTempo = $isSpp
                    ? $this->buildSppDueDate($bulanKe, $startYear, $dueDay)->toDateString()
                    : ($params['jatuh_tempo'] ?? now()->addDays(14)->toDateString());

                $akanDibuat++;
                $totalNominal += $nominal;

                if (count($sampel) < 25) {
                    $sampel[] = [
                        'siswa_id' => $siswa->id,
                        'siswa_nama' => $siswa->nama,
                        'nis' => $siswa->nis,
                        'kelas' => $kelas?->nama_kelas ?? '-',
                        'keterangan' => $keterangan,
                        'nominal' => $nominal,
                        'sumber_tarif' => $sumber,
                        'jatuh_tempo' => $jatuhTempo,
                    ];
                }
            }
        }

        return [
            'jumlah_siswa' => $students->count(),
            'akan_dibuat' => $akanDibuat,
            'sudah_ada' => $sudahAda,
            'tanpa_tarif' => $tanpaTarif,
            'total_nominal' => $totalNominal,
            'sampel' => $sampel,
        ];
    }

    /**
     * Execute idempotent bill generation and create BatchGenerate record (FR-TGH-01..05, FR-TGH-10).
     */
    public function generate(array $params, ?int $userId = null): BatchGenerate
    {
        $tahun = TahunPelajaran::findOrFail($params['tahun_id']);
        if ($tahun->is_ditutup) {
            throw new InvalidArgumentException('Tahun pelajaran ' . $tahun->label . ' sudah ditutup.');
        }

        $jenis = JenisTagihan::findOrFail($params['jenis_tagihan_id']);
        $students = $this->resolveTargetSiswa($params, $tahun->id);
        $isSpp = $jenis->berulang || strtoupper($jenis->kode) === 'SPP';

        $bulanList = $isSpp
            ? array_values(array_map('intval', $params['bulan_list'] ?? range(1, 12)))
            : [0];

        $customLabel = trim((string) ($params['keterangan'] ?? ''));
        $customNominal = isset($params['nominal_custom']) && $params['nominal_custom'] !== '' && $params['nominal_custom'] !== null
            ? (int) $params['nominal_custom']
            : null;

        $dueDay = max(1, min(28, Pengaturan::getInt('spp_due_day', 10)));
        $autoDeductSaldo = Pengaturan::getBool('auto_deduct_saldo', false);
        $startYear = $tahun->startYear();

        $semesterGanjil = Semester::where('nama', 'like', '%Ganjil%')->first() ?? Semester::orderBy('id')->first();
        $semesterGenap = Semester::where('nama', 'like', '%Genap%')->first() ?? Semester::orderByDesc('id')->first();
        $semesterAktif = Semester::aktif();

        return DB::transaction(function () use (
            $params, $tahun, $jenis, $students, $isSpp, $bulanList,
            $customLabel, $customNominal, $dueDay, $autoDeductSaldo, $startYear,
            $semesterGanjil, $semesterGenap, $semesterAktif, $userId
        ) {
            $batch = BatchGenerate::create([
                'jenis_tagihan_id' => $jenis->id,
                'tahun_id' => $tahun->id,
                'judul' => $isSpp
                    ? sprintf('Generate %s (%d bulan) %s', $jenis->nama, count($bulanList), $tahun->label)
                    : ($customLabel ?: ($jenis->nama . ' ' . $tahun->label)),
                'parameter_json' => $params,
                'dibuat_oleh' => $userId ?? Auth::id(),
                'waktu' => now(),
            ]);

            $dibuat = 0;
            $dilewati = 0;
            $totalNominal = 0;

            foreach ($students as $siswa) {
                $kelas = $siswa->riwayatKelas->sortByDesc('semester_id')->first()?->kelas;

                foreach ($bulanList as $bulanKe) {
                    $keterangan = $isSpp
                        ? $this->buildSppLabel($bulanKe, $startYear, $jenis)
                        : ($customLabel ?: ($jenis->nama . ' ' . $tahun->label));

                    $keteranganKey = $isSpp ? 'SPP' : Str::upper(Str::slug($keterangan, '_'));
                    $bulanKey = $isSpp ? $bulanKe : 0;

                    $exists = Tagihan::where('siswa_id', $siswa->id)
                        ->where('jenis_tagihan_id', $jenis->id)
                        ->where('tahun_id', $tahun->id)
                        ->where('bulan_ke_key', $bulanKey)
                        ->where('keterangan_key', $keteranganKey)
                        ->exists();

                    if ($exists) {
                        $dilewati++;
                        continue;
                    }

                    if ($customNominal !== null && $customNominal > 0) {
                        $nominal = $customNominal;
                        $tarifRefId = null;
                        $tarifSumber = 'Nominal Manual';
                    } else {
                        $resolved = $this->tarifResolver->resolveForSiswa($siswa, $jenis->id, $tahun->id, $kelas);
                        $nominal = $resolved['nominal'];
                        $tarifRefId = $resolved['tarif_id'];
                        $tarifSumber = $resolved['sumber_label'];
                    }

                    if ($nominal <= 0) {
                        $dilewati++;
                        continue;
                    }

                    $jatuhTempo = $isSpp
                        ? $this->buildSppDueDate($bulanKe, $startYear, $dueDay)
                        : Carbon::parse($params['jatuh_tempo'] ?? now()->addDays(14)->toDateString());

                    $semesterId = $isSpp
                        ? ($bulanKe <= 6 ? $semesterGanjil?->id : $semesterGenap?->id)
                        : ($params['semester_id'] ?? $semesterAktif?->id);

                    $tagihan = Tagihan::create([
                        'siswa_id' => $siswa->id,
                        'jenis_tagihan_id' => $jenis->id,
                        'tahun_id' => $tahun->id,
                        'semester_id' => $semesterId,
                        'bulan_ke' => $isSpp ? $bulanKe : null,
                        'bulan_ke_key' => $bulanKey,
                        'keterangan' => $keterangan,
                        'keterangan_key' => $keteranganKey,
                        'nominal_awal' => $nominal,
                        'is_gratis' => false,
                        'potongan' => 0,
                        'nominal_tagihan' => $nominal,
                        'terbayar' => 0,
                        'sisa' => $nominal,
                        'jatuh_tempo' => $jatuhTempo->toDateString(),
                        'status' => 'BELUM_BAYAR',
                        'kelas_snapshot_id' => $kelas?->id,
                        'tarif_ref_id' => $tarifRefId,
                        'tarif_sumber_label' => $tarifSumber,
                        'batch_id' => $batch->id,
                    ]);

                    // Optional auto-deduct saldo if enabled (default OFF per PRD §3.5)
                    if ($autoDeductSaldo) {
                        $saldoTersedia = $this->saldoService->getSaldo($siswa->id);
                        if ($saldoTersedia > 0) {
                            $pakai = min($saldoTersedia, $tagihan->sisa);
                            $this->saldoService->debit(
                                $siswa->id,
                                $pakai,
                                'Pemotongan otomatis saldo untuk ' . $tagihan->keterangan,
                                null,
                                $userId
                            );
                            $tagihan->terbayar += $pakai;
                            $tagihan->recalculateStatus();
                            $tagihan->save();
                        }
                    }

                    $dibuat++;
                    $totalNominal += $nominal;
                }
            }

            $batch->update([
                'jumlah_dibuat' => $dibuat,
                'jumlah_dilewati' => $dilewati,
                'total_nominal' => $totalNominal,
            ]);

            $this->audit->log('TAGIHAN_GENERATE', 'batch_generate', $batch->id, null, [
                'jenis' => $jenis->kode,
                'tahun' => $tahun->label,
                'dibuat' => $dibuat,
                'dilewati' => $dilewati,
                'total_nominal' => $totalNominal,
            ], $userId);

            return $batch->fresh();
        });
    }

    public function buildSppLabel(int $bulanKe, int $startYear, ?JenisTagihan $jenis = null): string
    {
        $info = Tagihan::BULAN_MAP[$bulanKe] ?? Tagihan::BULAN_MAP[1];
        $year = $startYear + $info['offset_tahun'];
        $prefix = (! $jenis || strtoupper($jenis->kode) === 'SPP') ? 'SPP' : $jenis->nama;

        return sprintf('%s %s %d', $prefix, $info['nama'], $year);
    }

    public function buildSppDueDate(int $bulanKe, int $startYear, int $dueDay = 10): Carbon
    {
        $info = Tagihan::BULAN_MAP[$bulanKe] ?? Tagihan::BULAN_MAP[1];
        $year = $startYear + $info['offset_tahun'];

        return Carbon::create($year, $info['kalender'], min($dueDay, 28));
    }
}
