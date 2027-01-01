<?php

namespace App\Domain\Stocks;

use App\Domain\Money\IntegerMath;
use App\Domain\Portfolio\Trade;

/**
 * Borsa hesaplayıcıları (ADR 0097). Yalnızca kullanıcının yazdığı sayılarla hesaplar;
 * kaydetmez, fiyat bilmez, öneri vermez.
 *
 * Tutar kuruş; fiyat ve lot on binde bir; yüzde, yüzdenin yüzde biridir (%12,5 → 1250).
 * "_points" binde birdir (AssetText::percent).
 */
final class StockMath
{
    /** Yüzde 100. */
    public const WHOLE = 10_000;

    /** Kaldıraç tablosunda hissenin değişimi, yüzde. */
    public const CHANGES = [-30, -20, -10, 10, 20, 30];

    /**
     * Kendi parası ve krediyle alınan hisse. Faiz ve komisyon sayılmaz.
     *
     * "times" kaç kat olduğudur, on binde bir. "wipeout_points" kendi parasını bitiren düşüş.
     * "left" kredi kapanınca kalandır; eksiyse borç kalır. "call" yalnızca $margin verilirse:
     * kendi payı o orana inince hissenin değeri ve oraya kadarki düşüş; düşüş null ise pay zaten altında.
     *
     * @param  int|null  $margin  Aracı kurumun istediği en az özkaynak oranı, 0 ile WHOLE arasında.
     * @return array{total: int, times: int, wipeout_points: int, rows: list<array{change: int, left: int, points: int}>, call: array{value: int, drop_points: int|null}|null}
     */
    public static function leverage(int $own, int $credit, ?int $margin): array
    {
        $total = $own + $credit;
        $call = null;
        if ($margin !== null) {
            // Kendi payı (değer − kredi) / değer = oran olduğunda değer = kredi / (1 − oran).
            $value = IntegerMath::mulDiv($credit, self::WHOLE, self::WHOLE - $margin);
            $call = ['value' => $value, 'drop_points' => $value >= $total ? null : IntegerMath::mulDiv($total - $value, 1000, $total)];
        }

        return [
            'total' => $total,
            'times' => IntegerMath::mulDiv($total, 100, $own) * 100,
            'wipeout_points' => IntegerMath::mulDiv($own, 1000, $total),
            'rows' => array_map(function (int $change) use ($own, $total) {
                $sign = $change <=> 0;
                $moved = IntegerMath::mulDiv($total, abs($change), 100);

                return ['change' => $change, 'left' => $own + $sign * $moved, 'points' => $sign * IntegerMath::mulDiv($moved, 1000, $own)];
            }, self::CHANGES),
            'call' => $call,
        ];
    }

    /**
     * Zarar durdur < alış < hedef. "reward" göze alınan her 1 TL'ye karşı kazançtır, on binde bir.
     *
     * @return array{cost: int, loss: int, loss_points: int, gain: int|null, gain_points: int|null, reward: int|null}
     */
    public static function risk(int $entry, int $stop, ?int $target, int $quantity): array
    {
        $worth = fn (int $price): int => Trade::worth($quantity, $price);
        $points = fn (int $difference): int => IntegerMath::mulDiv($difference, 1000, $entry);

        return [
            'cost' => $worth($entry), 'loss' => $worth($entry - $stop), 'loss_points' => $points($entry - $stop),
            'gain' => $target === null ? null : $worth($target - $entry), 'gain_points' => $target === null ? null : $points($target - $entry),
            'reward' => $target === null ? null : IntegerMath::mulDiv($target - $entry, 100, $entry - $stop) * 100,
        ];
    }

    /**
     * Hisse başına rakamlardan oranlar; yazılmayanın oranı null'dur. F/K ve PD/DD on binde bir, iki basamağa yuvarlanmış.
     *
     * @return array{pe: int|null, pb: int|null, yield_points: int|null}
     */
    public static function ratios(int $price, ?int $earnings, ?int $book, ?int $dividend): array
    {
        $times = fn (?int $per): ?int => $per === null ? null : IntegerMath::mulDiv($price, 100, $per) * 100;

        return ['pe' => $times($earnings), 'pb' => $times($book), 'yield_points' => $dividend === null ? null : IntegerMath::mulDiv($dividend, 1000, $price)];
    }

    /**
     * Bedelsiz ve bedelli. Yeni fiyat kuramsaldır: (fiyat + bedelli × kullanım fiyatı) ÷ (1 + bedelsiz + bedelli).
     * "skipped_loss" bedelliye katılmayıp hakkı da satmayanın kaybıdır.
     *
     * @return array{bonus_lots: int, rights_lots: int, lots: int, cost: int, before: int, price: int, after: int, skipped_loss: int}
     */
    public static function split(int $lots, int $price, int $bonus, int $rights, int $rightsPrice): array
    {
        $bonusLots = IntegerMath::mulDiv($lots, $bonus, self::WHOLE);
        $rightsLots = IntegerMath::mulDiv($lots, $rights, self::WHOLE);
        $new = IntegerMath::mulDiv($price * self::WHOLE + $rights * $rightsPrice, 1, self::WHOLE + $bonus + $rights);
        $before = Trade::worth($lots, $price);
        $all = $lots + $bonusLots + $rightsLots;

        return [
            'bonus_lots' => $bonusLots, 'rights_lots' => $rightsLots, 'lots' => $all,
            'cost' => Trade::worth($rightsLots, $rightsPrice), 'before' => $before, 'price' => $new, 'after' => Trade::worth($all, $new),
            'skipped_loss' => $rights === 0 ? 0 : max(0, $before - Trade::worth($lots + $bonusLots, $new)),
        ];
    }
}
