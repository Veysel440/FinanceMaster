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

    /**
     * Verilen günlerin her birinde geçerli son fiyatlar. Gün başına ayrı en büyük
     * gün aranır: indeks atlanarak okunur, aradaki günlük satırlara bakılmaz.
     * Sembol süzgeci dıştadır; içeride uzun bir IN listesi atlamalı okumayı bozar.
     *
     * @param  non-empty-list<string>  $symbols
     * @param  non-empty-list<string>  $days
     * @return array<string, list<array{day: string, price: int}>> Artan sırada.
     */
    public function closing(array $symbols, array $days): array
    {
        $last = null;
        foreach ($days as $day) {
            $one = DB::table('market_rate_days')->where('day', '<=', $day)->groupBy('symbol')->selectRaw('symbol, MAX(day) AS day');
            $last = $last === null ? $one : $last->union($one);
        }
        $rows = DB::table('market_rate_days AS m')
            ->joinSub($last, 'l', fn ($j) => $j->on('l.symbol', '=', 'm.symbol')->on('l.day', '=', 'm.day'))
            ->whereIn('m.symbol', $symbols)->orderBy('m.symbol')->orderBy('m.day')->get(['m.symbol', 'm.day', 'm.buy']);

        $prices = [];
        foreach ($rows as $row) {
            $prices[(string) $row->symbol][] = ['day' => substr((string) $row->day, 0, 10), 'price' => (int) $row->buy];
        }

        return $prices;
    }

    /**
     * O günün (yakın bir günden) alış fiyatı ve kaydedildiği gün.
     *
     * @return array{day: string, price: int}|null
     */
    public function on(string $symbol, string $day): ?array
    {
        $row = DB::table('market_rate_days')->where('symbol', $symbol)->where('day', '<=', $day)->orderByDesc('day')->first(['day', 'buy']);
        $known = $row === null ? '' : substr((string) $row->day, 0, 10);

        return $row !== null && self::isNear($known, $day) ? ['day' => $known, 'price' => (int) $row->buy] : null;
    }

    /** $known gününün fiyatı $day için kullanılabilecek kadar yeni mi? */
    public static function isNear(string $known, string $day): bool
    {
        return $known !== '' && $known >= CarbonImmutable::parse($day)->subDays(self::MAX_GAP_DAYS)->toDateString();
    }

    /** Verilen günün kuru (yakın bir iş gününden) var mı? */
    public function covers(CarbonImmutable $date): bool
    {
        return DB::table('market_rate_days')->where('symbol', 'usd')
            ->whereBetween('day', [$date->subDays(self::MAX_GAP_DAYS)->toDateString(), $date->toDateString()])->exists();
    }
}
