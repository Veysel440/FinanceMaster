<?php

namespace Tests\Unit;

use App\View\ChartScale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Grafiklerin ortak ölçeği (ADR 0079): okunaklı kılavuzlar, çerçeveden taşmayan işaretler. */
class ChartScaleTest extends TestCase
{
    /** @return array<string, array{list<int>, list<int>}> */
    public static function ticks(): array
    {
        return [
            'boş' => [[], [0, 1]],
            'hepsi sıfır' => [[0, 0], [0, 1]],
            'yalnız artı' => [[78_280_00], [0, 20_000_00, 40_000_00, 60_000_00, 80_000_00]],
            'yalnız eksi' => [[-300], [-300, -200, -100, 0]],
            'iki yön' => [[1_100_000_00, -361_677_28], [-500_000_00, 0, 500_000_00, 1_000_000_00, 1_500_000_00]],
        ];
    }

    /**
     * @param  list<int>  $values
     * @param  list<int>  $expected
     */
    #[DataProvider('ticks')]
    public function test_ticks_are_round_and_always_include_zero(array $values, array $expected): void
    {
        $this->assertSame($expected, ChartScale::of(...$values)->ticks);
    }

    public function test_every_value_stays_inside_the_frame_even_at_the_limits(): void
    {
        $max = PHP_INT_MAX >> 12;
        foreach ([[1], [-1], [3, -7, 11], [$max, -$max], [$max, 1]] as $values) {
            $scale = ChartScale::of(...$values);
            $this->assertLessThanOrEqual(6, count($scale->ticks));
            foreach ([...$values, 0] as $value) {
                $this->assertGreaterThanOrEqual(0, $scale->y($value));
                $this->assertLessThanOrEqual(ChartScale::SIZE, $scale->y($value));
            }
        }
    }

    public function test_line_runs_from_edge_to_edge(): void
    {
        $this->assertSame('0,1000 500,500 1000,0', ChartScale::of(400)->line([0, 200, 400]));
        // Tek nokta solda durur, sıfıra bölme olmaz.
        $this->assertSame('0,0', ChartScale::of(400)->line([400]));
        $this->assertSame([166, 500, 833], array_map(fn (int $i) => ChartScale::center($i, 3), [0, 1, 2]));
    }

    public function test_stack_keeps_small_parts_visible_and_fits(): void
    {
        $scale = ChartScale::of(1_000_001);
        [$current, $added] = $scale->stack([[1_000_000, 'a'], [1, 'b']]);
        $this->assertSame(10, $added['height']);
        $this->assertLessThanOrEqual(ChartScale::SIZE, $added['bottom'] + $added['height']);
        // Yuvarlak uç yalnızca en dıştaki parçada.
        $this->assertSame([false, true], [$current['outer'], $added['outer']]);

        // Tam tepeye değen sütunun üstündeki küçük parça da çerçevede kalır.
        foreach (ChartScale::of(2_000_000)->stack([[2_000_000, 'a'], [1, 'b']]) as $bar) {
            $this->assertLessThanOrEqual(ChartScale::SIZE, $bar['bottom'] + $bar['height']);
        }
        $this->assertSame([], $scale->stack([[0, 'a'], [0, 'b']]));
    }

    public function test_negative_parts_hang_from_zero(): void
    {
        $scale = ChartScale::of(300, -100);
        [$asset, $debt] = $scale->stack([[300, 'a'], [-100, 'b']]);

        $zero = ChartScale::SIZE - $scale->y(0);
        $this->assertSame([$zero, true, true], [$asset['bottom'], $asset['up'], $asset['outer']]);
        $this->assertSame([$zero, false, true], [$debt['bottom'] + $debt['height'], $debt['up'], $debt['outer']]);
        $this->assertGreaterThanOrEqual(0, $debt['bottom']);
    }

    public function test_marks_keep_both_ends_and_never_repeat(): void
    {
        $this->assertSame([0, 10, 20, 30], ChartScale::marks(31, 4));
        $this->assertSame([0, 1, 2], ChartScale::marks(3, 5));
        $this->assertSame([0], ChartScale::marks(1, 4));
        $this->assertCount(120, ChartScale::marks(731, 120));
    }
}
