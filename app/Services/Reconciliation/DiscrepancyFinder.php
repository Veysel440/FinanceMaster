<?php

namespace App\Services\Reconciliation;

use Carbon\CarbonImmutable;

/**
 * Kayıtlarla banka arasındaki farkı açıklayan hareketleri arar (ADR 0037).
 *
 * `gap` = kayıtlardaki bakiye − bankadaki bakiye. Önerilen her açıklama farkı
 * kuruşu kuruşuna kapatır; yaklaşık eşleşme önerilmez. Sıra, en olası nedenden
 * başlar; rastlantıya açık olan (digits) sınırı doldurup diğerlerini gizleyemez:
 *
 *   still_pending  geçen sefer beklemede bırakılanlar hâlâ bekliyor
 *   later          bir günden sonraki bütün hareketler bankaya yansımamış
 *   duplicate      aynı hareket iki kez yazılmış
 *   pending        bir, iki ya da üç hareket bankaya yansımamış
 *   sign           gelir gider, gider gelir yazılmış (fark, tutarın iki katı)
 *   digits         komşu iki rakam yer değiştirmiş ya da basamak kaymış
 */
final class DiscrepancyFinder
{
    public const MAX_SUGGESTIONS = 4;

    /** Tekli aramalar bütün listede, ikili ve üçlü aramalar yalnızca en yenilerde. */
    private const PAIR_WINDOW = 100;

    private const TRIPLE_WINDOW = 30;

    /** İkiz hareketler arasında en çok bu kadar gün olabilir. */
    private const TWIN_DAYS = 3;

    /**
     * @param  list<Movement>  $movements  Yeniden eskiye.
     * @param  list<string>  $pendingBefore  Önceki mutabakatta beklemede bırakılan hareketler.
     * @return list<Suggestion>
     */
    public static function find(int $gap, array $movements, array $pendingBefore = []): array
    {
        if ($gap === 0 || $movements === []) {
            return [];
        }

        $found = [];
        $seen = [];
        $add = function (string $kind, array $items, int|string|null $detail = null) use (&$found, &$seen): void {
            $keys = array_map(fn (Movement $m) => $m->key, $items);
            sort($keys);
            // Aynı hareketler için aynı çareyi iki kez söyleme.
            $suggestion = new Suggestion($kind, $items, $detail);
            $id = ($suggestion->isPending() ? 'pending' : $kind).':'.implode(',', $keys);
            if (! isset($seen[$id]) && count($found) < self::MAX_SUGGESTIONS) {
                $seen[$id] = true;
                $found[] = $suggestion;
            }
        };

        $before = array_values(array_filter($movements, fn (Movement $m) => in_array($m->key, $pendingBefore, true)));
        if ($before !== [] && array_sum(array_map(fn (Movement $m) => $m->minor, $before)) === $gap) {
            $add('still_pending', $before);
        }
        self::later($gap, $movements, $add);
        self::duplicates($gap, $movements, $add);
        self::subsets($gap, $movements, $add);
        foreach ($movements as $m) {
            if ($m->minor * 2 === $gap) {
                $add('sign', [$m]);
            }
            $correct = self::misread($m->minor, $m->minor - $gap);
            if ($correct !== null) {
                $add('digits', [$m], $correct);
            }
        }

        return $found;
    }

    /** @param  list<Movement>  $movements */
    private static function later(int $gap, array $movements, callable $add): void
    {
        $sum = 0;
        $taken = [];
        foreach ($movements as $i => $m) {
            $sum += $m->minor;
            $taken[] = $m;
            $next = $movements[$i + 1] ?? null;
            // Gün bölünmez; tek hareketlik gün zaten "pending" olarak bulunur.
            if ($next !== null && $next->date !== $m->date && count($taken) > 1 && $sum === $gap) {
                $add('later', $taken, $next->date);

                return;
            }
        }
    }

    /** @param  list<Movement>  $movements */
    private static function duplicates(int $gap, array $movements, callable $add): void
    {
        $same = array_values(array_filter($movements, fn (Movement $m) => $m->minor === $gap));
        for ($i = 1; $i < count($same); $i++) {
            if (CarbonImmutable::parse($same[$i]->date)->diffInDays($same[$i - 1]->date, true) <= self::TWIN_DAYS) {
                // Yenisi fazladan yazılmıştır; eskisi gösterim için yanında durur.
                $add('duplicate', [$same[$i - 1], $same[$i]]);

                return;
            }
        }
    }

    /**
     * Toplamı farka eşit en küçük küme: tek, sonra ikili, sonra üçlü. Her
     * büyüklükten en yeni olanı verilir.
     *
     * @param  list<Movement>  $movements
     */
    private static function subsets(int $gap, array $movements, callable $add): void
    {
        foreach ($movements as $m) {
            if ($m->minor === $gap) {
                $add('pending', [$m]);

                return;
            }
        }

        $position = [];
        foreach (array_slice($movements, 0, self::PAIR_WINDOW) as $m) {
            $other = $position[$gap - $m->minor] ?? null;
            if ($other !== null) {
                $add('pending', [$other, $m]);

                return;
            }
            $position[$m->minor] ??= $m;
        }

        $recent = array_slice($movements, 0, self::TRIPLE_WINDOW);
        $pairs = [];
        foreach ($recent as $i => $m) {
            $pair = $pairs[$gap - $m->minor] ?? null;
            if ($pair !== null) {
                $add('pending', [...$pair, $m]);

                return;
            }
            for ($j = 0; $j < $i; $j++) {
                $pairs[$recent[$j]->minor + $m->minor] ??= [$recent[$j], $m];
            }
        }
    }

    /**
     * Yazılan tutar, doğrusunun yanlış okunmuş hâli olabilir mi? Olabilirse
     * doğru tutar (artı), değilse null.
     */
    private static function misread(int $written, int $correct): ?int
    {
        if ($correct === 0 || ($written < 0) !== ($correct < 0)) {
            return null;
        }
        $a = abs($written);
        $b = abs($correct);
        if ($a === $b * 10 || $b === $a * 10 || $a === $b * 100 || $b === $a * 100) {
            return $b;
        }
        // Yer değiştiren rakamların farkı her zaman 9'a bölünür: çoğu aday burada elenir.
        if (abs($a - $b) % 9 !== 0) {
            return null;
        }
        $x = (string) $a;
        $y = (string) $b;
        if (strlen($x) !== strlen($y)) {
            return null;
        }
        $first = strspn($x ^ $y, "\0");

        return $x[$first] === ($y[$first + 1] ?? '') && ($x[$first + 1] ?? '') === $y[$first]
            && substr($x, $first + 2) === substr($y, $first + 2) ? $b : null;
    }
}
