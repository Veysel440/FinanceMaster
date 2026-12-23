<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Insights\FinancialInsights;
use App\Support\BusinessDate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Bugün hesaplanmamış içgörüler (ADR 0062); yalnızca son günlerde kayıt giren kullanıcılar. */
class RefreshFinancialInsights extends Command
{
    protected $signature = 'finance:refresh-insights {--limit=500 : Bir çalıştırmada en çok kullanıcı}';

    protected $description = 'Finansal içgörüleri günceller.';

    /** Daha uzun süredir kayıt girmeyen kullanıcının içgörüleri sayfayı açınca hesaplanır. */
    private const ACTIVE_DAYS = 14;

    public function handle(FinancialInsights $insights): int
    {
        $today = BusinessDate::today();
        $users = User::where('is_demo', false)->whereNull('deletion_scheduled_at')
            ->where(fn ($q) => $q->whereNull('insights_refreshed_on')->orWhere('insights_refreshed_on', '<', $today->toDateString()))
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('transactions')->whereColumn('user_id', 'users.id')->where('date', '>=', $today->subDays(self::ACTIVE_DAYS)->toDateString()))
            ->orderBy('id')->limit(max(1, (int) $this->option('limit')))->get();
        foreach ($users as $user) {
            $insights->refresh($user, $today);
        }
        $this->info("{$users->count()} kullanıcının içgörüleri güncellendi.");

        return self::SUCCESS;
    }
}
