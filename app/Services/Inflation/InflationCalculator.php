<?php

namespace App\Services\Inflation;

use App\Domain\Inflation\CpiGroup;
use App\Services\Budget\BudgetCalendar;
use App\Services\Splits\SplitMoves;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Kişisel enflasyon, alım gücü ve enflasyonlu plan (ADR 0028).
 *
 * Sabit ağırlıklı Laspeyres sepeti: ağırlıklar kullanıcının pencere içindeki
 * giderlerinden, grup seviyeleri resmî aylık oranların zincirinden gelir.
 *   L_g(t) = Π (1 + r_g / 100),  L_p(t) = Σ w_g · L_g(t)
 * Grup katkıları w_g · (L_g(n) − 1) toplamı dönem enflasyonuna tam eşittir.
 *
 * Tek kullanıcı (profile) ve toplu (summaries) aynı çekirdeği kullanır:
 * pencere ve grup zincirleri bir kez kurulur, işlemler tek sorguyla okunur.
 */
final class InflationCalculator
{
    public const WINDOW = 12;

    public const MIN_EXPENSE_MONTHS = 3;

    /** Bütçe önerisinde oranın ortalaması alınan son ay sayısı. */
    public const BUDGET_RATE_MONTHS = 3;

    /** Bütçe önerisi bu alt birime yukarı yuvarlanır (10 birim). */
    public const BUDGET_ROUND_MINOR = 1000;

    /** @var array{version: int, context: array<string, mixed>|null}|null Aynı süreçte (toplu bildirim) tekrar okunmaz. */
    private ?array $memo = null;

    public function __construct(private CpiRates $cpi, private BudgetCalendar $calendar) {}

    /**
     * Tam profil: özet, aylık seyir, gruplar, alım gücü ve (istenirse) plan.
     *
     * @return array<string, mixed> status: no_data | insufficient | ok
     */
    public function profile(int $userId, string $currency, CarbonImmutable $today, bool $plans = true): array
    {
        $context = $this->context();
        if ($context === null) {
            return ['status' => 'no_data'];
        }

        $rows = $this->flows([$userId], $context, $currency)[$userId] ?? [];
        $chosen = $this->chosen([$userId])[$userId] ?? [];
        $result = $this->compute($context, $rows, $chosen, details: true);

        if ($plans) {
            $annual = ($result['personal'] ?? $result['official'])['annualized'] / 100;
            $result['plans'] = $this->plans($userId, $currency, $today, $annual, $context['rates'], $chosen);
        }

        return $result;
    }

    /**
     * Toplu özet (bildirim için): kullanıcı başına durum, dönem, kişisel ve
     * resmî değişim ve en çok katkı yapan grup. Sorgu sayısı kullanıcı
     * sayısından bağımsızdır.
     *
     * @param  array<int, string>  $currencies  kullanıcı kimliği → ana para birimi
     * @return array<int, array<string, mixed>>
     */
    public function summaries(array $currencies): array
    {
        $context = $this->context();
        if ($context === null || $currencies === []) {
            return [];
        }

        // Özet geliri kullanmaz: yalnızca giderler okunur.
        $flows = $this->flows(array_keys($currencies), $context, expenseOnly: true);
        $chosen = $this->chosen(array_keys($currencies));
        $result = [];
        foreach ($currencies as $userId => $currency) {
            $rows = array_values(array_filter($flows[$userId] ?? [], fn (object $r) => $r->currency === $currency));
            $result[$userId] = $this->compute($context, $rows, $chosen[$userId] ?? [], details: false);
        }

        return $result;
    }

    /**
     * Pencere ve grup zincirleri: genel endeksin son ayında biten, kesintisiz
     * en fazla 12 ay. Eksik grup oranı o ay genel TÜFE'ye düşer.
     *
     * TÜFE sürümüyle önbelleğe alınır (yalnızca pencere, tüm geçmiş değil);
     * yeni oran yazılınca sürüm artar ve pencere yeniden kurulur. Aynı süreçte
     * sürüm değişmedikçe bellekten verilir.
     *
     * @return array{rates: array<string, array<string, float>>, months: list<string>, levels: array<string, list<float>>}|null
     */
    private function context(): ?array
    {
        $version = $this->cpi->version();
        if ($this->memo !== null && $this->memo['version'] === $version) {
            return $this->memo['context'];
        }
        $context = Cache::remember('cpi:context:'.$version, now()->addDay(), fn () => ['value' => $this->buildContext()])['value'];
        $this->memo = ['version' => $version, 'context' => $context];

        return $context;
    }

