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

    /** Hatırlatma defteri: hatırlatma en çok 7 gün önce gider; 90 gün sonra kayda gerek kalmaz. */
    public const REMINDER_LEDGER_DAYS = 90;

    /** Olağandışı harcama uyarı kaydı (ADR 0026); imleç geri gitmediği için yeniden uyarı üretmez. */
    public const SPENDING_ALERT_DAYS = 180;

    /**
     * Bildirilmiş ama gizlenmemiş seri kaydı (ADR 0027). Süresi dolunca seri hâlâ
     * kuralsızsa yeni bir kayıtla bir kez daha önerilebilir; gizlenen seri silinmez.
     */
    public const RECURRING_NOTICE_DAYS = 365;

    /** Enflasyon bildirim kaydı (ADR 0028): ay başına bir; 400 gün sonra aynı ay bir daha gelmez. */
    public const INFLATION_NOTICE_DAYS = 400;

    /** Kapanmış içgörüler (ADR 0062); açık olanlar silinmez. */
    public const INSIGHT_DAYS = 400;

    /** Elle eklenip kullanılmayan hisse (ADR 0077). Listeden gelenler silinmez. */
    public const UNUSED_STOCK_DAYS = 7;

    public function handle(): int
    {
        $counts = [
            'okunmuş bildirim' => $this->chunked(fn () => DB::table('notifications')
                ->whereNotNull('read_at')->where('read_at', '<', now()->subDays(self::READ_NOTIFICATION_DAYS))),
            'okunmamış bildirim' => $this->chunked(fn () => DB::table('notifications')
                ->whereNull('read_at')->where('created_at', '<', now()->subDays(self::UNREAD_NOTIFICATION_DAYS))),
            'aylık özet kaydı' => $this->chunked(fn () => DB::table('monthly_summary_deliveries')
                ->where('created_at', '<', now()->subMonths(self::SUMMARY_LEDGER_MONTHS))),
            'ödeme hatırlatma kaydı' => $this->chunked(fn () => DB::table('payment_reminders')
                ->where('created_at', '<', now()->subDays(self::REMINDER_LEDGER_DAYS))),
            'harcama uyarı kaydı' => $this->chunked(fn () => DB::table('spending_alerts')
                ->where('created_at', '<', now()->subDays(self::SPENDING_ALERT_DAYS))),
            'düzenli işlem öneri kaydı' => $this->chunked(fn () => DB::table('recurring_suggestion_notices')
                ->whereNull('dismissed_at')->where('created_at', '<', now()->subDays(self::RECURRING_NOTICE_DAYS))),
            'kapanmış içgörü' => $this->chunked(fn () => DB::table('financial_insights')
                ->whereNotNull('resolved_at')->where('updated_at', '<', now()->subDays(self::INSIGHT_DAYS))),
            'enflasyon bildirim kaydı' => $this->chunked(fn () => DB::table('inflation_notices')
                ->where('created_at', '<', now()->subDays(self::INFLATION_NOTICE_DAYS))),
            // Birinin kaydı olan hisse silinmez (ADR 0078).
            'elle eklenmiş hisse' => $this->chunked(fn () => DB::table('stocks')
                ->whereNull('figi')->where('created_at', '<', now()->subDays(self::UNUSED_STOCK_DAYS))
                ->whereNotExists(fn (Builder $q) => $q->from('stock_trades')->whereColumn('stock_id', 'stocks.id'))
                ->whereNotExists(fn (Builder $q) => $q->from('stock_events')->whereColumn('stock_id', 'stocks.id'))
                ->whereNotExists(fn (Builder $q) => $q->from('stock_prices')->whereColumn('stock_id', 'stocks.id'))
                ->whereNotExists(fn (Builder $q) => $q->from('transactions')->whereColumn('stock_id', 'stocks.id'))
                ->whereNotExists(fn (Builder $q) => $q->from('stock_levels')->whereColumn('stock_id', 'stocks.id'))),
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
