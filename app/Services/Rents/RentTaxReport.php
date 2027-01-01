<?php

namespace App\Services\Rents;

use App\Domain\Calendar\BusinessDays;
use App\Domain\Money\IntegerMath;
use App\Domain\Rent\RentTax;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\RentalHome;
use App\Models\RentalHomeExpense;
use App\Models\RentTaxAnswer;
use App\Models\Transaction;
use App\Rules\NotAfterThisYear;
use App\Services\Splits\SplitMoves;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Bir yılın konut kirası ve vergi tahmini (ADR 0091, 0092). Beyanname hazırlamaz, vergi dairesine bir şey göndermez.
 *
 * @phpstan-import-type Estimate from RentTax
 *
 * @phpstan-type Home array{home: RentalHome, recorded: int, count: int, typed: int|null, mine: int, foreign: bool}
 * @phpstan-type Report array{year: int, homes: list<Home>, gross: int, answers: RentTaxAnswer|null, status: 'empty'|'unknown'|'ask'|'business'|'none'|'other'|'due', exempt: bool, expenses: Collection<int, RentalHomeExpense>, actual: int, estimate: Estimate|null, real: Estimate|null}
 */
final class RentTaxReport
{
    /** Beyan ayı bitene dek önceki yıl açılır. */
    private const FILING_MONTH = 3;

    /** @return non-empty-list<int> Seçilebilen yıllar, yenisi önce. */
    public static function years(CarbonImmutable $today): array
    {
        return range(max(RentTax::FIRST_YEAR, $today->year), RentTax::FIRST_YEAR);
    }

    /** @return list<string|NotAfterThisYear> İsteklerdeki yıl alanı: yalnızca seçilebilen yıllar. */
    public static function yearRules(): array
    {
        return ['integer', 'min:'.RentTax::FIRST_YEAR, new NotAfterThisYear];
    }

    public static function defaultYear(CarbonImmutable $today): int
    {
        return max(RentTax::FIRST_YEAR, $today->month <= self::FILING_MONTH ? $today->year - 1 : $today->year);
    }

    /** @return Report */
    public static function of(int $userId, int $year, CarbonImmutable $today): array
    {
        $homes = RentalHome::with(['totals' => fn ($q) => $q->where('year', $year)])->where('user_id', $userId)->orderBy('name')->orderBy('id')->get();
        $sums = $homes->isEmpty() ? [] : self::recorded($userId, $homes, $year, $today);

        $items = [];
        foreach ($homes as $home) {
            $sum = $sums[$home->id] ?? ['total' => 0, 'count' => 0, 'foreign' => false];
            $typed = $home->totals->first()?->amount_minor;
            $items[] = [
                'home' => $home, 'recorded' => $sum['total'], 'count' => $sum['count'], 'typed' => $typed, 'foreign' => $sum['foreign'],
                'mine' => IntegerMath::mulDiv($typed ?? $sum['total'], $home->share_part, $home->share_whole),
            ];
        }
        $gross = (int) array_sum(array_column($items, 'mine'));
        $expenses = RentalHomeExpense::with('home:id,name')->where('user_id', $userId)->whereBetween('spent_on', [$year.'-01-01', $year.'-12-31'])->orderBy('spent_on')->orderBy('id')->get();
        $actual = self::deductible($expenses, $items);
        $answers = RentTaxAnswer::where('user_id', $userId)->where('year', $year)->first();
        $known = RentTax::knows($year);
        // Kira tek başına sınırı aşıyorsa yanıt "hayır" olsa da istisna yoktur.
        $exempt = $known && $answers !== null && ! $answers->business && ! $answers->over_limit && $gross <= RentTax::limit($year);
        $status = match (true) {
            $gross === 0 => 'empty',
            ! $known => 'unknown',
            $answers === null => 'ask',
            $answers->business => 'business',
            // İstisna tutarını aşmayan kirada toplam gelir sınırına bakılmaz.
            $gross <= RentTax::exemption($year) => 'none',
            $answers->other_income => 'other',
            default => 'due',
        };

        return [
            'year' => $year, 'homes' => $items, 'gross' => $gross, 'answers' => $answers, 'status' => $status, 'exempt' => $exempt,
            'expenses' => $expenses, 'actual' => $actual,
            'estimate' => $status === 'due' ? RentTax::estimate($year, $gross, $exempt) : null,
            'real' => $status === 'due' && $actual > 0 ? RentTax::estimate($year, $gross, $exempt, $actual) : null,
        ];
    }

