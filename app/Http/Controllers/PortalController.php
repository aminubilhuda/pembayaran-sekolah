<?php

namespace App\Http\Controllers;

use App\Models\NotifikasiLog;
use App\Models\OrangTua;
use App\Models\Pembayaran;
use App\Models\RekeningSekolah;
use App\Models\Siswa;
use App\Models\Tagihan;
use App\Services\Pembayaran\PembayaranService;
use App\Services\Support\FormatHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PortalController extends Controller
{
    public function __construct(private PembayaranService $pembayaranService) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $children = collect();

        if ($user->hasRole('orang_tua')) {
            $children = $user->anak()->with(['jurusan', 'saldoSiswa', 'orangTua'])->get();
        } elseif ($user->siswa_id) {
            $children = Siswa::with(['jurusan', 'saldoSiswa', 'orangTua'])->where('id', $user->siswa_id)->get();
        }

        $selectedSiswaId = $request->integer('siswa_id') ?: $children->first()?->id;
        $activeChild = $selectedSiswaId
            ? ($children->firstWhere('id', $selectedSiswaId) ?? $children->first())
            : $children->first();

        $tagihan = collect();
        $pembayaran = collect();
        $orangTuaList = collect();

        if ($activeChild) {
            if (! $user->canAccessSiswa($activeChild->id)) {
                abort(403);
            }

            $tagihan = Tagihan::with(['jenisTagihan', 'tahun'])
                ->where('siswa_id', $activeChild->id)
                ->aktif()
                ->orderBy('jatuh_tempo')
                ->get()
                ->map(fn (Tagihan $t) => [
                    'id' => $t->id,
                    'komponen' => $t->jenisTagihan?->nama ?? '-',
                    'keterangan' => $t->keterangan,
                    'nominal_awal' => (int) $t->nominal_awal,
                    'potongan' => (int) $t->potongan,
                    'is_gratis' => (bool) $t->is_gratis,
                    'nominal_tagihan' => (int) $t->nominal_tagihan,
                    'terbayar' => (int) $t->terbayar,
                    'sisa' => (int) $t->sisa,
                    'jatuh_tempo' => FormatHelper::tanggal($t->jatuh_tempo),
                    'hari_terlambat' => $t->hari_terlambat,
                    'status' => $t->status_tampil,
                ]);

            $pembayaran = Pembayaran::with(['alokasi.tagihan', 'rekening'])
                ->where('siswa_id', $activeChild->id)
                ->orderByDesc('tanggal')
                ->get()
                ->map(fn (Pembayaran $p) => [
                    'id' => $p->id,
                    'nomor_kuitansi' => $p->nomor_kuitansi,
                    'tanggal' => FormatHelper::tanggal($p->tanggal) . ' ' . $p->tanggal->format('H:i'),
                    'metode' => $p->metode,
                    'total' => (int) $p->total,
                    'status' => $p->status,
                    'alasan_tolak' => $p->alasan_tolak,
                    'rekening' => $p->rekening ? ($p->rekening->bank . ' - ' . $p->rekening->no_rekening) : null,
                    'rincian' => $p->alokasi->map(fn ($a) => $a->tagihan?->keterangan)->filter()->implode(', '),
                ]);

            $orangTuaList = $activeChild->orangTua->map(fn (OrangTua $o) => [
                'id' => $o->id,
                'hubungan' => $o->hubungan,
                'nama' => $o->nama,
                'kontak' => FormatHelper::maskPhone($o->kontak_aktif),
                'terima_notifikasi' => $o->terima_notifikasi,
            ]);
        }

        $notifikasi = NotifikasiLog::where('user_id', $user->id)
            ->where('kanal', 'IN_APP')
            ->orderByDesc('created_at')
            ->limit(15)
            ->get()
            ->map(fn (NotifikasiLog $n) => [
                'id' => $n->id,
                'judul' => $n->judul,
                'pesan' => $n->pesan,
                'read_at' => $n->read_at?->format('d M Y H:i'),
                'waktu' => $n->created_at->diffForHumans(),
            ]);

        return Inertia::render('Portal/Index', [
            'children' => $children->map(fn (Siswa $c) => [
                'id' => $c->id,
                'nis' => $c->nis,
                'nama' => $c->nama,
                'kelas' => $c->kelasAktif()?->nama_kelas ?? '-',
                'jurusan' => $c->jurusan?->nama ?? '-',
                'saldo' => (int) ($c->saldoSiswa?->saldo ?? 0),
            ]),
            'activeChild' => $activeChild ? [
                'id' => $activeChild->id,
                'nis' => $activeChild->nis,
                'nama' => $activeChild->nama,
                'kelas' => $activeChild->kelasAktif()?->nama_kelas ?? '-',
                'jurusan' => $activeChild->jurusan?->nama ?? '-',
                'saldo' => (int) ($activeChild->saldoSiswa?->saldo ?? 0),
                'total_kurang' => (int) $tagihan->sum('sisa'),
                'total_tunggakan' => (int) $tagihan->where('hari_terlambat', '>', 0)->sum('sisa'),
                'jatuh_tempo_terdekat' => $tagihan->firstWhere('sisa', '>', 0),
            ] : null,
            'tagihan' => $tagihan,
            'pembayaran' => $pembayaran,
            'orangTuaList' => $orangTuaList,
            'rekeningList' => RekeningSekolah::where('is_aktif', true)->orderByDesc('is_default')->get(),
            'notifikasi' => $notifikasi,
        ]);
    }

    public function submitTransfer(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'siswa_id' => ['required', 'exists:siswa,id'],
            'tagihan_ids' => ['required', 'array', 'min:1'],
            'tagihan_ids.*' => ['integer', 'exists:tagihan,id'],
            'rekening_id' => ['required', 'exists:rekening_sekolah,id'],
            'tanggal_transfer' => ['required', 'date'],
            'no_referensi' => ['nullable', 'string', 'max:100'],
            'nominal_transfer' => ['required', 'integer', 'min:1000'],
            'bukti' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'catatan' => ['nullable', 'string', 'max:300'],
        ]);

        if (! $user->canAccessSiswa((int) $data['siswa_id'])) {
            abort(403, 'Anda tidak berhak mengajukan pembayaran untuk siswa ini.');
        }

        $bills = Tagihan::where('siswa_id', $data['siswa_id'])
            ->whereIn('id', $data['tagihan_ids'])
            ->belumLunas()
            ->orderBy('jatuh_tempo')
            ->get();

        if ($bills->isEmpty()) {
            return back()->with('error', 'Tagihan yang dipilih sudah lunas.');
        }

        // Allocate transfer amount across selected bills in due-date order (supports partial on last/single bill)
        $remaining = (int) $data['nominal_transfer'];
        $alokasi = [];
        foreach ($bills as $bill) {
            if ($remaining <= 0) {
                break;
            }
            $pay = min($remaining, (int) $bill->sisa);
            $alokasi[] = ['tagihan_id' => $bill->id, 'nominal' => $pay];
            $remaining -= $pay;
        }

        $buktiPath = $request->file('bukti')->store('bukti', 'local');

        try {
            $pembayaran = $this->pembayaranService->create([
                'siswa_id' => (int) $data['siswa_id'],
                'metode' => 'TRANSFER',
                'alokasi' => $alokasi,
                'uang_diterima' => (int) $data['nominal_transfer'],
                'rekening_id' => (int) $data['rekening_id'],
                'tanggal_transfer' => $data['tanggal_transfer'],
                'no_referensi' => $data['no_referensi'] ?? null,
                'bukti_path' => $buktiPath,
                'catatan' => $data['catatan'] ?? 'Diajukan mandiri melalui Portal Siswa/Orang Tua',
                'langsung_setujui' => false,
            ], $user->id);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Bukti transfer berhasil diunggah ({$pembayaran->nomor_kuitansi}) dan menunggu verifikasi Bendahara.");
    }

    public function updatePreferensi(Request $request, OrangTua $orangTua): RedirectResponse
    {
        if (! $request->user()->canAccessSiswa($orangTua->siswa_id)) {
            abort(403);
        }

        $data = $request->validate([
            'terima_notifikasi' => ['required', 'boolean'],
        ]);

        $orangTua->update($data);

        return back()->with('success', 'Preferensi notifikasi diperbarui.');
    }
}
