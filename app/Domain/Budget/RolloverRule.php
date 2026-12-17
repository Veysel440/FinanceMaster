<?php

namespace App\Domain\Budget;

use InvalidArgumentException;

/**
 * Bir kategorinin devir kuralı ve hesabı (ADR 0041). Yan etkisizdir; tutarlar
 * tam sayı kuruştur.
 */
final readonly class RolloverRule
{
    /**
     * @param  string  $starts  "Y-m": kalanı ilk kez devredilecek dönem.
     * @param  int|null  $cap  Bir dönemden ötekine geçebilecek en çok artan; aşımı sınırlamaz.
     */
    public function __construct(public RolloverMode $mode, public string $starts, public ?int $cap = null)
    {
        if ($cap !== null && $cap <= 0) {
            throw new InvalidArgumentException('Devir üst sınırı pozitif olmalı.');
        }
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $starts) !== 1) {
            throw new InvalidArgumentException('Devir başlangıcı "Y-m" olmalı.');
        }
    }

    /** Dönem kapanırken sonrakine geçen tutar. */
    public function next(int $left): int
    {
        if ($left < 0) {
            return $this->mode === RolloverMode::Both ? $left : 0;
        }

        return $this->cap === null ? $left : min($left, $this->cap);
    }

    /**
     * Dönemleri sırayla yürütür. Bütçesi olmayan dönem zinciri keser: sonraki
     * dönem sıfırdan başlar.
     *
     * @param  array<string, array{limit: int, spent: int}>  $months  "Y-m" => bütçe ve harcama; sırası önemsiz.
     * @return array<string, array{limit: int, carried: int, spent: int, next: int}> Artan sırada, başlangıçtan önceki dönemler olmadan.
     */
    public function walk(array $months): array
    {
        ksort($months);
        $steps = [];
        $expected = null;
        $carried = 0;
        foreach ($months as $month => $m) {
            if ($month < $this->starts) {
                continue;
            }
            if ($month !== $expected) {
                $carried = 0;
            }
            $next = $this->next($m['limit'] + $carried - $m['spent']);
            $steps[$month] = ['limit' => $m['limit'], 'carried' => $carried, 'spent' => $m['spent'], 'next' => $next];
            $carried = $next;
            $expected = self::after($month);
        }

        return $steps;
    }

    /** Sonraki ay ("Y-m"). */
    public static function after(string $month): string
    {
        [$year, $m] = array_map(intval(...), explode('-', $month));

        return $m === 12 ? sprintf('%04d-01', $year + 1) : sprintf('%04d-%02d', $year, $m + 1);
    }
}
