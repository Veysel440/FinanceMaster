<?php

namespace App\Console\Commands;

use App\Services\Inflation\InflationNotifier;
use App\Support\BusinessDate;
use Illuminate\Console\Command;

/** Yeni TÜFE ayı için kişisel enflasyon bildirimi gönderir (ADR 0028). */
class NotifyInflation extends Command
{
    protected $signature = 'finance:notify-inflation';

    protected $description = 'Yeni açıklanan TÜFE ile kullanıcıların kişisel enflasyonunu bildirir.';

    public function handle(InflationNotifier $notifier): int
    {
        $count = $notifier->run(BusinessDate::today());
        $this->info("{$count} kullanıcıya enflasyon bildirimi gönderildi.");

        return self::SUCCESS;
    }
}
