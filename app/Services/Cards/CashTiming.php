<?php

namespace App\Services\Cards;

use App\Domain\Card\StatementCycle;
use Carbon\CarbonImmutable;

/**
 * Kart harcamasının parası hesaptan ne zaman çıkar? (ADR 0042)
 *
 * Nakit akışı tahmini kart harcamasını yazıldığı gün düşer. Oysa para,
 * harcamanın girdiği ekstrenin son ödeme gününde çıkar. Her kart kalemi için
 * yazıldığı gün ile son ödeme günü arasında tutar çizgiye geri eklenir;
 * son ödeme gününden sonra iki çizgi yeniden aynıdır.
 *
 * Kesim günü bilinmeyen kartta ertelenme yoktur: tahmin temkinli kalır.
 *
 * @phpstan-type Points list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>
 */
final class CashTiming
{
    /** @var array<int, int> Gün → o gün başlayan (artı) ya da biten (eksi) erteleme. */
    private array $changes = [];

    /** @var array<string, int> */
    private array $dueDays = [];

    public function __construct(private CarbonImmutable $today) {}

    /** $postedOn günü karta yazılan tutarın hesaptan çıkacağı gün (0 = bugün). */
    public function dueDay(?StatementCycle $cycle, CarbonImmutable $postedOn): int
    {
        if ($cycle === null) {
            return $this->day($postedOn);
        }

        return $this->dueDays[$cycle->statementDay.'|'.$cycle->paymentDueDays.'|'.$postedOn->toDateString()]
            ??= $this->day($cycle->dueFor($cycle->closingFor($postedOn)));
    }

    /** Tutar (iade ise eksi) $from günü çizgiden düşülmüş, hesaptan $until günü çıkacak. */
    public function defer(int $minor, int $from, int $until): void
    {
        if ($until > $from && $minor !== 0) {
            $this->changes[$from] = ($this->changes[$from] ?? 0) + $minor;
            $this->changes[$until] = ($this->changes[$until] ?? 0) - $minor;
        }
    }

    /**
     * @param  Points  $points
     * @return Points
     */
    public function apply(array $points): array
    {
        return self::shift($points, $this->changes);
    }

    /**
     * Çizgiden ödemeleri düşer.
     *
     * @param  Points  $points
     * @param  list<array{day: int, minor: int}>  $payments
     * @return Points
     */
    public static function pay(array $points, array $payments): array
    {
        $changes = [];
        foreach ($payments as $payment) {
            $changes[$payment['day']] = ($changes[$payment['day']] ?? 0) - $payment['minor'];
        }

        return self::shift($points, $changes);
    }

    /**
     * @param  Points  $points
     * @param  array<int, int>  $changes
     * @return Points
     */
    private static function shift(array $points, array $changes): array
    {
        $sum = 0;
        $out = [];
        foreach ($points as $day => $point) {
            $sum += $changes[$day] ?? 0;
            $out[] = [
                'date' => $point['date'],
                'expected_minor' => $point['expected_minor'] + $sum,
                'low_minor' => $point['low_minor'] + $sum,
                'high_minor' => $point['high_minor'] + $sum,
            ];
        }

        return $out;
    }

    private function day(CarbonImmutable $date): int
    {
        return max(0, (int) $this->today->diffInDays($date, false));
    }
}
