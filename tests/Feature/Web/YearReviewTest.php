<?php

namespace Tests\Feature\Web;

use App\Actions\Recurring\SaveRecurringRule;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Yıl özeti (ADR 0056): süren yıl bugüne kadar, biten yıl tam yıl; tek para birimi. */
class YearReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $food;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-03-20 09:00:00');
        CarbonImmutable::setTestNow('2026-03-20 09:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
        $this->food = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Gıda']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $extra */
    private function add(string $type, string $amount, string $date, array $extra = []): Transaction
    {
        return Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->food->id,
            'type' => $type, 'amount' => $amount, 'date' => $date, 'description' => 'Kayıt '.$date, ...$extra]);
    }

    public function test_the_running_year_stops_today_and_compares_the_same_days(): void
    {
        $this->add('income', '1000.00', '2026-01-05');
        $this->add('expense', '300.00', '2026-01-10');
        $biggest = $this->add('expense', '450.00', '2026-03-20');
        $this->add('expense', '999.00', '2026-03-25'); // İleri tarihli: özete girmez.
        $this->add('expense', '500.00', '2025-03-20');
        $this->add('expense', '700.00', '2025-03-21'); // Geçen yılın sonraki günleri kıyasa girmez.
        $rule = app(SaveRecurringRule::class)->create($this->user->id, ['account_id' => $this->bank->id, 'category_id' => $this->food->id, 'type' => 'expense',
            'amount' => '50.00', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-04-01']);
        $this->add('expense', '50.00', '2026-02-01', ['recurring_rule_id' => $rule->id, 'recurring_occurrence_on' => '2026-02-01']);

        $data = $this->actingAs($this->user)->getJson('/api/v1/year-review')->assertOk()->assertJsonPath('meta', ['year' => 2026, 'currency' => 'TRY', 'years' => [2026, 2025]])->json('data');
        $this->assertSame([null, 60], [$data['income_change'], $data['expense_change']]);
        $this->assertSame(['1000.00', '800.00', '200.00', '500.00', 20, '50.00'], [$data['income'], $data['expense'], $data['net'], $data['previous_expense'], $data['saving_rate'], $data['recurring_expense']]);
        $this->assertSame(['2026-01-01', '2026-03-20', '2025-01-01', '2025-03-20'], [$data['from'], $data['to'], $data['compared_from'], $data['compared_to']]);
        $this->assertSame(['300.00', '50.00', '450.00'], array_column($data['months'], 'expense'));
        $this->assertSame(['2026-01', '2026-03'], [$data['best_month']['month'], $data['costliest_month']['month']]);
        $this->assertSame([$biggest->id, '450.00'], [$data['biggest_expenses'][0]['transaction_id'], $data['biggest_expenses'][0]['amount']]);
        $this->assertSame([['category_id' => $this->food->id, 'name' => 'Gıda', 'amount' => '800.00', 'share' => 100, 'change' => 60]], $data['categories']);
    }

    public function test_a_finished_year_is_compared_with_the_whole_leap_year(): void
    {
        $this->add('expense', '100.00', '2024-12-31');
        $this->add('expense', '150.00', '2025-12-31');
        $this->actingAs($this->user)->getJson('/api/v1/year-review?year=2025')->assertOk()
            ->assertJsonPath('data.to', '2025-12-31')->assertJsonPath('data.compared_to', '2024-12-31')
            ->assertJsonPath('data.expense', '150.00')->assertJsonPath('data.previous_expense', '100.00')->assertJsonCount(12, 'data.months');
    }

    public function test_only_own_records_in_the_chosen_currency_are_counted(): void
    {
        $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $this->add('expense', '20.00', '2026-01-10', ['account_id' => $usd->id]);
        Transaction::factory()->create(['date' => '2026-01-10', 'type' => 'expense', 'amount' => '77.00']);

        $this->actingAs($this->user)->getJson('/api/v1/year-review')->assertOk()->assertJsonPath('data.expense', '0.00')->assertJsonPath('data.other_currency_count', 1)->assertJsonPath('data.best_month', null);
        $this->actingAs($this->user)->getJson('/api/v1/year-review?currency=USD')->assertOk()->assertJsonPath('data.expense', '20.00');
        $this->actingAs($this->user)->getJson('/api/v1/year-review?year=2027')->assertUnprocessable()->assertJsonValidationErrors(['year' => '2026']);
        $this->actingAs($this->user)->get('/year-review')->assertOk()->assertSee(__('year.empty', ['year' => 2026, 'currency' => 'TRY']));
        $this->actingAs($this->user)->get('/year-review?yil=abc&birim=XXX')->assertOk();
        $this->actingAs($this->user)->get('/year-review?yil[]=1&birim=USD')->assertOk()->assertSee('20,00');
    }
}
