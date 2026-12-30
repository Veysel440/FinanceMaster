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
 *
 * @phpstan-type Card array{id: int, limit: int, rate: int|null, statements: array<int, int>}
 * @phpstan-type Result array{months: int, interest: int, first: array<int, int>, finished: array<int, int>, short: array{month: int, needed: int}|null}
 */
final class CardPayoffPlan
{
    /**
     * `months`: faiz işleyen borcun bittiği ay (1 = ilk ödemede hepsi). `first`: ilk ay karta göre ödeme.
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
        $first = [];

        for ($month = 0; $month <= $last || array_sum($left) > 0; $month++) {
            $owed = $pay = [];
            foreach ($cards as $c) {
                $added = CardRules::interest($left[$c['id']], $rates[$c['id']]);
                $interest += $added;
                $owed[$c['id']] = $left[$c['id']] + $added + ($c['statements'][$month] ?? 0);
                $pay[$c['id']] = CardRules::minimumPayment($owed[$c['id']], $c['limit']);
            }
            if ($monthly !== null) {
                $extra = $monthly - array_sum($pay);
                if ($extra < 0) {
                    return ['months' => 0, 'interest' => $interest, 'first' => $first, 'finished' => $finished, 'short' => ['month' => $month, 'needed' => array_sum($pay)]];
                }
                foreach ($cards as $c) {
                    $more = min($extra, $owed[$c['id']] - $pay[$c['id']]);
                    $pay[$c['id']] += $more;
                    $extra -= $more;
                }
            }
            $first = $month === 0 ? $pay : $first;
            foreach ($cards as $c) {
                $id = $c['id'];
                $rates[$id] = $c['rate'] ?? CardRules::maxRate($owed[$id]);
                $left[$id] = $owed[$id] - $pay[$id];
                if ($left[$id] > 0) {
                    $finished[$id] = $month + 1;
                }
            }
        }
        // Kalan en son hangi ay varsa borç bir sonraki ay kapanır.
        $finished = array_map(fn (int $m) => $m + 1, $finished);

        return ['months' => max($finished), 'interest' => $interest, 'first' => $first, 'finished' => $finished, 'short' => null];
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
