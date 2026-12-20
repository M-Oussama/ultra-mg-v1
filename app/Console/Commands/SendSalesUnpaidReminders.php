<?php

namespace App\Console\Commands;

use App\Services\SalesUnpaidReminderService;
use Illuminate\Console\Command;

class SendSalesUnpaidReminders extends Command
{
    protected $signature = 'sales:send-unpaid-reminders';

    protected $description = 'Send each account its configured daily unpaid sales invoice reminder';

    public function handle(SalesUnpaidReminderService $service): int
    {
        $sent = $service->sendDueReminders();
        $this->info("Sent {$sent} unpaid sales reminder(s).");

        return self::SUCCESS;
    }
}
