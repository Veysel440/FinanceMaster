<?php

namespace Tests\Unit;

use App\Services\Reconciliation\DiscrepancyFinder;
use App\Services\Reconciliation\Movement;
use App\Services\Reconciliation\Suggestion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Farkı açıklayan hareketlerin aranması (ADR 0037). */
class DiscrepancyFinderTest extends TestCase
{
    /**
     * @param  array<string, array{int, string}>  $rows  anahtar => [tutar, gün]; yeniden eskiye
     * @return list<Movement>
     */
    private function movements(array $rows): array
    {
        return array_map(fn (string $key) => new Movement($key, $rows[$key][0], $rows[$key][1]), array_keys($rows));
    }

    /**
     * @param  list<Suggestion>  $found
     * @return list<string>
     */
    private function brief(array $found): array
    {
        return array_map(fn (Suggestion $s) => $s->kind.':'.implode(',', array_map(fn (Movement $m) => $m->key, $s->movements))
            .($s->detail === null ? '' : '='.$s->detail), $found);
    }

    public function test_no_gap_or_no_movements_gives_nothing(): void
    {
        $this->assertSame([], DiscrepancyFinder::find(0, $this->movements(['t1' => [-500, '2026-12-01']])));
        $this->assertSame([], DiscrepancyFinder::find(100, []));
    }

    public function test_missing_record_is_not_explained_by_force(): void
    {
        $this->assertSame([], DiscrepancyFinder::find(777, $this->movements(['t2' => [-500, '2026-12-02'], 't1' => [100000, '2026-12-01']])));
    }

    /** @return iterable<string, array{int, array<string, array{int, string}>, string}> */
    public static function cases(): iterable
    {
        $noise = ['t2' => [-1234, '2026-11-20'], 't1' => [880000, '2026-11-01']];
        yield 'bankaya yansımamış gider' => [-4590, ['t9' => [-4590, '2026-12-10'], ...$noise], 'pending:t9'];
        yield 'bankaya yansımamış gelen transfer' => [30000, ['r4' => [30000, '2026-12-10'], ...$noise], 'pending:r4'];
        yield 'iki hareket' => [-7100, ['t9' => [-5000, '2026-12-10'], 't8' => [-900, '2026-12-05'], 't7' => [-2100, '2026-12-03'], ...$noise], 'pending:t9,t7'];
        yield 'üç hareket' => [-8101, ['t9' => [-5000, '2026-12-10'], 't8' => [-901, '2026-12-05'], 't6' => [-17, '2026-12-04'], 't7' => [-2200, '2026-12-03'], ...$noise], 'pending:t9,t8,t7'];
        yield 'son günler' => [-600, ['t9' => [-100, '2026-12-10'], 't8' => [-200, '2026-12-10'], 't7' => [-300, '2026-12-09'], ...$noise], 'later:t9,t8,t7=2026-11-20'];
        yield 'iki kez yazılmış' => [-4590, ['t9' => [-4590, '2026-12-10'], 't8' => [-4590, '2026-12-08'], ...$noise], 'duplicate:t9,t8'];
        yield 'gelir yerine gider' => [-5000, ['t9' => [-2500, '2026-12-10'], ...$noise], 'sign:t9'];
        yield 'komşu rakamlar' => [-900, ['t9' => [-5400, '2026-12-10'], ...$noise], 'digits:t9=4500'];
        yield 'virgül bir basamak sağda' => [-41310, ['t9' => [-45900, '2026-12-10'], ...$noise], 'digits:t9=4590'];
        yield 'virgül iki basamak solda' => [454410, ['t9' => [-4590, '2026-12-10'], ...$noise], 'digits:t9=459000'];
    }

    /** @param  array<string, array{int, string}>  $rows */
    #[DataProvider('cases')]
    public function test_each_kind_is_found(int $gap, array $rows, string $expected): void
    {
        $this->assertContains($expected, $this->brief(DiscrepancyFinder::find($gap, $this->movements($rows))));
    }

    public function test_twins_far_apart_are_not_duplicates(): void
    {
        // Aylık kira iki kez yazılmış değildir.
        $found = $this->brief(DiscrepancyFinder::find(-900000, $this->movements(['t2' => [-900000, '2026-12-01'], 't1' => [-900000, '2026-11-01']])));
        $this->assertSame(['pending:t2'], $found);
    }

    public function test_a_day_is_not_split(): void
    {
        // t9 + t8 tutar ama t7 de t8 ile aynı gün: "sonrasındaki" değil, ikili önerilir.
        $found = $this->brief(DiscrepancyFinder::find(-300, $this->movements([
            't9' => [-100, '2026-12-10'], 't8' => [-200, '2026-12-09'], 't7' => [-999, '2026-12-09'], 't1' => [5, '2026-11-01'],
        ])));
        $this->assertSame(['pending:t9,t8'], $found);
    }

