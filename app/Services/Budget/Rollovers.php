<?php

namespace App\Services\Budget;

use App\Domain\Budget\BudgetPeriods;
use App\Domain\Budget\Carry;
use App\Interface\BudgetRepositoryInterface;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\BudgetRollover;
use App\Support\BusinessDate;
use App\Support\SharedReads;
use Illuminate\Support\Collection;

/**
 * Bütçelere önceki dönemlerden devreden tutarlar (ADR 0041). Saklanmaz: geçmiş
 * bir harcama düzeltilince sonraki dönemlerin devri de düzelir.
 *
 * Sorgu sayısı bütçe ve dönem sayısından bağımsızdır: kural yoksa bir, varsa
 * en çok dört.
 */
class Rollovers
{
    public function __construct(private BudgetRepositoryInterface $budgets) {}

    /**
     * @param  list<int>  $categoryIds
     * @return Collection<int, BudgetRollover> Kategori kimliğine göre.
     */
    public function rules(int $userId, array $categoryIds): Collection
    {
        return $categoryIds === [] ? collect()
            : SharedReads::get('rollovers:'.$userId, fn () => BudgetRollover::where('user_id', $userId)->get()->keyBy('category_id')->toBase())->only($categoryIds);
    }

    /**
     * @param  iterable<Budget>  $budgets  Aynı kullanıcının bütçeleri.
     * @param  array<int, int>  $spent  Çağıranın zaten topladığı harcamalar (bütçe kimliği => kuruş).
     * @param  Collection<int, BudgetRollover>|null  $rules  Çağıran okuduysa.
     * @return array<int, Carry> Bütçe kimliği => devir; kuralı olmayan bütçe yer almaz.
     */
    public function carries(int $userId, iterable $budgets, BudgetPeriods $periods, array $spent = [], ?Collection $rules = null): array
    {
        $targets = [];
        foreach ($budgets as $budget) {
            $targets[(int) $budget->category_id][$budget->period()] = $budget;
        }
        $rules ??= $this->rules($userId, array_keys($targets));
        $starts = $ends = [];
        foreach ($targets as $categoryId => $months) {
            $rule = $rules->get($categoryId);
            $months = $rule === null ? [] : array_filter(
                $months,
                fn (Budget $b, string $m) => $b->currency === $rule->currency && $m >= $rule->rule()->starts,
                ARRAY_FILTER_USE_BOTH,
            );
            if ($months === []) {
                unset($targets[$categoryId]);

                continue;
            }
            $targets[$categoryId] = $months;
            $starts[$categoryId] = $rule->rule()->starts;
            $ends[$categoryId] = max(array_keys($months));
        }
        if ($targets === []) {
            return [];
        }

        // Zincir: başlangıçtan, sorulan son dönemin bir öncesine kadar olan bütçeler.
        $chain = min($starts) < max($ends)
            ? (SharedReads::active() && min($starts) >= Budget::recentFrom()
                ? Budget::recentOf($userId)->whereIn('category_id', array_keys($targets))
                : Budget::where('user_id', $userId)->whereIn('category_id', array_keys($targets))
                    ->where('month', '>=', min($starts).'-01')->where('month', '<', max($ends).'-01')->get())
                ->filter(fn (Budget $b) => $b->currency === $rules[$b->category_id]->currency
                    && $b->period() >= $starts[$b->category_id] && $b->period() < $ends[$b->category_id])
            : collect();
        $spent += $this->budgets->getSpentMinorForBudgets($userId, $chain->reject(fn (Budget $b) => isset($spent[$b->id])));

        $months = [];
        foreach ($chain as $b) {
            $months[$b->category_id][$b->period()] = ['limit' => $b->amount->minor, 'spent' => $spent[$b->id] ?? 0];
        }
        $current = $periods->containing(BusinessDate::today())->month;
        $result = [];
        foreach ($targets as $categoryId => $wanted) {
            // Son dönemin harcaması devri etkilemez; yalnızca zincirde yeri vardır.
            $months[$categoryId][$ends[$categoryId]] = ['limit' => $wanted[$ends[$categoryId]]->amount->minor, 'spent' => 0];
            $rule = $rules[$categoryId]->rule();
            $steps = $rule->walk($months[$categoryId]);
            $run = [];
            $expected = null;
            foreach ($steps as $month => $step) {
                if ($month !== $expected) {
                    $run = [];
                }
                if (isset($wanted[$month])) {
                    $result[$wanted[$month]->id] = new Carry($rule, $step['carried'], $run !== [] && $month > $current, $run);
                }
                $run[$month] = $step;
                $expected = $rule::after($month);
            }
        }

        return $result;
    }

    /**
     * Kapanmış bir dönemin bütçesi değişince açık dönemlerin devri de değişir:
     * eşik kayıtları silinir ki yeni sınıra göre yeniden haber verilebilsin
     * (sınır değişikliğindeki kuralla aynı).
     *
     * @param  list<int>  $categoryIds
     * @param  string|null  $changed  Değişen dönem ("Y-m"); null: kuralın kendisi değişti.
     */
    public function forgetAlerts(int $userId, array $categoryIds, BudgetPeriods $periods, ?string $changed = null): void
    {
        $current = $periods->containing(BusinessDate::today())->month;
        if ($changed !== null) {
            $categoryIds = $changed < $current
                ? $this->rules($userId, $categoryIds)->filter(fn (BudgetRollover $r) => $r->rule()->starts <= $changed)->keys()->all()
                : [];
        }
        if ($categoryIds === []) {
            return;
        }
        $open = Budget::where('user_id', $userId)->whereIn('category_id', $categoryIds)->where('month', '>=', $current.'-01');
        BudgetAlert::query()->whereIn('budget_id', $open->select('id'))->delete();
    }
}
