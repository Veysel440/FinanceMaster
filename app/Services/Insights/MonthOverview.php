<?php

namespace App\Services\Insights;

use App\Domain\Budget\BudgetPeriod;
use App\Domain\Budget\BudgetPeriods;
use App\Domain\Money\Currency;
use App\Interface\BudgetRepositoryInterface;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Services\Budget\BudgetCalendar;
use App\Services\Budget\Rollovers;
use App\Services\Splits\SplitMoves;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Genel bakış ekranının verisi. Bütün tutarlar tam sayı alt birimdir (kuruş);
 * kayan nokta hiçbir aşamada kullanılmaz. Gelir, gider ve net bugüne kadar
 * gerçekleşenlerdir; ayın ileri tarihli kayıtları ayrı toplanır.
 *
 * Algoritma: ayın hareketleri (tür, para birimi, kategori, gün) dörtlüsüne
 * göre TEK gruplu sorguyla toplanır; ay özeti, diğer para birimleri, kategori
 * sıralaması, günlük harita ve bütçe harcamaları bu küçük satır kümesinden
 * tek geçişte türetilir. Son 12 ay ikinci, bütçeler ve son kayıtlar ayrı
 * sabit sorgulardır; sorgu sayısı veri miktarından bağımsızdır.
 *
 * @phpstan-import-type Bucket from SpendingProfile
 */
final class MonthOverview
{
    /** Isı haritasının ton sayısı (0 = harcama yok). */
    public const LEVELS = 4;

    public const TREND_MONTHS = 12;

    public const RECENT = 6;

    public function __construct(private BudgetCalendar $calendar, private BudgetRepositoryInterface $budgets, private Rollovers $rollovers) {}

    /**
     * @param  array<string, Bucket>|null  $months  SpendingProfile::months sonucu; okunduysa son 12 ay ondan gelir.
     * @return array{
     *     month: CarbonImmutable, today: CarbonImmutable, currency: string,
     *     income: int, expense: int, net: int, savingRate: int|null,
     *     others: array<string, array{income: int, expense: int}>,
     *     upcoming: array<string, array{income: int, expense: int}>,
     *     categories: list<array{name: string, minor: int, share: int}>,
     *     days: list<array{date: CarbonImmutable, minor: int, level: int, future: bool}|null>,
     *     budgets: list<array{name: string, currency: string, limit: int, spent: int, percent: int, exceeded: bool}>,
     *     budgetPeriod: BudgetPeriod|null,
     *     trend: list<array{month: CarbonImmutable, income: int, expense: int}>,
     *     recent: Collection<int, Transaction>,
     *     hasAny: bool
     * }
     */
    public function for(int $userId, string $currency, ?array $months = null): array
    {
        $today = BusinessDate::today();
        $month = $today->startOfMonth();
        $monthEnd = $today->endOfMonth()->startOfDay();

        $rows = Transaction::query()
            ->where('transactions.user_id', $userId)
            // Anlamca süzgeç değil (her kayıt bilinen bir birimdedir); kapsayan
            // dizinde (user_id, currency, date, …) birkaç dar aralık taraması
            // sağlar. Kıyas verisinde taranan satır 54.808 → 746.
            ->whereIn('transactions.currency', Currency::codes())
            ->whereBetween('transactions.date', [$month->toDateString(), $monthEnd->toDateString()])
            ->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->groupBy('transactions.type', 'transactions.currency', 'transactions.category_id', 'categories.name', 'day')
            ->selectRaw('transactions.type, transactions.currency, transactions.category_id, categories.name as category_name, DATE(transactions.date) as day, SUM(transactions.amount_minor) as total')
            ->toBase()
            ->get()
            ->concat(SplitMoves::rows($userId, fn ($q) => $q
                ->whereBetween('transactions.date', [$month->toDateString(), $monthEnd->toDateString()])
                ->groupBy('transactions.type', 'transactions.currency', 'day')
                ->selectRaw('transactions.type, transactions.currency, DATE(transactions.date) as day')));

        $income = $expense = 0;
        $others = [];
        $upcoming = []; // Bu ayın ileri tarihli kayıtları: gerçekleşenlere katılmaz.
        $byCategory = [];
        $byDay = [];
        $spentBy = []; // "TRY:12" => kuruş, bütçeler için
        foreach ($rows as $row) {
            $total = (int) $row->total;
            $isIncome = $row->type === 'income';
            if (! $isIncome) {
                $spentBy[$row->currency.':'.$row->category_id] = ($spentBy[$row->currency.':'.$row->category_id] ?? 0) + $total;
            }
            $day = substr((string) $row->day, 0, 10);
            if ($day > $today->toDateString()) {
                $upcoming[$row->currency] ??= ['income' => 0, 'expense' => 0];
                $upcoming[$row->currency][$isIncome ? 'income' : 'expense'] += $total;
                if ($row->currency === $currency && ! $isIncome) {
                    $byDay[$day] = ($byDay[$day] ?? 0) + $total;
                }

                continue;
            }
            if ($row->currency !== $currency) {
                $others[$row->currency] ??= ['income' => 0, 'expense' => 0];
                $others[$row->currency][$isIncome ? 'income' : 'expense'] += $total;

                continue;
            }
            if ($isIncome) {
                $income += $total;

                continue;
            }
            $expense += $total;
            $id = (int) $row->category_id;
            $byCategory[$id] ??= ['name' => (string) $row->category_name, 'minor' => 0];
            $byCategory[$id]['minor'] += $total;
            $byDay[$day] = ($byDay[$day] ?? 0) + $total;
        }
        ksort($others);

        $net = $income - $expense;
        // Maaş gününe göre bütçede dönem ayla örtüşmez (ADR 0039); null: takvim ayı.
        $periods = $this->calendar->for($userId);
        $period = $periods->isCalendar() ? null : $periods->containing($today);

        return [
            'month' => $month,
            'today' => $today,
            'currency' => $currency,
            'income' => $income,
            'expense' => $expense,
            'net' => $net,
            // Tam sayı yüzde, aşağı yuvarlanır: "%24,9" asla "%25" diye övülmez.
            'savingRate' => $income > 0 && $net > 0 ? min(100, intdiv($net * 100, $income)) : null,
            'others' => $others,
            'upcoming' => $upcoming,
            'categories' => $this->categories($byCategory),
            'days' => $this->days($month, $monthEnd, $today, $byDay),
            'budgets' => $this->budgets($userId, $month, $spentBy, $period, $periods),
            'budgetPeriod' => $period,
            'trend' => $this->trend($userId, $currency, $month, $today, $months),
            'recent' => $this->recent($userId),
            'hasAny' => $rows->isNotEmpty() || Transaction::where('user_id', $userId)->exists(),
        ];
    }

