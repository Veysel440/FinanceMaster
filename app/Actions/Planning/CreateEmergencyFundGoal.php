<?php

namespace App\Actions\Planning;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Exceptions\DomainConflict;
use App\Models\EmergencyFundSetting;
use App\Models\Goal;
use App\Models\User;
use App\Services\GoalService;
use App\Services\Planning\EmergencyFund;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;

/**
 * Kullanıcı isteyince fonun hedef tutarı için bağlı bir birikim hedefi açar;
 * hesaplardaki para taşınmaz, fon tutarı değişmez.
 */
final class CreateEmergencyFundGoal
{
    /** Hedef tarihi bilinmiyorsa bir yıl. */
    private const DEFAULT_MONTHS = 12;

    public function __construct(private EmergencyFund $fund, private GoalService $goals) {}

    public function handle(User $user): Goal
    {
        $currency = Currency::from((string) $user->currency);
        $today = BusinessDate::today();

        return DB::transaction(function () use ($user, $currency, $today) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $f = $this->fund->for($user->id, $currency->value, $today);
            if ($f['status'] !== 'ok' || $f['missing_minor'] === 0 || $f['goal'] !== null) {
                throw new DomainConflict('emergency_goal_unavailable', __('fund.goal.unavailable'));
            }
            $goal = $this->goals->createGoal([
                'title' => __('fund.goal.name'),
                'target_amount' => Money::ofMinor($f['target_minor'], $currency)->toDecimal(),
                'current_amount' => Money::ofMinor($f['fund_minor'], $currency)->toDecimal(),
                'end_date' => ($f['reached_on'] ?? $today->addMonthsNoOverflow(self::DEFAULT_MONTHS))->toDateString(),
            ]);
            EmergencyFundSetting::updateOrCreate(['user_id' => $user->id, 'currency' => $currency->value], ['goal_id' => $goal->id]);

            return $goal;
        });
    }
}
