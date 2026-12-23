<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\PersonalDebt;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Debts\Loans;
use App\Services\Planning\CashflowForecast;
use App\Services\Planning\FinancialCalendar;
use App\Support\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tahminin veri yeterliliği ve hesabı olmayan birimdeki borçlar (ADR 0047). */
class CashflowDataTest extends TestCase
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
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'opening_balance' => '10000']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id]);
    }

    /** @return array<string, array<string, mixed>> */
    private function forecast(int $days = 30): array
    {
        return array_column(app(CashflowForecast::class)->forecast($this->user->id, $days), null, 'currency');
    }

    private function spend(string $amount, string $date, ?Account $account = null, string $type = 'expense'): void
    {
        $account ??= $this->bank;
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $account->id, 'category_id' => $this->category->id,
            'type' => $type, 'amount' => $amount, 'currency' => $account->currency, 'date' => $date]);
    }

    private function debt(string $currency, int $minor, string $due): void
    {
        PersonalDebt::create(['user_id' => $this->user->id, 'person' => 'Deniz', 'direction' => PersonalDebt::BORROWED,
            'amount_minor' => $minor, 'currency' => $currency, 'opened_on' => '2026-04-01', 'due_on' => $due]);
    }

    public function test_debt_in_a_currency_without_an_account_is_shown_in_its_own_currency(): void
    {
        $this->debt('USD', 50000, '2026-04-20');
        $all = $this->forecast();

        $this->assertSame(['TRY', 'USD'], array_keys($all));
        $this->assertSame([false, 0, 50000, -50000], [$all['USD']['has_account'], $all['USD']['start_minor'], $all['USD']['planned_expense_minor'], $all['USD']['end_minor']['expected']]);
        $this->assertSame(['date' => '2026-04-20', 'minor' => -50000], $all['USD']['lowest']);
        $this->assertSame([true, 0], [$all['TRY']['has_account'], $all['TRY']['planned_expense_minor']]);

        $this->actingAs($this->user)->get('/cashflow?birim=USD')->assertOk()->assertSee(__('cashflow.noAccount', ['currency' => 'USD']));
        $this->actingAs($this->user)->getJson('/api/v1/cashflow/forecast')->assertJsonPath('data.1.currency', 'USD')->assertJsonPath('data.1.has_account', false);
    }

    public function test_loan_of_an_archived_account_stays_in_the_forecast_and_the_calendar(): void
    {
        $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD', 'opening_balance' => '0']);
        app(Loans::class)->create($this->user->id, [
            'account_id' => $usd->id, 'category_id' => $this->category->id, 'name' => 'Dolar', 'currency' => 'USD', 'principal_minor' => 1200000,
            'installment_minor' => 120000, 'installment_count' => 12, 'paid_count' => 0, 'opened_on' => '2026-04-10', 'first_due_on' => '2026-05-05',
        ], null, null);
        $usd->update(['archived_at' => now()]);

        $this->assertSame([120000], array_column($this->forecast()['USD']['items'], 'amount_minor'));
        $events = app(FinancialCalendar::class)->month($this->user->id, BusinessDate::today()->addMonthNoOverflow())['events'];
        $this->assertSame([['2026-05-05', 'loan', 120000]], array_map(fn (array $e) => [$e['date'], $e['kind'], $e['amount_minor']], $events));

        // Aylar sonra: yazılmamış taksitlerin toplamı bugünün gideri sayılmaz, yalnız sıradaki görünür.
        $this->travelTo('2026-10-20 10:00:00');
        $this->assertSame([['2026-11-05', 120000]], array_map(fn (array $i) => [$i['date'], $i['amount_minor']], $this->forecast()['USD']['items']));
    }

    public function test_months_without_records_are_not_counted_as_zero_spending(): void
    {
        // Yalnızca Mart kayıtlı: 3.100 ₺ / 31 gün.
        $this->spend('3100', '2026-03-12');
        $f = $this->forecast()['TRY'];

        $this->assertSame(1, $f['history_months']);
        $this->assertSame(['low' => 10000, 'expected' => 10000, 'high' => 10000], $f['daily_variable_minor']);
        $this->assertSame(300000, $f['expected_expense_minor']);
        $this->actingAs($this->user)->get('/cashflow')->assertOk()->assertSee('kayıt bulunan 1 aya dayanıyor');
    }

    public function test_recorded_month_without_expenses_is_a_real_zero(): void
    {
        $this->spend('3100', '2026-03-12');
        $this->spend('9000', '2026-02-05', type: 'income'); // Şubat kayıtlı, harcama yok.
        $f = $this->forecast()['TRY'];

        $this->assertSame(2, $f['history_months']);
        $this->assertSame(['low' => 0, 'expected' => 10000, 'high' => 10000], $f['daily_variable_minor']);
    }

    public function test_no_history_is_said_instead_of_promising_zero_spending(): void
    {
        $this->assertSame(0, $this->forecast()['TRY']['history_months']);
        $this->actingAs($this->user)->get('/cashflow')->assertOk()->assertSee('günlük harcamanız bilinmiyor');
    }

    public function test_card_spending_and_its_payment_are_counted_once(): void
    {
        $card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card', 'currency' => 'TRY', 'opening_balance' => '0', 'statement_day' => 15, 'payment_due_days' => 10]);
        $this->spend('500', '2026-04-05', $card);
        $before = $this->forecast()['TRY'];
        $this->assertSame(950000, $before['start_minor']);

        $this->actingAs($this->user)->postJson('/api/v1/transfers', ['from_account_id' => $this->bank->id, 'to_account_id' => $card->id, 'amount' => '500', 'date' => '2026-04-10'])->assertCreated();
        $this->assertSame($before['points'], $this->forecast()['TRY']['points']);
    }

    public function test_forecast_and_calendar_plan_the_same_items(): void
    {
        $this->actingAs($this->user);
        $rule = ['account_id' => $this->bank->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount' => '750', 'description' => 'Kira', 'frequency' => 'weekly', 'start_date' => '2026-04-11'];
        $this->postJson('/api/v1/recurring-rules', $rule)->assertCreated();
        $this->debt('TRY', 12345, '2026-04-25');

        $calendar = array_filter(app(FinancialCalendar::class)->month($this->user->id, BusinessDate::today())['events'], fn (array $e) => $e['planned']);
        $pick = fn (string $kind) => fn (array $e) => $e['date'].'|'.$e[$kind].'|'.$e['ref_id'].'|'.$e['amount_minor'];
        $forecast = array_map($pick('source'), $this->forecast(20)['TRY']['items']);

        $this->assertCount(4, $forecast);
        $this->assertEqualsCanonicalizing($forecast, array_values(array_map($pick('kind'), $calendar)));
    }
}
