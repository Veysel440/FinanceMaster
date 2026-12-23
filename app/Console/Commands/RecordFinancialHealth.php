<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Health\HealthHistory;
use App\Support\BusinessDate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Finansal sağlık puanının bu ayki kaydı (ADR 0061). Kaydı olan kullanıcı atlanır; kaçan gün sonra tamamlanır. */
class RecordFinancialHealth extends Command
{
    protected $signature = 'finance:record-health {--limit=500 : Bir çalıştırmada en çok kullanıcı}';

    protected $description = 'Bu ayın finansal sağlık kaydını yazar.';

    /** Bu kadar gündür hareketi olmayan hesap için kayıt tutulmaz. */
    private const ACTIVE_DAYS = 90;

    public function handle(HealthHistory $history): int
    {
        $today = BusinessDate::today();
        $users = User::where('is_demo', false)->whereNull('deletion_scheduled_at')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('financial_health_snapshots')
                ->whereColumn('user_id', 'users.id')->whereColumn('financial_health_snapshots.currency', 'users.currency')->where('month', $today->startOfMonth()->toDateString()))
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('transactions')->whereColumn('user_id', 'users.id')->where('date', '>=', $today->subDays(self::ACTIVE_DAYS)->toDateString()))
            ->orderBy('id')->limit(max(1, (int) $this->option('limit')))->get();
        $count = 0;
        foreach ($users as $user) {
            $count += $history->record($user, $today) ? 1 : 0;
        }
        $this->info("{$count} finansal sağlık kaydı yazıldı.");

        return self::SUCCESS;
    }
}
