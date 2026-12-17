<?php

namespace App\Domain\Card;

/**
 * Taksitli fiyatın peşin fiyata göre taşıdığı aylık bileşik oran.
 *
 * Peşin alışveriş de aynı ekstrede ödenirdi; bu yüzden 1. taksit bugünkü
 * değeriyle, k. taksit k−1 ay iskonto edilerek sayılır:
 *
 *   peşin = Σ taksit(k) / (1 + i)^(k−1)
 *
 * Sağ taraf i büyüdükçe azalır; i, on binde bir adımlarla ikiye bölerek
 * bulunur. Hesap bcmath iledir, kayan nokta kullanılmaz.
 */
final class ImpliedRate
{
    /** Aranan en büyük oran: ayda %100. */
    public const MAX_BASIS_POINTS = 10_000;

    private const SCALE = 16;

    /** @return int|null On binde bir (425 = %4,25). Taksit daha pahalı değilse 0; oran ayda %100'ü aşıyorsa null. */
    public static function monthlyBasisPoints(int $cash, InstallmentSchedule $schedule): ?int
    {
        if ($schedule->total->minor <= $cash) {
            return 0;
        }
        $over = fn (int $points): string => bcsub(self::presentValue($schedule, $points), (string) $cash, self::SCALE);
        if (bccomp($over(self::MAX_BASIS_POINTS), '0', self::SCALE) > 0) {
            return null;
        }

        // low'da bugünkü değer peşinden büyük, high'da küçük ya da eşit.
        $low = 0;
        $high = self::MAX_BASIS_POINTS;
        while ($high - $low > 1) {
            $mid = intdiv($low + $high, 2);
            if (bccomp($over($mid), '0', self::SCALE) > 0) {
                $low = $mid;
            } else {
                $high = $mid;
            }
        }

        // İki komşu adımdan gerçeğe yakın olanı.
        return bccomp($over($low), bcmul($over($high), '-1', self::SCALE), self::SCALE) < 0 ? $low : $high;
    }

    private static function presentValue(InstallmentSchedule $schedule, int $points): string
    {
        $growth = bcadd('1', bcdiv((string) $points, '10000', self::SCALE), self::SCALE);
        $value = '0';
        for ($n = $schedule->count; $n >= 1; $n--) {
            $value = bcadd((string) $schedule->amount($n)->minor, bcdiv($value, $growth, self::SCALE), self::SCALE);
        }

        return $value;
    }
}
