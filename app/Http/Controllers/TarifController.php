<?php

namespace App\Http\Controllers;

use App\Models\JenisTagihan;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\TahunPelajaran;
use App\Models\Tarif;
use App\Models\TarifRiwayat;
use App\Services\Audit\AuditService;
use App\Services\Tarif\TarifResolverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TarifController extends Controller
{
    public function __construct(
        private TarifResolverService $resolver,
        private AuditService $audit
    ) {}

    public function index(Request $request): Response
    {
        $tahunId = $request->integer('tahun_id') ?: TahunPelajaran::aktif()?->id;

        $tarifs = Tarif::with(['jenisTagihan', 'jurusan', 'kelas', 'riwayat.pengubah'])
            ->when($tahunId, fn ($q) => $q->where('tahun_id', $tahunId))
            ->orderBy('jenis_tagihan_id')
            ->orderByRaw("FIELD(scope, 'KELAS', 'TINGKAT_JURUSAN', 'JURUSAN', 'DEFAULT')")
            ->get()
            ->map(fn (Tarif $t) => [
                'id' => $t->id,
                'jenis_tagihan_id' => $t->jenis_tagihan_id,
                'jenis_kode' => $t->jenisTagihan?->kode,
                'jenis_nama' => $t->jenisTagihan?->nama,
                'tahun_id' => $t->tahun_id,
                'scope' => $t->scope,
                'sumber_label' => $t->sumberLabel(),
                'jurusan_id' => $t->jurusan_id,
                'tingkat' => $t->tingkat,
                'kelas_id' => $t->kelas_id,
                'nominal' => (int) $t->nominal,
                'berlaku_mulai' => $t->berlaku_mulai?->format('Y-m-d'),
                'berlaku_sampai' => $t->berlaku_sampai?->format('Y-m-d'),
                'is_aktif' => $t->is_aktif,
                'riwayat' => $t->riwayat->take(5)->map(fn (TarifRiwayat $r) => [
                    'nilai_lama' => (int) $r->nilai_lama,
                    'nilai_baru' => (int) $r->nilai_baru,
                    'alasan' => $r->alasan,
                    'pengubah' => $r->pengubah?->name ?? 'Sistem',
                    'waktu' => $r->waktu->format('d M Y H:i'),
                ]),
            ]);

        return Inertia::render('Tarif/Index', [
            'tarifs' => $tarifs,
            'jenisTagihan' => JenisTagihan::orderBy('id')->get(),
            'tahunList' => TahunPelajaran::orderByDesc('id')->get(['id', 'label', 'is_aktif', 'is_ditutup']),
            'jurusanList' => Jurusan::orderBy('nama')->get(['id', 'kode', 'nama']),
            'kelasList' => Kelas::when($tahunId, fn ($q) => $q->where('tahun_id', $tahunId))
                ->orderBy('nama_kelas')->get(['id', 'nama_kelas', 'tingkat', 'jurusan_id']),
            'selectedTahunId' => $tahunId,
            'riwayatTerbaru' => TarifRiwayat::with(['tarif.jenisTagihan', 'pengubah'])
                ->orderByDesc('waktu')
                ->limit(25)
                ->get()
                ->map(fn (TarifRiwayat $r) => [
                    'id' => $r->id,
                    'komponen' => $r->tarif?->jenisTagihan?->nama ?? '-',
                    'sumber' => $r->tarif?->sumberLabel() ?? '-',
                    'nilai_lama' => (int) $r->nilai_lama,
                    'nilai_baru' => (int) $r->nilai_baru,
                    'alasan' => $r->alasan,
                    'pengubah' => $r->pengubah?->name ?? 'Sistem',
                    'waktu' => $r->waktu->format('d M Y H:i'),
                ]),
        ]);
    }

    public function storeJenis(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', 'unique:jenis_tagihan,kode'],
            'nama' => ['required', 'string', 'max:120'],
            'deskripsi' => ['nullable', 'string'],
            'berulang' => ['boolean'],
        ]);

        $jenis = JenisTagihan::create([
            'kode' => strtoupper($data['kode']),
            'nama' => $data['nama'],
            'deskripsi' => $data['deskripsi'] ?? null,
            'berulang' => (bool) ($data['berulang'] ?? false),
            'is_aktif' => true,
        ]);

        $this->audit->log('JENIS_TAGIHAN_TAMBAH', 'jenis_tagihan', $jenis->id, null, $jenis->toArray());

        return back()->with('success', "Komponen biaya {$jenis->nama} berhasil ditambahkan.");
    }

    public function updateJenis(Request $request, JenisTagihan $jenis): RedirectResponse
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:30', 'unique:jenis_tagihan,kode,' . $jenis->id],
            'nama' => ['required', 'string', 'max:120'],
            'deskripsi' => ['nullable', 'string'],
            'berulang' => ['boolean'],
            'is_aktif' => ['required', 'boolean'],
        ]);

        $before = $jenis->only(['kode', 'nama', 'deskripsi', 'berulang', 'is_aktif']);

        // Jaga kode inti SPP agar logika tagihan berulang bulanan tetap konsisten
        $isCoreSpp = strtoupper($jenis->kode) === 'SPP';
        $kodeBaru = $isCoreSpp ? 'SPP' : strtoupper($data['kode']);

        $jenis->update([
            'kode' => $kodeBaru,
            'nama' => $data['nama'],
            'deskripsi' => $data['deskripsi'] ?? null,
            'berulang' => $isCoreSpp ? true : (bool) ($data['berulang'] ?? false),
            'is_aktif' => (bool) $data['is_aktif'],
        ]);

        $this->audit->log('JENIS_TAGIHAN_UBAH', 'jenis_tagihan', $jenis->id, $before, $jenis->only(['kode', 'nama', 'deskripsi', 'berulang', 'is_aktif']));

        return back()->with('success', "Komponen biaya {$jenis->nama} berhasil diperbarui.");
    }

    public function storeTarif(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'jenis_tagihan_id' => ['required', 'exists:jenis_tagihan,id'],
            'tahun_id' => ['required', 'exists:tahun_pelajaran,id'],
            'scope' => ['required', 'in:DEFAULT,JURUSAN,TINGKAT_JURUSAN,KELAS'],
            'jurusan_id' => ['nullable', 'exists:jurusan,id'],
            'tingkat' => ['nullable', 'string', 'max:10'],
            'kelas_id' => ['nullable', 'exists:kelas,id'],
            'nominal' => ['required', 'integer', 'min:0'],
            'berlaku_mulai' => ['nullable', 'date'],
            'alasan' => ['nullable', 'string', 'max:255'],
        ]);

        $existing = Tarif::where('jenis_tagihan_id', $data['jenis_tagihan_id'])
            ->where('tahun_id', $data['tahun_id'])
            ->where('scope', $data['scope'])
            ->where('jurusan_id', $data['scope'] === 'JURUSAN' || $data['scope'] === 'TINGKAT_JURUSAN' ? ($data['jurusan_id'] ?? null) : null)
            ->where('tingkat', $data['scope'] === 'TINGKAT_JURUSAN' ? ($data['tingkat'] ?? null) : null)
            ->where('kelas_id', $data['scope'] === 'KELAS' ? ($data['kelas_id'] ?? null) : null)
            ->first();

        if ($existing) {
            $this->resolver->updateNominal($existing, (int) $data['nominal'], $data['alasan'] ?? 'Pembaruan tarif');

            return back()->with('success', 'Tarif yang sudah ada berhasil diperbarui dan dicatat di riwayat.');
        }

        $tarif = Tarif::create([
            'jenis_tagihan_id' => $data['jenis_tagihan_id'],
            'tahun_id' => $data['tahun_id'],
            'scope' => $data['scope'],
            'jurusan_id' => in_array($data['scope'], ['JURUSAN', 'TINGKAT_JURUSAN'], true) ? ($data['jurusan_id'] ?? null) : null,
            'tingkat' => $data['scope'] === 'TINGKAT_JURUSAN' ? ($data['tingkat'] ?? null) : null,
            'kelas_id' => $data['scope'] === 'KELAS' ? ($data['kelas_id'] ?? null) : null,
            'nominal' => (int) $data['nominal'],
            'berlaku_mulai' => $data['berlaku_mulai'] ?? now()->toDateString(),
            'is_aktif' => true,
        ]);

        TarifRiwayat::create([
            'tarif_id' => $tarif->id,
            'nilai_lama' => 0,
            'nilai_baru' => (int) $data['nominal'],
            'diubah_oleh' => $request->user()->id,
            'alasan' => $data['alasan'] ?? 'Penetapan tarif baru',
            'waktu' => now(),
        ]);

        $this->audit->log('TARIF_TAMBAH', 'tarif', $tarif->id, null, $tarif->toArray());

        return back()->with('success', 'Tarif baru berhasil disimpan.');
    }

    public function updateTarif(Request $request, Tarif $tarif): RedirectResponse
    {
        $data = $request->validate([
            'nominal' => ['required', 'integer', 'min:0'],
            'alasan' => ['required', 'string', 'max:255'],
        ]);

        $this->resolver->updateNominal($tarif, (int) $data['nominal'], $data['alasan'], $request->user()->id);

        return back()->with('success', 'Nominal tarif diperbarui. Tagihan lama tidak berubah kecuali Anda klik Terapkan Ulang.');
    }

    public function previewReapply(Tarif $tarif): JsonResponse
    {
        return response()->json($this->resolver->previewReapplyToUnpaid($tarif));
    }

    public function reapply(Request $request, Tarif $tarif): RedirectResponse
    {
        $count = $this->resolver->applyToUnpaid($tarif, $request->user()->id);

        return back()->with('success', "{$count} tagihan belum dibayar berhasil disesuaikan dengan tarif terbaru.");
    }

    public function copyYear(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'source_tahun_id' => ['required', 'exists:tahun_pelajaran,id'],
            'target_tahun_id' => ['required', 'exists:tahun_pelajaran,id', 'different:source_tahun_id'],
        ]);

        $copied = $this->resolver->copyFromYear((int) $data['source_tahun_id'], (int) $data['target_tahun_id'], $request->user()->id);

        return back()->with('success', "{$copied} aturan tarif berhasil disalin ke tahun pelajaran tujuan.");
    }

    public function simulate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'siswa_id' => ['required', 'exists:siswa,id'],
            'jenis_tagihan_id' => ['required', 'exists:jenis_tagihan,id'],
            'tahun_id' => ['required', 'exists:tahun_pelajaran,id'],
        ]);

        $siswa = Siswa::findOrFail($data['siswa_id']);
        $kelas = $siswa->kelasAktif((int) $data['tahun_id']);
        $resolved = $this->resolver->resolveForSiswa($siswa, (int) $data['jenis_tagihan_id'], (int) $data['tahun_id'], $kelas);

        return response()->json([
            'siswa' => $siswa->nama,
            'kelas' => $kelas?->nama_kelas ?? '-',
            'resolved' => $resolved,
        ]);
    }
}
