<?php

namespace App\Services\Zakat;

use App\Domain\Market\MarketSymbol;
use App\Domain\Money\Currency;
use App\Domain\Zakat\ZakatRules;
use App\Models\InstallmentPlan;
use App\Models\Loan;
use App\Models\ZakatSetting;
use App\Services\Market\MarketRates;
use App\Services\NetWorth\ItemKind;
use App\Services\NetWorth\NetWorth;
use App\Services\NetWorth\Position;
use Carbon\CarbonImmutable;

/**
 * Bugünkü zekât hesabı (ADR 0102): net varlığın kalemlerinden zekâta girenler eksi bir yıl içinde ödenecek borçlar.
 */
final class ZakatStatement
{
    public function __construct(private NetWorth $netWorth, private MarketRates $rates) {}

    /** @return array{lines: list<ZakatLine>, assets: int, debts: int, net: int, nisab: int|null, due: bool, amount: int, missing: bool, stale: bool} */
    public function for(int $userId, CarbonImmutable $today): array
    {
        $report = $this->netWorth->for($userId, Currency::TRY->value, 1, $today);
        $choices = ZakatSetting::find($userId)->choices ?? [];
        $debts = $this->yearlyDebts($userId, $today);

        $lines = [];
        $sums = ['assets' => 0, 'debts' => 0];
        $missing = false;
        foreach ($report['positions'] as $p) {
            $value = (int) $p->current();
            $debt = $p->isDebt();
            if ($debt) {
                $value = match ($p->source) {
                    Position::INSTALLMENTS => $debts['installments'][$p->id] ?? 0,
                    Position::LOAN => $debts['loans'][$p->id] ?? 0,
                    default => abs($value),
                };
            }
            $minor = $report['converter']->convert($value, $p->currency, Currency::TRY->value);
            $key = implode(':', [$p->source, $p->id ?? $p->type.'-'.($p->source === Position::PORTFOLIO ? $p->name : $p->currency)]);
            $default = self::countsByDefault($p);
            $lines[] = $line = new ZakatLine($key, $p, $debt, $minor, $default, $choices[$key] ?? $default);
            if ($line->counted) {
                $sums[$debt ? 'debts' : 'assets'] += (int) $minor;
                $missing = $missing || $minor === null;
            }
        }

        $gold = array_column($this->rates->latest(), null, 'symbol')[MarketSymbol::Gold->value] ?? null;
        $nisab = $gold === null ? null : ZakatRules::nisab($gold->buy);
        $net = $sums['assets'] - $sums['debts'];
        $due = $nisab !== null && $net >= $nisab;

        return [
            'lines' => $lines,
            ...$sums,
            'net' => $net,
            'nisab' => $nisab,
            'due' => $due,
            'amount' => $due ? ZakatRules::amount($net) : 0,
            'missing' => $missing,
            'stale' => $gold?->isStale() || ! $report['exact'] || $this->netWorth->isStale(Currency::TRY->value, $report['positions']),
        ];
    }

    /** Ev ve araç temel ihtiyaçtır. Elle yazılan kredinin bu yılki taksiti bilinmez; kalanı düşülmez. */
    private static function countsByDefault(Position $p): bool
    {
        return $p->source !== Position::ITEM || in_array(ItemKind::from($p->type), [ItemKind::Investment, ItemKind::OtherDebt], true);
    }

    /**
     * Bir kamerî yıl içinde ödenecek taksitler. Kredide yalnızca anapara payı: faiz, günü gelmeden borç değildir.
     *
     * @return array{installments: array<int, int>, loans: array<int, int>}
     */
    private function yearlyDebts(int $userId, CarbonImmutable $today): array
    {
        $until = ZakatRules::dueOn($today, 1);
        $installments = $loans = [];
        foreach (InstallmentPlan::where('user_id', $userId)->where('status', InstallmentPlan::ACTIVE)->get() as $plan) {
            $installments[$plan->id] = array_sum(array_map(fn (array $i) => $i['amount']->minor, $plan->pendingInstallments($until)));
        }
        foreach (Loan::where('user_id', $userId)->whereNull('closed_on')->get() as $loan) {
            for ($paid = $loan->paid_count; $paid < $loan->installment_count && $loan->dueOn($paid + 1)->lte($until); $paid++);
            $loans[$loan->id] = $loan->remaining() - $loan->schedule()->balance($paid);
        }

        return compact('installments', 'loans');
    }
}
