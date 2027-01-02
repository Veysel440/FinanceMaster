<?php

namespace App\Services\Salary;

use App\Domain\Salary\Payroll;
use App\Models\RecurringRule;
use App\Models\SalaryEntry;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/** Bağlı düzenli gelirin ödeme günlerine düşen hesaplanmış net maaş (ADR 0101). */
final class SalaryNets
{
    /** Kuruş farkı yeni tutar sayılmaz: vergi yuvarlaması neti aydan aya bir kuruş oynatır. */
    private const SAME = 100;

    /** @var array<int, array<int, int>|null> Yıl => ay => net. */
    private array $years = [];

    /** @param  Collection<int, SalaryEntry>  $entries  Aya göre sıralı, boş değil. */
    private function __construct(public readonly int $ruleId, private bool $previousMonth, private Collection $entries) {}

    /** Maaş bağlı değilse ya da hiç yazılmamışsa null. Bağ ile kayıtlar tek sorguda okunur: genel bakış bunu her açılışta ister. */
    public static function of(int $userId): ?self
    {
        return SharedReads::get('salary-nets:'.$userId, function () use ($userId) {
            $entries = SalaryEntry::query()->join('salary_links', 'salary_links.user_id', '=', 'salary_entries.user_id')->where('salary_entries.user_id', $userId)
                ->orderBy('month')->orderBy('kind')->get(['salary_entries.*', 'salary_links.recurring_rule_id', 'salary_links.previous_month']);
            $first = $entries->first();

            return $first === null ? null : new self((int) $first->getAttribute('recurring_rule_id'), (bool) $first->getAttribute('previous_month'), $entries);
        });
    }

    /** O gün yatacak net; hesaplanamıyorsa null, maaş bitmişse 0. */
    public function on(CarbonImmutable $payday): ?int
    {
        $month = $payday->startOfMonth()->subMonths($this->previousMonth ? 1 : 0);
        if ($month->format('Y-m') < $this->entries->first()?->month->format('Y-m')) {
            return null;
        }
        if (! array_key_exists($month->year, $this->years)) {
            $rules = Payroll::rules($month->year);
            $this->years[$month->year] = $rules === null ? null : array_map(fn (array $r) => $r['net'], Payroll::year($rules, SalaryEntry::monthsOf($this->entries, $month->year)));
        }
        $year = $this->years[$month->year];

        return $year === null ? null : ($year[$month->month] ?? 0);
    }

    /** Kuralın kayıtlı tutarından farklıysa o günün neti; değilse null. */
    public function changed(RecurringRule $rule, CarbonImmutable $payday): ?int
    {
        $net = self::fits($rule) ? $this->on($payday) : null;

        return $net === null || self::same($net, $rule->amount->minor) ? null : $net;
    }

    /** Sıradaki ödemede net ilk kez değişiyor ve kuralda henüz yazmıyorsa yeni net (hatırlatma). */
    public function firstChange(RecurringRule $rule): ?int
    {
        $net = $rule->next_run_on === null ? null : $this->changed($rule, $rule->next_run_on);
        if ($net === null || $net === 0) {
            return null;
        }
        $before = $this->on($rule->next_run_on->subMonthNoOverflow());

        return $before !== null && self::same($net, $before) ? null : $net;
    }

    /** Kural sonradan değişebilir: net yalnızca sabit tutarlı TL gelire yazılır. */
    public static function fits(RecurringRule $rule): bool
    {
        return $rule->type === 'income' && $rule->currency === 'TRY' && ! $rule->amount_varies;
    }

    private static function same(int $a, int $b): bool
    {
        return abs($a - $b) < self::SAME;
    }
}