    /**
     * @return array{rates: array<string, array<string, float>>, months: list<string>, levels: array<string, list<float>>}|null
     */
    private function buildContext(): ?array
    {
        $data = $this->cpi->all();
        if ($data['latest'] === null) {
            return null;
        }
        $general = $data['rates'][CpiGroup::General->value];

        $months = [];
        $cursor = CarbonImmutable::parse($data['latest'].'-01');
        while (count($months) < self::WINDOW && isset($general[$cursor->format('Y-m')])) {
            array_unshift($months, $cursor->format('Y-m'));
            $cursor = $cursor->subMonthNoOverflow();
        }

        $levels = [];
        $rates = [];
        foreach (CpiGroup::values() as $group) {
            $level = 1.0;
            foreach ($months as $m) {
                $level *= 1 + ($data['rates'][$group][$m] ?? $general[$m]) / 100;
                $levels[$group][] = $level;
                if (isset($data['rates'][$group][$m])) {
                    $rates[$group][$m] = $data['rates'][$group][$m];
                }
            }
        }

        // Yalnızca pencere ayları tutulur: plan önerisi de pencerenin son
        // aylarını kullanır (genel endeksin son ayı pencerenin son ayıdır).
        return ['rates' => $rates, 'months' => $months, 'levels' => $levels];
    }

    /**
     * Pencere içindeki gelir ve giderler: kullanıcı, para birimi, tür,
     * kategori (adıyla) ve aya göre toplam.
     *
     * Veritabanı güne göre gruplar: gruplama sırası kapsayan dizinin
     * (user_id, currency, date, type, category_id, amount_minor) sırasıyla
     * aynı olduğundan MySQL geçici tablo kurmadan dizini sırayla okur. Aya
     * göre gruplamak (DATE_FORMAT) her satırda ifade hesaplatıp geçici tablo
     * gerektiriyordu; ölçümde 50 bin işlemli kullanıcıda 6-7 kat yavaştı.
     * Günlük toplamlar burada aya katlanır.
     *
     * @param  list<int>  $userIds
     * @param  array{months: list<string>}  $context
     * @return array<int, list<object>>
     */
    private function flows(array $userIds, array $context, ?string $currency = null, bool $expenseOnly = false): array
    {
        $first = $context['months'][0].'-01';
        $last = CarbonImmutable::parse(end($context['months']).'-01')->endOfMonth()->toDateString();

        // Kategori adı ayrı ve küçük bir sorguyla eklenir: birleştirme ya da alt
        // sorgu, işlem satırları üzerinde çalıştığı için ölçümde daha yavaştı.
        $query = DB::table('transactions as t')
            ->whereIn('t.type', $expenseOnly ? ['expense'] : ['income', 'expense'])
            ->whereBetween('t.date', [$first, $last])
            ->selectRaw('t.user_id, t.currency, t.date, t.type, t.category_id, SUM(t.amount_minor) as total')
            ->groupBy('t.user_id', 't.currency', 't.date', 't.type', 't.category_id');
        if (count($userIds) === 1) {
            $query->where('t.user_id', $userIds[0]);
        } else {
            $query->whereIn('t.user_id', $userIds);
        }
        if ($currency !== null) {
            $query->where('t.currency', $currency);
        }
        $months = [];
        $ids = [];
        $moves = SplitMoves::rows($userIds, fn ($q) => $q
            ->whereIn('transactions.type', $expenseOnly ? ['expense'] : ['income', 'expense'])
            ->whereBetween('transactions.date', [$first, $last])
            ->when($currency !== null, fn ($c) => $c->where('transactions.currency', $currency))
            ->groupBy('transactions.user_id', 'transactions.currency', 'transactions.date', 'transactions.type')
            ->addSelect('transactions.user_id', 'transactions.currency', 'transactions.date', 'transactions.type'));
        foreach ($query->get()->concat($moves) as $row) {
            $key = $row->user_id.'|'.$row->currency.'|'.$row->type.'|'.$row->category_id.'|'.substr((string) $row->date, 0, 7);
            if (isset($months[$key])) {
                $months[$key]->total += (int) $row->total;

                continue;
            }
            $months[$key] = (object) [
                'user_id' => (int) $row->user_id,
                'currency' => (string) $row->currency,
                'type' => (string) $row->type,
                'category_id' => $row->category_id === null ? null : (int) $row->category_id,
                'ym' => substr((string) $row->date, 0, 7),
                'total' => (int) $row->total,
            ];
            if ($row->type === 'expense' && $row->category_id !== null) {
                $ids[(int) $row->category_id] = true;
            }
        }
        $names = $ids === [] ? [] : DB::table('categories')->whereIn('id', array_keys($ids))->pluck('name', 'id')->all();

        $byUser = [];
        foreach ($months as $row) {
            $row->name = $row->category_id === null ? null : ($names[$row->category_id] ?? null);
            $byUser[$row->user_id][] = $row;
        }

        return $byUser;
    }

