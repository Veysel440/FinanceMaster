<?php

namespace Tests\Unit;

use App\Models\ScenarioChange;
use App\Services\Planning\Scenarios\ChangeKind;
use App\Services\Planning\Scenarios\ScenarioSimulator;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

/** Senaryo hesabı: elle doğrulanan örnekler ve bağımsız, yavaş bir hesapla karşılaştırma. */
class ScenarioSimulatorTest extends TestCase
{
    private const TODAY = '2026-12-10';

    private int $nextId = 1;

    /** @param  list<array{0: string, 1: int, 2: string, 3: int}>  $items  [tarih, kural, tür, kuruş] */
    private function forecast(int $days, int $start, array $items = [], array $rates = [0, 0, 0]): array
    {
        $today = CarbonImmutable::parse(self::TODAY);
        $points = [];
        for ($d = 0; $d <= $days; $d++) {
            $date = $today->addDays($d)->toDateString();
            $cash = $start;
            foreach ($items as [$on, , $type, $amount]) {
                $cash += $on <= $date ? ($type === 'income' ? $amount : -$amount) : 0;
            }
            $points[] = ['date' => $date, 'expected_minor' => $cash - $rates[1] * $d, 'low_minor' => $cash - $rates[2] * $d, 'high_minor' => $cash - $rates[0] * $d];
        }

        return [
            'daily_variable_minor' => ['low' => $rates[0], 'expected' => $rates[1], 'high' => $rates[2]],
            'points' => $points,
            'items' => array_map(fn ($i) => ['date' => $i[0], 'rule_id' => $i[1], 'type' => $i[2], 'amount_minor' => $i[3]], $items),
        ];
    }

    private function change(string $kind, string $start, ?int $amount = null, ?int $percent = null, ?int $rule = null, ?int $months = null): ScenarioChange
    {
        $c = new ScenarioChange([
            'kind' => $kind, 'starts_on' => $start, 'amount_minor' => $amount, 'percent' => $percent, 'recurring_rule_id' => $rule, 'months' => $months,
        ]);
        $c->id = $this->nextId++;

        return $c;
    }

    private function run_(array $forecast, ScenarioChange ...$changes): array
    {
        return ScenarioSimulator::run($forecast, $changes, CarbonImmutable::parse(self::TODAY));
    }

    public function test_empty_scenario_equals_the_plan(): void
    {
        $f = $this->forecast(90, 500000, [['2026-12-15', 1, 'income', 300000]], [100, 200, 300]);
        $r = $this->run_($f);

        $this->assertSame($f['points'], $r['points']);
        $this->assertSame(0, $r['diff_minor']);
        $this->assertSame([], $r['effects']);
    }

    public function test_one_off_expense_lowers_the_balance_from_its_day(): void
    {
        $r = $this->run_($this->forecast(30, 100000), $this->change('once_out', '2026-12-20', 30000));

        $this->assertSame(100000, $r['points'][9]['expected_minor']);
        $this->assertSame(70000, $r['points'][10]['expected_minor']);
        $this->assertSame(-30000, $r['diff_minor']);
    }

    public function test_monthly_change_runs_for_its_months_and_clamps_month_ends(): void
    {
        // 31 Aralık, 31 Ocak, 28 Şubat; dördüncü ödeme yok.
        $r = $this->run_($this->forecast(120, 1000000), $this->change('monthly_out', '2026-12-31', 1000, months: 3));

        $this->assertSame(-3000, $r['diff_minor']);
        $by = array_column($r['points'], 'expected_minor', 'date');
        $this->assertSame([1000000, 999000, 998000, 998000, 997000], [$by['2026-12-30'], $by['2026-12-31'], $by['2027-01-31'], $by['2027-02-27'], $by['2027-02-28']]);
    }

