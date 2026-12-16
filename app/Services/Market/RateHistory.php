<?php

namespace App\Services\Market;

use App\Domain\Market\Quote;
use App\Domain\Money\Currency;
use App\Domain\Money\CurrencyConverter;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Günlük son kurlar (ADR 0036): geçmiş bir günün tutarı o günün kuruyla çevrilir. */
final class RateHistory
{
    /** Hafta sonu ve uzun bayramlar için: bundan eski kur o günün kuru sayılmaz. */
    public const MAX_GAP_DAYS = 12;

    /** @param  list<Quote>  $quotes  Denetimden geçmiş fiyatlar; aynı günün sonrakisi öncekini ezer. */
    public function record(array $quotes): void
    {
        $rows = array_map(fn (Quote $q) => [
            'symbol' => $q->symbol->value, 'day' => BusinessDate::dateOf($q->quotedAt)->toDateString(), 'buy' => $q->buy,
        ], $quotes);
        if ($rows !== []) {
            DB::table('market_rate_days')->upsert($rows, ['symbol', 'day'], ['buy']);
        }
    }

    /**
     * Her gün için çevirici. O gün ya da öncesindeki son kur kullanılır; hiç
     * yoksa bilinen ilk kur. Kur yakın bir günün değilse `exact` false olur.
     *
     * @param  non-empty-list<CarbonImmutable>  $dates  Artan sırada.
     * @param  list<string>  $currencies
     * @return list<array{converter: CurrencyConverter, exact: bool}>
     */
    public function converters(array $dates, array $currencies): array
    {
        $series = [];
        foreach (array_diff($currencies, [Currency::TRY->value]) as $currency) {
            $rows = fn () => DB::table('market_rate_days')->where('symbol', strtolower($currency));
            // İlk günün kuru ve sonrası yeter; tablonun bütünü okunmaz.
            $from = $rows()->where('day', '<=', $dates[0]->toDateString())->max('day');
            $days = $rows()->where('day', '<=', end($dates)->toDateString())
                ->when($from !== null, fn ($q) => $q->where('day', '>=', $from))
                ->orderBy('day')->pluck('buy', 'day');
            foreach ($days as $day => $buy) {
                $series[$currency][] = [substr((string) $day, 0, 10), (int) $buy];
            }
        }

        $at = array_fill_keys(array_keys($series), 0);
        $result = [];
        foreach ($dates as $date) {
            $limit = $date->toDateString();
            $oldest = $date->subDays(self::MAX_GAP_DAYS)->toDateString();
            $rates = [];
            $exact = true;
            foreach ($series as $currency => $days) {
                while (isset($days[$at[$currency] + 1]) && $days[$at[$currency] + 1][0] <= $limit) {
                    $at[$currency]++;
                }
                [$day, $rates[$currency]] = $days[$at[$currency]];
                $exact = $exact && $day <= $limit && $day >= $oldest;
            }
            $result[] = ['converter' => new CurrencyConverter($rates), 'exact' => $exact];
        }

        return $result;
    }

    /** Verilen günün kuru (yakın bir iş gününden) var mı? */
    public function covers(CarbonImmutable $date): bool
    {
        return DB::table('market_rate_days')->where('symbol', 'usd')
            ->whereBetween('day', [$date->subDays(self::MAX_GAP_DAYS)->toDateString(), $date->toDateString()])->exists();
    }
}
