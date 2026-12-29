<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\EmergencyFundSetting;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Categorization\ExpenseClasses;
use App\Services\Debts\Loans;
use App\Services\Planning\EmergencyFund;
use App\Support\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Acil durum fonu (ADR 0060): süre, hedef, zorunlu gider, çift sayım, sayfa ve API. */
class EmergencyFundTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $savings;

    private Account $bank;

    private Category $rent;

    private Category $fun;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-07-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->savings = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'savings', 'name' => 'Birikim', 'opening_balance' => '75000']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '10000']);
        $this->rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);
        $this->fun = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Eğlence']);
        app(ExpenseClasses::class)->save($this->user->id, [$this->rent->id => 'mandatory_fixed', $this->fun->id => 'optional_variable']);
    }

    private function spend(string $amount, string $date, ?Category $category = null): void
    {
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => ($category ?? $this->rent)->id, 'type' => 'expense', 'amount' => $amount, 'currency' => 'TRY', 'date' => $date]);
    }

    /** @param  array<string, mixed>  $data */
    private function settings(array $data): void
    {
        EmergencyFundSetting::updateOrCreate(['user_id' => $this->user->id, 'currency' => 'TRY'], $data);
    }

    /** @return array<string, mixed> */
    private function fund(string $currency = 'TRY'): array
    {
        return app(EmergencyFund::class)->for($this->user->id, $currency, BusinessDate::today());
    }

    public function test_documented_example(): void
    {
        $this->settings(['expense_minor' => 2500000, 'target_months' => 6, 'monthly_minor' => 1000000]);
        $f = $this->fund();
        $this->assertSame([7500000, 15000000, 7500000, 50, ['months' => 3, 'days' => 0]], [$f['fund_minor'], $f['target_minor'], $f['missing_minor'], $f['percent'], $f['covered']]);
        // 75.000 / 10.000 = 7,5 ay: sekizinci ayda tamamlanır.
        $this->assertSame('2027-03-10', $f['reached_on']->toDateString());
        $this->assertSame([6, ['months' => 5, 'days' => 12]], [$f['projection'][0]['months'], $f['projection'][0]['covered']]);
    }

    public function test_unknown_expense_never_becomes_an_endless_fund(): void
    {
        $this->spend('500', '2026-06-05', $this->fun);
        $f = $this->fund();
        $this->assertSame(['needs_expense', null, 'missing', 7500000], [$f['status'], $f['expense']['minor'], $f['expense']['source'], $f['fund_minor']]);
        $this->assertArrayNotHasKey('covered', $f);
        $this->actingAs($this->user)->get('/emergency-fund')->assertOk()->assertSee(__('fund.needsExpense'));
        $this->getJson('/api/v1/emergency-fund')->assertOk()->assertJsonPath('data.status', 'needs_expense')->assertJsonPath('data.figures', null)->assertJsonPath('data.expense.monthly', null);
    }

    public function test_a_month_with_only_loan_instalments_is_not_a_recorded_month(): void
    {
        $this->spend('3000', '2026-05-10', $this->rent);
        $this->spend('3000', '2026-06-10', $this->rent);
        $before = $this->fund()['expense'];
        $interest = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Faizim']);
        $loan = app(Loans::class)->create($this->user->id, ['name' => 'Kredi', 'account_id' => $this->bank->id, 'category_id' => $interest->id, 'currency' => 'TRY',
            'principal_minor' => 1200000, 'installment_minor' => 120000, 'installment_count' => 12, 'paid_count' => 0, 'opened_on' => '2026-02-05', 'first_due_on' => '2026-03-05'], null, null);
        app(Loans::class)->postDue($loan->refresh());
        $after = $this->fund()['expense'];
        // Faizin kategorisi sınıfsızdır ama faiz yaşam gideri değildir: uyarı oranına girmez.
        $this->assertSame([0, 0], [$before['unclassified_percent'], $after['unclassified_percent']]);
        // Mart ve nisanda yalnızca taksit var: ortalama 3.000 kalır, sıfırlarla 1.500'e düşmez.
        $this->assertSame([300000, 2], [$before['minor'], $before['months']]);
        $this->assertSame([300000, 2], [$after['minor'], $after['months']]);
    }

    public function test_expense_is_the_average_of_recorded_full_months(): void
    {
        // Mart kayıtsız: ortalamaya sıfır girmez. Temmuz sürüyor: girmez.
        foreach (['2026-02-03' => '10000', '2026-04-03' => '10000', '2026-05-03' => '13000', '2026-06-03' => '13001', '2026-07-03' => '99999'] as $day => $amount) {
            $this->spend($amount, $day);
        }
        $this->spend('4000', '2026-06-08', $this->fun);
        $unclassified = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Çeşitli']);
        $this->spend('12500', '2026-06-09', $unclassified);
        $e = $this->fund()['expense'];

        // 46.001 / 4 = 11.500,25; pay 12.500 / 62.501 = %19.
        $this->assertSame([1150025, 'records', 4, 19, null], [$e['minor'], $e['source'], $e['months'], $e['unclassified_percent'], $e['change']]);
        $this->assertSame(['2026-02' => 1000000, '2026-04' => 1000000, '2026-05' => 1300000, '2026-06' => 1300100], $e['history']);

        foreach (['2025-11-03', '2025-12-03', '2026-01-03'] as $day) {
            $this->spend('7000', $day);
        }
        $this->assertSame(['recent' => 1200034, 'before' => 800000], $this->fund()['expense']['change']);
        $this->actingAs($this->user)->getJson('/api/v1/emergency-fund')->assertOk()->assertJsonCount(7, 'data.expense.history')
            ->assertJsonPath('data.expense.history.0', ['month' => '2025-11', 'amount' => '7000.00'])
            ->assertJsonPath('data.expense.change', ['recent' => '12000.34', 'before' => '8000.00'])
            ->assertJsonPath('data.figures.projection', []);
    }

    public function test_loan_instalment_is_added_once_and_shown_apart(): void
    {
        $this->spend('10000', '2026-06-03');
        app(Loans::class)->create($this->user->id, ['name' => 'Kredi', 'account_id' => $this->bank->id, 'category_id' => $this->rent->id, 'currency' => 'TRY',
            'principal_minor' => 1200000, 'installment_minor' => 120000, 'installment_count' => 12, 'paid_count' => 0, 'opened_on' => '2026-05-05', 'first_due_on' => '2026-06-05'], null, null);
        // Haziran taksidinin faizi zorunlu kategoride bir gider işlemidir; yaşam giderine girmez.
        $this->assertGreaterThan(0, (int) DB::table('transactions')->whereNotNull('loan_id')->sum('amount_minor'));
        $f = $this->fund();
        $this->assertSame([1000000, 120000, 1120000], [$f['expense']['minor'], $f['loans_minor'], $f['need_minor']]);
    }

    public function test_only_chosen_positive_balances_count_and_goal_money_is_not_added(): void
    {
        $this->settings(['expense_minor' => 1000000]);
        $overdraft = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '-30000']);
        $archived = Account::factory()->archived()->create(['user_id' => $this->user->id, 'type' => 'savings', 'opening_balance' => '5000']);
        Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card', 'credit_limit' => '90000']);
        $goal = Goal::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'target_amount' => '80000']);
        $goal->forceFill(['current_amount_minor' => 7500000])->save();
        $this->assertSame(7500000, $this->fund()['fund_minor']);

        $this->actingAs($this->user);
        $this->put('/emergency-fund', ['currency' => 'TRY', 'target_months' => 3, 'account_ids' => [$this->savings->id, $this->bank->id, $overdraft->id], 'other_savings' => '1.500,00', 'monthly_expense' => '10.000'])->assertSessionHasNoErrors();
        $f = $this->fund();
        $this->assertSame([8500000, 150000, 8650000, 3000000, 0, 100], [$f['cash_minor'], $f['extra_minor'], $f['fund_minor'], $f['target_minor'], $f['missing_minor'], $f['percent']]);
        $this->put('/emergency-fund', ['currency' => 'TRY', 'target_months' => 3, 'account_ids' => [$archived->id]])->assertSessionHasErrors('account_ids.0');
    }

    public function test_chosen_portfolio_assets_are_counted_as_approximate(): void
    {
        $this->settings(['expense_minor' => 1000000]);
        DB::table('portfolio_trades')->insert(['user_id' => $this->user->id, 'symbol' => 'gram', 'side' => 'buy', 'traded_on' => '2026-07-01', 'quantity' => 100_000_000, 'price' => 60_000_000, 'fee_minor' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $f = $this->fund();
        $this->assertCount(1, $f['assets']);
        $value = $f['assets'][0]->value();
        $this->assertGreaterThan(0, $value);
        $this->assertSame([7500000, false], [$f['fund_minor'], $f['approximate']]);

        $this->actingAs($this->user)->putJson('/api/v1/emergency-fund/settings', ['currency' => 'TRY', 'assets' => ['gram']])->assertOk()->assertJsonPath('data.approximate', true);
        $this->assertSame(7500000 + $value, $this->fund()['fund_minor']);
        $this->putJson('/api/v1/emergency-fund/settings', ['currency' => 'TRY', 'assets' => ['usd']])->assertUnprocessable();
    }

    public function test_contribution_comes_from_savings_plans_unless_entered(): void
    {
        $this->settings(['expense_minor' => 2500000]);
        $this->assertSame([0, null, []], [$this->fund()['monthly_minor'], $this->fund()['reached_on'], $this->fund()['projection']]);
        $goal = Goal::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'target_amount' => '900000']);
        GoalAutosave::create(['user_id' => $this->user->id, 'goal_id' => $goal->id, 'mode' => 'fixed', 'amount_minor' => 500000, 'day' => 5, 'moves_money' => true, 'from_account_id' => $this->bank->id, 'to_account_id' => $this->savings->id, 'next_run_on' => '2026-07-05']);
        $f = $this->fund();
        $this->assertSame([500000, 'autosave', '2027-10-10'], [$f['monthly_minor'], $f['monthly_source'], $f['reached_on']->toDateString()]);
        // 75.000 + 6 × 5.000 = 105.000; ayda 25.000 ile 4 ay 6 gün.
        $this->actingAs($this->user)->getJson('/api/v1/emergency-fund')->assertJsonPath('data.figures.projection.0', ['months' => 6, 'fund' => '105000.00', 'covered_months' => 4, 'covered_days' => 6]);
        $this->settings(['monthly_minor' => 1]);
        $this->assertSame([1, 'manual', null], [$this->fund()['monthly_minor'], $this->fund()['monthly_source'], $this->fund()['reached_on']]);
    }

    public function test_linked_goal_is_created_only_on_request_and_moves_no_money(): void
    {
        $this->actingAs($this->user);
        $this->post('/emergency-fund/hedef')->assertRedirect();
        $this->assertSame(0, Goal::count());

        $this->settings(['expense_minor' => 2500000]);
        $this->post('/emergency-fund/hedef')->assertRedirect();
        $goal = Goal::firstOrFail();
        $this->assertSame([15000000, 7500000, '2027-07-10'], [$goal->target_amount->minor, $goal->current_amount->minor, $goal->end_date->toDateString()]);
        $this->assertSame([$goal->id, 7500000], [$this->fund()['goal']->id, $this->fund()['fund_minor']]);
        $this->assertDatabaseCount('transfers', 0);
        $this->post('/emergency-fund/hedef');
        $this->postJson('/api/v1/emergency-fund/goal')->assertConflict()->assertJsonPath('code', 'emergency_goal_unavailable');
        $this->assertSame(1, Goal::count());

        $goal->delete();
        $this->assertNull($this->fund()['goal']);

        $id = $this->postJson('/api/v1/emergency-fund/goal')->assertCreated()->assertJsonPath('data.target_amount', '150000.00')->json('data.id');
        $this->getJson('/api/v1/emergency-fund')->assertJsonPath('data.settings.goal_id', $id)->assertJsonPath('data.fund', '75000.00');
    }

    public function test_page_privacy_languages_and_isolation(): void
    {
        $this->settings(['expense_minor' => 2500000, 'monthly_minor' => 1000000]);
        $this->actingAs($this->user)->get('/emergency-fund')->assertOk()->assertSee('₺75.000,00')->assertSee('3 ay')->assertSee('25000,00');
        $this->withCookie('privacy', 'on')->get('/emergency-fund')->assertOk()->assertDontSee('75.000')->assertDontSee('25000')->assertDontSee('3 ay')->assertDontSee('%50');
        $this->user->update(['locale' => 'en']);
        $this->withCookie('privacy', 'off')->get('/emergency-fund')->assertOk()->assertSee('Your fund lasts')->assertSee('3 months');

        $other = User::factory()->create();
        $foreign = Account::factory()->create(['user_id' => $other->id]);
        $this->putJson('/api/v1/emergency-fund/settings', ['currency' => 'TRY', 'account_ids' => [$foreign->id]])->assertUnprocessable();
        foreach ([['target_months' => 0], ['target_months' => 37], ['monthly_expense' => '0'], ['other_savings' => '-1']] as $bad) {
            $this->putJson('/api/v1/emergency-fund/settings', ['currency' => 'TRY', ...$bad])->assertUnprocessable();
        }
        $this->putJson('/api/v1/emergency-fund/settings', ['currency' => 'TRY', 'target_months' => 3])->assertOk()
            ->assertJsonPath('data.figures.target', '75000.00')->assertJsonPath('data.settings.monthly_expense', '25000.00')->assertJsonPath('data.figures.covered_months', 3);
        $this->actingAs($other)->getJson('/api/v1/emergency-fund')->assertOk()->assertJsonPath('data.fund', '0.00');
    }
}
