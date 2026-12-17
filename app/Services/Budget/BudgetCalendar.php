<?php

namespace App\Services\Budget;

use App\Domain\Budget\BudgetPeriods;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Kullanıcının bütçe dönemleri. Sonuç saklanmaz: kuyruk işçisi gibi uzun
 * yaşayan süreçlerde eski ayar kalmasın. Takvim ayı kullananda (varsayılan)
 * oturumdaki kullanıcı için hiç sorgu çalışmaz; maaş günü seçende bir sorgu.
 */
class BudgetCalendar
{
    public function for(int $userId): BudgetPeriods
    {
        $user = Auth::user();
        if (! $user instanceof User || $user->id !== $userId || ! array_key_exists('budget_start_day', $user->getAttributes())) {
            $user = User::query()->toBase()->where('id', $userId)->first(['budget_start_day', 'budget_start_shift']);
        }

        return $this->of($userId, (int) ($user->budget_start_day ?? 1), (string) ($user->budget_start_shift ?? 'none'));
    }

    /** Kuralı çağıran okuduysa (ör. kilitli satırdan): yalnızca elle kaydırmalar eklenir. */
    public function of(int $userId, int $day, string $shift): BudgetPeriods
    {
        // Takvim ayında kaydırma yapılamaz (ChangeBudgetPeriod siler), sorgu gerekmez.
        if ($day === 1 && $shift === 'none') {
            return new BudgetPeriods;
        }

        $moved = [];
        foreach (DB::table('budget_period_starts')->where('user_id', $userId)->get(['month', 'starts_on']) as $row) {
            $moved[substr((string) $row->month, 0, 7)] = substr((string) $row->starts_on, 0, 10);
        }

        return new BudgetPeriods($day, $shift, $moved);
    }
}
