<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\Goal;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PlanningTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-15 09:00:00');
        CarbonImmutable::setTestNow('2026-03-15 09:00:00');

        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'opening_balance' => '50000']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);
    }

    /** @param  array<string, mixed>  $overrides */
    private function rule(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->user)->postJson('/api/v1/recurring-rules', [
            'account_id' => $this->account->id,
            'category_id' => $this->category->id,
            'type' => 'expense',
            'amount' => '12500',
            'description' => 'Kira',
            'frequency' => 'monthly',
            'start_date' => '2026-04-01',
            ...$overrides,
        ])->assertCreated();
    }

    /** @param  array<string, mixed>  $attributes */
    private function tx(array $attributes): Transaction
    {
        return Transaction::factory()->create([
            'user_id' => $this->user->id,
            'account_id' => $this->account->id,
            'category_id' => $this->category->id,
            ...$attributes,
        ]);
    }

    public function test_calendar_sums_actual_transactions_per_day(): void
    {
        $this->tx(['type' => 'income', 'amount' => '1000', 'date' => '2026-03-02']);
        $this->tx(['type' => 'expense', 'amount' => '200', 'date' => '2026-03-02']);
        $this->tx(['type' => 'expense', 'amount' => '50.50', 'date' => '2026-03-02']);
        $this->tx(['type' => 'expense', 'amount' => '300', 'date' => '2026-03-10']);
        $this->tx(['type' => 'expense', 'amount' => '999', 'date' => '2026-04-02']);

        // Başka kullanıcının işlemi görünmez.
        Transaction::factory()->create(['type' => 'expense', 'amount' => '777', 'date' => '2026-03-02']);

        $this->actingAs($this->user)->getJson('/api/v1/calendar?month=2026-03')
            ->assertOk()
            ->assertJsonPath('data.month', '2026-03')
            ->assertJsonCount(2, 'data.days')
            ->assertJsonPath('data.days.0.date', '2026-03-02')
            ->assertJsonPath('data.days.0.income', '1000.00')
            ->assertJsonPath('data.days.0.expense', '250.50')
            ->assertJsonPath('data.days.1.date', '2026-03-10')
            ->assertJsonPath('data.days.1.expense', '300.00');
    }

    public function test_calendar_shows_planned_occurrences_and_goal_deadlines(): void
    {
        $this->rule();
        $this->rule(['type' => 'income', 'amount' => '30000', 'description' => 'Maaş', 'start_date' => '2026-04-15']);
        Goal::factory()->create(['user_id' => $this->user->id, 'title' => 'Tatil', 'target_amount' => '5000', 'end_date' => '2026-04-30']);
        // Arşivdeki hedefin son tarihi takvime düşmez (ADR 0032).
        Goal::factory()->create(['user_id' => $this->user->id, 'title' => 'Eski', 'end_date' => '2026-04-20'])->forceFill(['archived_at' => now()])->save();

        $this->actingAs($this->user)->getJson('/api/v1/calendar?month=2026-04')
            ->assertOk()
            ->assertJsonCount(3, 'data.events')
            ->assertJsonPath('data.events.0.date', '2026-04-01')
            ->assertJsonPath('data.events.0.kind', 'recurring')
            ->assertJsonPath('data.events.0.title', 'Kira')
            ->assertJsonPath('data.events.0.type', 'expense')
            ->assertJsonPath('data.events.0.amount', '12500.00')
            ->assertJsonPath('data.events.1.date', '2026-04-15')
            ->assertJsonPath('data.events.1.type', 'income')
            ->assertJsonPath('data.events.2.kind', 'goal_deadline')
            ->assertJsonPath('data.events.2.title', 'Tatil')
            ->assertJsonPath('data.events.2.amount', '5000.00');

        // Mart'ta planlanan tekrar yok.
        $this->actingAs($this->user)->getJson('/api/v1/calendar?month=2026-03')
            ->assertOk()
            ->assertJsonCount(0, 'data.events');
    }

    public function test_weekly_rule_appears_on_every_occurrence(): void
    {
        $this->rule(['frequency' => 'weekly', 'amount' => '100', 'description' => 'Pazar', 'start_date' => '2026-04-04']);

        $dates = collect($this->actingAs($this->user)->getJson('/api/v1/calendar?month=2026-04')->json('data.events'))
            ->pluck('date')->all();

        $this->assertSame(['2026-04-04', '2026-04-11', '2026-04-18', '2026-04-25'], $dates);
    }

    public function test_overdue_unwritten_occurrence_falls_on_today(): void
    {
        $this->rule(['start_date' => '2026-03-20']);
        // Zamanlayıcı henüz çalışmadan beş gün geçti.
        $this->travelTo('2026-03-25 09:00:00');
        CarbonImmutable::setTestNow('2026-03-25 09:00:00');

        $this->actingAs($this->user)->getJson('/api/v1/calendar?month=2026-03')
            ->assertOk()
            ->assertJsonCount(1, 'data.events')
            ->assertJsonPath('data.events.0.date', '2026-03-25');

        // Geçmiş ayda planlanan olay gösterilmez.
        $this->actingAs($this->user)->getJson('/api/v1/calendar?month=2026-02')
            ->assertOk()
            ->assertJsonCount(0, 'data.events');
    }

    public function test_paused_rules_and_archived_accounts_are_not_planned(): void
    {
        $this->rule();
        RecurringRule::first()->update(['paused_at' => now()]);

        $archived = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'opening_balance' => '0']);
        $this->rule(['account_id' => $archived->id, 'description' => 'Eski']);
        $archived->update(['archived_at' => now()]);

        $this->actingAs($this->user)->getJson('/api/v1/calendar?month=2026-04')
            ->assertOk()
            ->assertJsonCount(0, 'data.events');
    }

    public function test_calendar_validates_month(): void
    {
        $this->actingAs($this->user)->getJson('/api/v1/calendar?month=2026-13')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('month');
    }

    public function test_planning_requires_authentication(): void
    {
        $this->getJson('/api/v1/calendar')->assertUnauthorized();
        $this->getJson('/api/v1/cashflow/forecast')->assertUnauthorized();
    }

    public function test_forecast_projects_balance_with_planned_items_and_variable_spending(): void
    {
        // Geçmiş üç tam ay: günlük 100, 200, 300 TL kurala bağlı olmayan harcama.
        $this->tx(['type' => 'expense', 'amount' => '3100', 'date' => '2025-12-10']);
        $this->tx(['type' => 'expense', 'amount' => '6200', 'date' => '2026-01-10']);
        $this->tx(['type' => 'expense', 'amount' => '8400', 'date' => '2026-02-10']);
        // Bakiye: 50000 - 17700 = 32300

        $this->rule(['start_date' => '2026-03-20']); // Kira 12500, 20 Mart (ve 20 Nisan: ufuk dışında)
        $this->rule(['type' => 'income', 'amount' => '20000', 'description' => 'Maaş', 'start_date' => '2026-04-01']);

        $this->actingAs($this->user)->getJson('/api/v1/cashflow/forecast?days=30')
            ->assertOk()
            ->assertJsonPath('meta.days', 30)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.currency', 'TRY')
            ->assertJsonPath('data.0.start_balance', '32300.00')
            ->assertJsonPath('data.0.planned_income', '20000.00')
            ->assertJsonPath('data.0.planned_expense', '12500.00')
            ->assertJsonPath('data.0.daily_variable.low', '100.00')
            ->assertJsonPath('data.0.daily_variable.expected', '200.00')
            ->assertJsonPath('data.0.daily_variable.high', '300.00')
            ->assertJsonPath('data.0.end_balance.expected', '33800.00')
            ->assertJsonPath('data.0.end_balance.low', '30800.00')
            ->assertJsonPath('data.0.end_balance.high', '36800.00')
            ->assertJsonPath('data.0.lowest.date', '2026-03-31')
            ->assertJsonPath('data.0.lowest.balance', '16600.00')
            ->assertJsonCount(31, 'data.0.points')
            ->assertJsonPath('data.0.points.0.date', '2026-03-15')
            ->assertJsonPath('data.0.points.0.expected', '32300.00')
            ->assertJsonCount(2, 'data.0.items')
            ->assertJsonPath('data.0.items.0.date', '2026-03-20')
            ->assertJsonPath('data.0.items.1.title', 'Maaş');
    }

    public function test_recurring_expenses_are_not_counted_as_variable_spending(): void
    {
        $this->rule(['start_date' => '2026-01-01', 'amount' => '3100']); // Ocak, Şubat, Mart yazıldı

        $this->actingAs($this->user)->getJson('/api/v1/cashflow/forecast')
            ->assertOk()
            ->assertJsonPath('meta.days', 30)
            ->assertJsonPath('data.0.daily_variable.expected', '0.00')
            ->assertJsonPath('data.0.start_balance', '40700.00');
    }

    public function test_forecast_is_per_currency_with_main_currency_first(): void
    {
        Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD', 'opening_balance' => '1500']);
        $archived = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'EUR', 'opening_balance' => '900']);
        $archived->update(['archived_at' => now()]);

        $this->actingAs($this->user)->getJson('/api/v1/cashflow/forecast?days=7')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.currency', 'TRY')
            ->assertJsonPath('data.1.currency', 'USD')
            ->assertJsonPath('data.1.start_balance', '1500.00')
            ->assertJsonPath('data.1.end_balance.expected', '1500.00')
            ->assertJsonCount(8, 'data.1.points');
    }

    public function test_forecast_validates_days(): void
    {
        $this->actingAs($this->user)->getJson('/api/v1/cashflow/forecast?days=5')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('days');
        $this->actingAs($this->user)->getJson('/api/v1/cashflow/forecast?days=91')
            ->assertUnprocessable();
    }

    /** Güvenli pay kötümser çizginin en düşük noktasıdır; beklenen bakiye eksiye inince ilk gün yazılır. */
    public function test_forecast_tells_what_is_safe_to_spend_and_when_it_turns_negative(): void
    {
        $read = fn () => $this->actingAs($this->user)->getJson('/api/v1/cashflow/forecast?days=30')->assertOk()->json('data.0');
        $this->rule();
        $this->assertSame(['37500.00', null], [$read()['safe_to_spend'], $read()['first_negative_on']]);

        $this->rule(['amount' => '40000', 'description' => 'Araba', 'start_date' => '2026-04-05']);
        $this->assertSame(['0.00', '2026-04-05'], [$read()['safe_to_spend'], $read()['first_negative_on']]);
    }

    public function test_goal_tells_when_it_finishes(): void
    {
        $goal = Goal::factory()->create(['user_id' => $this->user->id, 'target_amount' => '1000', 'current_amount' => '0', 'end_date' => '2026-08-31']);
        $read = fn () => $this->actingAs($this->user)->getJson("/api/v1/goals/{$goal->id}")->assertOk()->json('data.forecast');
        $this->assertSame(['state' => 'none', 'month' => null, 'slack' => null], $read());

        // Ayda ortalama 100; kalan 700 yedi ayda biter: ekim, son tarihten iki ay sonra.
        $this->postJson("/api/v1/goals/{$goal->id}/contributions", ['amount' => '300', 'date' => '2026-03-10'])->assertCreated();
        $this->assertSame(['state' => 'ok', 'month' => '2026-10', 'slack' => -2], $read());
    }
}
