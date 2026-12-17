<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Budget\PaydayDetector;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Maaş gününün hangi kayıtlardan çıkarıldığı (ADR 0039); kural uydurma BudgetPeriodsTest'tedir. */
class PaydayDetectorTest extends TestCase
{
    use RefreshDatabase;

    private const PAYDAYS = ['2026-09-15', '2026-10-15', '2026-11-15', '2026-12-15'];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['currency' => 'TRY']);
    }

    /** @param  list<string>  $dates */
    private function pay(array $dates, string $amount = '50000', ?Category $category = null, string $type = 'income', string $currency = 'TRY', ?User $user = null): Category
    {
        $user ??= $this->user;
        $category ??= Category::factory()->create(['user_id' => $user->id]);
        $account = Account::factory()->create(['user_id' => $user->id, 'currency' => $currency]);
        foreach ($dates as $date) {
            Transaction::create([
                'user_id' => $user->id, 'account_id' => $account->id, 'category_id' => $category->id,
                'type' => $type, 'currency' => $currency, 'amount' => $amount, 'date' => $date,
            ]);
        }

        return $category;
    }

    /** @return array{int, string, int}|null */
    private function detect(): ?array
    {
        $rule = (new PaydayDetector)->detect($this->user->id, 'TRY', CarbonImmutable::parse('2026-12-20'));

        return $rule === null ? null : [$rule['day'], $rule['shift'], $rule['payments']];
    }

    public function test_salary_is_found(): void
    {
        $this->pay(self::PAYDAYS);
        $this->assertSame([15, 'none', 4], $this->detect());
    }

    public function test_expenses_other_currencies_and_other_users_are_ignored(): void
    {
        $this->pay(self::PAYDAYS, type: 'expense');
        $this->pay(self::PAYDAYS, currency: 'USD');
        $this->pay(self::PAYDAYS, user: User::factory()->create());

        $this->assertNull($this->detect());
    }

    /** Dönem başı: bugünün ayından sekiz ay öncesinin ilk günü. Gelecek tarihli kayıt sayılmaz. */
    public function test_only_the_last_eight_months_up_to_today_count(): void
    {
        $this->pay(['2026-01-15', '2026-02-15', '2026-03-15', '2026-03-31']);
        $this->assertNull($this->detect());

        $this->pay(['2026-03-10', '2026-04-10', '2026-05-10']);
        $this->assertNull($this->detect(), 'Mart pencerenin dışındadır');

        $this->pay(['2026-04-01', '2026-05-01', '2026-06-01']);
        $this->assertSame([1, 'none', 3], $this->detect());
    }

    public function test_future_income_is_ignored(): void
    {
        $this->pay(['2026-11-25', '2026-12-25', '2027-01-25', '2027-02-25']);
        $this->assertNull($this->detect());
    }

    /** Aynı kategorideki küçük ek ödemeler maaşı gizlemez; yarısı ve üstü ana ödemedir. */
    public function test_small_extras_in_the_same_category_are_ignored(): void
    {
        $category = $this->pay(self::PAYDAYS);
        $this->pay(['2026-09-03', '2026-10-21', '2026-11-08', '2026-12-18'], '24999', $category);
        $this->assertSame([15, 'none', 4], $this->detect());
    }

    public function test_a_payment_of_half_the_largest_is_a_main_payment(): void
    {
        $category = $this->pay(self::PAYDAYS);
        // Son ana ödeme kurala uymuyor: öneri yok.
        $this->pay(['2026-12-18'], '25000', $category);
        $this->assertNull($this->detect());
    }

    /** Aynı günkü iki yatırma tek ödemedir. */
    public function test_payments_on_the_same_day_are_added_up(): void
    {
        $category = $this->pay(self::PAYDAYS, '30000');
        $this->pay(['2026-12-15'], '20000', $category);
        $this->assertSame([15, 'none', 4], $this->detect());
    }

    /** En büyük gelir kalemi önce denenir; kira geliri maaşın önüne geçmez. */
    public function test_the_largest_income_source_wins(): void
    {
        $this->pay(['2026-09-05', '2026-10-05', '2026-11-05', '2026-12-05'], '9000');
        $this->pay(self::PAYDAYS);
        $this->assertSame([15, 'none', 4], $this->detect());
    }

    /** En büyük kalem düzensizse sıradakine bakılır. */
    public function test_an_irregular_large_source_does_not_hide_the_salary(): void
    {
        $this->pay(['2026-09-02', '2026-10-19', '2026-11-27'], '900000');
        $this->pay(['2026-12-01'], '9000000');
        $this->pay(self::PAYDAYS);
        $this->assertSame([15, 'none', 4], $this->detect());
    }

    /** Haftalık geliri olana maaş günü önerilmez: 12'den çok ana ödeme. */
    public function test_frequent_income_is_not_a_salary(): void
    {
        $extra = ['2026-07-15', '2026-08-15'];
        $months = [...$extra, ...self::PAYDAYS];
        $twelve = [...$months, '2026-04-15', '2026-05-15', '2026-06-15'];
        $category = $this->pay($twelve);
        $this->pay(['2026-06-02', '2026-07-03', '2026-08-04'], '50000', $category);
        $this->assertSame([15, 'none', 9], $this->detect());

        $this->pay(['2026-09-04'], '50000', $category);
        $this->assertNull($this->detect());
    }
}
