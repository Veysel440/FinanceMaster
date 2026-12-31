<?php

namespace Tests\Unit\Card;

use App\Domain\Card\Restructuring;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Yapılandırma taksiti (ADR 0084). Aylık yük: %2,94 × 1,30 = %3,822. */
class RestructuringTest extends TestCase
{
    /** @return array<string, array{int, int, int, int}> */
    public static function plans(): array
    {
        return [
            // 1.000 × 1,03822.
            'tek taksit' => [1_000_00, 1, 1_038_22, 38_22],
            // Faiz 38,22 + 19,47 (509,37 üzerinden).
            'iki taksit' => [1_000_00, 2, 528_85, 57_69],
            // Taksit formülden, ayrı bir araçla hesaplandı.
            '12 ay' => [100_000_00, 12, 10_545_47, 26_545_64],
            '48 ay' => [100_000_00, 48, 4_578_55, 119_770_40],
        ];
    }

    #[DataProvider('plans')]
    public function test_installment_and_extra(int $debt, int $months, int $installment, int $extra): void
    {
        $plan = Restructuring::of($debt, $months);

        $this->assertSame($installment, $plan->installment);
        // Aylık kuruş yuvarlaması toplamda vade kadar kuruş oynatabilir.
        $this->assertEqualsWithDelta($extra, $plan->extra, $months);
    }

    public function test_the_installments_close_the_debt(): void
    {
        mt_srand(11619);
        for ($i = 0; $i < 200; $i++) {
            $debt = mt_rand(1, 5_000_000_00);
            foreach (Restructuring::TERMS as $months) {
                $plan = Restructuring::of($debt, $months);
                // Kuruş yuvarlamaları faizle birikir: 48 ayda taksitten en çok 133, aylık faizlerden 67 kuruş.
                $this->assertEqualsWithDelta($debt + $plan->extra, $plan->installment * $months, 200, "$debt / $months");
            }
        }
    }
}
