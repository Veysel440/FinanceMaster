<?php

namespace App\View;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Bildirimleri güne göre öbekler: bugün, dün, bu hafta (Pazartesi'den
 * başlayarak, bugün ve dün hariç), daha eski. Liste en yeniden eskiye
 * sıralı gelir; öbek sırası korunur, boş öbek dönmez. Tarihler uygulama
 * saat diliminde kıyaslanır (gece yarısına yakın kayıt doğru güne düşer).
 */
final class NotificationGroups
{
    public const ORDER = ['today', 'yesterday', 'thisWeek', 'older'];

    /**
     * @template T of object
     *
     * @param  iterable<T>  $items  created_at alanı olan kayıtlar.
     * @return array<string, list<T>>
     */
    public static function group(iterable $items, CarbonImmutable $today): array
    {
        $today = $today->startOfDay();
        $yesterday = $today->subDay();
        $weekStart = $today->startOfWeek(CarbonInterface::MONDAY);

        $groups = array_fill_keys(self::ORDER, []);
        foreach ($items as $item) {
            $day = CarbonImmutable::parse($item->created_at)->setTimezone($today->getTimezone())->startOfDay();
            $key = match (true) {
                $day->greaterThanOrEqualTo($today) => 'today',
                $day->equalTo($yesterday) => 'yesterday',
                $day->greaterThanOrEqualTo($weekStart) => 'thisWeek',
                default => 'older',
            };
            $groups[$key][] = $item;
        }

        return array_filter($groups, fn ($g) => $g !== []);
    }
}
