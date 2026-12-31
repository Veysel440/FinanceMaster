<?php

namespace Tests\Feature;

use App\Actions\Transfers\CreateTransfer;
use App\Models\Account;
use App\Models\Category;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\PersonalDebt;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Models\SpendingPlanSetting;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Cards\TrackedPayoff;
use App\Services\Debts\Loans;
use App\Services\Planning\SpendingPlan;
use App\Support\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Harcama planı (ADR 0059): limit, gelir günü, kart ve birikim kuralları, sayfa ve API. */
class SpendingPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-04-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = $this->account('32500');
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Genel']);
    }

    /** @param  array<string, mixed>  $data */
    private function account(string $balance, array $data = []): Account
    {
        return Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => $balance, ...$data]);
    }

    /** @param  array<string, mixed>  $data */
    private function settings(array $data): void
    {
        SpendingPlanSetting::updateOrCreate(['user_id' => $this->user->id, 'currency' => $data['currency'] ?? 'TRY'], $data);
    }

    private function payday(string $date): void
    {
        $this->settings(['source' => 'date', 'payday' => $date]);
    }

    /** @param  array<string, mixed>  $data */
    private function rule(string $amount, string $start, string $type = 'expense', array $data = []): RecurringRule
    {
        return RecurringRule::create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'type' => $type,
            'amount' => $amount, 'description' => 'Kural', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => $start, ...$data]);
    }

    private function move(string $amount, string $date, string $type = 'expense', ?Account $account = null): Transaction
    {
        $account ??= $this->bank;

        return Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $account->id, 'category_id' => $this->category->id, 'type' => $type, 'amount' => $amount, 'currency' => $account->currency, 'date' => $date]);
    }

    /** @return array<string, mixed> */
    private function plan(string $currency = 'TRY'): array
    {
        return app(SpendingPlan::class)->for($this->user->id, $currency, BusinessDate::today());
    }

    public function test_free_amount_and_daily_limit_follow_the_documented_example(): void
    {
        $this->settings(['source' => 'date', 'payday' => '2026-04-28', 'reserve_minor' => 260000, 'savings_minor' => 400000]);
        $this->rule('14200', '2026-04-13');
        $p = $this->plan();

        $this->assertSame(['ok', 'date', 18, 3250000, 1420000, 400000, 260000], [$p['status'], $p['source'], $p['days'], $p['cash_minor'], $p['payments']['bills'], $p['savings_minor'], $p['reserve_minor']]);
        $this->assertSame([1170000, 65000, 455000, null], [$p['free_minor'], $p['daily_minor'], $p['weekly_minor'], $p['limited_by']]);
        $this->assertSame('2026-04-27', $p['end']->toDateString());
    }

    public function test_the_limit_covers_a_payment_that_comes_before_the_income(): void
    {
        $this->bank->update(['opening_balance' => '3000']);
        $this->payday('2026-04-30');
        $this->rule('2000', '2026-04-14');
        $this->move('10000', '2026-04-19', 'income');
        $p = $this->plan();

        // Serbest 11.000 / 20 gün = 550 olurdu; ama 18 Nisan'a kadar 9 günde yalnızca 1.000 var.
        $this->assertSame([1100000, 11111, '2026-04-18'], [$p['free_minor'], $p['daily_minor'], $p['limited_by']]);
        $this->assertSame(['TRY', 1000000], [$p['currency'], $p['income_minor']]);

        $balance = 300000;
        for ($day = 10; $day < 30; $day++) {
            $balance += match ($day) {
                14 => -200000, 19 => 1000000, default => 0
            } - $p['daily_minor'];
            $this->assertGreaterThanOrEqual(0, $balance, "{$day} Nisan");
        }
    }

    public function test_usual_spending_is_counted_once_and_only_in_the_one_off_amount(): void
    {
        $this->payday('2026-04-20');
        // Ayda 3.000: Ocak, Şubat, Mart. Ortanca günlük Ocak ya da Mart: 3000/31 = 96,77.
        foreach (['2026-01-10', '2026-02-10', '2026-03-10'] as $day) {
            $this->move('3000', $day);
        }
        $p = $this->plan();
        $this->assertSame(2350000, $p['cash_minor']);
        $this->assertSame([2350000, 235000], [$p['free_minor'], $p['daily_minor']]);
        $rate = $p['usual_daily_minor'];
        $this->assertGreaterThan(9000, $rate);
        // Bugünden 19 Nisan'a: 10 günlük alışılmış harcama bir kez düşülür.
        $this->assertSame(2350000 - 10 * $rate, $p['extra_minor']);

        // Bugünkü harcama limiti değiştirmez, ek tutarı azaltır; serbest tutar kalan paradır.
        $this->move('1000', '2026-04-10');
        $after = $this->plan();
        $this->assertSame([235000, 100000, 2250000], [$after['daily_minor'], $after['today_spent_minor'], $after['free_minor']]);
        $this->assertSame(2250000 - 9 * $rate, $after['extra_minor']);
    }

    public function test_card_debt_leaves_on_its_due_day_and_is_not_cash(): void
    {
        $card = $this->account('0', ['type' => 'credit_card', 'statement_day' => 5, 'payment_due_days' => 10, 'credit_limit' => '50000', 'name' => 'Kart']);
        $this->move('2000', '2026-04-02', 'expense', $card);
        $this->move('700', '2026-04-08', 'expense', $card);
        $this->payday('2026-04-25');
        $p = $this->plan();

        // Kart limiti ve kart borcu eldeki parayı değiştirmez; 5 Nisan ekstresi 15 Nisan'da, 8 Nisan harcaması 15 Mayıs'ta.
        $this->assertSame([3250000, 200000, 3050000], [$p['cash_minor'], $p['payments']['cards'], $p['free_minor']]);
        $this->assertSame([['card', '2026-04-15', 200000, false]], array_map(fn (array $i) => [$i['kind'], $i['date'], $i['amount_minor'], $i['estimated']], $p['items']));

        // Bugün karttan harcama: bu dönemden değil, sonraki ekstreden çıkar; limit değişmez.
        $this->move('500', '2026-04-10', 'expense', $card);
        $this->assertSame([$p['daily_minor'], 50000, 200000], [$this->plan()['daily_minor'], $this->plan()['today_spent_minor'], $this->plan()['payments']['cards']]);

        $this->payday('2026-05-20');
        $this->assertSame(320000, $this->plan()['payments']['cards']);
    }

    public function test_card_without_a_statement_day_is_due_today_and_lowers_reliability(): void
    {
        $card = $this->account('-1000', ['type' => 'credit_card']);
        $this->payday('2026-04-20');
        $p = $this->plan();
        $this->assertSame([3250000, 100000, 3150000], [$p['cash_minor'], $p['payments']['cards'], $p['free_minor']]);
        $this->assertContains('card_day', $p['reliability']['reasons']);

        // Fazla ödenmiş kart nakit değildir.
        $card->update(['opening_balance' => '900']);
        $credit = $this->plan();
        $this->assertSame([3250000, 3250000], [$credit['cash_minor'], $credit['free_minor']]);

        // Fazla ödemeden karşılanan harcama eldeki parayı azaltmaz: limit de artmaz.
        $this->move('300', '2026-04-10', 'expense', $card);
        $this->assertSame([$credit['daily_minor'], 30000], [$this->plan()['daily_minor'], $this->plan()['today_spent_minor']]);
        // 900'ün üstü borçtur; aynı gün ödense de sabahki limit değişmez.
        $this->move('1000', '2026-04-10', 'expense', $card);
        $this->assertSame([$credit['daily_minor'], 3210000], [$this->plan()['daily_minor'], $this->plan()['free_minor']]);
        Transfer::forceCreate(['user_id' => $this->user->id, 'from_account_id' => $this->bank->id, 'to_account_id' => $card->id, 'currency' => 'TRY', 'amount_minor' => 40000, 'date' => '2026-04-10']);
        $this->assertSame([$credit['daily_minor'], 3210000], [$this->plan()['daily_minor'], $this->plan()['free_minor']]);
    }

    public function test_loan_and_debt_are_cash_needs_but_a_receivable_is_not_income(): void
    {
        app(Loans::class)->create($this->user->id, ['name' => 'Kredi', 'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'currency' => 'TRY',
            'principal_minor' => 1200000, 'installment_minor' => 120000, 'installment_count' => 12, 'opened_on' => '2026-04-10', 'first_due_on' => '2026-04-17', 'paid_count' => 0], null, null);
        foreach ([PersonalDebt::BORROWED => 50000, PersonalDebt::LENT => 90000] as $direction => $minor) {
            PersonalDebt::create(['user_id' => $this->user->id, 'person' => 'Deniz', 'direction' => $direction, 'amount_minor' => $minor, 'currency' => 'TRY', 'opened_on' => '2026-04-01', 'due_on' => '2026-04-15']);
        }
        $this->payday('2026-04-20');
        $p = $this->plan();
        $this->assertSame([120000, 50000, 0, 3080000], [$p['payments']['loans'], $p['payments']['debts'], $p['income_minor'], $p['free_minor']]);
    }

    public function test_paid_bill_is_not_deducted_again_and_a_waiting_bill_is_an_estimate(): void
    {
        $this->rule('800', '2026-04-05', 'expense', ['amount_varies' => true, 'description' => 'Elektrik']);
        $rule = RecurringRule::firstOrFail();
        $rule->forceFill(['occurrence_count' => 1])->save();
        $this->payday('2026-04-30');
        $this->assertSame([0, 0], [$this->plan()['payments']['estimated'], $this->plan()['estimated_count']]);

        RecurringPending::create(['user_id' => $this->user->id, 'recurring_rule_id' => $rule->id, 'due_on' => '2026-04-05']);
        $p = $this->plan();
        $this->assertSame([80000, 0, 1, 3170000], [$p['payments']['estimated'], $p['payments']['bills'], $p['estimated_count'], $p['free_minor']]);
        $this->assertContains('estimated_bills', $p['reliability']['reasons']);
    }

    public function test_savings_count_only_when_they_leave_the_spending_accounts(): void
    {
        $savings = $this->account('90000', ['type' => 'savings']);
        $cash = $this->account('500', ['type' => 'cash']);
        $goal = Goal::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'target_amount' => '100000']);
        $auto = GoalAutosave::create(['user_id' => $this->user->id, 'goal_id' => $goal->id, 'mode' => 'fixed', 'amount_minor' => 300000, 'day' => 15, 'moves_money' => true, 'from_account_id' => $this->bank->id, 'to_account_id' => $savings->id, 'next_run_on' => '2026-04-15']);
        $this->payday('2026-04-30');
        $p = $this->plan();
        $this->assertSame([3300000, 300000, 3000000], [$p['cash_minor'], $p['savings_minor'], $p['free_minor']]);

        // Harcama hesapları arasında kalan para plandan çıkmaz.
        $auto->update(['to_account_id' => $cash->id]);
        $this->assertSame([0, 3300000], [$this->plan()['savings_minor'], $this->plan()['free_minor']]);
        $auto->update(['paused_at' => now(), 'to_account_id' => $savings->id]);
        $this->assertSame(0, $this->plan()['savings_minor']);

        // İleri tarihli transfer: birikime giden para bu dönemde harcanamaz.
        app(CreateTransfer::class)->handle($this->user->id, ['from_account_id' => $this->bank->id, 'to_account_id' => $savings->id, 'amount' => '250', 'date' => '2026-04-20']);
        app(CreateTransfer::class)->handle($this->user->id, ['from_account_id' => $this->bank->id, 'to_account_id' => $cash->id, 'amount' => '999', 'date' => '2026-04-20']);
        $this->assertSame([25000, 3275000], [$this->plan()['savings_minor'], $this->plan()['free_minor']]);

        // İleri tarihli döviz bozdurma: plana dolar değil, hesaba girecek lira yazılır.
        app(CreateTransfer::class)->handle($this->user->id, ['from_account_id' => $this->account('500', ['currency' => 'USD'])->id, 'to_account_id' => $this->bank->id, 'amount' => '100', 'to_amount' => '4125', 'date' => '2026-04-15']);
        $this->assertSame([412500], collect($this->plan()['items'])->where('type', 'income')->where('date', '2026-04-15')->pluck('amount_minor')->values()->all());
    }

    public function test_payday_order_and_edges(): void
    {
        $this->assertSame('needs_period', $this->plan()['status']);

        // Bugün gelen gelirin sonrası: bir sonraki ay.
        $salary = $this->rule('60000', '2026-04-10', 'income', ['description' => 'Maaş']);
        $p = $this->plan();
        $this->assertSame(['rule', '2026-05-10', 30, 'Maaş'], [$p['source'], $p['payday']->toDateString(), $p['days'], $p['income_title']]);

        // Yarın gelen gelir: plan bir gün, gelir bugünün parası değil.
        $salary->update(['start_date' => '2026-04-11']);
        $p = $this->plan();
        $this->assertSame([1, 3250000, 3250000, 0], [$p['days'], $p['daily_minor'], $p['weekly_minor'], $p['income_minor']]);

        // Elle tarih kuraldan önce gelir; geçmişte kalınca kurala düşülür.
        $this->payday('2026-04-18');
        $this->assertSame(['date', 8], [$this->plan()['source'], $this->plan()['days']]);
        $this->payday('2026-04-09');
        $this->assertSame('rule', $this->plan()['source']);

        // Seçilen gelir daha küçük olsa da o kullanılır.
        $small = $this->rule('1000', '2026-04-20', 'income', ['description' => 'Kira geliri']);
        $this->settings(['source' => 'rule', 'recurring_rule_id' => $small->id, 'payday' => null]);
        $this->assertSame(['rule', '2026-04-20'], [$this->plan()['source'], $this->plan()['payday']->toDateString()]);
        $small->delete();
        $this->assertSame('2026-04-11', $this->plan()['payday']->toDateString());

        $this->settings(['source' => 'period', 'period_days' => 14, 'recurring_rule_id' => null]);
        $this->assertSame(['period', null, 14, '2026-04-23'], [$this->plan()['source'], $this->plan()['payday'], $this->plan()['days'], $this->plan()['end']->toDateString()]);
    }

    public function test_month_end_salary_in_february_and_leap_year(): void
    {
        $this->travelTo('2027-02-01 10:00:00');
        $rule = $this->rule('60000', '2027-01-31', 'income');
        $rule->forceFill(['occurrence_count' => 1])->save();
        $this->assertSame(['2027-02-28', 27], [$this->plan()['payday']->toDateString(), $this->plan()['days']]);

        $this->travelTo('2028-02-01 10:00:00');
        $rule->forceFill(['occurrence_count' => 13])->save();
        $this->assertSame(['2028-02-29', 28], [$this->plan()['payday']->toDateString(), $this->plan()['days']]);
    }

    public function test_detected_payday_moves_with_the_weekend_and_is_marked_as_a_guess(): void
    {
        // Ayın 15'i hafta sonuysa önceki iş günü yatan maaş.
        $this->user->forceFill(['budget_start_day' => 3])->save();
        foreach (['2025-10-15', '2025-11-14', '2025-12-15', '2026-01-15', '2026-02-13', '2026-03-13'] as $day) {
            $this->move('50000', $day, 'income');
        }
        $this->travelTo('2026-05-20 10:00:00');
        foreach (['2026-04-15', '2026-05-15'] as $day) {
            $this->move('50000', $day, 'income');
        }
        $p = $this->plan();
        $this->assertSame(['detected', '2026-06-15'], [$p['source'], $p['payday']->toDateString()]);
        $this->assertContains('payday_guess', $p['reliability']['reasons']);

        // 15 Ağustos 2026 cumartesi: 14 Ağustos cuma.
        $this->travelTo('2026-07-20 10:00:00');
        foreach (['2026-06-15', '2026-07-14'] as $day) {
            $this->move('50000', $day, 'income');
        }
        $this->assertSame('2026-08-14', $this->plan()['payday']->toDateString());
    }

    public function test_negative_balance_gives_no_limit_and_shows_the_gap(): void
    {
        $this->bank->update(['opening_balance' => '-500']);
        $this->settings(['source' => 'period', 'period_days' => 7, 'reserve_minor' => 100000]);
        $p = $this->plan();
        $this->assertSame([-50000, -150000, 0, 0, '2026-04-10'], [$p['cash_minor'], $p['free_minor'], $p['daily_minor'], $p['weekly_minor'], $p['critical_on']]);
        $this->assertNull($p['extra_minor']);
        $this->assertSame(['low', ['no_history']], [$p['reliability']['level'], $p['reliability']['reasons']]);
    }

    public function test_currencies_and_archived_accounts_stay_apart(): void
    {
        $usd = $this->account('1000', ['currency' => 'USD']);
        $this->account('700', ['archived_at' => now()]);
        $this->settings(['currency' => 'USD', 'source' => 'period', 'period_days' => 10]);
        $this->settings(['source' => 'period', 'period_days' => 10]);
        $this->assertSame([3250000, 100000], [$this->plan()['cash_minor'], $this->plan('USD')['cash_minor']]);
        $this->assertSame(10000, $this->plan('USD')['daily_minor']);

        $usd->update(['type' => 'savings']);
        $this->assertSame('no_account', $this->plan('USD')['status']);
        $this->assertSame('no_account', $this->plan('EUR')['status']);
    }

    public function test_page_saves_preferences_and_hides_amounts_in_privacy_mode(): void
    {
        $this->actingAs($this->user)->get('/spending-plan')->assertOk()->assertSee(__('plan.needsPeriod'));
        $savings = $this->account('8000', ['type' => 'savings', 'name' => 'Birikim']);
        $this->put('/spending-plan', ['currency' => 'TRY', 'source' => 'date', 'payday' => '2026-04-28', 'reserve' => '2.600,50', 'savings' => '', 'account_ids' => [$this->bank->id, $savings->id]])
            ->assertRedirect('/spending-plan?birim=TRY')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('spending_plan_settings', ['user_id' => $this->user->id, 'reserve_minor' => 260050, 'savings_minor' => null, 'payday' => '2026-04-28']);
        $this->assertSame(4050000, $this->plan()['cash_minor']);
        $this->get('/spending-plan')->assertOk()->assertSee('₺40.500,00')->assertSee('2600,50');

        $this->withCookie('privacy', 'on')->get('/spending-plan')->assertOk()->assertSee('•••')->assertDontSee('40.500')->assertDontSee('2600,50');
        // Tutar alanları gösterilmeyen form kaydedilince kayıtlı tutar silinmez; kutular boşsa varsayılana dönülür.
        $this->put('/spending-plan', ['currency' => 'TRY', 'source' => 'period', 'period_days' => 14])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('spending_plan_settings', ['reserve_minor' => 260050, 'payday' => null, 'period_days' => 14]);
        $this->assertDatabaseCount('planning_accounts', 0);
    }

    public function test_api_contract_validation_and_isolation(): void
    {
        $this->getJson('/api/v1/spending-plan')->assertUnauthorized();
        $this->actingAs($this->user);
        $this->getJson('/api/v1/spending-plan')->assertOk()->assertJsonPath('data.status', 'needs_period')->assertJsonPath('data.plan', null);
        $this->putJson('/api/v1/spending-plan/settings', ['currency' => 'TRY', 'source' => 'period', 'period_days' => 10, 'reserve' => '500.00'])->assertOk()
            ->assertJsonPath('data.settings.reserve', '500.00')->assertJsonPath('data.plan.daily_limit', '3200.00')->assertJsonPath('data.plan.free', '32000.00')->assertJsonPath('data.plan.extra_today', null);
        // Gönderilmeyen alan değişmez.
        $this->putJson('/api/v1/spending-plan/settings', ['currency' => 'TRY', 'savings' => '2000'])->assertOk()
            ->assertJsonPath('data.settings.period_days', 10)->assertJsonPath('data.plan.daily_limit', '3000.00');

        $other = User::factory()->create();
        $foreign = Account::factory()->create(['user_id' => $other->id, 'opening_balance' => '999']);
        $card = $this->account('0', ['type' => 'credit_card']);
        foreach ([$foreign->id, $card->id, $this->account('1', ['currency' => 'USD'])->id] as $id) {
            $this->putJson('/api/v1/spending-plan/settings', ['currency' => 'TRY', 'account_ids' => [$id]])->assertUnprocessable()->assertJsonValidationErrors('account_ids.0');
        }
        $theirs = RecurringRule::create(['user_id' => $other->id, 'account_id' => $foreign->id, 'category_id' => Category::factory()->create(['user_id' => $other->id])->id, 'type' => 'income', 'amount' => '10', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-04-20']);
        $this->putJson('/api/v1/spending-plan/settings', ['currency' => 'TRY', 'source' => 'rule', 'recurring_rule_id' => $theirs->id])->assertUnprocessable()->assertJsonValidationErrors('recurring_rule_id');
        foreach ([['source' => 'date'], ['source' => 'date', 'payday' => '2026-04-10'], ['source' => 'period', 'period_days' => 0], ['source' => 'x'], ['reserve' => '-1'], ['reserve' => '1.005']] as $bad) {
            $this->putJson('/api/v1/spending-plan/settings', ['currency' => 'TRY', ...$bad])->assertUnprocessable();
        }
        $this->getJson('/api/v1/spending-plan?currency=GBP')->assertUnprocessable();
        $this->assertSame(1, SpendingPlanSetting::count());
    }

    /** İzlenen borçtan çıkış planı (ADR 0084): bütün ekstre değil, plandaki tutar ayrılır. */
    public function test_a_tracked_card_plan_sets_the_payment(): void
    {
        $card = $this->account('0', ['type' => 'credit_card', 'statement_day' => 5, 'payment_due_days' => 10, 'credit_limit' => '50000', 'name' => 'Kart']);
        $other = $this->account('0', ['type' => 'credit_card', 'statement_day' => 5, 'payment_due_days' => 10, 'name' => 'Limitsiz kart']);
        $this->move('20000', '2026-04-02', 'expense', $card);
        $this->move('1000', '2026-04-02', 'expense', $other);
        $this->payday('2026-04-25');
        $before = $this->plan();
        $this->assertSame([2100000, false], [$before['payments']['cards'], $before['card_plan']]);

        $payoff = app(TrackedPayoff::class);
        $this->assertTrue($payoff->save($this->user->id, 800000, [], 'rate', BusinessDate::today()));
        $p = $this->plan();
        // 8.000 plandan, 1.000 plan dışındaki karttan; kalan 12.000 serbest kalır ve çizgi de o kadar yükselir.
        $this->assertSame([900000, true, $before['free_minor'] + 1200000], [$p['payments']['cards'], $p['card_plan'], $p['free_minor']]);
        $this->assertSame([['2026-04-15', 800000], ['2026-04-15', 100000]], array_map(fn (array $i) => [$i['date'], $i['amount_minor']], $p['items']));
        $this->assertSame(intdiv($p['free_minor'], $p['days']), $p['daily_minor']);

        $this->actingAs($this->user)->get(route('spending-plan.index'))->assertOk()->assertSee(__('plan.cardPlan'));

        // Bu ayın ödemesi yapıldı: para hesaptan çıktı, ikinci kez ayrılmaz.
        $this->travelTo('2026-04-11 10:00:00');
        Transfer::forceCreate(['user_id' => $this->user->id, 'from_account_id' => $this->bank->id, 'to_account_id' => $card->id, 'currency' => 'TRY', 'amount_minor' => 800000, 'date' => '2026-04-11']);
        $paid = $this->plan();
        $this->assertSame([100000, $p['free_minor']], [$paid['payments']['cards'], $paid['free_minor']]);

        // Uzun dönem: her ayın ödemesi kendi son ödeme gününde.
        $this->payday('2026-06-20');
        $this->assertSame([['2026-05-15', 800000], ['2026-06-15', true]], array_map(
            fn (array $i) => [$i['date'], $i['date'] === '2026-05-15' ? $i['amount_minor'] : $i['amount_minor'] > 0 && $i['amount_minor'] <= 800000],
            array_values(array_filter($this->plan()['items'], fn (array $i) => $i['kind'] === 'card' && $i['ref_id'] === $card->id)),
        ));

        // Tutar artık asgariye yetmiyorsa plan sayılmaz, ekstrenin tamamı ayrılır.
        $this->move('400000', '2026-04-11', 'expense', $card);
        $this->assertFalse($this->plan()['card_plan']);
    }
}
