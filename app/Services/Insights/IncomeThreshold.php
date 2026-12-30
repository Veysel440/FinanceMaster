<?php

namespace App\Services\Insights;

/**
 * Gelir eşiği: dönem başındaki gelirin, kişisel enflasyon kadar artmış hâli.
 * Son aylardaki gelir bu eşiğin altındaysa alım gücü kaybedilmiştir.
 *
 * Taban = ilk 3 ayın ortalama geliri; güncel = son 3 ayın ortalaması (ikisi
 * de tam sayı kuruş, aşağı yuvarlanır). Enflasyon oranı yüzde olarak gelir,
 * baz puana (yüzde × 100) çevrilir ve para hesabı yalnızca tam sayıyla
 * yapılır: eşik = taban × (10000 + bp) / 10000, yarım yukarı yuvarlanır.
 * Altı aydan az veri ya da iki uçtan birinde gelir yoksa hesap yapılmaz.
 */
final class IncomeThreshold
{
    public const EDGE_MONTHS = 3;

    /**
     * @param  array<string, mixed>  $profile  InflationCalculator::profile sonucu.
     * @return array{base: int, needed: int, current: int, gap: int}|null
     */
    public static function of(array $profile): ?array
    {
        return $profile['status'] === 'ok' && isset($profile['purchasing']['months'])
            ? self::compute($profile['purchasing']['months'], (float) $profile['personal']['change'])
            : null;
    }

    /**
     * @param  list<array{income_minor: int}>  $months  Eskiden yeniye aylık gelir.
     * @param  float  $changePercent  Dönem boyunca kişisel fiyat artışı (yüzde).
     * @return array{base: int, needed: int, current: int, gap: int}|null gap > 0: eşiğin üstünde.
     */
    public static function compute(array $months, float $changePercent): ?array
    {
        if (count($months) < 2 * self::EDGE_MONTHS) {
            return null;
        }
        $incomes = array_map(fn ($m) => (int) $m['income_minor'], $months);
        $base = intdiv(array_sum(array_slice($incomes, 0, self::EDGE_MONTHS)), self::EDGE_MONTHS);
        $current = intdiv(array_sum(array_slice($incomes, -self::EDGE_MONTHS)), self::EDGE_MONTHS);
        if ($base <= 0 || $current <= 0) {
            return null;
        }

        $bp = (int) round($changePercent * 100);
        $needed = intdiv($base * (10000 + $bp) + 5000, 10000);

        return ['base' => $base, 'needed' => $needed, 'current' => $current, 'gap' => $current - $needed];
    }
}
