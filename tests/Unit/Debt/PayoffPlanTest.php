<?php

namespace Tests\Unit\Debt;

use App\Domain\Debt\LoanSchedule;
use App\Domain\Debt\PayoffPlan;
use PHPUnit\Framework\TestCase;

class PayoffPlanTest extends TestCase
{
    /** @return array{id: int, balance: int, rate: string, installment: int} */
    private function debt(int $id, LoanSchedule $plan): array
    {
        return ['id' => $id, 'balance' => $plan->principal, 'rate' => $plan->rate, 'installment' => $plan->installment];
    }

    public function test_without_extra_money_it_is_the_bank_plan(): void
    {
        $plan = new LoanSchedule(10_000_000, 1_004_621, 12);

        $this->assertSame(['months' => 12, 'paid' => $plan->total(), 'finished' => [7 => 12]], PayoffPlan::run([$this->debt(7, $plan)], 0, 0, PayoffPlan::HIGHEST_RATE));
    }

    public function test_one_time_payment_matches_the_shortened_plan(): void
    {
        $plan = new LoanSchedule(10_000_000, 1_004_621, 12);
        $short = LoanSchedule::shorter(8_000_000, $plan->rate, $plan->installment);

        $result = PayoffPlan::run([$this->debt(1, $plan)], 0, 2_000_000, PayoffPlan::HIGHEST_RATE);

        $this->assertSame($short->count, $result['months']);
        $this->assertEqualsWithDelta(2_000_000 + $short->total(), $result['paid'], 1);
    }

    /** Faizsiz iki borç: elle sayılabilir. Biten borcun taksiti diğerine geçer. */
    public function test_freed_installment_moves_on(): void
    {
        $debts = [
            ['id' => 1, 'balance' => 1000, 'rate' => '0', 'installment' => 100],
            ['id' => 2, 'balance' => 300, 'rate' => '0', 'installment' => 100],
        ];

        // Ayda 200 + 100 fazladan: önce küçük → 2. borç 2. ayda (200+100), toplam 1300/300 → 5 ay.
        $this->assertSame(['months' => 5, 'paid' => 1300, 'finished' => [2 => 2, 1 => 5]], PayoffPlan::run($debts, 100, 0, PayoffPlan::SMALLEST));
    }

    public function test_highest_rate_first_never_costs_more(): void
    {
        mt_srand(9);
        for ($i = 0; $i < 40; $i++) {
            $debts = [];
            foreach (range(1, mt_rand(2, 4)) as $id) {
                $principal = mt_rand(500_000, 50_000_000);
                $count = mt_rand(3, 60);
                $debts[] = $this->debt($id, new LoanSchedule($principal, intdiv($principal, $count) + mt_rand(1, intdiv($principal, 25)), $count));
            }
            $extra = mt_rand(10_000, 500_000);
            $rate = PayoffPlan::run($debts, $extra, 0, PayoffPlan::HIGHEST_RATE);
            $small = PayoffPlan::run($debts, $extra, 0, PayoffPlan::SMALLEST);
            $this->assertLessThanOrEqual($small['paid'] + 1, $rate['paid']);
            $this->assertCount(count($debts), $rate['finished']);
        }
    }
}
