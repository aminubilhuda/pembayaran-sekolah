<?php

namespace App\Services\Notifikasi;

use App\Models\AturanPengingat;
use App\Models\NotifikasiLog;
use App\Models\Pengaturan;
use App\Models\Siswa;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\Support\FormatHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

class NotifikasiService
{
    public function notifyUser(
        User $user,
        string $judul,
        string $pesan,
        ?int $siswaId = null,
        array $payload = []
    ): NotifikasiLog {
        return NotifikasiLog::create([
            'user_id' => $user->id,
            'siswa_id' => $siswaId,
            'penerima_kontak' => $user->kontak,
            'kanal' => 'IN_APP',
            'judul' => $judul,
            'pesan' => $pesan,
            'payload_json' => $payload,
            'status' => 'TERKIRIM',
            'sent_at' => now(),
        ]);
    }

    public function notifyRole(string $roleName, string $judul, string $pesan, ?int $siswaId = null, array $payload = []): void
    {
        $users = User::role($roleName)->where('is_active', true)->get();
        foreach ($users as $user) {
            $this->notifyUser($user, $judul, $pesan, $siswaId, $payload);
        }
    }

    public function notifySiswaAndParents(
        Siswa $siswa,
        string $judul,
        string $pesan,
        array $payload = [],
        bool $sendWhatsapp = false
    ): void {
        $siswa->loadMissing(['akunSiswa', 'akunOrangTua', 'orangTua']);

        if ($siswa->akunSiswa && $siswa->akunSiswa->is_active) {
            $this->notifyUser($siswa->akunSiswa, $judul, $pesan, $siswa->id, $payload);
        }

        foreach ($siswa->akunOrangTua as $parentUser) {
            if ($parentUser->is_active) {
                $this->notifyUser($parentUser, $judul, $pesan, $siswa->id, $payload);
            }
        }

        if ($sendWhatsapp) {
            $phone = $siswa->preferredParentContact();
            if ($phone) {
                $this->sendWhatsapp($phone, $judul, $pesan, $siswa->id, $payload);
            }
        }
    }

    /**
     * Pluggable WhatsApp notification sender (FR-NTF-02, FR-NTF-05).
     * Logs delivery status cleanly even when WA gateway URL is not yet configured.
     */
    public function sendWhatsapp(
        string $phone,
        string $judul,
        string $pesan,
        ?int $siswaId = null,
        array $payload = []
    ): NotifikasiLog {
        $gatewayUrl = Pengaturan::getValue('wa_gateway_url');
        $gatewayToken = Pengaturan::getValue('wa_gateway_token');

        $status = 'PENDING';
        $error = null;
        $sentAt = null;

        if ($gatewayUrl) {
            try {
                $res = Http::timeout(10)
                    ->withHeaders(array_filter([
                        'Authorization' => $gatewayToken ? 'Bearer ' . $gatewayToken : null,
                        'Accept' => 'application/json',
                    ]))
                    ->post($gatewayUrl, [
                        'target' => $this->normalizePhone($phone),
                        'message' => $pesan,
                    ]);

                if ($res->successful()) {
                    $status = 'TERKIRIM';
                    $sentAt = now();
                } else {
                    $status = 'GAGAL';
                    $error = 'HTTP ' . $res->status() . ': ' . substr($res->body(), 0, 200);
                }
            } catch (\Throwable $e) {
                $status = 'GAGAL';
                $error = $e->getMessage();
            }
        } else {
            // Gateway belum dikonfigurasi: simpan di log sebagai PENDING agar dapat di-retry setelah gateway aktif
            $status = 'PENDING';
            $error = 'Gateway WhatsApp belum dikonfigurasi di Pengaturan.';
        }

        return NotifikasiLog::create([
            'siswa_id' => $siswaId,
            'penerima_kontak' => $phone,
            'kanal' => 'WHATSAPP',
            'judul' => $judul,
            'pesan' => $pesan,
            'payload_json' => $payload,
            'status' => $status,
            'error_message' => $error,
            'sent_at' => $sentAt,
        ]);
    }

    public function renderTemplate(string $template, array $vars): string
    {
        $replacements = [];
        foreach ($vars as $k => $v) {
            $replacements['{' . $k . '}'] = (string) $v;
        }

        return strtr($template, $replacements);
    }

