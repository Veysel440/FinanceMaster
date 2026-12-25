<?php

namespace App\View;

use App\Domain\Money\IntegerMath;

/**
 * Grafiklerin ortak ölçeği: sıfırı hep içerir, kılavuz çizgileri okunaklı
 * aralıklara (1, 2, 5 × 10ⁿ) oturur. Bütün konumlar 1000 × 1000 birimlik
 * alanda tam sayıdır; y yukarıdan aşağı büyür.
 */
final class ChartScale
{
    public const SIZE = 1000;

    private const STEPS = 4;

    /** Sıfır olmayan en küçük parça da görünsün. */
    private const MIN_BAR = 10;

    /** @param  non-empty-list<int>  $ticks  Küçükten büyüğe kılavuz değerleri. */
    private function __construct(public readonly array $ticks) {}

    public static function of(int ...$values): self
    {
        $low = min([0, ...$values]);
        $high = max([0, ...$values]);
        $step = self::step(max(1, $high - $low));
        $first = -intdiv(-$low + $step - 1, $step);
        $last = max($first + 1, intdiv($high + $step - 1, $step));

        return new self(array_map(fn (int $i) => $i * $step, range($first, $last)));
    }

    public function y(int $value): int
    {
        $min = $this->ticks[0];

        return self::SIZE - IntegerMath::mulDiv($value - $min, self::SIZE, $this->ticks[count($this->ticks) - 1] - $min);
    }

    /** Eşit aralıklı noktaların yatay yeri: ilki solda, sonuncusu sağda. */
    public static function x(int $i, int $count): int
    {
        return intdiv($i * self::SIZE, max(1, $count - 1));
    }

    /** Sütunun orta noktası. */
    public static function center(int $i, int $count): int
    {
        return intdiv((2 * $i + 1) * self::SIZE, 2 * $count);
    }

    /**
     * SVG çizgisi: "x,y x,y …".
     *
     * @param  list<int>  $values
     */
    public function line(array $values): string
    {
        return implode(' ', array_map(fn (int $i, int $v) => self::x($i, count($values)).','.$this->y($v), array_keys($values), $values));
    }

    /**
     * Üst üste sütun parçaları: artılar sıfırdan yukarı, eksiler aşağı dizilir.
     *
     * @param  list<array{int, string}>  $parts  Değer ve renk sınıfı.
     * @return list<array{bottom: int, height: int, up: bool, outer: bool, color: string}>
     */
    public function stack(array $parts): array
    {
        $ends = [1 => 0, -1 => 0];
        $bars = [];
        foreach ($parts as [$value, $color]) {
            $side = $value <=> 0;
            if ($side === 0) {
                continue;
            }
            $from = $this->y($ends[$side]);
            $ends[$side] += $value;
            $to = $this->y($ends[$side]);
            $height = max(self::MIN_BAR, abs($from - $to));
            $bottom = min(self::SIZE - $height, max(0, self::SIZE - max($from, $to)));
            // Yuvarlak uç yalnızca dizinin en dışındaki parçadadır.
            foreach ($bars as &$bar) {
                $bar['outer'] = $bar['outer'] && $bar['up'] !== ($side > 0);
            }
            unset($bar);
            $bars[] = ['bottom' => $bottom, 'height' => $height, 'up' => $side > 0, 'outer' => true, 'color' => $color];
        }

        return $bars;
    }

    /**
     * Yatay eksende yazılacak noktalar: en çok $most tane, uçlar dahil.
     *
     * @return list<int>
     */
    public static function marks(int $count, int $most): array
    {
        $parts = max(1, min($most, $count) - 1);

        return array_values(array_unique(array_map(fn (int $k) => intdiv($k * ($count - 1), $parts), range(0, $parts))));
    }

    /** Aralığı en çok STEPS parçaya bölen en küçük okunaklı adım. */
    private static function step(int $span): int
    {
        for ($unit = 1; ; $unit *= 10) {
            foreach ([1, 2, 5] as $digit) {
                if ($digit * $unit * self::STEPS >= $span) {
                    return $digit * $unit;
                }
            }
        }
    }
}