    /** @return Collection<int, Transaction> */
    private function recent(int $userId): Collection
    {
        $active = Account::activeOf($userId)->keyBy('id');
        $recent = Category::attachTo($userId, Transaction::withCount('splits')->where('user_id', $userId)->latest('date')->latest('id')->limit(self::RECENT)->get());
        foreach ($recent as $transaction) {
            if (isset($active[$transaction->account_id])) {
                $transaction->setRelation('account', $active[$transaction->account_id]);
            }
        }

        // Yalnızca arşivlenmiş hesaplar için sorgu atılır.
        return $recent->loadMissing('account:id,name');
    }

    /**
     * Büyükten küçüğe, ilk 5 ve kalanı "diğer" yerine payıyla; pay tam sayı
     * yüzdedir (binde bir hassasiyet gerekmez, çubuk genişliği içindir). İadesi
     * giderini geçen kategori gösterilmez, diğerlerinin payını da büyütmez.
     *
     * @param  array<int, array{name: string, minor: int}>  $byCategory
     * @return list<array{name: string, minor: int, share: int}>
     */
    private function categories(array $byCategory): array
    {
        $byCategory = array_filter($byCategory, fn (array $c) => $c['minor'] > 0);
        $expense = array_sum(array_column($byCategory, 'minor'));
        uasort($byCategory, fn ($a, $b) => $b['minor'] <=> $a['minor'] ?: strcmp($a['name'], $b['name']));

        return array_map(
            fn (array $c) => $c + ['share' => intdiv($c['minor'] * 100, $expense)],
            array_slice(array_values($byCategory), 0, 5),
        );
    }