    /**
     * Run scheduled due-date reminders per AturanPengingat (FR-NTF-03).
     */
    public function processScheduledReminders(): array
    {
        $rules = AturanPengingat::where('is_aktif', true)->get();
        $today = Carbon::today();
        $sent = 0;

        foreach ($rules as $rule) {
            // offset_hari: -7 means 7 days before due date => jatuh_tempo = today + 7 days
            // offset_hari: +7 means 7 days overdue => jatuh_tempo = today - 7 days
            $targetDueDate = $today->copy()->subDays($rule->offset_hari)->toDateString();

            $bills = Tagihan::with(['siswa.orangTua', 'siswa.akunSiswa', 'siswa.akunOrangTua', 'kelasSnapshot'])
                ->belumLunas()
                ->whereDate('jatuh_tempo', $targetDueDate)
                ->get();

            foreach ($bills as $bill) {
                $alreadySentCount = NotifikasiLog::where('siswa_id', $bill->siswa_id)
                    ->where('payload_json->tagihan_id', $bill->id)
                    ->where('payload_json->aturan_id', $rule->id)
                    ->count();

                if ($alreadySentCount >= $rule->frekuensi_maks) {
                    continue;
                }

                $pesan = $this->renderTemplate($rule->template_pesan, [
                    'nama_siswa' => $bill->siswa->nama,
                    'kelas' => $bill->kelasSnapshot?->nama_kelas ?? '-',
                    'tagihan' => $bill->keterangan,
                    'nominal' => FormatHelper::rupiah($bill->sisa),
                    'jatuh_tempo' => FormatHelper::tanggal($bill->jatuh_tempo),
                    'link' => url('/portal'),
                ]);

                $payload = ['tagihan_id' => $bill->id, 'aturan_id' => $rule->id];
                $useWa = in_array($rule->kanal, ['WHATSAPP', 'BOTH'], true);

                if (in_array($rule->kanal, ['IN_APP', 'BOTH'], true)) {
                    $this->notifySiswaAndParents($bill->siswa, $rule->nama, $pesan, $payload, $useWa);
                } elseif ($useWa) {
                    $phone = $bill->siswa->preferredParentContact();
                    if ($phone) {
                        $this->sendWhatsapp($phone, $rule->nama, $pesan, $bill->siswa_id, $payload);
                    }
                }
                $sent++;
            }
        }

        return ['sent' => $sent];
    }

    /**
     * Send bulk arrears reminder to parents of overdue students in selected class/jurusan (FR-NTF-08, FR-KLS-08).
     */
    public function sendBulkArrearsReminder(array $siswaIds, string $customTemplate, string $kanal = 'BOTH'): int
    {
        $students = Siswa::with(['orangTua', 'akunSiswa', 'akunOrangTua', 'riwayatKelas.kelas'])
            ->whereIn('id', $siswaIds)
            ->get();

        $count = 0;
        foreach ($students as $siswa) {
            $overdueBills = Tagihan::where('siswa_id', $siswa->id)->menunggak()->get();
            if ($overdueBills->isEmpty()) {
                continue;
            }

            $totalKurang = (int) $overdueBills->sum('sisa');
            $daftarTagihan = $overdueBills->pluck('keterangan')->take(5)->implode(', ');
            if ($overdueBills->count() > 5) {
                $daftarTagihan .= ' (+' . ($overdueBills->count() - 5) . ' lainnya)';
            }

            $kelasNama = $siswa->kelasAktif()?->nama_kelas ?? '-';
            $pesan = $this->renderTemplate($customTemplate, [
                'nama_siswa' => $siswa->nama,
                'kelas' => $kelasNama,
                'tagihan' => $daftarTagihan,
                'nominal' => FormatHelper::rupiah($totalKurang),
                'jatuh_tempo' => FormatHelper::tanggal($overdueBills->min('jatuh_tempo')),
                'link' => url('/portal'),
            ]);

            $useWa = in_array($kanal, ['WHATSAPP', 'BOTH'], true);
            $this->notifySiswaAndParents($siswa, 'Pengingat Tunggakan Pembayaran Sekolah', $pesan, [
                'type' => 'bulk_arrears',
                'total_kurang' => $totalKurang,
            ], $useWa);
            $count++;
        }

        return $count;
    }

    /**
     * Retry queued/failed WhatsApp logs when internet/gateway comes back online.
     *
     * @return array{processed: int, sent: int, failed: int}
     */
    public function retryFailedWhatsapp(int $limit = 100): array
    {
        $gatewayUrl = Pengaturan::getValue('wa_gateway_url');
        $gatewayToken = Pengaturan::getValue('wa_gateway_token');

        if (! $gatewayUrl) {
            throw new \RuntimeException('Gateway WhatsApp belum dikonfigurasi di Pengaturan.');
        }

        $logs = NotifikasiLog::where('kanal', 'WHATSAPP')
            ->whereIn('status', ['PENDING', 'GAGAL'])
            ->whereNotNull('penerima_kontak')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $sent = 0;
        $failed = 0;

        foreach ($logs as $log) {
            try {
                $res = Http::timeout(10)
                    ->withHeaders(array_filter([
                        'Authorization' => $gatewayToken ? 'Bearer ' . $gatewayToken : null,
                        'Accept' => 'application/json',
                    ]))
                    ->post($gatewayUrl, [
                        'target' => $this->normalizePhone((string) $log->penerima_kontak),
                        'message' => $log->pesan,
                    ]);

                if ($res->successful()) {
                    $log->update([
                        'status' => 'TERKIRIM',
                        'error_message' => null,
                        'sent_at' => now(),
                    ]);
                    $sent++;
                } else {
                    $log->update([
                        'status' => 'GAGAL',
                        'error_message' => 'HTTP ' . $res->status() . ': ' . substr($res->body(), 0, 200),
                    ]);
                    $failed++;
                }
            } catch (\Throwable $e) {
                $log->update([
                    'status' => 'GAGAL',
                    'error_message' => $e->getMessage(),
                ]);
                $failed++;
            }
        }

        return [
            'processed' => $logs->count(),
            'sent' => $sent,
            'failed' => $failed,
        ];
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        return $digits;
    }
}
