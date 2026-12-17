<?php

namespace App\Actions\Budget;

use App\Domain\Budget\BudgetPeriods;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\BudgetPeriodStart;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Budget\BudgetCalendar;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bütçe döneminin kuralını ya da tek bir dönemin başlangıcını değiştirir
 * (ADR 0039). Bütçelerin kendisi değişmez; yalnızca hangi günlerin sayıldığı
 * değişir. Sınırları değişen bütçelerin eşik kayıtları silinir ki yeni
 * toplama göre yeniden haber verilebilsin (sınır değişikliğindeki kuralla aynı).
 *
 * Kullanıcı satırı kilitlenir: iki sekmeden gelen değişiklik sıraya girer.
 */
class ChangeBudgetPeriod
{
    public function __construct(private BudgetCalendar $calendar, private AuditLogger $audit) {}

    /** @return bool Kural değişti mi? */
    public function rule(int $userId, int $day, string $shift): bool
    {
        // Geçersiz değer burada da durur; doğrulamaya güvenilmez.
        $periods = new BudgetPeriods($day, $shift);

        return DB::transaction(function () use ($userId, $day, $shift, $periods) {
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $before = ['budget_start_day' => (int) $user->budget_start_day, 'budget_start_shift' => (string) $user->budget_start_shift];
            $after = ['budget_start_day' => $day, 'budget_start_shift' => $shift];
            if ($before === $after) {
                return false;
            }

            $user->forceFill($after)->save();
            // Elle kaydırmalar eski kuralın günlerine göreydi.
            BudgetPeriodStart::where('user_id', $userId)->delete();

            $today = BusinessDate::today();
            $old = new BudgetPeriods($before['budget_start_day'], $before['budget_start_shift']);
            $from = min($old->containing($today)->month, $periods->containing($today)->month);
            $this->forgetAlerts($userId, $from);
            $this->audit->record('budget.period', 'user', $user, $before, $after, $userId);
            self::refreshSession($user);

            return true;
        });
    }

    /**
     * @param  string  $month  "Y-m"
     * @param  string|null  $startsOn  "Y-m-d"; null ya da kuralın günü kaydırmayı kaldırır.
     */
    public function move(int $userId, string $month, ?string $startsOn): void
    {
        DB::transaction(function () use ($userId, $month, $startsOn) {
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $day = (int) $user->budget_start_day;
            $shift = (string) $user->budget_start_shift;
            $rule = new BudgetPeriods($day, $shift);
            if ($rule->isCalendar()) {
                throw ValidationException::withMessages(['starts_on' => __('budgets.period.error.calendar')]);
            }

            [$min, $max] = $rule->moveRange($month);
            if ($startsOn !== null && ($startsOn < $min || $startsOn > $max)) {
                throw ValidationException::withMessages(['starts_on' => __('budgets.period.error.range', ['days' => BudgetPeriods::MAX_MOVE])]);
            }

            // Oturumdaki kopya eski olabilir; kural kilitli satırdan okunur.
            $before = $this->calendar->of($userId, $day, $shift)->startOf($month);
            $after = $startsOn ?? $rule->startOf($month);
            if ($before === $after) {
                return;
            }

            if ($after === $rule->startOf($month)) {
                BudgetPeriodStart::where('user_id', $userId)->whereDate('month', $month.'-01')->delete();
            } else {
                DB::table('budget_period_starts')->upsert(
                    ['user_id' => $userId, 'month' => $month.'-01', 'starts_on' => $after],
                    ['user_id', 'month'],
                    ['starts_on'],
                );
            }

            // Başlangıç kayınca önceki dönemin sonu da kayar.
            $this->forgetAlerts($userId, CarbonImmutable::parse($month.'-01')->subMonth()->format('Y-m'), $month);
            $this->audit->record('budget.period', 'user', $user, [$month => $before], [$month => $after], $userId);
        });
    }

    /** Aynı istekte sonra okunan oturum kullanıcısı eski kuralı taşımasın. */
    private static function refreshSession(User $user): void
    {
        $current = Auth::user();
        if ($current instanceof User && $current !== $user && $current->is($user)) {
            $current->refresh();
        }
    }

    private function forgetAlerts(int $userId, string $from, ?string $to = null): void
    {
        $budgets = Budget::where('user_id', $userId)->where('month', '>=', $from.'-01')
            ->when($to !== null, fn ($q) => $q->where('month', '<=', $to.'-01'));
        BudgetAlert::query()->whereIn('budget_id', $budgets->select('id'))->delete();
    }
}
