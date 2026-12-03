<?php

namespace App\Http\Controllers;

use App\Models\BatchGenerate;
use App\Models\JenisTagihan;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\Tagihan;
use App\Models\TahunPelajaran;
use App\Services\Audit\AuditService;
use App\Services\Support\FormatHelper;
use App\Services\Tagihan\KeringananService;
use App\Services\Tagihan\TagihanGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TagihanController extends Controller
{
    public function __construct(
        private TagihanGeneratorService $generator,
        private KeringananService $keringanan,
        private AuditService $audit
    ) {}

    public function index(Request $request): Response
    {
        $tahunId = $request->integer('tahun_id') ?: TahunPelajaran::aktif()?->id;
        $jenisId = $request->integer('jenis_tagihan_id') ?: null;
        $kelasId = $request->integer('kelas_id') ?: null;
        $status = $request->string('status')->toString();
        $search = trim($request->string('search')->toString());
        $hanyaKeringanan = $request->boolean('hanya_keringanan');

        $query = Tagihan::with(['siswa', 'jenisTagihan', 'kelasSnapshot', 'pemberiPotongan'])
            ->when($tahunId, fn ($q) => $q->where('tahun_id', $tahunId))
            ->when($jenisId, fn ($q) => $q->where('jenis_tagihan_id', $jenisId))
            ->when($kelasId, fn ($q) => $q->where('kelas_snapshot_id', $kelasId))
            ->when($hanyaKeringanan, fn ($q) => $q->where(fn ($w) => $w->where('is_gratis', true)->orWhere('potongan', '>', 0)))
            ->when($status !== '', function ($q) use ($status) {
                if ($status === 'JATUH_TEMPO') {
                    $q->menunggak();
                } else {
                    $q->where('status', $status);
                }
            })
            ->when($search !== '', fn ($q) => $q->whereHas('siswa', fn ($sq) => $sq
                ->where('nama', 'like', "%{$search}%")
                ->orWhere('nis', 'like', "%{$search}%"))
                ->orWhere('keterangan', 'like', "%{$search}%"))
            ->orderByDesc('id');

        $tagihan = $query->paginate(25)->withQueryString()->through(fn (Tagihan $t) => [
            'id' => $t->id,
            'siswa_id' => $t->siswa_id,
            'siswa_nama' => $t->siswa?->nama ?? '-',
            'nis' => $t->siswa?->nis ?? '-',
            'kelas' => $t->kelasSnapshot?->nama_kelas ?? '-',
            'komponen' => $t->jenisTagihan?->nama ?? '-',
            'keterangan' => $t->keterangan,
            'nominal_awal' => (int) $t->nominal_awal,
            'is_gratis' => (bool) $t->is_gratis,
            'potongan' => (int) $t->potongan,
            'alasan_potongan' => $t->alasan_potongan,
            'nominal_tagihan' => (int) $t->nominal_tagihan,
            'terbayar' => (int) $t->terbayar,
            'sisa' => (int) $t->sisa,
            'jatuh_tempo' => FormatHelper::tanggal($t->jatuh_tempo),
            'hari_terlambat' => $t->hari_terlambat,
            'status' => $t->status_tampil,
        ]);

        return Inertia::render('Tagihan/Index', [
            'tagihan' => $tagihan,
            'filters' => [
                'tahun_id' => $tahunId,
                'jenis_tagihan_id' => $jenisId,
                'kelas_id' => $kelasId,
                'status' => $status,
                'search' => $search,
                'hanya_keringanan' => $hanyaKeringanan,
            ],
            'tahunList' => TahunPelajaran::orderByDesc('id')->get(['id', 'label', 'is_aktif', 'is_ditutup']),
            'jenisList' => JenisTagihan::where('is_aktif', true)->orderBy('id')->get(),
            'jurusanList' => Jurusan::orderBy('nama')->get(['id', 'nama']),
            'kelasList' => Kelas::when($tahunId, fn ($q) => $q->where('tahun_id', $tahunId))->orderBy('nama_kelas')->get(['id', 'nama_kelas']),
            'siswaAktifList' => Siswa::where('status', 'AKTIF')->orderBy('nama')->get(['id', 'nis', 'nama']),
            'batches' => BatchGenerate::with(['jenisTagihan', 'pembuat'])
                ->withCount([
                    'tagihan as bisa_dibatalkan_count' => fn ($q) => $q->where('terbayar', 0)->whereNotIn('status', ['DIBATALKAN', 'WRITE_OFF']),
                ])
                ->orderByDesc('waktu')
                ->limit(10)
                ->get()
                ->map(fn (BatchGenerate $b) => [
                    'id' => $b->id,
                    'judul' => $b->judul,
                    'komponen' => $b->jenisTagihan?->nama ?? '-',
                    'jumlah_dibuat' => $b->jumlah_dibuat,
                    'jumlah_dilewati' => $b->jumlah_dilewati,
                    'total_nominal' => $b->total_nominal,
                    'bisa_dibatalkan_count' => $b->bisa_dibatalkan_count,
                    'pembuat' => $b->pembuat?->name ?? 'Sistem',
                    'waktu' => $b->waktu->format('d M Y H:i'),
                ]),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $data = $this->validateGenerateParams($request);

        return response()->json($this->generator->preview($data));
    }

    public function generate(Request $request): RedirectResponse
    {
        $data = $this->validateGenerateParams($request);
        $batch = $this->generator->generate($data, $request->user()->id);

        return back()->with('success', "Berhasil menerbitkan {$batch->jumlah_dibuat} tagihan ({$batch->jumlah_dilewati} dilewati karena sudah ada).");
    }

    public function applyKeringanan(Request $request, Tagihan $tagihan): RedirectResponse
    {
        $data = $request->validate([
            'is_gratis' => ['required', 'boolean'],
            'potongan' => ['nullable', 'integer', 'min:0'],
            'alasan' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $res = $this->keringanan->apply(
                $tagihan,
                (bool) $data['is_gratis'],
                (int) ($data['potongan'] ?? 0),
                $data['alasan'] ?? null,
                $request->user()->id
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = 'Gratis/potongan berhasil diterapkan pada tagihan.';
        if ($res['selisih_ke_saldo'] > 0) {
            $msg .= ' Kelebihan bayar sebesar ' . FormatHelper::rupiah($res['selisih_ke_saldo']) . ' otomatis masuk ke Saldo Siswa.';
        }

        return back()->with('success', $msg);
    }

    public function applyKeringananBulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tagihan_ids' => ['required', 'array', 'min:1'],
            'tagihan_ids.*' => ['integer', 'exists:tagihan,id'],
            'is_gratis' => ['required', 'boolean'],
            'potongan' => ['nullable', 'integer', 'min:0'],
            'alasan' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $res = $this->keringanan->applyBulk(
                $data['tagihan_ids'],
                (bool) $data['is_gratis'],
                (int) ($data['potongan'] ?? 0),
                $data['alasan'] ?? null,
                $request->user()->id
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = "{$res['jumlah_diperbarui']} tagihan berhasil diperbarui.";
        if ($res['total_ke_saldo'] > 0) {
            $msg .= ' Selisih ' . FormatHelper::rupiah($res['total_ke_saldo']) . ' masuk saldo siswa.';
        }

        return back()->with('success', $msg);
    }

    public function updateNominal(Request $request, Tagihan $tagihan): RedirectResponse
    {
        $data = $request->validate([
            'nominal_awal' => ['required', 'integer', 'min:0'],
            'alasan' => ['required', 'string', 'max:255'],
        ]);

        if ($tagihan->terbayar > 0) {
            return back()->with('error', 'Tagihan yang sudah memiliki pembayaran tidak dapat diubah nominal awalnya. Gunakan Potongan/Gratis.');
        }

        $before = $tagihan->only(['nominal_awal', 'nominal_tagihan', 'sisa']);
        $tagihan->nominal_awal = (int) $data['nominal_awal'];
        $tagihan->recalculateStatus();
        $tagihan->save();

        $this->audit->log('TAGIHAN_UBAH_NOMINAL', 'tagihan', $tagihan->id, $before, [
            'nominal_awal' => $tagihan->nominal_awal,
            'alasan' => $data['alasan'],
        ]);

        return back()->with('success', 'Nominal awal tagihan berhasil diubah.');
    }

    public function cancel(Request $request, Tagihan $tagihan): RedirectResponse
    {
        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:255'],
        ]);

        if ($tagihan->terbayar > 0) {
            return back()->with('error', 'Tagihan yang sudah dibayar tidak dapat dibatalkan. Void pembayarannya terlebih dahulu.');
        }

        if ($tagihan->status === 'DIBATALKAN') {
            return back()->with('warning', 'Tagihan ini sudah dibatalkan sebelumnya.');
        }

        $this->markTagihanCancelled($tagihan, $data['alasan'], $request->user()->id);

        return back()->with('success', 'Tagihan berhasil dibatalkan. Anda dapat meng-generate ulang tagihan yang benar jika diperlukan.');
    }

    public function cancelBulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tagihan_ids' => ['required', 'array', 'min:1'],
            'tagihan_ids.*' => ['integer', 'exists:tagihan,id'],
            'alasan' => ['required', 'string', 'max:255'],
        ]);

        $res = DB::transaction(function () use ($data, $request) {
            $bills = Tagihan::whereIn('id', $data['tagihan_ids'])->lockForUpdate()->get();
            $cancelled = 0;
            $skipped = 0;

            foreach ($bills as $bill) {
                if ($bill->terbayar > 0 || in_array($bill->status, ['DIBATALKAN', 'WRITE_OFF'], true)) {
                    $skipped++;
                    continue;
                }
                $this->markTagihanCancelled($bill, $data['alasan'], $request->user()->id);
                $cancelled++;
            }

            return compact('cancelled', 'skipped');
        });

        return back()->with('success', "{$res['cancelled']} tagihan dibatalkan ({$res['skipped']} dilewati karena sudah dibayar/batal).");
    }

    public function cancelBatch(Request $request, BatchGenerate $batch): RedirectResponse
    {
        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:255'],
        ]);

        $res = DB::transaction(function () use ($batch, $data, $request) {
            $bills = Tagihan::where('batch_id', $batch->id)->lockForUpdate()->get();
            $cancelled = 0;
            $skipped = 0;

            foreach ($bills as $bill) {
                if ($bill->terbayar > 0 || in_array($bill->status, ['DIBATALKAN', 'WRITE_OFF'], true)) {
                    $skipped++;
                    continue;
                }
                $this->markTagihanCancelled($bill, $data['alasan'], $request->user()->id);
                $cancelled++;
            }

            $this->audit->log('TAGIHAN_BATAL_BATCH', 'batch_generate', $batch->id, null, [
                'judul' => $batch->judul,
                'cancelled' => $cancelled,
                'skipped' => $skipped,
                'alasan' => $data['alasan'],
            ]);

            return compact('cancelled', 'skipped');
        });

        return back()->with('success', "Batch '{$batch->judul}': {$res['cancelled']} tagihan dibatalkan ({$res['skipped']} dilewati karena sudah ada pembayaran/batal).");
    }

    private function markTagihanCancelled(Tagihan $tagihan, string $alasan, int $userId): void
    {
        $before = $tagihan->only(['status', 'sisa', 'keterangan_key']);
        $baseKey = preg_replace('/__BATAL_\d+$/', '', (string) $tagihan->keterangan_key);

        $tagihan->update([
            'status' => 'DIBATALKAN',
            'sisa' => 0,
            'keterangan_key' => substr($baseKey, 0, 90) . '__BATAL_' . $tagihan->id,
            'alasan_batal' => $alasan,
            'dibatalkan_oleh' => $userId,
            'dibatalkan_waktu' => now(),
        ]);

        $this->audit->log('TAGIHAN_BATAL', 'tagihan', $tagihan->id, $before, [
            'status' => 'DIBATALKAN',
            'alasan' => $alasan,
        ], $userId);
    }

    private function validateGenerateParams(Request $request): array
    {
        return $request->validate([
            'tahun_id' => ['required', 'exists:tahun_pelajaran,id'],
            'jenis_tagihan_id' => ['required', 'exists:jenis_tagihan,id'],
            'target_type' => ['required', 'in:SEMUA,JURUSAN,TINGKAT,KELAS,SISWA'],
            'jurusan_id' => ['nullable', 'exists:jurusan,id'],
            'jurusan_ids' => ['nullable', 'array'],
            'jurusan_ids.*' => ['integer', 'exists:jurusan,id'],
            'tingkat' => ['nullable', 'string', 'max:10'],
            'kelas_id' => ['nullable', 'exists:kelas,id'],
            'siswa_ids' => ['nullable', 'array'],
            'siswa_ids.*' => ['integer', 'exists:siswa,id'],
            'bulan_list' => ['nullable', 'array'],
            'bulan_list.*' => ['integer', 'min:1', 'max:12'],
            'keterangan' => ['nullable', 'string', 'max:200'],
            'nominal_custom' => ['nullable', 'integer', 'min:1000'],
            'jatuh_tempo' => ['nullable', 'date'],
        ]);
    }
}