    /**
     * Pazartesiden başlayan takvim ızgarası: ayın ilk gününden önceki hücreler
     * null. Ton, günün ayın en yüksek gününe oranının tavanıdır (1..LEVELS);
     * en küçük harcama bile görünür kalır, en büyük gün en koyu tondur.
     *
     * @param  array<string, int>  $byDay
     * @return list<array{date: CarbonImmutable, minor: int, level: int, future: bool}|null>
     */
    private function days(CarbonImmutable $month, CarbonImmutable $end, CarbonImmutable $today, array $byDay): array
    {
        $max = $byDay === [] ? 0 : max($byDay);
        $cells = array_fill(0, $month->dayOfWeekIso - 1, null);
        for ($day = $month; $day->lte($end); $day = $day->addDay()) {
            $minor = $byDay[$day->toDateString()] ?? 0;
            $cells[] = [
                'date' => $day,
                'minor' => $minor,
                'level' => $minor > 0 && $max > 0 ? intdiv($minor * self::LEVELS + $max - 1, $max) : 0,
                'future' => $day->gt($today),
            ];
        }

        return $cells;
    }

    /**
     * Bu dönemin bütçeleri. Takvim ayında harcama ana sorgunun satırlarından
     * gelir (ek sorgu yok); maaş gününe göre dönemde ayrıca toplanır.
     * Yalnızca bütçenin para birimindeki giderler sayılır.
     *
     * @param  array<string, int>  $spentBy
     * @return list<array{name: string, currency: string, limit: int, spent: int, percent: int, exceeded: bool}>
     */
    private function budgets(int $userId, CarbonImmutable $month, array $spentBy, ?BudgetPeriod $period, BudgetPeriods $periods): array
    {
        $wanted = $period === null ? $month->format('Y-m') : $period->month;
        $budgets = Category::attachTo($userId, Budget::recentOf($userId)->filter(fn (Budget $b) => $b->period() === $wanted));
        $spent = $period === null ? null : $this->budgets->getSpentMinorForBudgets($userId, $budgets);
        $carries = $budgets->isEmpty() ? [] : $this->rollovers->carries($userId, $budgets, $periods);

        return $budgets
            ->map(function (Budget $budget) use ($spentBy, $spent, $carries) {
                // Önceki dönemlerden devreden dahil (ADR 0041).
                $limit = $budget->amount->minor + ($carries[$budget->id]->minor ?? 0);
                $spent = $spent === null
                    ? $spentBy[$budget->amount->currency->value.':'.$budget->category_id] ?? 0
                    : $spent[$budget->id] ?? 0;

                return [
                    'name' => (string) ($budget->category->name ?? __('dashboard.budgets.fallbackName')),
                    'currency' => $budget->amount->currency->value,
                    'limit' => $limit,
                    'spent' => $spent,
                    'percent' => BudgetPace::percent($spent, $limit),
                    'exceeded' => $spent > $limit,
                ];
            })
            // En sıkışık bütçe en üstte.
            ->sortByDesc('percent')
            ->values()
            ->all();
    }

    /**
     * Bugüne kadar, bu ay dahil son 12 ay; hareketsiz aylar sıfırla doldurulur ki çubuklar
     * zaman ekseninde boşluksuz dursun.
     *
     * @param  array<string, Bucket>|null  $months
     * @return list<array{month: CarbonImmutable, income: int, expense: int}>
     */
    private function trend(int $userId, string $currency, CarbonImmutable $month, CarbonImmutable $today, ?array $months): array
    {
        $first = $month->subMonths(self::TREND_MONTHS - 1);
        $rows = $months !== null ? collect($months)->map(fn (array $b) => (object) $b) : Transaction::where('user_id', $userId)
            ->where('currency', $currency)
            ->whereBetween('date', [$first->toDateString(), $today->toDateString()])
            ->selectRaw($this->yearMonth().' as ym')
            ->selectRaw("SUM(CASE WHEN type = 'income' THEN amount_minor ELSE 0 END) as income")
            ->selectRaw("SUM(CASE WHEN type = 'expense' THEN amount_minor ELSE 0 END) as expense")
            ->groupBy('ym')
            ->toBase()
            ->get()
            ->keyBy('ym');

        $series = [];
        for ($i = 0; $i < self::TREND_MONTHS; $i++) {
            $m = $first->addMonths($i);
            $row = $rows->get($m->format('Y-m'));
            $series[] = ['month' => $m, 'income' => (int) ($row->income ?? 0), 'expense' => (int) ($row->expense ?? 0)];
        }

        return $series;
    }

    private function yearMonth(): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', date)",
            'pgsql' => "TO_CHAR(date, 'YYYY-MM')",
            default => "DATE_FORMAT(date, '%Y-%m')",
        };
    }
}
