<?php

namespace App\Console\Commands;

use App\Services\Notifikasi\NotifikasiService;
use Illuminate\Console\Command;

class RetryWhatsappCommand extends Command
{
    protected $signature = 'sipay:retry-wa {--limit=100 : Jumlah maksimum antrean WA yang dicoba ulang}';

    protected $description = 'Kirim ulang antrean notifikasi WhatsApp berstatus PENDING atau GAGAL saat koneksi internet pulih';

    public function handle(NotifikasiService $notifikasiService): int
    {
        try {
            $res = $notifikasiService->retryFailedWhatsapp((int) $this->option('limit'));
            $this->info("Retry WhatsApp selesai: {$res['sent']} terkirim, {$res['failed']} gagal (dari {$res['processed']} antrean).");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
