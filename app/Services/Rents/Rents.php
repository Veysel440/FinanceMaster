<?php

namespace App\Services\Rents;

use App\Domain\Inflation\CpiGroup;
use App\Domain\Rent\RentCap;
use App\Models\RecurringRule;
use App\Models\Rent;
use App\Models\Transaction;
use App\Services\Categorization\CategorySuggester;
use App\Services\Inflation\CpiRates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Kira artışı (ADR 0085): yenileme günü, yasal tavan ve istenen tutarın tavana göre durumu.
 *
 * @phpstan-type Trial array{rent: int|null, asked: int|null, rate: int|null}
 * @phpstan-type Item array{rent: Rent, rule: RecurringRule, tenant: bool, renews_on: CarbonImmutable, renewed: bool, next_on: CarbonImmutable, years: int, notice_by: CarbonImmutable|null, rate: int|null, rate_kind: 'official'|'typed'|'estimate'|'none', rate_month: string, current: int, typed: int|null, cap: int|null, asked: int|null, over: int|null, raise: int|null, yearly: int|null, can_raise: bool, wait_for: CarbonImmutable|null}
 */
final class Rents
{
    /** Yenilemeye bu kadar gün kalınca sayfa sıradaki yenilemeye geçer; önce sonuncusunu gösterir. */
    private const LOOK_AHEAD_DAYS = 90;

    private const RENT_WORDS = ['kira', 'kirasi', 'rent'];

    public function __construct(private CpiRates $cpi) {}

    /**
     * @param  array<int, Trial>  $trials  Kira → son deneme.
     * @return list<Item>
     */
    public function of(int $userId, array $trials, CarbonImmutable $today): array
    {
        $cpi = $this->cpi->all();
        $monthly = $cpi['rates'][CpiGroup::General->value] ?? [];

        return Rent::with('rule.category:id,name')->where('user_id', $userId)->orderBy('id')->get()
            ->map(fn (Rent $rent) => $this->item($rent, $trials[$rent->id] ?? null, $monthly, $cpi['latest'], $today->startOfDay()))
            ->values()->all();
    }

    /**
     * @param  Trial|null  $trial
     * @return Item
     */
    public function one(Rent $rent, ?array $trial, CarbonImmutable $today): array
    {
        $cpi = $this->cpi->all();

        return $this->item($rent->loadMissing('rule.category:id,name'), $trial, $cpi['rates'][CpiGroup::General->value] ?? [], $cpi['latest'], $today->startOfDay());
    }

    /**
     * Kira olarak seçilebilecek kurallar; adında kira geçenler önce.
     *
     * @return Collection<int, RecurringRule>
     */
    public static function candidates(int $userId): Collection
    {
        return self::eligible($userId)->with('category:id,name')->orderBy('id')->get()
            ->sortBy(fn (RecurringRule $r) => self::isNamedRent($r) ? 0 : 1)->values();
    }

    /** @return Builder<RecurringRule> Her ay aynı tutarda ödenen, TL, henüz kira olmayan kurallar. */
    public static function eligible(int $userId): Builder
    {
        return RecurringRule::query()->where('user_id', $userId)->where('currency', 'TRY')->where('frequency', 'monthly')->where('interval', 1)
            ->where('amount_varies', false)->whereNotNull('next_run_on')
            ->whereNotIn('id', Rent::where('user_id', $userId)->select('recurring_rule_id'));
    }

    public static function isNamedRent(RecurringRule $rule): bool
    {
        return self::isRentName($rule->description.' '.$rule->category?->name);
    }

    public static function isRentName(string $name): bool
    {
        return array_intersect(explode(' ', CategorySuggester::normalize($name)), self::RENT_WORDS) !== [];
    }

    /**
     * @param  Trial|null  $trial
     * @param  array<string, float>  $monthly
     * @return Item
     */
    private function item(Rent $rent, ?array $trial, array $monthly, ?string $latest, CarbonImmutable $today): array
    {
        $rule = $rent->rule;
        $years = max(0, (int) $rent->started_on->diffInYears($today));
        $next = $rent->started_on->addYearsNoOverflow($years + 1);
        // Yeni oran yenilemeden günler sonra açıklanır: sayfa hemen gelecek yıla atlamaz.
        $renewed = $years > 0 && $today->diffInDays($next) > self::LOOK_AHEAD_DAYS;
        $renews = $renewed ? $rent->started_on->addYearsNoOverflow($years) : $next;

        // Uygulamada yenilemeden önceki ayın verisi esas alınır.
        $month = $renews->startOfMonth()->subMonth()->format('Y-m');
        $rate = RentCap::rate($monthly, $month);
        $kind = 'official';
        if ($rate === null && ($trial['rate'] ?? null) !== null) {
            [$rate, $kind] = [$trial['rate'], 'typed'];
        } elseif ($rate === null) {
            $rate = $latest !== null && $latest < $month ? RentCap::rate($monthly, $latest) : null;
            $kind = $rate === null ? 'none' : 'estimate';
            $month = $rate === null ? $month : $latest;
        }

        $paying = $rule->amount->minor;
        $raised = $rent->isRaisedFor($renews);
        $current = $trial['rent'] ?? ($raised ? $rent->raised_from_minor : null) ?? ($renewed ? $this->paidBefore($rule, $renews) : null) ?? $paying;
        // Yenileme geçtiyse ve kural artmışsa ödenen tutar denetlenir.
        $asked = $trial['asked'] ?? (($raised ? $paying !== $current : $renewed && $paying > $current) ? $paying : null);
        $cap = $rate === null ? null : RentCap::amount($current, $rate);
        $notice = $renews->subDays(RentCap::NOTICE_DAYS);

        return [
            'rent' => $rent, 'rule' => $rule, 'tenant' => $rule->type === 'expense',
            'renews_on' => $renews, 'renewed' => $renewed, 'next_on' => $next, 'years' => $renewed ? $years : $years + 1,
            'notice_by' => $notice->lessThan($today) ? null : $notice,
            'rate' => $rate, 'rate_kind' => $kind, 'rate_month' => (string) $month,
            'current' => $current, 'typed' => $trial['rent'] ?? null, 'cap' => $cap,
            'asked' => $asked,
            'over' => $asked === null || $cap === null ? null : $asked - $cap,
            'raise' => $asked === null ? null : intdiv(20_000 * ($asked - $current) + $current, 2 * $current),
            'yearly' => $asked === null ? null : 12 * ($asked - $current),
            'can_raise' => $rent->canRaiseFor($renews),
            // Yenilemeden önceki son ödeme; kaydedilmeden yeni tutara geçilmez.
            'wait_for' => $rule->isPaused() ? null : (last($rule->pendingOccurrencesUntil($renews->subDay())) ?: null),
        ];
    }

    /** Yenilemeden önceki son ödeme; kural o günden beri artırılmış olabilir. */
    private function paidBefore(RecurringRule $rule, CarbonImmutable $renews): ?int
    {
        $minor = Transaction::where('recurring_rule_id', $rule->id)->where('currency', 'TRY')->whereNull('reverses_transaction_id')
            ->where('recurring_occurrence_on', '<', $renews->toDateString())->orderByDesc('recurring_occurrence_on')->toBase()->value('amount_minor');

        return $minor === null ? null : (int) $minor;
    }
}
