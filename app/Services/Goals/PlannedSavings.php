<?php

namespace App\Services\Goals;

use App\Domain\Money\Currency;
use App\Models\GoalAutosave;
use Carbon\CarbonImmutable;

/** Otomatik birikim planlarının önümüzdeki günlerde ayıracağı tutarlar; hiçbir şey yazmaz. */
final class PlannedSavings
{
    public function __construct(private GoalAutosaver $autosaver) {}

    /** @return list<array{date: CarbonImmutable, goal_id: int, title: string, amount_minor: int, from_account_id: int|null, to_account_id: int|null}> */
    public function until(int $userId, string $currency, CarbonImmutable $to, CarbonImmutable $today): array
    {
        $plans = GoalAutosave::with('goal')->where('user_id', $userId)->whereNull('paused_at')->where('next_run_on', '<=', $to->toDateString())
            ->whereHas('goal', fn ($q) => $q->where('currency', $currency)->whereNull('archived_at'))->orderBy('next_run_on')->orderBy('id')->get();

        $items = [];
        foreach ($plans as $plan) {
            // Hesabı silinmiş plan çalışmaz.
            if ($plan->goal === null || $plan->needsAccounts()) {
                continue;
            }
            $left = $plan->goal->remaining()->minor;
            // Yüzdeli planda gelecek ayların geliri bilinmez: ilk çalışmanın tutarı sürer.
            $amount = $plan->mode === GoalAutosave::PERCENT ? $this->autosaver->percentOfIncome($plan, Currency::from($currency)) : (int) $plan->amount_minor;
            for ($run = $plan->next_run_on; $run->toDateString() <= $to->toDateString(); $run = $run->addMonthNoOverflow()) {
                $minor = min($left, $amount);
                if ($minor <= 0) {
                    break;
                }
                $left -= $minor;
                $items[] = [
                    'date' => $run->toDateString() < $today->toDateString() ? $today : $run, 'goal_id' => $plan->goal->id, 'title' => (string) $plan->goal->title, 'amount_minor' => $minor,
                    'from_account_id' => $plan->from_account_id, 'to_account_id' => $plan->to_account_id,
                ];
            }
        }

        return $items;
    }
}