    public function test_stopping_the_salary_shows_when_the_money_runs_out(): void
    {
        // Aylık 60.000 gelir, 40.000 gider; hesapta 100.000.
        $items = [];
        foreach (['2027-01', '2027-02', '2027-03', '2027-04'] as $m) {
            $items[] = [$m.'-01', 1, 'income', 6000000];
            $items[] = [$m.'-02', 2, 'expense', 4000000];
        }
        $f = $this->forecast(130, 10000000, $items);
        $r = $this->run_($f, $this->change('rule_stop', '2026-12-10', rule: 1));

        // 100 − 40 − 40 = 20; üçüncü kirada eksi.
        $this->assertSame('2027-03-02', $r['first_negative']);
        $this->assertSame('short', $r['verdict']);
        $this->assertSame(-24000000, $r['diff_minor']);
        $this->assertSame('ok', ScenarioSimulator::outlook($f['points'])['verdict']);

        // Üç ay ara: nisan maaşı yatar.
        $pause = $this->run_($f, $this->change('rule_stop', '2027-01-01', rule: 1, months: 3));
        $this->assertSame(-18000000, $pause['diff_minor']);
    }

    public function test_changes_to_the_same_rule_stack_and_effects_add_up(): void
    {
        $f = $this->forecast(100, 0, [['2027-01-01', 1, 'income', 100000], ['2027-02-01', 1, 'income', 100000], ['2027-03-01', 1, 'income', 100000]]);
        $raise = $this->change('rule_percent', '2027-01-01', percent: 50, rule: 1);
        $again = $this->change('rule_percent', '2027-02-01', percent: 10, rule: 1);
        $stop = $this->change('rule_stop', '2027-03-01', rule: 1);
        $r = $this->run_($f, $stop, $again, $raise);

        // Ocak 1.500, şubat 1.650, mart 0.
        $this->assertSame([50000 * 3, 15000 * 2, -165000], [$r['effects'][$raise->id], $r['effects'][$again->id], $r['effects'][$stop->id]]);
        $this->assertSame(150000 + 165000 - 300000, $r['diff_minor']);
        $this->assertSame($r['diff_minor'], array_sum($r['effects']));
    }

    public function test_new_amount_for_an_expense_rule(): void
    {
        $f = $this->forecast(60, 0, [['2027-01-02', 2, 'expense', 1850000], ['2027-02-02', 2, 'expense', 1850000]]);
        $r = $this->run_($f, $this->change('rule_amount', '2027-02-01', 2500000, rule: 2));

        $this->assertSame(-650000, $r['diff_minor']);
    }

    public function test_spending_change_moves_all_three_lines(): void
    {
        $f = $this->forecast(20, 100000, [], [100, 200, 400]);
        // 5. günden sonra %50 az: 16 gün × yarısı.
        $r = $this->run_($f, $this->change('spending', '2026-12-15', percent: -50));
        $last = $r['points'][20];

        $this->assertSame(100000 - 4000 + 1600, $last['expected_minor']);
        $this->assertSame(100000 - 8000 + 3200, $last['low_minor']);
        $this->assertSame(100000 - 2000 + 800, $last['high_minor']);
    }

    public function test_earliest_day_and_largest_affordable_amount(): void
    {
        $f = $this->forecast(60, 50000, [['2027-01-01', 1, 'income', 100000], ['2027-01-05', 2, 'expense', 60000]]);
        $buy = $this->change('once_out', '2026-12-20', 80000);
        $r = $this->run_($f, $buy);

        // Maaşa kadar 500; sonra 1.500, kiradan sonra 900. 800 ancak 1 Ocak'ta karşılanır.
        $this->assertSame('2026-12-20', $r['first_negative']);
        $this->assertSame(['max_minor' => 50000, 'earliest' => '2027-01-01'], $r['limits'][$buy->id]);

        $never = $this->change('once_out', '2026-12-20', 90001);
        $this->assertNull($this->run_($f, $never)['limits'][$never->id]['earliest']);
    }

    public function test_largest_affordable_monthly_payment(): void
    {
        $f = $this->forecast(70, 100000);
        $loan = $this->change('monthly_out', '2026-12-10', 40000, months: 3);
        // Üç ödeme: 1.000 / 3 = 333,33.
        $this->assertSame(33333, $this->run_($f, $loan)['limits'][$loan->id]['max_minor']);
    }