    /**
     * Kullanıcıların kategori → grup seçimleri.
     *
     * @param  list<int>  $userIds
     * @return array<int, array<int, string>>
     */
    private function chosen(array $userIds): array
    {
        $chosen = [];
        foreach (DB::table('category_cpi_groups')->whereIn('user_id', $userIds)->get(['user_id', 'category_id', 'cpi_group']) as $r) {
            $chosen[(int) $r->user_id][(int) $r->category_id] = (string) $r->cpi_group;
        }

        return $chosen;
    }

    /**
     * @param  array{rates: array<string, array<string, float>>, months: list<string>, levels: array<string, list<float>>}  $context
     * @param  list<object>  $rows
     * @param  array<int, string>  $chosen
     * @return array<string, mixed>
     */
    private function compute(array $context, array $rows, array $chosen, bool $details): array
    {
        $months = $context['months'];
        $levels = $context['levels'];
        $n = count($months);
        $official = $levels[CpiGroup::General->value];
        $officialChange = $official[$n - 1] - 1;

        $result = [
            'status' => 'ok',
            'period' => $months[$n - 1],
            'from' => $months[0],
            'months' => $n,
            'official' => ['change' => $officialChange * 100, 'annualized' => $this->annualize($officialChange, $n) * 100],
        ];

        $income = array_fill_keys($months, 0);
        $expense = array_fill_keys($months, 0);
        $spend = [];
        $names = [];
        foreach ($rows as $r) {
            $amount = (int) $r->total;
            if ($r->type === 'income') {
                $income[$r->ym] += $amount;

                continue;
            }
            $expense[$r->ym] += $amount;
            $categoryId = (int) $r->category_id;
            $spend[$categoryId] = ($spend[$categoryId] ?? 0) + $amount;
            $names[$categoryId] = $r->name;
        }
        // İadesi giderini geçen kategori eksi ağırlık olamaz: sepetten düşer.
        $spend = array_filter($spend, fn (int $minor) => $minor > 0);
        $total = array_sum($spend);
        $expenseMonths = count(array_filter($expense, fn (int $v) => $v > 0));
        if ($total <= 0 || $expenseMonths < self::MIN_EXPENSE_MONTHS) {
            return [...$result, 'status' => 'insufficient', 'expense_months' => $expenseMonths];
        }

        $groups = [];
        foreach ($spend as $categoryId => $amount) {
            $name = $names[$categoryId];
            $group = CpiGroup::tryFrom($chosen[$categoryId] ?? '')
                ?? ($name === null ? CpiGroup::General : CpiGroupGuesser::guess((string) $name));
            $groups[$group->value]['spend'] = ($groups[$group->value]['spend'] ?? 0) + $amount;
            if ($details) {
                $groups[$group->value]['categories'][] = [
                    'id' => $categoryId === 0 ? null : $categoryId,
                    'name' => $name,
                    'spend_minor' => $amount,
                    'chosen' => isset($chosen[$categoryId]),
                ];
            }
        }

        $personal = array_fill(0, $n, 0.0);
        $groupRows = [];
        foreach ($groups as $g => $info) {
            $weight = $info['spend'] / $total;
            foreach ($levels[$g] as $i => $level) {
                $personal[$i] += $weight * $level;
            }
            $change = $levels[$g][$n - 1] - 1;
            $row = ['group' => $g, 'weight' => $weight, 'change' => $change * 100, 'contribution' => $weight * $change * 100, 'spend_minor' => $info['spend']];
            if ($details) {
                usort($info['categories'], fn ($a, $b) => $b['spend_minor'] <=> $a['spend_minor']);
                $row['categories'] = $info['categories'];
            }
            $groupRows[] = $row;
        }
        usort($groupRows, fn ($a, $b) => $b['contribution'] <=> $a['contribution']);
        $personalChange = $personal[$n - 1] - 1;

        $result['personal'] = ['change' => $personalChange * 100, 'annualized' => $this->annualize($personalChange, $n) * 100];
        $result['groups'] = $groupRows;
        if (! $details) {
            return $result;
        }

        $series = [];
        foreach ($months as $i => $m) {
            $series[] = [
                'period' => $m,
                'personal' => ($personal[$i] / ($i === 0 ? 1.0 : $personal[$i - 1]) - 1) * 100,
                'official' => ($official[$i] / ($i === 0 ? 1.0 : $official[$i - 1]) - 1) * 100,
            ];
        }
        $result['series'] = $series;
        $result['purchasing'] = $this->purchasing($months, $income, $expense, $personal);

        return $result;
    }