    /**
     * Gerçek giderlerin toplamı. Alış bedelinin %5'i kendi evinin kirasını aşan kısmıyla sayılmaz.
     *
     * @param  Collection<int, RentalHomeExpense>  $expenses
     * @param  list<Home>  $items
     */
    private static function deductible(Collection $expenses, array $items): int
    {
        $rent = [];
        foreach ($items as $item) {
            $rent[$item['home']->id] = $item['mine'];
        }

        return (int) $expenses->sum(fn (RentalHomeExpense $e) => $e->kind === RentalHomeExpense::PRICE_SHARE ? min($e->amount_minor, $rent[$e->rental_home_id] ?? 0) : $e->amount_minor);
    }

    /**
     * Beyannamenin ve ikinci taksidin son günü (ADR 0092). Beyan gerekmeyen, kapsamı bilinmeyen yılda yoktur.
     *
     * @return list<array{year: int, second: bool, date: CarbonImmutable}>
     */
    public static function deadlines(int $userId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $today): array
    {
        $found = [];
        for ($filing = max(RentTax::FIRST_YEAR + 1, $from->year); $filing <= $to->year; $filing++) {
            $dates = collect([self::FILING_MONTH => false, 7 => true])
                ->map(fn (bool $second, int $month) => ['year' => $filing - 1, 'second' => $second, 'date' => BusinessDays::onOrAfter(CarbonImmutable::create($filing, $month, 31))])
                ->filter(fn (array $d) => $d['date']->betweenIncluded($from, $to));
            if ($dates->isEmpty() || RentalHome::where('user_id', $userId)->doesntExist()) {
                continue;
            }
            $report = self::of($userId, $filing - 1, $today);
            $files = match ($report['status']) {
                'due', 'other', 'business' => true,
                'ask' => $report['gross'] > RentTax::exemption($filing - 1),
                default => false,
            };
            // İkinci taksit yalnızca vergisi burada hesaplanan yılda bilinir.
            array_push($found, ...$dates->filter(fn (array $d) => $d['second'] ? $report['status'] === 'due' : $files)->values());
        }

        return $found;
    }

    /**
     * Evlerin yıl içinde kaydedilen kirası. Her kayıt tek eve sayılır: önce kuralı seçilen ev, sonra kategorisi seçilen.
     *
     * @param  Collection<int, RentalHome>  $homes
     * @return array<int, array{total: int, count: int, foreign: bool}> Ev => TL toplamı, kayıt sayısı, dövizli kayıt var mı.
     */
    private static function recorded(int $userId, Collection $homes, int $year, CarbonImmutable $today): array
    {
        // Aynı kaynağı iki ev seçmişse ilk eklenen alır.
        $byRule = $homes->whereNotNull('recurring_rule_id')->sortByDesc('id')->pluck('id', 'recurring_rule_id')->all();
        $byCategory = $homes->whereNull('recurring_rule_id')->whereNotNull('category_id')->sortByDesc('id')->pluck('id', 'category_id')->all();
        $scope = fn (Builder $q) => $q->where('transactions.type', 'income')
            ->whereBetween('transactions.date', [$year.'-01-01', min($year.'-12-31', $today->toDateString())])
            ->groupBy('transactions.recurring_rule_id', 'transactions.currency')
            ->addSelect('transactions.recurring_rule_id', 'transactions.currency');
        $rows = Transaction::query()->toBase()->where('transactions.user_id', $userId)->groupBy('transactions.category_id')
            ->selectRaw('transactions.category_id, SUM(transactions.amount_minor) as total, COUNT(*) as items');
        $scope($rows);

        $sums = [];
        foreach ($rows->get()->concat(SplitMoves::rows($userId, $scope)) as $row) {
            $home = $byRule[$row->recurring_rule_id ?? ''] ?? $byCategory[$row->category_id] ?? null;
            if ($home === null) {
                continue;
            }
            $sums[$home] ??= ['total' => 0, 'count' => 0, 'foreign' => false];
            if ($row->currency !== 'TRY') {
                $sums[$home]['foreign'] = true;

                continue;
            }
            $sums[$home]['total'] += (int) $row->total;
            $sums[$home]['count'] += (int) ($row->items ?? 0);
        }

        return $sums;
    }

    /**
     * Kiranın okunabileceği kaynaklar; adında kira geçenler önce.
     *
     * @return array{rules: Collection<int, RecurringRule>, categories: Collection<int, Category>}
     */
    public static function sources(int $userId): array
    {
        $rules = RecurringRule::with('category:id,name')->where('user_id', $userId)->where('type', 'income')->orderBy('id')->get()
            ->sortBy(fn (RecurringRule $r) => Rents::isNamedRent($r) ? 0 : 1)->values();
        // Kullanılmamış kategori de seçilebilir: kayıtlar sonra gelebilir.
        $categories = Category::where(fn ($q) => $q->where('user_id', $userId)->orWhere('is_default', true))->orderBy('name')->get(['id', 'name'])
            ->sortBy(fn (Category $c) => Rents::isRentName($c->name) ? 0 : 1)->values();

        return ['rules' => $rules, 'categories' => $categories];
    }
}