    public function test_past_or_orphaned_changes_have_no_effect(): void
    {
        $f = $this->forecast(30, 1000, [['2026-12-20', 1, 'expense', 500]]);
        $past = $this->change('once_out', '2026-12-01', 700);
        $later = $this->change('once_out', '2027-12-01', 700);
        $orphan = $this->change('rule_stop', '2026-12-10');
        $r = $this->run_($f, $past, $later, $orphan);

        $this->assertSame([0, 0, 0], array_values($r['effects']));
        $this->assertSame([], $r['limits']);
        $this->assertSame($f['points'], $r['points']);
    }

    public function test_repeated_percentages_never_overflow(): void
    {
        $f = $this->forecast(10, 0, [['2026-12-15', 1, 'income', 99_999_999_999]]);
        $raises = array_map(fn () => $this->change('rule_percent', '2026-12-10', percent: 500, rule: 1), range(1, 30));

        $this->assertSame(99_999_999_999, $this->run_($f, ...$raises)['end_minor']);
    }

    public function test_verdict_separates_expected_from_pessimistic(): void
    {
        $this->assertSame('tight', $this->run_($this->forecast(10, 1000, [], [10, 50, 200]))['verdict']);
        $this->assertSame('ok', $this->run_($this->forecast(10, 5000, [], [10, 50, 200]))['verdict']);
    }

    /** @return iterable<string, array{0: int}> */
    public static function seeds(): iterable
    {
        foreach (range(1, 60) as $seed) {
            yield 'tohum '.$seed => [$seed];
        }
    }

    /** Hızlı hesap, her günü ve her ödemeyi tarihlerle tek tek gezen bağımsız hesapla aynı olmalı. */
    #[DataProvider('seeds')]
    public function test_matches_a_day_by_day_reference(int $seed): void
    {
        $rng = new Randomizer(new Mt19937($seed));
        $today = CarbonImmutable::parse(self::TODAY);
        $days = $rng->getInt(1, 200);
        $rates = [$rng->getInt(0, 100), $rng->getInt(100, 300), $rng->getInt(300, 900)];
        $start = $rng->getInt(-50000, 500000);
        $items = [];
        for ($i = 0; $i < 12; $i++) {
            $items[] = [$today->addDays($rng->getInt(0, $days))->toDateString(), $rng->getInt(1, 3), $rng->getInt(0, 1) ? 'income' : 'expense', $rng->getInt(1, 90000)];
        }
        $changes = [];
        for ($i = 0; $i < 8; $i++) {
            $kind = ChangeKind::cases()[$rng->getInt(0, 7)];
            $changes[] = $this->change(
                $kind->value, $today->addDays($rng->getInt(-40, $days + 5))->toDateString(),
                $kind->needsAmount() ? $rng->getInt(1, 90000) : null,
                $kind->needsPercent() ? $rng->getInt(-100, 150) : null,
                $kind->needsRule() ? $rng->getInt(1, 3) : null,
                $kind->isOnce() || $rng->getInt(0, 1) ? null : $rng->getInt(1, 5),
            );
        }
        $forecast = $this->forecast($days, $start, $items, $rates);
        $result = $this->run_($forecast, ...$changes);

        $line = $this->reference($today, $days, $start, $items, $rates, $changes);
        foreach ($result['points'] as $d => $p) {
            $this->assertSame($line[$d], [$p['high_minor'], $p['expected_minor'], $p['low_minor']], "gün {$d}");
        }
        $this->assertSame($result['diff_minor'], array_sum($result['effects']));

        foreach ($changes as $c) {
            if ($c->kind->sign() === -1 && isset($result['limits'][$c->id])) {
                $this->assertLimits($today, $days, $start, $items, $rates, $changes, $c, $result['limits'][$c->id]);
            }
        }
    }

