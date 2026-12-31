<?php

namespace App\Domain\Card;

/**
 * Kart borcunu ay ay yürütür (ADR 0084). Her ay:
 *
 *   dönem borcu = geçen aydan kalan + kalanın faizi + o ayın yeni ekstresi
 *
 * Önce her kartın asgarisi, sonra artan para sırayla ödenir. Tamamı ödenen ekstreye faiz
 * işlemez. Hesap kuruşla ve tam sayıdır.
 *
 * `statements`: ay sırası → o ay ödenecek ekstre; bugünkü borç ve bekleyen taksitler.
 * `rate`: kullanıcının yazdığı aylık oran, yoksa azami oran.
 * `paid`: ilk ayın ekstresine şimdiden ödenen; ekstrede yoktur, asgariden ve ilk ayın tutarından düşülür.
 *
 * @phpstan-type Card array{id: int, limit: int, rate: int|null, statements: array<int, int>, paid?: int}
 * @phpstan-type Result array{months: int, interest: int, first: array<int, int>, finished: array<int, int>, payments: list<array<int, int>>, balances: list<int>, short: array{month: int, needed: int}|null}
 */
final class CardPayoffPlan
{
    /**
     * `months`: son ödemenin ayı, bekleyen taksitler dahil (1 = ilk ödemede hepsi). `first`: ilk ay karta göre ödeme.
     * `payments`: her ay karta göre ödeme. `balances`: her ay sonunda kalan borç, sonraki ayların ekstreleri dahil.
     * `short` doluysa para o ay asgariye yetmiyor demektir; hesap orada durur.
     *
     * @param  list<Card>  $cards  Artan paranın gideceği sırayla.
     * @param  int|null  $monthly  Bütün kartlar için aylık tutar; null ise yalnızca asgari ödenir.
     * @return Result
     */
    public static function run(array $cards, ?int $monthly): array
    {
        $left = $rates = $finished = array_fill_keys(array_column($cards, 'id'), 0);
        $last = max(array_map(fn (array $c) => max([0, ...array_keys($c['statements'])]), $cards));
        $interest = 0;
        $payments = $balances = [];
        $coming = array_sum(array_map(fn (array $c) => array_sum($c['statements']), $cards));

        for ($month = 0; $month <= $last || array_sum($left) > 0; $month++) {
            $owed = $pay = $paid = [];
            $needed = 0;
            foreach ($cards as $c) {
                $added = CardRules::interest($left[$c['id']], $rates[$c['id']]);
                $interest += $added;
                $owed[$c['id']] = $left[$c['id']] + $added + ($c['statements'][$month] ?? 0);
                $paid[$c['id']] = $month === 0 ? $c['paid'] ?? 0 : 0;
                $pay[$c['id']] = max(0, CardRules::minimumPayment($owed[$c['id']] + $paid[$c['id']], $c['limit']) - $paid[$c['id']]);
                $needed += CardRules::minimumPayment($owed[$c['id']] + $paid[$c['id']], $c['limit']);
            }
            if ($monthly !== null) {
                if ($monthly < $needed) {
                    return ['months' => 0, 'interest' => $interest, 'first' => $payments[0] ?? [], 'finished' => $finished, 'payments' => $payments, 'balances' => $balances, 'short' => ['month' => $month, 'needed' => $needed]];
                }
                $extra = max(0, $monthly - array_sum($paid) - array_sum($pay));
                foreach ($cards as $c) {
                    $more = min($extra, $owed[$c['id']] - $pay[$c['id']]);
                    $pay[$c['id']] += $more;
                    $extra -= $more;
                }
            }
            $payments[] = $pay;
            $coming -= array_sum(array_map(fn (array $c) => $c['statements'][$month] ?? 0, $cards));
            foreach ($cards as $c) {
                $id = $c['id'];
                $rates[$id] = $c['rate'] ?? CardRules::maxRate($owed[$id]);
                $left[$id] = $owed[$id] - $pay[$id];
                if ($owed[$id] > 0) {
                    $finished[$id] = $month + 1;
                }
            }
            $balances[] = array_sum($left) + $coming;
        }

        return ['months' => max($finished), 'interest' => $interest, 'first' => $payments[0], 'finished' => $finished, 'payments' => $payments, 'balances' => $balances, 'short' => null];
    }

    /**
     * Bütün aylarda asgariye yeten en küçük aylık tutar.
     *
     * @param  list<Card>  $cards
     */
    public static function leastMonthly(array $cards): int
    {
        // Üst sınır: az gelen ayın gerektirdiği tutar o aya kadarki bütün aylara yeter.
        for ($enough = 0; ($short = self::run($cards, $enough)['short']) !== null; $enough = $short['needed']);
        // Baştan daha çok ödenince o ayın borcu ve asgarisi de azalır; en küçüğü ikiye bölerek bulunur.
        for ($low = 0; $low < $enough;) {
            $middle = intdiv($low + $enough, 2);
            if (self::run($cards, $middle)['short'] === null) {
                $enough = $middle;
            } else {
                $low = $middle + 1;
            }
        }

        return $enough;
    }
}