    private function annualize(float $change, int $months): float
    {
        return $months >= self::WINDOW ? $change : (1 + $change) ** (self::WINDOW / $months) - 1;
    }

    /**
     * Gelir ve giderin nominal ve dönem başı fiyatlarıyla (reel) seyri.
     *
     * @param  list<string>  $months
     * @param  array<string, int>  $income
     * @param  array<string, int>  $expense
     * @param  list<float>  $levels
     * @return array<string, mixed>
     */
    private function purchasing(array $months, array $income, array $expense, array $levels): array
    {
        $rows = [];
        foreach ($months as $i => $m) {
            $rows[] = [
                'period' => $m,
                'income_minor' => $income[$m],
                'income_real_minor' => (int) round($income[$m] / $levels[$i]),
                'expense_minor' => $expense[$m],
                'expense_real_minor' => (int) round($expense[$m] / $levels[$i]),
            ];
        }

        $incomeChange = null;
        if (count($months) >= 6) {
            $avg = fn (array $values) => array_sum($values) / count($values);
            $firstIncome = $avg(array_slice(array_values($income), 0, 3));
            $lastIncome = $avg(array_slice(array_values($income), -3));
            if ($firstIncome > 0 && $lastIncome > 0) {
                $nominal = $lastIncome / $firstIncome - 1;
                $prices = $avg(array_slice($levels, -3)) / $avg(array_slice($levels, 0, 3)) - 1;
                $incomeChange = ['nominal' => $nominal * 100, 'real' => ((1 + $nominal) / (1 + $prices) - 1) * 100];
            }
        }

        return [
            'months' => $rows,
            'income_change' => $incomeChange,
            'value_of_1000' => 1000 / $levels[count($levels) - 1],
        ];
    }

