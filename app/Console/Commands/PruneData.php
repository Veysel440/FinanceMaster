<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Saklama süresi dolan kayıtları siler (ADR 0023). Silme 1000'lik
 * parçalarla yapılır: büyük tabloda uzun kilit tutulmaz.
 */
class PruneData extends Command
{
    protected $signature = 'finance:prune';

    protected $description = 'Saklama süresi dolan bildirimleri ve teknik kayıtları siler';

    public const READ_NOTIFICATION_DAYS = 180;

    public const UNREAD_NOTIFICATION_DAYS = 365;

    public const SUMMARY_LEDGER_MONTHS = 24;

    public function handle(): int
    {
        $counts = [
            'okunmuş bildirim' => $this->chunked(fn () => DB::table('notifications')
                ->whereNotNull('read_at')->where('read_at', '<', now()->subDays(self::READ_NOTIFICATION_DAYS))),
            'okunmamış bildirim' => $this->chunked(fn () => DB::table('notifications')
                ->whereNull('read_at')->where('created_at', '<', now()->subDays(self::UNREAD_NOTIFICATION_DAYS))),
            'aylık özet kaydı' => $this->chunked(fn () => DB::table('monthly_summary_deliveries')
                ->where('created_at', '<', now()->subMonths(self::SUMMARY_LEDGER_MONTHS))),
        ];

        foreach ($counts as $what => $count) {
            $this->line("{$what}: {$count} silindi");
        }

        return self::SUCCESS;
    }

    /** @param  callable(): Builder  $query */
    private function chunked(callable $query): int
    {
        $total = 0;
        do {
            $ids = $query()->limit(1000)->pluck('id')->all();
            if ($ids === []) {
                break;
            }
            $total += $query()->whereIn('id', $ids)->delete();
        } while (count($ids) === 1000);

        return $total;
    }
}
