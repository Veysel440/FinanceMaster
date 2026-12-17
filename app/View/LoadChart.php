<?php

namespace App\View;

/** Aylık taksit yükünün üst üste iki renkli çubukları; yükseklikler tam sayı yüzdedir. */
final class LoadChart
{
    /** Bundan çok ay varsa yalnızca bu aralıkla etiket yazılır. */
    private const FULL_LABELS = 12;

    private const LABEL_STEP = 6;

    /**
     * @param  list<array{month: string, current: int, added: int}>  $months
     * @return list<array{month: string, current: int, added: int, current_height: int, added_height: int, label: bool}>
     */
    public static function bars(array $months): array
    {
        $max = max(1, ...array_map(fn (array $m) => $m['current'] + $m['added'], $months));
        // Sıfır olmayan parça en az %2 görünür.
        $height = fn (int $minor): int => $minor === 0 ? 0 : max(2, intdiv($minor * 88, $max));
        $bars = [];
        foreach ($months as $i => $m) {
            $bars[] = [
                ...$m,
                'current_height' => $height($m['current']),
                'added_height' => $height($m['added']),
                'label' => count($months) <= self::FULL_LABELS || $i % self::LABEL_STEP === 0,
            ];
        }

        return $bars;
    }
}
