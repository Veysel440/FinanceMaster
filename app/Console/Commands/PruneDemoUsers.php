<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Demo\DemoData;
use App\Services\Demo\DemoPool;
use Illuminate\Console\Command;

/**
 * Ömrü dolan demo hesaplarını (ziyaretçiye verildiği andan sayılır) ve
 * artık verilmeyecek havuz hesaplarını bütün verileriyle siler. Gerçek
 * hesaplara dokunmaz.
 */
class PruneDemoUsers extends Command
{
    protected $signature = 'finance:prune-demo-users';

    protected $description = 'Süresi dolan demo hesaplarını ve verilerini siler';

    public function handle(DemoData $data, DemoPool $pool): int
    {
        $cutoff = now()->subHours((int) config('demo.ttl_hours'));
        $count = 0;

        User::where('is_demo', true)
            ->where('demo_claimed_at', '<', $cutoff)
            ->chunkById(100, function ($users) use ($data, &$count) {
                foreach ($users as $user) {
                    $data->purge($user, deleteUser: true);
                    $count++;
                }
            });

        $stale = $pool->pruneStale();

        $this->info("{$count} demo hesabı ve {$stale} eski havuz hesabı silindi.");

        return self::SUCCESS;
    }
}
