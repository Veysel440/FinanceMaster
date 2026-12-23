<?php

namespace App\Services\Planning;

use App\Models\Account;
use App\Models\InstallmentPlan;
use App\Models\Loan;
use App\Models\PersonalDebt;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use Carbon\CarbonImmutable;

/**
 * Henüz yazılmamış (planlanan) gelir/giderler: tekrarlayan kuralların
 * tekrarları ve tutarı beklenen faturalar, kredi kartı ve kredi taksitleri, günü belli elden borçlar
 * (ADR 0043). Takvim ve nakit akışı tahmini aynı
 * listeyi kullanır. Durdurulmuş kurallar, bitmiş ya da iptal edilmiş
 * taksitler ve arşivlenmiş hesapların kuralları ile kart taksitleri plana girmez.
 */
class PlannedItems
{
    /**
     * @return list<array{date: CarbonImmutable, source: 'recurring'|'installment'|'loan'|'debt', ref_id: int, rule_id: int|null, title: string, type: string, amount_minor: int, currency: string, account_id: int|null}>
     */
    public function until(int $userId, CarbonImmutable $to, CarbonImmutable $today): array
    {
        $activeAccounts = Account::where('user_id', $userId)->active()->pluck('id')->all();

        $rules = RecurringRule::with('category')
            ->where('user_id', $userId)
            ->whereNull('paused_at')
            ->whereNotNull('next_run_on')
            ->whereIn('account_id', $activeAccounts)
            ->whereDate('next_run_on', '<=', $to->toDateString())
            ->get();

        // Model alanları kural başına bir kez okunur: uzun dönemde tekrar sayısı çoktur.
        $planned = fn (RecurringRule $rule): array => [
            'source' => 'recurring',
            'ref_id' => $rule->id,
            'rule_id' => $rule->id,
            'title' => $rule->amount_varies ? __('recurring.estimated', ['name' => $rule->description ?: (string) $rule->category?->name]) : ($rule->description ?: (string) $rule->category?->name),
            'type' => $rule->type,
            'amount_minor' => $rule->amount->minor,
            'currency' => $rule->currency,
            'account_id' => $rule->account_id,
        ];
        $items = [];
        foreach ($rules as $rule) {
            $item = $planned($rule);
            foreach ($rule->pendingOccurrencesUntil($to) as $date) {
                $items[] = ['date' => $date, ...$item];
            }
        }
        // Günü gelmiş ama gerçek tutarı girilmemiş fatura hâlâ ödenecektir (ADR 0054).
        foreach (RecurringPending::open($userId)->where('due_on', '<=', $to->toDateString())->get() as $pending) {
            if ($pending->rule !== null) {
                $items[] = ['date' => $pending->due_on, ...$planned($pending->rule)];
            }
        }

        $plans = InstallmentPlan::with('category')
            ->where('user_id', $userId)
            ->where('status', InstallmentPlan::ACTIVE)
            ->whereIn('account_id', $activeAccounts)
            ->whereDate('next_charge_on', '<=', $to->toDateString())
            ->get();

        foreach ($plans as $plan) {
            foreach ($plan->pendingInstallments($to) as $installment) {
                $items[] = [
                    'date' => $installment['date'],
                    'source' => 'installment',
                    'ref_id' => $plan->id,
                    'rule_id' => null,
                    'title' => $plan->installmentDescription($installment['number']),
                    'type' => 'expense',
                    'amount_minor' => $installment['amount']->minor,
                    'currency' => $plan->currency,
                    'account_id' => $plan->account_id,
                ];
            }
        }

        // Hesabı arşivde olsa da kredi borçtur: taksiti yazılmaz ama plandan düşmez (ADR 0047).
        // Vadesi geçmiş taksitleri bugün yazılmayacaktır; toplamı bugünün gideri sayılmaz.
        $loans = Loan::where('user_id', $userId)
            ->whereNotNull('next_due_on')->where('next_due_on', '<=', $to->toDateString())
            ->get();
        foreach ($loans as $loan) {
            $archived = ! in_array((int) $loan->account_id, $activeAccounts, true);
            foreach ($loan->pending($to) as $installment) {
                if ($archived && $installment['date']->lessThan($today)) {
                    continue;
                }
                $items[] = [
                    'date' => $installment['date'],
                    'source' => 'loan',
                    'ref_id' => $loan->id,
                    'rule_id' => null,
                    'title' => $loan->label($installment['number']),
                    'type' => 'expense',
                    'amount_minor' => $installment['amount_minor'],
                    'currency' => (string) $loan->currency,
                    'account_id' => (int) $loan->account_id,
                ];
            }
        }

        // Alacak burada yoktur: karşı tarafın ödeyeceği para kesin değildir, tahmini iyimser gösterir.
        foreach (PersonalDebt::unpaid($userId, $to, PersonalDebt::BORROWED) as $debt) {
            $items[] = [
                'date' => $debt['due_on'],
                'source' => 'debt',
                'ref_id' => $debt['id'],
                'rule_id' => null,
                'title' => $debt['person'],
                'type' => 'expense',
                'amount_minor' => $debt['remaining'],
                'currency' => $debt['currency'],
                'account_id' => null,
            ];
        }

        usort($items, fn ($a, $b) => [$a['date'], $a['source'], $a['ref_id']] <=> [$b['date'], $b['source'], $b['ref_id']]);

        return $items;
    }
}
