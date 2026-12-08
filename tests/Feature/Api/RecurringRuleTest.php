<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RecurringRuleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-03-15 09:00:00');
        $this->travelTo('2026-03-15 09:00:00');

        $this->user = User::factory()->create();
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '0']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);
    }

    /**
     * Zamanlayıcıyı o günün gece yarısından sonra çalışmış gibi çalıştırır.
     * --date geleceği kabul etmez; ileri tarih için saat ileri alınır.
     */
    private function runSchedulerOn(string $date): PendingCommand
    {
        $this->travelTo($date.' 00:10:00');
        CarbonImmutable::setTestNow($date.' 00:10:00');

        return $this->artisan('finance:generate-recurring');
    }

    /** @param  array<string, mixed>  $overrides */
    private function createRule(array $overrides = []): TestResponse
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
        ]);
    }

    public function test_future_rule_creates_no_transaction_yet(): void
    {
        $this->createRule()
            ->assertCreated()
            ->assertJsonPath('data.next_run_on', '2026-04-01')
            ->assertJsonPath('data.amount', '12500.00')
            ->assertJsonPath('data.currency', 'TRY')
            ->assertJsonPath('data.occurrence_count', 0);

        $this->assertSame(0, Transaction::count());
    }

    public function test_rule_starting_in_the_past_backfills_due_occurrences(): void
    {
        $this->createRule(['start_date' => '2026-01-15'])
            ->assertCreated()
            ->assertJsonPath('data.occurrence_count', 3)
            ->assertJsonPath('data.next_run_on', '2026-04-15');

        $this->assertSame(
            ['2026-01-15', '2026-02-15', '2026-03-15'],
            Transaction::orderBy('date')->pluck('date')->map->format('Y-m-d')->all(),
        );
        $this->assertSame(3, Transaction::where('recurring_rule_id', RecurringRule::first()->id)->count());
    }

    public function test_month_end_does_not_drift(): void
    {
        $this->createRule(['start_date' => '2026-01-31']);

        $this->runSchedulerOn('2026-05-31')->assertSuccessful();

        $this->assertSame(
            ['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30', '2026-05-31'],
            Transaction::orderBy('date')->pluck('date')->map->format('Y-m-d')->all(),
        );
    }

    public function test_weekly_interval_and_end_date(): void
    {
        $this->createRule(['frequency' => 'weekly', 'interval' => 2, 'start_date' => '2026-03-16', 'end_date' => '2026-04-20']);

        $this->runSchedulerOn('2026-12-31')->assertSuccessful();

        $this->assertSame(
            ['2026-03-16', '2026-03-30', '2026-04-13'],
            Transaction::orderBy('date')->pluck('date')->map->format('Y-m-d')->all(),
        );
        $this->assertNull(RecurringRule::first()->next_run_on);
    }

    public function test_generator_is_idempotent(): void
    {
        $this->createRule(['start_date' => '2026-03-01']);

        $this->artisan('finance:generate-recurring')->assertSuccessful();
        $this->artisan('finance:generate-recurring')->assertSuccessful();

        $this->assertSame(1, Transaction::count());
    }

    public function test_generated_transactions_affect_balance(): void
    {
        $this->createRule(['start_date' => '2026-02-15']);

        $this->actingAs($this->user)->getJson("/api/v1/accounts/{$this->account->id}")
            ->assertJsonPath('data.balance', '-25000.00');
    }

    public function test_paused_rule_skips_missed_occurrences_on_resume(): void
    {
        $id = $this->createRule(['start_date' => '2026-03-01'])->json('data.id');
        $this->actingAs($this->user)->putJson("/api/v1/recurring-rules/{$id}", ['paused' => true])
            ->assertOk()->assertJsonPath('data.paused', true);

        $this->travelTo('2026-06-10');
        CarbonImmutable::setTestNow('2026-06-10');
        $this->artisan('finance:generate-recurring')->assertSuccessful();
        $this->assertSame(1, Transaction::count());

        $this->actingAs($this->user)->putJson("/api/v1/recurring-rules/{$id}", ['paused' => false])
            ->assertOk()
            ->assertJsonPath('data.paused', false)
            ->assertJsonPath('data.next_run_on', '2026-07-01');
        $this->assertSame(1, Transaction::count());
    }

    public function test_update_changes_future_amount_only(): void
    {
        $id = $this->createRule(['start_date' => '2026-03-01'])->json('data.id');

        $this->actingAs($this->user)->putJson("/api/v1/recurring-rules/{$id}", ['amount' => '13000'])->assertOk();
        $this->runSchedulerOn('2026-04-01')->assertSuccessful();

        $this->assertSame(['12500.00', '13000.00'], Transaction::orderBy('date')->get()->map(fn ($t) => $t->amount->toDecimal())->all());
    }

    public function test_schedule_fields_cannot_be_changed(): void
    {
        $id = $this->createRule()->json('data.id');

        $this->actingAs($this->user)->putJson("/api/v1/recurring-rules/{$id}", ['frequency' => 'weekly', 'start_date' => '2026-05-01'])
            ->assertOk()
            ->assertJsonPath('data.frequency', 'monthly')
            ->assertJsonPath('data.start_date', '2026-04-01');
    }

    public function test_deleting_rule_keeps_generated_transactions(): void
    {
        $id = $this->createRule(['start_date' => '2026-03-01'])->json('data.id');

        $this->actingAs($this->user)->deleteJson("/api/v1/recurring-rules/{$id}")->assertOk();

        $this->assertSame(1, Transaction::count());
        $this->assertNull(Transaction::first()->recurring_rule_id);
    }

    public function test_archived_account_holds_the_rule(): void
    {
        $this->createRule();
        $this->account->update(['archived_at' => now()]);

        $this->runSchedulerOn('2026-05-01')->assertSuccessful();

        $this->assertSame(0, Transaction::count());
    }

    public function test_category_in_use_by_rule_cannot_be_deleted(): void
    {
        $this->createRule();

        $this->actingAs($this->user)->deleteJson("/api/v1/categories/{$this->category->id}")
            ->assertStatus(409)->assertJsonPath('code', 'category_in_use');
    }

    public function test_other_users_rules_are_invisible(): void
    {
        $id = $this->createRule()->json('data.id');
        $other = User::factory()->create();

        $this->actingAs($other)->getJson('/api/v1/recurring-rules')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($other)->getJson("/api/v1/recurring-rules/{$id}")->assertNotFound();
        $this->actingAs($other)->putJson("/api/v1/recurring-rules/{$id}", ['amount' => '1'])->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/v1/recurring-rules/{$id}")->assertNotFound();
    }

    public function test_validation(): void
    {
        $other = Account::factory()->create();

        $this->createRule(['account_id' => $other->id, 'frequency' => 'daily', 'start_date' => '2020-01-01', 'amount' => '0'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id', 'frequency', 'start_date', 'amount']);
    }
}
