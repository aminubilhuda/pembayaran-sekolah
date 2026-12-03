<?php

namespace App\Http\Controllers;

use App\Models\NotifikasiLog;
use App\Services\Notifikasi\NotifikasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotifikasiController extends Controller
{
    public function __construct(private NotifikasiService $notifikasi) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $query = NotifikasiLog::with(['siswa', 'user'])
            ->when(! $user->hasRole(['admin', 'bendahara']), fn ($q) => $q->where('user_id', $user->id))
            ->orderByDesc('created_at');

        $logs = $query->paginate(25)->withQueryString()->through(fn (NotifikasiLog $n) => [
            'id' => $n->id,
            'judul' => $n->judul,
            'pesan' => $n->pesan,
            'kanal' => $n->kanal,
            'kontak' => $n->penerima_kontak,
            'siswa_nama' => $n->siswa?->nama,
            'status' => $n->status,
            'error' => $n->error_message,
            'read_at' => $n->read_at?->format('d M Y H:i'),
            'waktu' => $n->created_at->format('d M Y H:i'),
        ]);

        $failedWaCount = NotifikasiLog::where('kanal', 'WHATSAPP')
            ->whereIn('status', ['PENDING', 'GAGAL'])
            ->count();

        return Inertia::render('Notifikasi/Index', [
            'logs' => $logs,
            'failedWaCount' => $failedWaCount,
        ]);
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        NotifikasiLog::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'status' => 'DIBACA']);

        return back()->with('success', 'Semua notifikasi ditandai telah dibaca.');
    }

    public function runReminders(): RedirectResponse
    {
        $res = $this->notifikasi->processScheduledReminders();

        return back()->with('success', 'Pengingat jatuh tempo dijalankan: ' . ($res['sent'] ?? 0) . ' notifikasi diproses.');
    }

    public function retryWhatsapp(): RedirectResponse
    {
        try {
            $res = $this->notifikasi->retryFailedWhatsapp();

            return back()->with(
                'success',
                "Retry WhatsApp selesai: {$res['sent']} terkirim, {$res['failed']} gagal (dari {$res['processed']} antrean)."
            );
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
