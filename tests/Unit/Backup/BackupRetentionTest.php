<?php

namespace Tests\Unit\Backup;

use App\Services\Backup\BackupRetention;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class BackupRetentionTest extends TestCase
{
    /**
     * Her gün 03:30'da bir yedek, $days gün boyunca (en yenisi $end).
     *
     * @return array<string, CarbonImmutable>
     */
    private function daily(int $days, string $end = '2026-12-05 03:30:00'): array
    {
        $backups = [];
        $at = CarbonImmutable::parse($end, 'UTC');
        for ($i = 0; $i < $days; $i++) {
            $backups['fm-'.$at->format('Ymd-His')] = $at;
            $at = $at->subDay();
        }

        return $backups;
    }

    public function test_keeps_last_days_weeks_and_months(): void
    {
        $backups = $this->daily(400);

        $keep = BackupRetention::keep($backups, daily: 7, weekly: 4, monthly: 6);

        // Son 7 gün (29 Kasım - 5 Aralık).
        foreach (range(0, 6) as $i) {
            $this->assertContains('fm-'.CarbonImmutable::parse('2026-12-05')->subDays($i)->format('Ymd').'-033000', $keep);
        }
        $this->assertNotContains('fm-20261128-033000', $keep, 'Haftanın en yenisi değil, 7 günün dışında.');

        // Haftalar: her ISO haftasının en yeni yedeği (Pazar).
        $this->assertContains('fm-20261122-033000', $keep);
        $this->assertContains('fm-20261115-033000', $keep);
        $this->assertNotContains('fm-20261108-033000', $keep, 'Dördüncü haftadan eski.');

        // Aylar: her ayın son günü, son 6 ay.
        foreach (['20261130', '20261031', '20260930', '20260831', '20260731'] as $day) {
            $this->assertContains("fm-{$day}-033000", $keep);
        }
        $this->assertNotContains('fm-20260630-033000', $keep, 'Altı aydan eski.');

        $this->assertCount(count(array_unique($keep)), $keep);
        $this->assertLessThanOrEqual(7 + 4 + 6, count($keep));
    }

    public function test_result_is_newest_first(): void
    {
        $keep = BackupRetention::keep($this->daily(30), 3, 0, 0);

        $this->assertSame(['fm-20261205-033000', 'fm-20261204-033000', 'fm-20261203-033000'], $keep);
    }

    public function test_several_backups_on_the_same_day_count_once(): void
    {
        $backups = [
            'fm-20261205-120000' => CarbonImmutable::parse('2026-12-05 12:00', 'UTC'),
            'fm-20261205-033000' => CarbonImmutable::parse('2026-12-05 03:30', 'UTC'),
            'fm-20261204-033000' => CarbonImmutable::parse('2026-12-04 03:30', 'UTC'),
        ];

        $this->assertSame(['fm-20261205-120000', 'fm-20261204-033000'], BackupRetention::keep($backups, 2, 0, 0));
    }

    public function test_gaps_do_not_delete_old_backups(): void
    {
        // Sunucu 20 gün kapalı kaldı: "son 3 gün" yedeği olan son 3 ayrı gündür.
        $backups = $this->daily(3, '2026-12-05 03:30:00') + $this->daily(3, '2026-11-12 03:30:00');

        $keep = BackupRetention::keep($backups, 5, 0, 0);

        $this->assertCount(5, $keep);
        $this->assertContains('fm-20261111-033000', $keep);
    }

    public function test_newest_is_always_kept(): void
    {
        $this->assertSame(['fm-20261205-033000'], BackupRetention::keep($this->daily(5), 0, 0, 0));
        $this->assertSame([], BackupRetention::keep([], 7, 4, 6));
    }
}
