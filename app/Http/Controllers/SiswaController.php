<?php

namespace App\Http\Controllers;

use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\OrangTua;
use App\Models\Pembayaran;
use App\Models\Siswa;
use App\Models\Tagihan;
use App\Models\TahunPelajaran;
use App\Services\Audit\AuditService;
use App\Services\Support\FormatHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SiswaController extends Controller
{
    public function __construct(private AuditService $audit) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim($request->string('search')->toString());
        $status = $request->string('status')->toString();
        $jurusanId = $request->integer('jurusan_id') ?: null;
        $kelasId = $request->integer('kelas_id') ?: null;
        $tahunAktif = TahunPelajaran::aktif();
        $accessibleIds = $user->accessibleSiswaIds();

        $query = Siswa::with([
            'jurusan',
            'saldoSiswa',
            'riwayatKelas' => fn ($q) => $q->when($tahunAktif, fn ($sq) => $sq->where('tahun_id', $tahunAktif->id))->with('kelas'),
        ])
            ->when($accessibleIds !== null, fn ($q) => $q->whereIn('id', $accessibleIds))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('nama', 'like', "%{$search}%")
                ->orWhere('nis', 'like', "%{$search}%")
                ->orWhere('nisn', 'like', "%{$search}%")))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($jurusanId, fn ($q) => $q->where('jurusan_id', $jurusanId))
            ->when($kelasId, fn ($q) => $q->whereHas('riwayatKelas', fn ($rk) => $rk->where('kelas_id', $kelasId)))
            ->orderBy('nama');

        $paginated = $query->paginate(20)->withQueryString()->through(function (Siswa $s) {
            $kelas = $s->riwayatKelas->sortByDesc('semester_id')->first()?->kelas;
            $kurang = (int) Tagihan::aktif()->where('siswa_id', $s->id)->sum('sisa');
            $tunggakan = (int) Tagihan::menunggak()->where('siswa_id', $s->id)->sum('sisa');

            return [
                'id' => $s->id,
                'nis' => $s->nis,
                'nisn' => $s->nisn,
                'nama' => $s->nama,
                'jurusan' => $s->jurusan?->nama ?? '-',
                'kelas' => $kelas?->nama_kelas ?? '-',
                'status' => $s->status,
                'tahun_lulus' => $s->tahun_lulus,
                'saldo' => (int) ($s->saldoSiswa?->saldo ?? 0),
                'total_kurang' => $kurang,
                'total_tunggakan' => $tunggakan,
            ];
        });

        return Inertia::render('Siswa/Index', [
            'siswa' => $paginated,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'jurusan_id' => $jurusanId,
                'kelas_id' => $kelasId,
            ],
            'jurusanList' => Jurusan::orderBy('nama')->get(['id', 'nama']),
            'kelasList' => Kelas::when($tahunAktif, fn ($q) => $q->where('tahun_id', $tahunAktif->id))
                ->orderBy('nama_kelas')->get(['id', 'nama_kelas']),
            'kandidatKeluarCount' => Siswa::where('status', 'TIDAK_AKTIF')->count(),
        ]);
    }

    public function show(Request $request, Siswa $siswa): Response
    {
        $user = $request->user();
        if (! $user->canAccessSiswa($siswa->id)) {
            abort(403, 'Anda tidak memiliki akses ke data siswa ini.');
        }

        $siswa->load([
            'jurusan',
            'orangTua',
            'saldoSiswa',
            'saldoMutasi' => fn ($q) => $q->with('pembuat')->orderByDesc('waktu')->limit(30),
            'riwayatKelas.kelas.tahun',
            'riwayatKelas.semester',
        ]);

        $tagihan = Tagihan::with(['jenisTagihan', 'tahun', 'kelasSnapshot', 'pemberiPotongan'])
            ->where('siswa_id', $siswa->id)
            ->orderBy('tahun_id', 'desc')
            ->orderBy('jatuh_tempo')
            ->get()
            ->map(fn (Tagihan $t) => [
                'id' => $t->id,
                'komponen' => $t->jenisTagihan?->nama ?? '-',
                'kode_komponen' => $t->jenisTagihan?->kode ?? '-',
                'tahun' => $t->tahun?->label ?? '-',
                'bulan_ke' => $t->bulan_ke,
                'keterangan' => $t->keterangan,
                'nominal_awal' => (int) $t->nominal_awal,
                'is_gratis' => (bool) $t->is_gratis,
                'potongan' => (int) $t->potongan,
                'alasan_potongan' => $t->alasan_potongan,
                'nominal_tagihan' => (int) $t->nominal_tagihan,
                'terbayar' => (int) $t->terbayar,
                'sisa' => (int) $t->sisa,
                'jatuh_tempo' => $t->jatuh_tempo?->format('Y-m-d'),
                'jatuh_tempo_label' => FormatHelper::tanggal($t->jatuh_tempo),
                'hari_terlambat' => $t->hari_terlambat,
                'status' => $t->status_tampil,
                'tarif_sumber' => $t->tarif_sumber_label,
            ]);

        $pembayaran = Pembayaran::with(['alokasi.tagihan', 'rekening', 'penginput'])
            ->where('siswa_id', $siswa->id)
            ->orderByDesc('tanggal')
            ->get()
            ->map(fn (Pembayaran $p) => [
                'id' => $p->id,
                'nomor_kuitansi' => $p->nomor_kuitansi,
                'tanggal' => FormatHelper::tanggal($p->tanggal) . ' ' . $p->tanggal->format('H:i'),
                'metode' => $p->metode,
                'total' => (int) $p->total,
                'status' => $p->status,
                'rincian' => $p->alokasi->map(fn ($a) => $a->tagihan?->keterangan . ' (' . FormatHelper::rupiah($a->nominal) . ')')->implode(', '),
            ]);

        $kelasAktif = $siswa->kelasAktif();

        return Inertia::render('Siswa/Show', [
            'siswa' => [
                'id' => $siswa->id,
                'nis' => $siswa->nis,
                'nisn' => $siswa->nisn,
                'nama' => $siswa->nama,
                'jenis_kelamin' => $siswa->jenis_kelamin,
                'jurusan' => $siswa->jurusan?->nama ?? '-',
                'kelas_aktif' => $kelasAktif?->nama_kelas ?? '-',
                'kontak' => FormatHelper::maskPhone($siswa->kontak),
                'alamat' => $siswa->alamat,
                'status' => $siswa->status,
                'tahun_lulus' => $siswa->tahun_lulus,
                'saldo' => (int) ($siswa->saldoSiswa?->saldo ?? 0),
                'total_kurang' => (int) $tagihan->whereNotIn('status', ['DIBATALKAN', 'WRITE_OFF'])->sum('sisa'),
                'total_tunggakan' => (int) $tagihan->where('hari_terlambat', '>', 0)->sum('sisa'),
            ],
            'orangTua' => $siswa->orangTua->map(fn (OrangTua $o) => [
                'id' => $o->id,
                'hubungan' => $o->hubungan,
                'nama' => $o->nama,
                'pekerjaan' => $o->pekerjaan,
                'kontak_masked' => FormatHelper::maskPhone($o->kontak_aktif),
                'kontak_override' => $o->kontak_override,
                'terima_notifikasi' => $o->terima_notifikasi,
            ]),
            'tagihan' => $tagihan,
            'pembayaran' => $pembayaran,
            'saldoMutasi' => $siswa->saldoMutasi->map(fn ($m) => [
                'id' => $m->id,
                'tipe' => $m->tipe,
                'nominal' => (int) $m->nominal,
                'saldo_setelah' => (int) $m->saldo_setelah,
                'metode_refund' => $m->metode_refund,
                'keterangan' => $m->keterangan,
                'petugas' => $m->pembuat?->name ?? 'Sistem',
                'waktu' => $m->waktu->format('d M Y H:i'),
            ]),
        ]);
    }

    public function updateStatus(Request $request, Siswa $siswa): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:AKTIF,LULUS,PINDAH,KELUAR,TIDAK_AKTIF'],
            'tahun_lulus' => ['nullable', 'integer', 'min:2000', 'max:2100'],
        ]);

        $before = $siswa->only(['status', 'tahun_lulus']);
        $siswa->update([
            'status' => $data['status'],
            'tahun_lulus' => $data['status'] === 'LULUS' ? ($data['tahun_lulus'] ?? now()->year) : $data['tahun_lulus'],
        ]);

        $this->audit->log('SISWA_UBAH_STATUS', 'siswa', $siswa->id, $before, $siswa->only(['status', 'tahun_lulus']));

        return back()->with('success', "Status siswa {$siswa->nama} diperbarui menjadi {$data['status']}.");
    }

    public function bulkConfirmStatus(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'siswa_ids' => ['required', 'array', 'min:1'],
            'siswa_ids.*' => ['integer', 'exists:siswa,id'],
            'status' => ['required', 'in:LULUS,PINDAH,KELUAR'],
            'tahun_lulus' => ['nullable', 'integer', 'min:2000', 'max:2100'],
        ]);

        $count = Siswa::whereIn('id', $data['siswa_ids'])->update([
            'status' => $data['status'],
            'tahun_lulus' => $data['status'] === 'LULUS' ? ($data['tahun_lulus'] ?? now()->year) : null,
        ]);

        $this->audit->log('SISWA_KONFIRMASI_MASSAL', 'siswa', null, null, $data);

        return back()->with('success', "{$count} siswa berhasil ditandai sebagai {$data['status']}.");
    }

    public function updateOrangTuaKontak(Request $request, OrangTua $orangTua): RedirectResponse
    {
        $data = $request->validate([
            'kontak_override' => ['nullable', 'string', 'max:30'],
            'terima_notifikasi' => ['boolean'],
        ]);

        $orangTua->update($data);

        return back()->with('success', 'Kontak notifikasi orang tua diperbarui.');
    }
}
