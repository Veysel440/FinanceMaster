<?php

namespace App\Services\Insights;

use App\Models\Transaction;
use Carbon\CarbonImmutable;

/**
 * Yıl özeti (ADR 0056): bir takvim yılı, tek para biriminde. Yalnız kayıtlı işlemleri
 * okur. Süren yıl bugüne kadardır ve geçen yılın aynı günleriyle kıyaslanır
 * (PeriodReport); biten yıl önceki yılın tamamıyla.
 */
final class YearReview
{
    public const BIGGEST = 5;

    /**
     * @return array{window: array{start: CarbonImmutable, end: CarbonImmutable, prevStart: CarbonImmutable, prevEnd: CarbonImmutable}, report: array<string, mixed>, months: list<array{month: CarbonImmutable, income: int, expense: int}>, best: array{month: CarbonImmutable, income: int, expense: int}|null, costliest: array{month: CarbonImmutable, income: int, expense: int}|null, biggest: list<array{id: int, date: string, description: string|null, category: string|null, minor: int}>, recurring: int}
     */
    public static function build(int $userId, string $currency, int $year, CarbonImmutable $today): array
    {
        $end = CarbonImmutable::create($year, 12, 31) ?? $today;
        $window = PeriodReport::window('year', $end->min($today->startOfDay()));
        if ($window['end']->isSameDay($end)) {
            $window['prevEnd'] = $end->subYearNoOverflow(); // Artık yılda gün sayısı 30 Aralık'ta bitiyordu.
        }
        $report = PeriodReport::build($userId, $currency, $window);
        $months = array_values(array_filter($report['trend'], fn (array $m) => $m['month']->year === $year));
        if ($year === $today->year) {
            // Eğilim ayın tamamını okur; ileri tarihli kayıt yılın toplamında yoktur, burada da olmaz.
            $months = self::upTo($months, $userId, $currency, $today);
        }
        $active = array_values(array_filter($months, fn (array $m) => $m['income'] !== 0 || $m['expense'] !== 0));
        $net = fn (array $m): int => $m['income'] - $m['expense'];
        $best = $costliest = null;
        foreach ($active as $m) {
            $best = $best === null || $net($m) > $net($best) ? $m : $best;
            $costliest = $costliest === null || $m['expense'] > $costliest['expense'] ? $m : $costliest;
        }

        $expenses = fn () => Transaction::where('transactions.user_id', $userId)->where('transactions.type', 'expense')->where('transactions.currency', $currency)
            ->whereBetween('transactions.date', [$window['start']->toDateString(), $window['end']->toDateString()]);

        return [
            'window' => $window,
            'report' => $report,
            'months' => $months,
            'best' => $best,
            'costliest' => $costliest,
            // İptal edilen harcama yapılmamış sayılır, kısmen iade edilen kalan tutarıyla.
            'biggest' => $expenses()->tap(fn ($q) => Transaction::standing($q->getQuery()))->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
                ->orderByDesc('minor')->orderBy('transactions.id')->limit(self::BIGGEST)
                ->select(['transactions.id', 'transactions.date', 'transactions.description', 'categories.name'])->selectRaw(Transaction::remaining().' as minor')
                ->toBase()->get()
                ->map(fn ($t) => [
                    'id' => (int) $t->id, 'date' => substr((string) $t->date, 0, 10), 'description' => $t->description,
                    'category' => $t->name, 'minor' => (int) $t->minor,
                ])->all(),
            // Koşul toplamın içinde: WHERE'de olunca MySQL yanlış dizini seçebiliyor (bkz. RecurringDetector).
            'recurring' => (int) $expenses()->selectRaw('SUM(CASE WHEN recurring_rule_id IS NOT NULL THEN amount_minor ELSE 0 END) as total')->toBase()->value('total'),
        ];
    }

    /**
     * Seçilebilir yıllar, yeniden eskiye: ilk kaydın yılından bu yıla.
     *
     * @return list<int>
     */
    public static function years(int $userId, CarbonImmutable $today): array
    {
        $first = Transaction::where('user_id', $userId)->min('date');

        return range($today->year, min($today->year, max(2000, $first === null ? $today->year : (int) substr((string) $first, 0, 4))));
    }

    /**
     * @param  list<array{month: CarbonImmutable, income: int, expense: int}>  $months
     * @return list<array{month: CarbonImmutable, income: int, expense: int}>
     */
    private static function upTo(array $months, int $userId, string $currency, CarbonImmutable $today): array
    {
        $future = Transaction::where('user_id', $userId)->where('currency', $currency)
            ->where('date', '>', $today->toDateString())->where('date', '<=', $today->endOfMonth()->toDateString())
            ->groupBy('type')->selectRaw('type, SUM(amount_minor) as total')->toBase()->pluck('total', 'type');
        $last = array_key_last($months);
        if ($last !== null) {
            $months[$last]['income'] -= (int) ($future['income'] ?? 0);
            $months[$last]['expense'] -= (int) ($future['expense'] ?? 0);
        }

        return $months;
    }
}
