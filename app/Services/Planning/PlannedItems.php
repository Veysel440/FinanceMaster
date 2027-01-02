<?php

namespace App\Services\Planning;

use App\Models\Account;
use App\Models\InstallmentPlan;
use App\Models\Loan;
use App\Models\PersonalDebt;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Models\SavingsCircle;
use App\Services\Salary\SalaryNets;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;

/**
 * Henüz yazılmamış (planlanan) gelir/giderler: tekrarlayan kuralların
 * tekrarları ve tutarı beklenen faturalar, kredi kartı ve kredi taksitleri, günü belli elden borçlar
 * (ADR 0043), para gününde verilecekler (ADR 0094). Takvim ve nakit akışı tahmini aynı
 * listeyi kullanır. Durdurulmuş kurallar, bitmiş ya da iptal edilmiş
 * taksitler ve arşivlenmiş hesapların kuralları ile kart taksitleri plana girmez.
 */
class PlannedItems
{
    private const SHARED_DAYS = 31;

    /**
     * @return list<array{date: CarbonImmutable, source: 'recurring'|'installment'|'loan'|'debt'|'circle', ref_id: int, rule_id: int|null, title: string, type: string, amount_minor: int, currency: string, account_id: int|null, estimated: bool}>
     */
    public function until(int $userId, CarbonImmutable $to, CarbonImmutable $today): array
    {
        // Ortak okumada bir aylık liste bir kez kurulur; daha kısa dönem ondan süzülür.
        $month = $today->addDays(self::SHARED_DAYS);
        if (! SharedReads::active() || $to > $month) {
            return $this->build($userId, $to, $today);
        }
        $items = SharedReads::get('planned:'.$userId.':'.$today->toDateString(), fn () => $this->build($userId, $month, $today));

        return array_values(array_filter($items, fn (array $i) => $i['date']->toDateString() <= $to->toDateString()));
    }

    /** @return list<array{date: CarbonImmutable, source: 'recurring'|'installment'|'loan'|'debt'|'circle', ref_id: int, rule_id: int|null, title: string, type: string, amount_minor: int, currency: string, account_id: int|null, estimated: bool}> */
    private function build(int $userId, CarbonImmutable $to, CarbonImmutable $today): array
    {
        $activeAccounts = Account::activeOf($userId)->modelKeys();
        $items = $this->recurring($userId, $to);

        // $to'dan sonraki taksit pendingInstallments'tan zaten gelmez.
        foreach (InstallmentPlan::activeOf($userId)->whereIn('account_id', $activeAccounts) as $plan) {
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
                    'estimated' => false,
                ];
            }
        }

        // Hesabı arşivde olsa da kredi borçtur: taksiti yazılmaz ama plandan düşmez (ADR 0047).
        // Vadesi geçmiş taksitleri bugün yazılmayacaktır; toplamı bugünün gideri sayılmaz.
        foreach (Loan::openOf($userId) as $loan) {
            if ($loan->next_due_on === null || $loan->next_due_on->toDateString() > $to->toDateString()) {
                continue;
            }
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
                    'estimated' => false,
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
                'estimated' => false,
            ];
        }

        // Kendi sırasında eline geçecek para, kişiden alacak gibi yoktur. Altın gününün tutarı fiyata bağlıdır; o da girmez.
        foreach (SavingsCircle::upcoming($userId, $today, $to) as $round) {
            if ($round['kind'] === 'circle' && $round['amount_minor'] !== null) {
                $items[] = [
                    'date' => $round['date'], 'source' => 'circle', 'ref_id' => $round['ref_id'], 'rule_id' => null, 'title' => $round['title'], 'type' => 'expense',
                    'amount_minor' => $round['amount_minor'], 'currency' => $round['currency'], 'account_id' => null, 'estimated' => false,
                ];
            }
        }

        usort($items, fn ($a, $b) => [$a['date'], $a['source'], $a['ref_id']] <=> [$b['date'], $b['source'], $b['ref_id']]);

        return $items;
    }

    /**
     * Yalnızca düzenli ödemeler: kuralların tekrarları ve tutarı beklenen faturalar. Sırasızdır.
     *
     * @param  list<int>|null  $ruleIds  Yalnızca bu kurallar; null hepsi.
     * @return list<array{date: CarbonImmutable, source: 'recurring', ref_id: int, rule_id: int, title: string, type: string, amount_minor: int, currency: string, account_id: int, estimated: bool}>
     */
    public function recurring(int $userId, CarbonImmutable $to, ?array $ruleIds = null, int $limit = 400): array
    {
        $rules = RecurringRule::allOf($userId)->whereNull('paused_at')->whereIn('account_id', Account::activeOf($userId)->modelKeys())
            ->when($ruleIds !== null, fn ($rules) => $rules->whereIn('id', $ruleIds))
            ->filter(fn (RecurringRule $r) => $r->next_run_on !== null && $r->next_run_on->toDateString() <= $to->toDateString());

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
            // Tutarı değişen fatura: gerçek tutar ödenince belli olur.
            'estimated' => (bool) $rule->amount_varies,
        ];
        // Maaşa bağlı gelirde net aydan aya değişir (ADR 0101): onaylanmamış ayın tutarı hesaptan gelir, tahmindir.
        $nets = $rules->contains(fn (RecurringRule $r) => $r->getAttribute('salary_link_id') !== null) ? SalaryNets::of($userId) : null;
        $items = [];
        foreach ($rules as $rule) {
            $item = $planned($rule);
            foreach ($rule->pendingOccurrencesUntil($to, $limit) as $date) {
                $net = $rule->id === $nets?->ruleId ? $nets->changed($rule, $date) : null;
                // İşten ayrılan kişinin maaşı beklenmez.
                if ($net !== 0) {
                    $items[] = ['date' => $date, ...$item, ...($net === null ? [] : ['amount_minor' => $net, 'estimated' => true, 'title' => __('recurring.estimated', ['name' => $item['title']])])];
                }
            }
        }
        // Günü gelmiş ama gerçek tutarı girilmemiş fatura hâlâ ödenecektir (ADR 0054).
        foreach (RecurringPending::openOf($userId) as $pending) {
            if ($pending->rule !== null && ($ruleIds === null || in_array($pending->rule->id, $ruleIds, true)) && $pending->due_on->toDateString() <= $to->toDateString()) {
                $items[] = ['date' => $pending->due_on, ...$planned($pending->rule)];
            }
        }

        return $items;
    }
}
