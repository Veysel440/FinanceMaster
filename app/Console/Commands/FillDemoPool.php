<?php

namespace App\Console\Commands;

use App\Services\Demo\DemoPool;
use Illuminate\Console\Command;

/** Hazır demo havuzunu demo.pool_size'a tamamlar (demo modu kapalıysa hiçbir şey yapmaz). */
class FillDemoPool extends Command
{
    protected $signature = 'finance:demo-pool';

    protected $description = 'Hazır demo havuzunu tamamlar; dünden kalan havuz hesaplarını siler';

    public function handle(DemoPool $pool): int
    {
        $stale = $pool->pruneStale();
        $created = $pool->fill();

        $this->info("{$created} demo hesabı hazırlandı, {$stale} eski havuz hesabı silindi.");

        return self::SUCCESS;
    }
}
