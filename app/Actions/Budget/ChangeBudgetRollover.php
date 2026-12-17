<?php

namespace App\Actions\Budget;

use App\Domain\Budget\RolloverRule;
use App\Models\Budget;
use App\Models\BudgetRollover;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Budget\BudgetCalendar;
use App\Services\Budget\Rollovers;
use Illuminate\Support\Facades\DB;

/**
 * Bir bütçe kategorisinin devir kuralını kurar, değiştirir ya da kaldırır
 * (ADR 0041). Bütçelerin kendisi değişmez. Kullanıcı satırı kilitlenir: iki
 * sekmeden gelen değişiklik sıraya girer.
 */
class ChangeBudgetRollover
{
    public function __construct(private Rollovers $rollovers, private BudgetCalendar $calendar, private AuditLogger $audit) {}

    /** @return bool Kural değişti mi? */
    public function set(Budget $budget, ?RolloverRule $rule): bool
    {
        return DB::transaction(function () use ($budget, $rule) {
            $userId = (int) $budget->user_id;
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $row = BudgetRollover::where('user_id', $userId)->where('category_id', $budget->category_id)->first();
            $before = $row === null ? [] : $this->describe($row);

            if ($rule === null) {
                $row?->delete();
                $after = [];
            } else {
                $row ??= new BudgetRollover;
                $row->forceFill([
                    'user_id' => $userId,
                    'category_id' => $budget->category_id,
                    'currency' => $budget->currency,
                    'mode' => $rule->mode,
                    'cap_minor' => $rule->cap,
                    'starts_month' => $rule->starts.'-01',
                ])->save();
                $after = $this->describe($row);
            }
            if ($before === $after) {
                return false;
            }

            $this->rollovers->forgetAlerts($userId, [(int) $budget->category_id], $this->calendar->for($userId));
            $this->audit->record('budget.rollover', 'user', $user, $before, $after, $userId);

            return true;
        });
    }

    /** @return array<string, int|string|null> */
    private function describe(BudgetRollover $row): array
    {
        return [
            'category_id' => $row->category_id,
            'mode' => $row->mode->value,
            'cap_minor' => $row->cap_minor,
            'currency' => $row->currency,
            'starts_month' => $row->starts_month->format('Y-m'),
        ];
    }
}