    public function test_items_left_pending_last_time_come_first_and_are_not_repeated(): void
    {
        $rows = $this->movements(['t9' => [-100, '2026-12-10'], 't8' => [-200, '2026-12-09'], 't1' => [50, '2026-11-01']]);
        $this->assertSame(['still_pending:t9,t8'], $this->brief(DiscrepancyFinder::find(-300, $rows, ['t8', 't9', 't404'])));
        $this->assertNotContains('still_pending:t8', $this->brief(DiscrepancyFinder::find(-300, $rows, ['t8'])));
    }

    public function test_digit_rule_ignores_other_multiples_of_nine(): void
    {
        // 5400 → 5391: fark 9'a bölünür ama komşu rakamlar yer değiştirmemiş.
        $this->assertSame([], DiscrepancyFinder::find(-9, $this->movements(['t1' => [-5400, '2026-12-10']])));
        // Doğru tutar sıfır çıkamaz.
        $this->assertSame(['pending:t1'], $this->brief(DiscrepancyFinder::find(-54, $this->movements(['t1' => [-54, '2026-12-10']]))));
    }

    public function test_digit_guesses_do_not_hide_the_unposted_item(): void
    {
        $rows = [];
        foreach ([5400, 6500, 7600, 8700, 9800] as $i => $minor) {
            $rows['t'.(90 - $i)] = [-$minor, '2026-12-'.(20 - $i)];
        }
        $found = $this->brief(DiscrepancyFinder::find(-900, $this->movements([...$rows, 't2' => [-900, '2026-11-02'], 't1' => [1, '2026-11-01']])));
        $this->assertSame('pending:t2', $found[0]);
        $this->assertCount(DiscrepancyFinder::MAX_SUGGESTIONS, $found);
    }

    /** Rastgele defterlerde bağımsız kaba arama ile karşılaştırma. */
    public function test_matches_brute_force(): void
    {
        mt_srand(20261216);
        $explained = 0;
        for ($round = 0; $round < 4000; $round++) {
            $n = mt_rand(1, 10);
            $rows = [];
            $day = 28;
            for ($i = $n; $i > 0; $i--) {
                $day = max(1, $day - mt_rand(0, 3));
                $rows['t'.$i] = [mt_rand(1, 60) * (mt_rand(0, 3) === 0 ? 1 : -1), sprintf('2026-11-%02d', $day)];
            }
            $movements = $this->movements($rows);
            $gap = mt_rand(-150, 150) ?: 1;
            $found = DiscrepancyFinder::find($gap, $movements);

            $this->assertLessThanOrEqual(DiscrepancyFinder::MAX_SUGGESTIONS, count($found));
            foreach ($found as $s) {
                // Her öneri farkı kuruşu kuruşuna kapatır.
                $first = $s->movements[0]->minor;
                $closed = match ($s->kind) {
                    'pending', 'later' => array_sum(array_map(fn (Movement $m) => $m->minor, $s->movements)),
                    'duplicate' => $first,
                    'sign' => 2 * $first,
                    'digits' => $first - ($first < 0 ? -1 : 1) * (int) $s->detail,
                    default => null,
                };
                $this->assertSame($gap, $closed, $s->kind);
            }

            // Üçe kadar hareketlik bir açıklama varsa mutlaka bulunur ve en küçüğüdür.
            $size = null;
            for ($mask = 1; $mask < 1 << $n; $mask++) {
                $sum = $count = 0;
                foreach ($movements as $i => $m) {
                    if (($mask >> $i & 1) === 1) {
                        $sum += $m->minor;
                        $count++;
                    }
                }
                if ($count <= 3 && $sum === $gap) {
                    $size = min($size ?? 9, $count);
                }
            }
            $kinds = array_map(fn (Suggestion $s) => $s->kind, $found);
            $pending = array_search('pending', $kinds, true);
            if ($pending !== false) {
                $explained++;
                $this->assertCount((int) $size, $found[$pending]->movements);
            } elseif (count($found) < DiscrepancyFinder::MAX_SUGGESTIONS && ! in_array('later', $kinds, true)) {
                $this->assertNull($size);
            }
        }
        $this->assertGreaterThan(300, $explained);
    }

    public function test_worst_case_is_bounded(): void
    {
        $rows = [];
        for ($i = 300; $i > 0; $i--) {
            $rows['t'.$i] = [-(100000 + $i * $i * 7), '2026-'.sprintf('%02d-%02d', intdiv($i, 28) + 1, $i % 28 + 1)];
        }
        $movements = $this->movements($rows);
        $start = hrtime(true);
        DiscrepancyFinder::find(1, $movements);
        $this->assertLessThan(250, (hrtime(true) - $start) / 1e6);
    }
}