    /** Sınırlar tanımla denenir: sınır tutar/gün yeter, bir kuruş fazlası ya da bir gün öncesi yetmez. */
    private function assertLimits(CarbonImmutable $today, int $days, int $start, array $items, array $rates, array $changes, ScenarioChange $c, array $limit): void
    {
        $lowestAfter = function (ScenarioChange $variant, int $from) use ($today, $days, $start, $items, $rates, $changes, $c): int {
            $swapped = array_map(fn ($x) => $x->id === $c->id ? $variant : $x, $changes);
            $line = array_column($this->reference($today, $days, $start, $items, $rates, $swapped), 1);

            return min(array_slice($line, $from));
        };
        $with = function (int $amount, string $date) use ($c): ScenarioChange {
            $v = clone $c;
            $v->amount_minor = $amount;
            $v->starts_on = $date;

            return $v;
        };

        $firstPaid = null;
        for ($n = 0; $firstPaid === null; $n++) {
            $d = (int) $today->diffInDays($c->starts_on->addMonthsNoOverflow($n), false);
            $firstPaid = $d >= 0 ? $d : null;
        }
        $date = $c->starts_on->toDateString();
        if ($limit['max_minor'] > 0) {
            $this->assertGreaterThanOrEqual(0, $lowestAfter($with($limit['max_minor'], $date), $firstPaid));
        }
        $this->assertLessThan(0, $lowestAfter($with($limit['max_minor'] + 1, $date), $firstPaid));

        if ($c->kind->isOnce() && $limit['earliest'] !== null) {
            $e = (int) $today->diffInDays(CarbonImmutable::parse($limit['earliest']), false);
            $this->assertGreaterThanOrEqual(0, $lowestAfter($with($c->amount_minor, $limit['earliest']), $e));
            if ($e > 0) {
                $this->assertLessThan(0, $lowestAfter($with($c->amount_minor, $today->addDays($e - 1)->toDateString()), $e - 1));
            }
        }
    }

    /** @return list<array{0: int, 1: int, 2: int}> Her gün için [iyimser, beklenen, kötümser]. */
    private function reference(CarbonImmutable $today, int $days, int $start, array $items, array $rates, array $changes): array
    {
        // Tarihler metin olarak karşılaştırılır: motorun gün ofsetlerinden bağımsız bir yol.
        $list = array_map(fn ($c) => [
            'id' => $c->id, 'kind' => $c->kind, 'rule' => $c->recurring_rule_id, 'amount' => $c->amount_minor, 'percent' => $c->percent,
            'from' => $c->starts_on->toDateString(),
            'until' => $c->months === null ? '9999-12-31' : $c->starts_on->addMonthsNoOverflow($c->months)->toDateString(),
            'pays' => $c->kind->sign() === 0 ? [] : array_map(
                fn ($n) => $c->starts_on->addMonthsNoOverflow($n)->toDateString(),
                range(0, $c->kind->isOnce() ? 0 : ($c->months ?? 12) - 1),
            ),
        ], $changes);
        usort($list, fn ($a, $b) => [$a['from'], $a['id']] <=> [$b['from'], $b['id']]);
        $fold = function (int $amount, string $date, callable $match) use ($list): int {
            foreach ($list as $c) {
                if ($match($c) && $date >= $c['from'] && $date < $c['until']) {
                    $amount = match ($c['kind']) {
                        ChangeKind::RuleStop => 0,
                        ChangeKind::RuleAmount => $c['amount'],
                        default => intdiv($amount * (100 + $c['percent']) + 50, 100),
                    };
                }
            }

            return $amount;
        };

        $balance = [$start, $start, $start];
        $out = [];
        for ($d = 0; $d <= $days; $d++) {
            $date = $today->addDays($d)->toDateString();
            $net = 0;
            foreach ($items as [$on, $rule, $type, $amount]) {
                if ($on === $date) {
                    $net += ($type === 'income' ? 1 : -1) * $fold($amount, $date, fn ($c) => $c['kind']->needsRule() && $c['rule'] === $rule);
                }
            }
            foreach ($list as $c) {
                $net += in_array($date, $c['pays'], true) ? $c['kind']->sign() * $c['amount'] : 0;
            }
            foreach ($rates as $k => $rate) {
                $balance[$k] += $net - ($d === 0 ? 0 : $fold($rate, $date, fn ($c) => $c['kind'] === ChangeKind::Spending));
            }
            $out[] = $balance;
        }

        return $out;
    }
}
