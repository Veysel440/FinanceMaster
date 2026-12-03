<?php

namespace App\Console\Commands;

use App\Services\BudgetAlertRelay;
use Illuminate\Console\Command;

/**
 * Outbox'ta bekleyen bütçe uyarılarını gönderir. Normalde uyarılar istek
 * commit edilir edilmez gider; bu komut o anda başarısız olanların yedeğidir.
 */
class DeliverBudgetAlerts extends Command
{
    protected $signature = 'finance:deliver-budget-alerts';

    protected $description = 'Bekleyen bütçe uyarılarını (outbox) gönderir';

    public function handle(BudgetAlertRelay $relay): int
    {
        $sent = $relay->deliver();
        $this->info("{$sent} bütçe uyarısı gönderildi.");

        return self::SUCCESS;
    }
}
