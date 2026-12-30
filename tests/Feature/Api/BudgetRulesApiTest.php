<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetRollover;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Bütçe kuralları (ADR 0039, 0041): dönem sınırları, elle başlangıç, devir ve hepsi bir arada. */
class BudgetRulesApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Category $clothes;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->clothes = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Giyim']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id]);
    }

    private function budget(string $month = '2026-12', string $amount = '1000', ?User $user = null): Budget
    {
        return Budget::create(['user_id' => ($user ?? $this->user)->id, 'category_id' => $this->clothes->id, 'amount' => $amount, 'month' => $month.'-01']);
    }

    private function spend(string $amount, string $date): void
    {
        Transaction::create([
            'user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $this->clothes->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $date,
        ]);
    }

    private function salaryDay(int $day = 25, string $shift = 'before'): void
    {
        $this->actingAs($this->user)->putJson('/api/v1/settings', ['currency' => 'TRY', 'locale' => 'tr', 'budget_start_day' => $day, 'budget_start_shift' => $shift])->assertOk();
    }

    /** @return array<string, mixed> */
    private function rule(array $extra = []): array
    {
        return ['mode' => 'both', 'starts' => '2026-11', ...$extra];
    }

    public function test_guest_gets_401(): void
    {
        $budget = $this->budget();
        foreach ([
            ['GET', 'budget-periods/current', []], ['GET', 'budget-periods/suggestion', []], ['PUT', 'budget-periods/2026-12', ['starts_on' => null]], ['GET', 'budget-rollovers', []],
            ['PUT', "budgets/{$budget->id}/rollover", $this->rule()], ['DELETE', "budgets/{$budget->id}/rollover", []],
        ] as [$method, $url, $data]) {
            $this->json($method, '/api/v1/'.$url, $data)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        }
    }

    public function test_calendar_month_is_the_default_and_cannot_be_moved(): void
    {
        $this->actingAs($this->user)->getJson('/api/v1/budget-periods/current')->assertOk()->assertExactJson(['data' => [
            'month' => '2026-12', 'start' => '2026-12-01', 'end' => '2026-12-31', 'is_current' => true, 'is_moved' => false, 'rule_start' => '2026-12-01', 'move_range' => null,
            'totals' => ['currency' => 'TRY', 'income' => '0.00', 'expense' => '0.00', 'net' => '0.00'],
        ]]);
        $this->putJson('/api/v1/budget-periods/2026-12', ['starts_on' => '2026-12-02'])->assertUnprocessable()->assertJsonValidationErrors('starts_on');
    }

    public function test_payday_is_suggested_only_for_calendar_periods(): void
    {
        $url = '/api/v1/budget-periods/suggestion';
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->user)->getJson($url)->assertOk()->assertExactJson(['data' => null]);

        foreach (['2026-08-15', '2026-09-15', '2026-10-15', '2026-11-15'] as $date) {
            Transaction::create(['user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $this->clothes->id, 'type' => 'income', 'amount' => '50000', 'date' => $date]);
        }
        $this->getJson($url)->assertExactJson(['data' => ['day' => 15, 'shift' => 'none', 'payments' => 4]]);
        $this->salaryDay();
        $this->getJson($url)->assertExactJson(['data' => null]);
    }

    public function test_salary_period_is_shifted_and_moved(): void
    {
        $this->salaryDay();
        // 25 Ekim 2026 pazar: kasım dönemi cumadan başlar.
        $this->getJson('/api/v1/budget-periods/2026-11')->assertExactJson(['data' => [
            'month' => '2026-11', 'start' => '2026-10-23', 'end' => '2026-11-24', 'is_current' => false, 'is_moved' => false, 'rule_start' => '2026-10-23',
            'move_range' => ['from' => '2026-10-15', 'to' => '2026-11-04'],
            'totals' => ['currency' => 'TRY', 'income' => '0.00', 'expense' => '0.00', 'net' => '0.00'],
        ]]);

        $this->putJson('/api/v1/budget-periods/2026-12', ['starts_on' => '2026-11-27'])->assertOk()
            ->assertJsonPath('data.start', '2026-11-27')->assertJsonPath('data.end', '2026-12-24')
            ->assertJsonPath('data.is_moved', true)->assertJsonPath('data.rule_start', '2026-11-25')->assertJsonPath('data.is_current', true);
        $this->getJson('/api/v1/budget-periods/2026-11')->assertJsonPath('data.end', '2026-11-26');

        $this->putJson('/api/v1/budget-periods/2026-12', ['starts_on' => null])->assertOk()->assertJsonPath('data.start', '2026-11-25')->assertJsonPath('data.is_moved', false);
        $this->assertDatabaseCount('budget_period_starts', 0);
    }

    public function test_bad_period_input_is_rejected(): void
    {
        $this->salaryDay();
        foreach ([[], ['starts_on' => '25.11.2026'], ['starts_on' => ['2026-11-25']], ['starts_on' => '2026-11-14'], ['starts_on' => '2026-12-06']] as $data) {
            $this->putJson('/api/v1/budget-periods/2026-12', $data)->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors('starts_on');
        }
        $this->getJson('/api/v1/budget-periods/2026-13')->assertNotFound();
        $this->getJson('/api/v1/budget-periods/1999-12')->assertNotFound();
        $this->assertDatabaseCount('budget_period_starts', 0);
    }

    public function test_moving_a_period_does_not_affect_another_user(): void
    {
        $other = User::factory()->create();
        DB::table('users')->where('id', $other->id)->update(['budget_start_day' => 25]);
        $this->salaryDay();
        $this->putJson('/api/v1/budget-periods/2026-12', ['starts_on' => '2026-11-27'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($other->refresh())->getJson('/api/v1/budget-periods/2026-12')->assertJsonPath('data.start', '2026-11-25')->assertJsonPath('data.is_moved', false);
    }

    public function test_rollover_rule_is_set_listed_and_removed(): void
    {
        $budget = $this->budget();
        $url = "/api/v1/budgets/{$budget->id}/rollover";
        $expected = ['category_id' => $this->clothes->id, 'category' => 'Giyim', 'currency' => 'TRY', 'mode' => 'both', 'cap' => '1250.50', 'starts' => '2026-11'];
        $this->actingAs($this->user)->putJson($url, $this->rule(['cap' => '1250.50', 'user_id' => 1, 'currency' => 'USD']))->assertOk()
            ->assertJsonPath('data', $expected)->assertJsonPath('budget.id', $budget->id)->assertJsonPath('budget.rollover.carried', '0.00');
        $this->getJson('/api/v1/budget-rollovers')->assertOk()->assertExactJson(['data' => [$expected]]);

        $this->putJson($url, $this->rule(['mode' => 'surplus']))->assertJsonPath('data.mode', 'surplus')->assertJsonPath('data.cap', null);
        $this->assertSame(1, BudgetRollover::count());
        $this->deleteJson($url)->assertOk()->assertJsonPath('budget.rollover', null);
        $this->deleteJson($url)->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->getJson('/api/v1/budget-rollovers')->assertExactJson(['data' => []]);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badRules(): iterable
    {
        yield 'none API değeri değil' => [['mode' => 'none'], 'mode'];
        yield 'dizi' => [['mode' => ['both']], 'mode'];
        yield 'üst sınır sıfır' => [['cap' => '0'], 'cap'];
        yield 'yerel yazım' => [['cap' => '1.250,50'], 'cap'];
        yield 'ay yok' => [['starts' => null], 'starts'];
        yield 'ay bozuk' => [['starts' => '2026-13'], 'starts'];
        yield 'çok eski' => [['starts' => '2024-11'], 'starts'];
    }

    /** @param  array<string, mixed>  $extra */
    #[DataProvider('badRules')]
    public function test_bad_rule_is_rejected(array $extra, string $field): void
    {
        $budget = $this->budget();
        $this->actingAs($this->user)->putJson("/api/v1/budgets/{$budget->id}/rollover", $this->rule($extra))
            ->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors($field);
        $this->assertSame(0, BudgetRollover::count());
    }

    public function test_other_users_budget_and_rules_look_missing(): void
    {
        $other = User::factory()->create();
        $theirs = $this->budget(user: $other);
        DB::table('budget_rollovers')->insert(['user_id' => $other->id, 'category_id' => $this->clothes->id, 'currency' => 'TRY', 'mode' => 'both', 'starts_month' => '2026-11-01']);
        $this->actingAs($this->user)->putJson("/api/v1/budgets/{$theirs->id}/rollover", $this->rule())->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->deleteJson("/api/v1/budgets/{$theirs->id}/rollover")->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->getJson('/api/v1/budget-rollovers')->assertExactJson(['data' => []]);
        $this->assertSame([$other->id], BudgetRollover::pluck('user_id')->all());
    }

    public function test_rule_and_amounts_stay_in_the_budgets_currency(): void
    {
        foreach (['2026-11', '2026-12'] as $month) {
            $budget = Budget::factory()->create(['user_id' => $this->user->id, 'category_id' => $this->clothes->id, 'amount' => '100', 'month' => $month.'-01', 'currency' => 'USD']);
        }
        $dollar = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        Transaction::create(['user_id' => $this->user->id, 'account_id' => $dollar->id, 'category_id' => $this->clothes->id, 'type' => 'expense', 'amount' => '30', 'date' => '2026-11-10']);
        $this->spend('40', '2026-11-11'); // TL gider dolar bütçesine girmez.

        $this->actingAs($this->user)->putJson("/api/v1/budgets/{$budget->id}/rollover", $this->rule(['cap' => '50']))->assertOk()
            ->assertJsonPath('data.currency', 'USD')->assertJsonPath('data.cap', '50.00')
            ->assertJsonPath('budget.currency', 'USD')->assertJsonPath('budget.rollover.carried', '50.00')->assertJsonPath('budget.rollover.available', '150.00');
    }

    public function test_salary_period_weekend_shift_custom_start_and_rollover_together(): void
    {
        $this->budget('2026-11');
        $budget = $this->budget();
        $this->salaryDay();
        $this->putJson('/api/v1/budget-periods/2026-12', ['starts_on' => '2026-11-27'])->assertOk();
        $this->spend('500', '2026-10-22'); // Ekim dönemi.
        $this->spend('300', '2026-10-23'); // Hafta sonu kaymasıyla kasım.
        $this->spend('400', '2026-11-26'); // Elle başlangıçla kasım.
        $this->spend('130', '2026-11-27'); // Aralık.

        $status = fn (array $b) => [$b['amount'], $b['rollover']['carried'], $b['rollover']['available'], $b['status']['spent'], $b['status']['remaining'], $b['status']['percent'], $b['status']['status']];
        $read = fn () => $this->getJson("/api/v1/budgets/{$budget->id}")->assertOk()->json('data');

        $saved = $this->putJson("/api/v1/budgets/{$budget->id}/rollover", $this->rule())->assertOk()->json('budget');
        $this->assertSame(['1000.00', '300.00', '1300.00', '130.00', '1170.00', '10.00', 'ok'], $status($saved));
        $this->assertSame([['start' => '2026-11-27', 'end' => '2026-12-24'], 'TRY', false], [$saved['period'], $saved['currency'], $saved['rollover']['provisional']]);
        $this->assertSame($saved, $read());
        $this->assertSame($saved, collect($this->getJson('/api/v1/budgets')->assertOk()->json('data'))->firstWhere('id', $budget->id));

        // Aşım bütün sınırı tüketti: sıfıra bölünmez, aşılmış sayılır.
        $this->spend('1300', '2026-11-01');
        $this->assertSame(['1000.00', '-1000.00', '0.00', '130.00', '-130.00', '100.00', 'exceeded'], $status($read()));
        // Sınır sıfır ve harcama yoksa aşılmamıştır.
        Transaction::where('date', '2026-11-27')->delete();
        $this->assertSame(['1000.00', '-1000.00', '0.00', '0.00', '0.00', '0.00', 'ok'], $status($read()));
        // Eksi sınır.
        $this->spend('500', '2026-11-02');
        $this->assertSame(['1000.00', '-1500.00', '-500.00', '0.00', '-500.00', '100.00', 'exceeded'], $status($read()));
    }

    public function test_rule_of_a_deleted_budget_is_removed_by_category(): void
    {
        $budget = $this->budget();
        $url = '/api/v1/budget-rollovers/'.$this->clothes->id;
        $this->deleteJson($url)->assertUnauthorized();
        $this->actingAs($this->user)->putJson("/api/v1/budgets/{$budget->id}/rollover", $this->rule())->assertOk();
        $this->deleteJson("/api/v1/budgets/{$budget->id}")->assertOk();
        $this->actingAs(User::factory()->create())->deleteJson($url)->assertNotFound()->assertJsonPath('code', 'not_found');

        $this->actingAs($this->user)->deleteJson($url)->assertOk();
        $this->assertSame(0, BudgetRollover::count());
        $this->deleteJson($url)->assertNotFound();
    }

    public function test_previous_budgets_are_copied_once(): void
    {
        $url = '/api/v1/budgets/copy';
        $this->postJson($url, ['month' => '2026-12'])->assertUnauthorized();
        $this->budget('2026-11', '750.50');
        $this->budget('2026-11', '999', User::factory()->create());

        $this->actingAs($this->user);
        foreach ([[], ['month' => '2026-13'], ['month' => '1999-12'], ['month' => ['2026-12']]] as $bad) {
            $this->postJson($url, $bad)->assertUnprocessable()->assertJsonValidationErrors('month');
        }
        $this->postJson($url, ['month' => '2026-12'])->assertOk()->assertExactJson(['message' => 'Geçen aydan 1 bütçe kopyalandı.', 'data' => ['copied' => 1]]);
        $this->postJson($url, ['month' => '2026-12'])->assertOk()->assertJsonPath('data.copied', 0);
        $this->assertSame([['2026-12', '750.50']], Budget::where('user_id', $this->user->id)->whereDate('month', '2026-12-01')->get()->map(fn (Budget $b) => [$b->month->format('Y-m'), $b->amount->toDecimal()])->all());
    }

    public function test_period_totals_follow_the_period_and_the_main_currency(): void
    {
        $this->salaryDay(15, 'none');
        $this->spend('100', '2026-11-14'); // Önceki dönem.
        $this->spend('250.25', '2026-11-15');
        Transaction::create(['user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $this->clothes->id, 'type' => 'income', 'amount' => '200', 'date' => '2026-12-01']);
        Transaction::create(['user_id' => $this->user->id, 'account_id' => Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD'])->id, 'category_id' => $this->clothes->id, 'type' => 'expense', 'amount' => '999', 'date' => '2026-12-01']);

        $this->getJson('/api/v1/budget-periods/current')->assertOk()
            ->assertJsonPath('data.start', '2026-11-15')
            ->assertJsonPath('data.totals', ['currency' => 'TRY', 'income' => '200.00', 'expense' => '250.25', 'net' => '-50.25']);
    }

    /** Aralığın 10'u: 310 harcama, 100'ü ileri tarihli. Hız (210 × 31 / 10) + 100 = 751. */
    public function test_pace_and_the_steps_behind_the_carry(): void
    {
        $this->budget('2026-10');
        $this->budget('2026-11');
        $budget = $this->budget('2026-12', '700');
        $this->spend('400', '2026-10-05');
        $this->spend('1200', '2026-11-05');
        $this->actingAs($this->user)->putJson("/api/v1/budgets/{$budget->id}/rollover", $this->rule(['starts' => '2026-10']))->assertOk();
        $this->spend('210', '2026-12-10');
        $this->spend('100', '2026-12-20');

        $list = collect($this->getJson('/api/v1/budgets')->assertOk()->json('data'));
        $row = $list->firstWhere('id', $budget->id);
        $this->assertSame([
            ['month' => '2026-10', 'limit' => '1000.00', 'carried' => '0.00', 'spent' => '400.00', 'next' => '600.00'],
            ['month' => '2026-11', 'limit' => '1000.00', 'carried' => '600.00', 'spent' => '1200.00', 'next' => '400.00'],
        ], $row['rollover']['steps']);
        // Sınır 700 + 400; kalan 790, bugün dahil 22 gün.
        $this->assertSame(['projected' => '751.00', 'daily_left' => '35.90', 'upcoming' => '100.00', 'fast' => false], $row['pace']);
        $this->assertSame([null, null], $list->where('month', '!=', '2026-12')->pluck('pace')->all(), 'Kapanan dönemde tahmin yok');

        $this->deleteJson("/api/v1/budgets/{$budget->id}/rollover")->assertOk();
        $this->assertTrue($this->getJson("/api/v1/budgets/{$budget->id}")->json('data.pace.fast'), '751 > 700');
    }
}
