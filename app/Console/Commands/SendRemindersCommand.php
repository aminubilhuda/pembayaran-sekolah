<?php

namespace App\Console\Commands;

use App\Services\Notifikasi\NotifikasiService;
use Illuminate\Console\Command;

class SendRemindersCommand extends Command
{
    protected $signature = 'sipay:send-reminders';

    protected $description = 'Kirim pengingat jatuh tempo dan tunggakan sesuai aturan pengingat aktif';

    public function handle(NotifikasiService $notifikasi): int
    {
        $res = $notifikasi->processScheduledReminders();
        $this->info('Pengingat diproses: ' . ($res['sent'] ?? 0) . ' tagihan.');

        return self::SUCCESS;
    }
}
