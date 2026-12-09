<?php

namespace App\Console\Commands;

use App\Services\Insights\SpendingAnomalies;
use Illuminate\Console\Command;

/** Yeni giderlerde olağandışı harcama arar (ADR 0026). */
class ScanSpendingAnomalies extends Command
{
    protected $signature = 'finance:scan-spending';

    protected $description = 'Yeni giderlerde olağandışı harcamaları bulur ve uyarır.';

    public function handle(SpendingAnomalies $anomalies): int
    {
        $count = $anomalies->scan();
        $this->info("{$count} olağandışı harcama uyarısı yazıldı.");

        return self::SUCCESS;
    }
}
