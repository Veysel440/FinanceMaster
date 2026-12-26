<?php

namespace App\Domain\Stocks;

use App\Domain\Money\IntegerMath;
use App\Domain\Portfolio\Trade;

/** Alıştan önce "ne kaybederim" hesabı ve kaldıracın etkisi (ADR 0080). Kaydetmez, öneri vermez. */
final class TradeRisk
{
    /** Kaldıraç tablosunda hissenin değişimi, yüzde. */
    public const CHANGES = [-30, -20, -10, 10, 20, 30];

    /**
     * Fiyatlar TL'nin, adet lotun on binde biri; zarar durdur < alış < hedef.
     *
     * "_points" alış fiyatına oranıdır, binde bir. "reward" göze alınan her 1 TL'ye karşı kazançtır, on binde bir.
     *
     * @return array{cost: int, loss: int, loss_points: int, gain: int|null, gain_points: int|null, reward: int|null}
     */
    public static function plan(int $entry, int $stop, ?int $target, int $quantity): array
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
     * Kendi parası ve krediyle alınan hisse. Faiz ve komisyon sayılmaz.
     *
     * "times" kaç kat olduğudur, on binde bir. "wipeout" kendi parasını bitiren düşüştür, binde bir.
     * "left" kredi kapanınca kalandır; eksiyse borç kalır.
     *
     * @return array{total: int, times: int, wipeout: int, rows: list<array{change: int, value: int, left: int, points: int}>}
     */
    public static function leverage(int $own, int $credit): array
    {
        $total = $own + $credit;

        return [
            'total' => $total,
            'times' => IntegerMath::mulDiv($total, 100, $own) * 100,
            'wipeout' => IntegerMath::mulDiv($own, 1000, $total),
            'rows' => array_map(function (int $change) use ($own, $credit, $total) {
                $sign = $change <=> 0;
                $moved = IntegerMath::mulDiv($total, abs($change), 100);

                return ['change' => $change, 'value' => $total + $sign * $moved, 'left' => $total + $sign * $moved - $credit, 'points' => $sign * IntegerMath::mulDiv($moved, 1000, $own)];
            }, self::CHANGES),
        ];
    }
}
