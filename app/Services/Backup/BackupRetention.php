<?php

namespace App\Services\Backup;

use Carbon\CarbonInterface;

/**
 * Hangi yedeklerin tutulacağına karar verir (dede-baba-oğul düzeni):
 * yedeği olan son N günün, son N haftanın (ISO) ve son N ayın her birinin
 * en yeni yedeği tutulur. En yeni yedek, ayarlar ne olursa olsun tutulur.
 *
 * "Son N gün", yedeği olan son N ayrı gündür: sunucu birkaç gün kapalı
 * kalırsa eski yedekler o yüzden silinmez.
 */
class BackupRetention
{
    /**
     * @param  array<string, CarbonInterface>  $backups  ad => oluşturulma anı
     * @return list<string> Tutulacak yedeklerin adları (yeniden eskiye).
     */
    public static function keep(array $backups, int $daily, int $weekly, int $monthly): array
    {
        uasort($backups, fn (CarbonInterface $a, CarbonInterface $b) => $b <=> $a);

        $keep = [];
        foreach (['Y-m-d' => $daily, 'o-W' => $weekly, 'Y-m' => $monthly] as $format => $limit) {
            $periods = [];
            foreach ($backups as $name => $createdAt) {
                $period = $createdAt->format($format);
                if (isset($periods[$period])) {
                    continue;
                }
                if (count($periods) >= $limit) {
                    break;
                }
                $periods[$period] = true;
                $keep[$name] = true;
            }
        }

        if ($backups !== []) {
            $keep[array_key_first($backups)] = true;
        }

        return array_values(array_filter(array_keys($backups), fn (string $name) => isset($keep[$name])));
    }
}
