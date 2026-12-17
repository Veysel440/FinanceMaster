<?php

namespace Tests\Unit;

use App\Domain\Money\CurrencyConverter;
use App\Services\NetWorth\NetWorthTimeline;
use App\Services\NetWorth\Position;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Net varlık çizgisi ve değişimin nedenleri; kur çevirisi. */
class NetWorthTimelineTest extends TestCase
{
    public function test_converter_is_exact_and_rounds_half_away_from_zero(): void
    {
        $c = new CurrencyConverter(['USD' => 513144, 'EUR' => 549301]);

        $this->assertSame(5131440, $c->convert(100000, 'USD', 'TRY'));
        $this->assertSame(51, $c->convert(1, 'USD', 'TRY'));
        $this->assertSame(-51, $c->convert(-1, 'USD', 'TRY'));
        $this->assertSame(100000, $c->convert(5131440, 'TRY', 'USD'));
        $this->assertSame(107046, $c->convert(100000, 'EUR', 'USD'));
        $this->assertSame(7, $c->convert(7, 'EUR', 'EUR'));
        // 0,5 kuruş yukarı: 1 cent × 0,5.
        $this->assertSame([1, -1], [(new CurrencyConverter(['USD' => 5000]))->convert(1, 'USD', 'TRY'), (new CurrencyConverter(['USD' => 5000]))->convert(-1, 'USD', 'TRY')]);
    }

    public function test_converter_returns_null_for_unknown_rates_and_never_overflows(): void
    {
        $c = new CurrencyConverter(['USD' => 513144, 'EUR' => 0]);
        $this->assertNull($c->convert(1, 'EUR', 'TRY'));
        $this->assertNull($c->convert(1, 'TRY', 'GBP'));
        $this->assertSame(1_000_000_000_000_000, $c->convert(1_000_000_000_000_000, 'GBP', 'GBP'));
        $this->assertSame(51_314_400_000_000_000, $c->convert(1_000_000_000_000_000, 'USD', 'TRY'));
    }

    public function test_each_reason_gets_its_own_change(): void
    {
        $flat = new CurrencyConverter([]);
        $r = NetWorthTimeline::build([
            // 1.000 açılış, 200 tasarruf.
            new Position(Position::ACCOUNT, 'TRY', [100000, 120000], [1 => 20000]),
            // Yeni hesap: 500 açılış, −50 harcama.
            new Position(Position::ACCOUNT, 'TRY', [null, 45000], [1 => -5000]),
            new Position(Position::ITEM, 'TRY', [1000000, 1100000]),
            new Position(Position::ITEM, 'TRY', [-300000, null]),
            new Position(Position::INSTALLMENTS, 'TRY', [null, -60000]),
        ], [$flat, $flat], 'TRY');

        $this->assertSame(['assets' => 1100000, 'debts' => 300000, 'net' => 800000, 'empty' => false], $r['points'][0]);
        $this->assertSame(['assets' => 1265000, 'debts' => 60000, 'net' => 1205000, 'empty' => false], $r['points'][1]);
        $this->assertSame(['savings' => 15000, 'installments' => -60000, 'valuation' => 100000, 'market' => 0, 'fx' => 0, 'scope' => 50000 + 300000], $r['changes'][1]);
    }

    public function test_exchange_difference_is_the_old_balance_times_the_rate_change(): void
    {
        $r = NetWorthTimeline::build(
            [new Position(Position::ACCOUNT, 'USD', [100000, 150000], [1 => 50000])],
            [new CurrencyConverter(['USD' => 400000]), new CurrencyConverter(['USD' => 500000])], 'TRY',
        );
        // 1.000 $ × 10 TL fark; 500 $ birikim yeni kurla.
        $this->assertSame([1000000, 2500000], [$r['changes'][1]['fx'], $r['changes'][1]['savings']]);
    }

    public function test_currency_without_a_rate_is_left_out_and_reported(): void
    {
        $r = NetWorthTimeline::build(
            [new Position(Position::ACCOUNT, 'TRY', [100, 100]), new Position(Position::ACCOUNT, 'USD', [100, 100])],
            [new CurrencyConverter([]), new CurrencyConverter([])], 'TRY',
        );
        $this->assertSame([['USD'], 100], [$r['missing'], $r['points'][1]['net']]);
    }

    public function test_reasons_always_add_up_to_the_change(): void
    {
        foreach (range(1, 200) as $seed) {
            $rng = new Randomizer(new Mt19937($seed));
            $n = $rng->getInt(2, 6);
            $positions = [];
            for ($i = 0; $i < 8; $i++) {
                $source = [Position::ACCOUNT, Position::ITEM, Position::INSTALLMENTS][$rng->getInt(0, 2)];
                $balances = array_map(fn () => $rng->getInt(0, 3) === 0 ? null : $rng->getInt(-900000, 900000), range(1, $n));
                $flows = $source === Position::ACCOUNT ? array_map(fn () => $rng->getInt(-90000, 90000), range(0, $n - 1)) : [];
                $positions[] = new Position($source, ['TRY', 'USD', 'EUR'][$rng->getInt(0, 2)], $balances, $flows);
            }
            $converters = array_map(fn () => new CurrencyConverter(['USD' => $rng->getInt(300000, 600000), 'EUR' => $rng->getInt(300000, 600000)]), range(1, $n));
            foreach (['TRY', 'USD'] as $target) {
                $r = NetWorthTimeline::build($positions, $converters, $target);
                foreach ($r['changes'] as $k => $change) {
                    $this->assertSame($r['points'][$k]['net'] - $r['points'][$k - 1]['net'], array_sum($change));
                }
            }
            // Yalnızca hedef birimde kalem varsa kur farkı yoktur.
            $same = NetWorthTimeline::build(array_values(array_filter($positions, fn ($p) => $p->currency === 'TRY')), $converters, 'TRY');
            $this->assertSame([0], array_values(array_unique(array_column($same['changes'], 'fx'))));
        }
    }
}