    /**
     * Hedeflerin vade tarihindeki enflasyonlu karşılığı ve gelecek ayın bütçe önerileri.
     *
     * @param  array<string, array<string, float>>  $rates
     * @param  array<int, string>  $chosen
     * @return array{expected_annual: float, goals: list<array<string, mixed>>, budgets: list<array<string, mixed>>}
     */
    private function plans(int $userId, string $currency, CarbonImmutable $today, float $annual, array $rates, array $chosen): array
    {
        $goals = [];
        foreach (DB::table('goals')
            ->where('user_id', $userId)
            ->whereNull('archived_at') // Arşivdeki hedef planlanmaz (ADR 0032).
            ->where('currency', $currency)
            ->where('end_date', '>', $today->toDateString())
            ->whereColumn('current_amount_minor', '<', 'target_amount_minor')
            ->orderBy('end_date')
            ->get(['id', 'title', 'target_amount_minor', 'current_amount_minor', 'end_date']) as $goal) {
            $end = CarbonImmutable::parse($goal->end_date);
            $monthsLeft = max(1, (int) ceil($today->diffInMonths($end)));
            $target = (int) $goal->target_amount_minor;
            $current = (int) $goal->current_amount_minor;
            $inflated = max($target, (int) ceil($target * (1 + $annual) ** ($monthsLeft / 12)));
            $goals[] = [
                'id' => (int) $goal->id,
                'title' => (string) $goal->title,
                'end_date' => $end->toDateString(),
                'months_left' => $monthsLeft,
                'target_minor' => $target,
                'current_minor' => $current,
                'inflated_target_minor' => $inflated,
                'monthly_minor' => intdiv($target - $current + $monthsLeft - 1, $monthsLeft),
                'monthly_inflated_minor' => intdiv($inflated - $current + $monthsLeft - 1, $monthsLeft),
            ];
        }

        // Bütçe dönemi maaş gününden başlayabilir (ADR 0039); "bu ay" dönemin adıdır.
        $thisMonth = CarbonImmutable::parse($this->calendar->for($userId)->containing($today)->month.'-01');
        $nextMonth = $thisMonth->addMonthNoOverflow();
        $budgets = DB::table('budgets')
            ->leftJoin('categories', 'categories.id', '=', 'budgets.category_id')
            ->where('budgets.user_id', $userId)
            ->where('budgets.currency', $currency)
            ->whereIn('budgets.month', [$thisMonth->toDateString(), $nextMonth->toDateString()])
            ->orderBy('categories.name')
            ->get(['budgets.id', 'budgets.category_id', 'budgets.amount_minor', 'budgets.month', 'categories.name']);
        $planned = [];
        foreach ($budgets as $b) {
            if (str_starts_with((string) $b->month, $nextMonth->format('Y-m'))) {
                $planned[(int) $b->category_id] = true;
            }
        }

        $general = $rates[CpiGroup::General->value];
        $recent = array_slice(array_keys($general), -self::BUDGET_RATE_MONTHS);
        $suggestions = [];
        foreach ($budgets as $b) {
            if (! str_starts_with((string) $b->month, $thisMonth->format('Y-m')) || isset($planned[(int) $b->category_id])) {
                continue;
            }
            $group = CpiGroup::tryFrom($chosen[(int) $b->category_id] ?? '') ?? CpiGroupGuesser::guess((string) $b->name);
            // Oranlar dört ondalıklıdır: on binde bir puanla tam sayı. Kayan noktada %0,35'lik artış 10 ₺ fazla çıkabiliyordu.
            $points = array_sum(array_map(fn ($m) => (int) round(($rates[$group->value][$m] ?? $general[$m]) * 10_000), $recent));
            $whole = 1_000_000 * count($recent); // %100, aynı puan biriminde
            $limit = (int) $b->amount_minor;
            $step = $whole * self::BUDGET_ROUND_MINOR;
            $suggested = intdiv($limit * ($whole + $points) + $step - 1, $step) * self::BUDGET_ROUND_MINOR;
            if ($suggested <= $limit) {
                continue;
            }
            $suggestions[] = [
                'budget_id' => (int) $b->id,
                'category_id' => (int) $b->category_id,
                'category' => (string) $b->name,
                'group' => $group->value,
                'monthly_rate' => $points / (10_000 * count($recent)),
                'limit_minor' => $limit,
                'suggested_minor' => $suggested,
                'month' => $nextMonth->format('Y-m'),
            ];
        }

        return ['expected_annual' => $annual * 100, 'goals' => $goals, 'budgets' => $suggestions];
    }
}
