<?php

namespace Tests\Feature;

use App\Actions\Recurring\SettleOccurrence;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\EmergencyFundSetting;
use App\Models\FinancialHealthSnapshot;
use App\Models\PersonalDebt;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Debts\Loans;
use App\Services\Health\FinancialHealth;
use App\Support\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Finansal sağlık puanı (ADR 0061): bileşenler, eksik veri, geçmiş, sayfa ve API. */
class FinancialHealthTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-07-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '10000']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Genel']);
    }

    private function move(string $type, string $amount, string $date, ?Account $account = null): void
    {
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => ($account ?? $this->bank)->id, 'category_id' => $this->category->id, 'type' => $type, 'amount' => $amount, 'currency' => 'TRY', 'date' => $date]);
    }

    /** @param  array<string, array{0: string, 1: string}>  $months  ay => [gelir, gider] */
    private function months(array $months): void
    {
        foreach ($months as $month => [$income, $expense]) {
            if ($income !== '0') {
                $this->move('income', $income, $month.'-01');
            }
            if ($expense !== '0') {
                $this->move('expense', $expense, $month.'-15');
            }
        }
    }

    /** @return array<string, mixed> */
    private function health(): array
    {
        return app(FinancialHealth::class)->for($this->user->id, 'TRY', BusinessDate::today());
    }

    /** @return array<string, int|null> */
    private function scores(): array
    {
        return array_map(fn (array $c) => $c['score'], $this->health()['components']);
    }

    private function loan(int $installment): void
    {
        app(Loans::class)->create($this->user->id, ['name' => 'Kredi', 'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'currency' => 'TRY',
            'principal_minor' => $installment * 11, 'installment_minor' => $installment, 'installment_count' => 12, 'paid_count' => 0, 'opened_on' => '2026-07-10', 'first_due_on' => '2026-08-10'], null, null);
    }

    public function test_weights_are_complete_and_empty_account_has_no_score(): void
    {
        $this->assertSame(100, array_sum(config('financial_health.weights')));
        $h = $this->health();
        $this->assertSame([null, 0, 0], [$h['score'], $h['coverage'], $h['months']]);
        $this->assertSame([], array_filter($h['components'], fn (array $c) => $c['score'] !== null));
        $this->assertSame([[], [], []], [$h['strengths'], $h['risks'], $h['suggestions']]);
        $this->actingAs($this->user)->get('/financial-health')->assertOk()->assertSee(__('health.insufficient'))->assertSee(__('health.noData'))->assertSee(__('health.history.empty'))->assertDontSee('/ 100');
    }

    public function test_missing_components_are_left_out_instead_of_counting_as_zero(): void
    {
        // Yalnızca nakit akışı 100, borç 100, birikim 100: kapsam 60, puan 100.
        $this->months(['2026-04' => ['10000', '5000'], '2026-05' => ['10000', '5000'], '2026-06' => ['10000', '5000']]);
        $h = $this->health();
        $this->assertSame(['cash_flow' => 100, 'debt_load' => 100, 'emergency_fund' => null, 'savings_rate' => 100, 'budget_discipline' => null, 'payment_regularity' => null], $this->scores());
        $this->assertSame([100, 60, 3], [$h['score'], $h['coverage'], $h['months']]);
        $this->assertSame(['no_expense_class', 'no_budget', 'few_payments'], array_values(array_filter(array_column($h['components'], 'reason'))));
    }

    public function test_negative_cash_flow_and_a_user_without_income(): void
    {
        $this->months(['2026-05' => ['8500', '10000'], '2026-06' => ['8500', '10000']]);
        // Karşılama %85: (8500−7000)/3000 = 50. Birikim eksi: 0.
        $this->assertSame([50, 0], [$this->scores()['cash_flow'], $this->scores()['savings_rate']]);
        $this->assertContains('savings_rate', $this->health()['risks']);

        Transaction::where('type', 'income')->delete();
        $this->loan(100000);
        $h = $this->health();
        $this->assertSame([null, null, null], [$h['components']['cash_flow']['score'], $h['components']['debt_load']['score'], $h['components']['savings_rate']['score']]);
        $this->assertSame('no_income', $h['components']['debt_load']['reason']);
        $this->assertNull($h['score']);
    }

    public function test_income_without_expense_and_a_single_month(): void
    {
        $this->months(['2026-06' => ['10000', '0']]);
        $this->assertNull($this->scores()['cash_flow']);
        $this->months(['2026-05' => ['10000', '0']]);
        $this->assertSame([100, 100], [$this->scores()['cash_flow'], $this->scores()['savings_rate']]);
    }

    public function test_heavy_debt_is_scored_against_income(): void
    {
        $this->months(['2026-04' => ['10000', '1000'], '2026-05' => ['10000', '1000'], '2026-06' => ['10000', '1000']]);
        $this->loan(300000);
        // %30: (5000−3000)/4000 = 50.
        $h = $this->health()['components']['debt_load'];
        $this->assertSame([50, ['payments' => 300000, 'percent' => 30]], [$h['score'], $h['figures']]);
        $this->loan(400000);
        $this->assertSame(0, $this->scores()['debt_load']);
        // Taksitler henüz ödenmedi: birikim oranı borçtan etkilenmez.
        $this->assertSame(100, $this->scores()['savings_rate']);
    }

    public function test_irregular_income_is_judged_over_the_whole_period(): void
    {
        // İki ayda bir gelir: aylar tek tek bakılsa üçte biri sıfır olurdu.
        $this->months(['2026-01' => ['20000', '9000'], '2026-02' => ['0', '9000'], '2026-03' => ['20000', '9000'], '2026-04' => ['0', '9000'], '2026-05' => ['20000', '9000'], '2026-06' => ['0', '9000']]);
        $h = $this->health();
        $this->assertSame([true, 6, 100], [$h['irregular'], $h['months'], $h['components']['cash_flow']['score']]);
        // (60.000 − 54.000) / 60.000 = %10 → 50.
        $this->assertSame(50, $h['components']['savings_rate']['score']);
    }

    public function test_emergency_score_does_not_depend_on_the_chosen_target(): void
    {
        Account::factory()->create(['user_id' => $this->user->id, 'type' => 'savings', 'opening_balance' => '30000']);
        $settings = EmergencyFundSetting::create(['user_id' => $this->user->id, 'currency' => 'TRY', 'target_months' => 1, 'expense_minor' => 1000000]);
        $this->assertSame(50, $this->scores()['emergency_fund']);
        $settings->update(['target_months' => 12]);
        $this->assertSame(50, $this->scores()['emergency_fund']);
    }

    public function test_budget_discipline_uses_closed_periods_only(): void
    {
        $budget = fn (string $month, string $amount) => Budget::create(['user_id' => $this->user->id, 'category_id' => $this->category->id, 'month' => $month.'-01', 'amount' => $amount]);
        $budget('2026-07', '1');
        $this->months(['2026-05' => ['0', '1000'], '2026-06' => ['0', '1250'], '2026-07' => ['0', '900']]);
        $this->assertNull($this->scores()['budget_discipline']);
        $budget('2026-05', '1000');
        $budget('2026-06', '1000');
        // Mayıs 100; haziran %125: (12500−15000)/(−5000) = 50.
        $b = $this->health()['components']['budget_discipline'];
        $this->assertSame([75, ['kept' => 1, 'total' => 2]], [$b['score'], $b['figures']]);
    }

    public function test_only_payments_the_user_recorded_prove_regularity(): void
    {
        // Zamanlayıcının yazdığı sabit tutarlı kural kanıt değildir.
        $fixed = RecurringRule::create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount' => '100', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-02-05']);
        foreach (['2026-03-05', '2026-04-05', '2026-05-05', '2026-06-05'] as $day) {
            Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount' => '100', 'date' => $day])
                ->forceFill(['recurring_rule_id' => $fixed->id, 'recurring_occurrence_on' => $day])->save();
        }
        $this->assertNull($this->scores()['payment_regularity']);

        $bill = RecurringRule::create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount' => '100', 'amount_varies' => true, 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-04-05']);
        app(SettleOccurrence::class)->pay($this->user->id, $bill->id, '2026-04-05', '90', '2026-04-07');
        app(SettleOccurrence::class)->pay($this->user->id, $bill->id, '2026-05-05', '95', '2026-05-20');
        RecurringPending::create(['user_id' => $this->user->id, 'recurring_rule_id' => $bill->id, 'due_on' => '2026-06-05']);
        // Günü yeni gelen fatura henüz gecikmiş sayılmaz.
        RecurringPending::create(['user_id' => $this->user->id, 'recurring_rule_id' => $bill->id, 'due_on' => '2026-07-08']);
        // Arşivli hesabın bekleyeni ödenemez, gecikmiş de sayılmaz.
        $archived = Account::factory()->create(['user_id' => $this->user->id, 'archived_at' => now()]);
        $old = RecurringRule::create(['user_id' => $this->user->id, 'account_id' => $archived->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount' => '100', 'amount_varies' => true, 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-06-04']);
        RecurringPending::create(['user_id' => $this->user->id, 'recurring_rule_id' => $old->id, 'due_on' => '2026-06-04']);
        $this->assertSame(['on_time' => 1, 'total' => 3], $this->health()['components']['payment_regularity']['figures']);

        $card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card', 'statement_day' => 1, 'payment_due_days' => 10]);
        $this->move('expense', '500', '2026-05-20', $card);
        Transfer::forceCreate(['user_id' => $this->user->id, 'from_account_id' => $this->bank->id, 'to_account_id' => $card->id, 'currency' => 'TRY', 'amount_minor' => 10000, 'date' => '2026-06-11']);
        $debt = PersonalDebt::create(['user_id' => $this->user->id, 'person' => 'Deniz', 'direction' => PersonalDebt::BORROWED, 'amount_minor' => 5000, 'currency' => 'TRY', 'opened_on' => '2026-05-01', 'due_on' => '2026-06-20']);
        $debt->payments()->create(['paid_on' => '2026-06-21', 'amount_minor' => 5000]);
        $p = $this->health()['components']['payment_regularity'];
        $this->assertSame([60, ['on_time' => 3, 'total' => 5]], [$p['score'], $p['figures']]);
    }

    public function test_a_card_paid_before_its_statement_closes_is_on_time(): void
    {
        $card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card', 'statement_day' => 15, 'payment_due_days' => 10]);
        $pay = fn (int $minor, string $day) => Transfer::forceCreate(['user_id' => $this->user->id, 'from_account_id' => $this->bank->id, 'to_account_id' => $card->id, 'currency' => 'TRY', 'amount_minor' => $minor, 'date' => $day]);
        $figures = fn () => $this->health()['components']['payment_regularity']['figures'];
        foreach (['2026-03', '2026-04', '2026-05'] as $month) {
            $this->move('expense', '500', $month.'-10', $card);
            $pay(50000, $month.'-14');
        }
        // Son dönemin harcaması geçmiş ekstrelerin borcu değildir.
        $this->move('expense', '80', '2026-07-02', $card);
        $this->assertSame(['on_time' => 3, 'total' => 3], $figures());
        // Erken ödeme borcu kapatmıyorsa ve son güne kadar başka ödeme yoksa gecikmedir.
        $this->move('expense', '700', '2026-06-10', $card);
        $pay(20000, '2026-06-14');
        $this->assertSame(['on_time' => 3, 'total' => 4], $figures());
    }

    public function test_scores_stay_between_zero_and_hundred(): void
    {
        $this->months(['2026-05' => ['1', '999999'], '2026-06' => ['1', '999999']]);
        $this->loan(90000000);
        EmergencyFundSetting::create(['user_id' => $this->user->id, 'currency' => 'TRY', 'expense_minor' => 1, 'extra_minor' => 99999999999]);
        foreach ([...array_filter($this->scores(), is_int(...)), $this->health()['score']] as $score) {
            $this->assertGreaterThanOrEqual(0, $score);
            $this->assertLessThanOrEqual(100, $score);
        }
    }

    public function test_snapshots_are_written_once_a_month_and_never_backfilled(): void
    {
        $this->months(['2026-05' => ['10000', '5000'], '2026-06' => ['10000', '5000']]);
        $demo = User::factory()->create(['is_demo' => true]);
        $idle = User::factory()->create();
        $this->artisan('finance:record-health')->expectsOutputToContain('1 finansal sağlık kaydı')->assertSuccessful();
        $this->artisan('finance:record-health')->expectsOutputToContain('0 finansal sağlık kaydı')->assertSuccessful();
        $row = FinancialHealthSnapshot::sole();
        $this->assertSame([$this->user->id, '2026-07-01', 100, 60, null], [$row->user_id, $row->month->toDateString(), $row->score, $row->coverage, $row->components['budget_discipline']]);
        $this->assertSame(0, FinancialHealthSnapshot::whereIn('user_id', [$demo->id, $idle->id])->count());

        $this->actingAs($this->user)->getJson('/api/v1/financial-health')->assertOk()->assertJsonPath('data.change_6_months', null);
        FinancialHealthSnapshot::create(['user_id' => $this->user->id, 'currency' => 'TRY', 'month' => '2026-01-01', 'version' => 1, 'score' => 80, 'coverage' => 100, 'components' => []]);
        FinancialHealthSnapshot::create(['user_id' => $this->user->id, 'currency' => 'TRY', 'month' => '2025-07-01', 'version' => 99, 'score' => 10, 'coverage' => 100, 'components' => []]);
        // Eski sürümün puanıyla karşılaştırılmaz.
        $this->getJson('/api/v1/financial-health')->assertJsonPath('data.change_6_months', 20)->assertJsonPath('data.change_12_months', null)->assertJsonPath('data.score', 100);
        $this->getJson('/api/v1/financial-health/history')->assertOk()->assertJsonPath('data.*.month', ['2025-07', '2026-01', '2026-07']);
        $this->actingAs($idle)->getJson('/api/v1/financial-health/history')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_page_in_both_languages_and_privacy_mode(): void
    {
        $this->months(['2026-04' => ['10000', '9000'], '2026-05' => ['10000', '9000'], '2026-06' => ['10000', '9000']]);
        $this->actingAs($this->user)->get('/financial-health')->assertOk()->assertSee('88')->assertSee('/ 100')->assertSee('₺1.000,00');
        $this->withCookie('privacy', 'on')->get('/financial-health')->assertOk()->assertSee('•••')->assertDontSee('₺1.000')->assertDontSee('%10 ')->assertDontSee('>88<', false);
        $this->user->update(['locale' => 'en']);
        $this->withCookie('privacy', 'off')->get('/financial-health')->assertOk()->assertSee('not an official credit score');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/financial-health')->assertUnauthorized();
    }
}
