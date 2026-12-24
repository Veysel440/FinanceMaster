<?php

namespace App\Services\Insights;

use App\Models\FinancialInsight;
use App\Models\User;
use App\Services\Health\FinancialHealth;
use App\Services\Planning\EmergencyFund;
use App\Services\Planning\SpendingPlan;
use App\Support\BusinessDate;

/**
 * Genel bakışın üst bölümü (ADR 0065): harcama planı, acil durum fonu, finansal
 * sağlık ve en önemli içgörü. Aylık özeti çağıran okur, eğilim grafiği de onu
 * kullanır; diğer ortak veriler SharedReads ile paylaşılır.
 *
 * @phpstan-import-type Bucket from SpendingProfile
 */
final class TodaySummary
{
    public function __construct(
        private SpendingPlan $plan,
        private EmergencyFund $fund,
        private FinancialHealth $health,
        private FinancialInsights $insights,
    ) {}

    /**
     * @param  array<string, Bucket>  $months  Son 12 tam ay ve bu ay (SpendingProfile::months).
     * @return array{plan: array<string, mixed>, next: array<string, mixed>|null, fund: array<string, mixed>, health: array<string, mixed>, insight: FinancialInsight|null, insight_fresh: bool}
     */
    public function for(User $user, array $months): array
    {
        $today = BusinessDate::today();
        $currency = (string) ($user->currency ?: 'TRY');
        $fund = $this->fund->for($user->id, $currency, $today, $months);
        $plan = $this->plan->for($user->id, $currency, $today);
        // Uzun süre kayıt girilmediyse arka plan hesabı durur; eski uyarı güncelmiş gibi gösterilmez.
        $fresh = substr((string) $user->getAttribute('insights_refreshed_on'), 0, 10) >= $today->subDay()->toDateString();
        $payments = array_filter($plan['items'] ?? [], fn (array $i) => $i['type'] === 'expense');

        return [
            'plan' => $plan,
            'next' => array_values($payments)[0] ?? null,
            'fund' => $fund,
            'health' => $this->health->for($user->id, $currency, $today, $months, $fund),
            // Yalnızca kayıtlı olan okunur: hesap günde bir kez arka planda ya da içgörüler sayfasında yapılır.
            'insight' => $fresh ? $this->insights->query($user)->first() : null,
            'insight_fresh' => $fresh,
        ];
    }
}
