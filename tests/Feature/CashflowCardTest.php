<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\SpendingPlanSetting;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Cards\CashLine;
use App\Services\Planning\CashflowForecast;
use App\Services\Planning\SpendingPlan;
use App\Support\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

/** Nakit akışında kart harcaması son ödeme gününde düşer (ADR 0074). */
class CashflowCardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-03-20 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = $this->account(['opening_balance' => '10000']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id]);
    }

    /** @param  array<string, mixed>  $data */
    private function account(array $data): Account
    {
        return Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'opening_balance' => '0', ...$data]);
    }

    /** @param  array<string, mixed>  $data */
    private function card(array $data = []): Account
    {
        return $this->account(['name' => 'Bonus', 'type' => 'credit_card', 'statement_day' => 15, 'payment_due_days' => 10, ...$data]);
    }

    private function spend(Account $account, int $minor, string $date, string $type = 'expense'): void
    {
        Transaction::forceCreate(['user_id' => $this->user->id, 'account_id' => $account->id, 'category_id' => $this->category->id,
            'type' => $type, 'amount_minor' => $minor, 'currency' => $account->currency, 'date' => $date]);
    }

    /** @return array<string, mixed> */
    private function forecast(int $days = 30, string $currency = 'TRY'): array
    {
        return array_column(app(CashLine::class)->forecasts($this->user->id, $days, BusinessDate::today()), null, 'currency')[$currency];
    }

    /** @param  array<string, mixed>  $forecast */
    private static function on(array $forecast, string $date): int
    {
        return array_column($forecast['points'], 'expected_minor', 'date')[$date];
    }

    public function test_statement_leaves_the_account_on_its_due_date(): void
    {
        // Geçmişteki aylara yazılan harcama günlük ortalamaya girer; burada yalnızca bu ay var.
        $this->spend($this->card(), 300000, '2026-03-05');
        $f = $this->forecast();

        $this->assertSame([700000, 1000000], [$f['start_minor'], $f['start_cash_minor']]);
        $this->assertSame([1000000, 1000000, 700000], [self::on($f, '2026-03-20'), self::on($f, '2026-03-24'), self::on($f, '2026-03-25')]);
        $this->assertSame([['2026-03-25', 300000, false]], array_map(fn (array $p) => [$p['date'], $p['amount_minor'], $p['estimated']], $f['card_payments']));
        $this->assertSame([0, 700000, ['date' => '2026-03-25', 'minor' => 700000]], [$f['card_debt_after_minor'], $f['end_minor']['expected'], $f['lowest']]);
    }

    public function test_planned_card_item_leaves_with_its_statement(): void
    {
        $card = $this->card();
        RecurringRule::create(['user_id' => $this->user->id, 'account_id' => $card->id, 'category_id' => $this->category->id, 'type' => 'expense',
            'amount' => '200', 'description' => 'Dizi', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-04-01']);
        $f = $this->forecast(60);

        // 1 Nisan → 15 Nisan ekstresi → 25 Nisan; 1 Mayıs'ınki 25 Mayıs, dönemden sonra.
        $this->assertSame([1000000, 1000000, 980000, 980000], array_map(fn (string $d) => self::on($f, $d), ['2026-04-01', '2026-04-24', '2026-04-25', '2026-05-19']));
        $this->assertSame([true, true], array_column($f['items'], 'on_card'));
        $this->assertSame([20000, true], [$f['card_debt_after_minor'], $f['card_payments'][0]['estimated']]);
        $this->assertSame(40000, $f['planned_expense_minor']);
    }

    public function test_debt_due_after_the_period_is_shown_and_never_safe_to_spend(): void
    {
        // Açık dönem: 15 Nisan'da kesilir, 25 Nisan'da ödenir; 30 günlük görünüm 19 Nisan'da biter.
        $this->spend($this->card(), 900000, '2026-03-18');

        $this->assertSame([1000000, 900000], [$this->forecast()['end_minor']['expected'], $this->forecast()['card_debt_after_minor']]);
        $this->actingAs($this->user)->get('/cashflow')->assertOk()
            ->assertSee(__('cashflow.summary.cardAfter', ['amount' => '₺9.000,00', 'net' => '₺1.000,00']))
            ->assertViewHas('chart', fn (array $chart) => $chart['safe'] === 100000);
        // Genel bakıştaki sonuç bu net tutardır.
        $this->get('/')->assertOk()->assertViewHas('cash', fn (array $cash) => $cash[0]['end_minor']['expected'] === 100000);
    }

    public function test_card_without_a_statement_day_is_due_today(): void
    {
        $this->spend($this->card(['statement_day' => null, 'payment_due_days' => null]), 300000, '2026-03-18');
        $f = $this->forecast();

        $this->assertSame([1000000, 700000, 0], [$f['start_cash_minor'], $f['points'][0]['expected_minor'], $f['card_debt_after_minor']]);
        $this->assertSame([['2026-03-20', 300000, true]], array_map(fn (array $p) => [$p['date'], $p['amount_minor'], $p['estimated']], $f['card_payments']));
    }

    public function test_overpaid_card_is_not_cash(): void
    {
        $this->card(['opening_balance' => '500']);
        $f = $this->forecast();

        $this->assertSame([1050000, 1000000, 1000000, -50000], [$f['start_minor'], $f['start_cash_minor'], $f['end_minor']['expected'], $f['card_debt_after_minor']]);
        $this->assertSame([], $f['card_payments']);
    }

    public function test_overpayment_covers_the_next_statements_first(): void
    {
        $card = $this->card(['opening_balance' => '500']);
        $this->spend($card, 80000, '2026-04-02'); // 25 Nisan'da ödenir.
        $this->spend($card, 10000, '2026-04-20', 'income'); // İade: 25 Mayıs ekstresi eksi, para dönmez.
        $f = $this->forecast(90);

        $this->assertSame([['2026-04-25', 30000]], array_map(fn (array $p) => [$p['date'], $p['amount_minor']], $f['card_payments']));
        $this->assertSame([1000000, 1000000, 970000, 970000, -10000], [self::on($f, '2026-03-20'), self::on($f, '2026-04-24'), self::on($f, '2026-04-25'), $f['end_minor']['expected'], $f['card_debt_after_minor']]);
    }

    public function test_spending_plan_uses_the_overpayment_too(): void
    {
        $card = $this->card(['opening_balance' => '500']);
        $this->spend($card, 80000, '2026-04-02');
        SpendingPlanSetting::create(['user_id' => $this->user->id, 'currency' => 'TRY', 'source' => 'date', 'payday' => '2026-05-01']);
        $plan = app(SpendingPlan::class)->for($this->user->id, 'TRY', BusinessDate::today());

        $this->assertSame([1000000, 30000, 970000, 970000], [$plan['cash_minor'], $plan['payments']['cards'], $plan['free_minor'], $plan['lowest']['minor']]);
    }

    public function test_currencies_stay_apart(): void
    {
        $this->account(['currency' => 'USD', 'opening_balance' => '100']);
        $this->spend($this->card(['currency' => 'USD']), 4000, '2026-03-05');

        $this->assertSame([[], 1000000], [$this->forecast()['card_payments'], $this->forecast()['start_cash_minor']]);
        $this->assertSame([10000, 6000, 1], [$this->forecast(30, 'USD')['start_cash_minor'], $this->forecast(30, 'USD')['end_minor']['expected'], count($this->forecast(30, 'USD')['card_payments'])]);
    }

    /** Erteleme parayı yok etmez: dönem sonu − sonraya kalan borç, kart düşülmüş tahmine eşittir. */
    public function test_nothing_is_lost_or_counted_twice(): void
    {
        $random = new Randomizer(new Mt19937(74));
        for ($round = 0; $round < 12; $round++) {
            $card = $this->card(['name' => "Kart {$round}", 'statement_day' => $random->getInt(1, 31), 'payment_due_days' => $random->getInt(1, 31), 'opening_balance' => (string) $random->getInt(-500, 200)]);
            for ($i = 0; $i < 6; $i++) {
                $this->spend($card, $random->getInt(1, 200000), BusinessDate::today()->addDays($random->getInt(-75, 40))->toDateString(), $random->getInt(0, 4) === 0 ? 'income' : 'expense');
            }
            foreach ([30, 90] as $days) {
                $f = $this->forecast($days);
                $net = array_column(app(CashflowForecast::class)->forecast($this->user->id, $days), null, 'currency')['TRY'];
                foreach (['low', 'expected', 'high'] as $line) {
                    $this->assertSame($net['end_minor'][$line], $f['end_minor'][$line] - $f['card_debt_after_minor'], "tur {$round}, {$days} gün, {$line}");
                }
                $this->assertSame(1000000, $f['start_cash_minor']);
                // Çizgi yalnızca listelenen kart ödemeleri kadar iner; hiçbir gün yükselmez.
                $this->assertSame($f['start_cash_minor'] - array_sum(array_column($f['card_payments'], 'amount_minor')), $f['end_minor']['expected'] + $f['daily_variable_minor']['expected'] * $days);
                $this->assertSame(array_diff_key($net, ['end_minor' => 1, 'lowest' => 1, 'points' => 1, 'items' => 1]), array_intersect_key($f, array_diff_key($net, ['end_minor' => 1, 'lowest' => 1, 'points' => 1, 'items' => 1])));
            }
        }
    }

    public function test_api_gives_the_same_line_and_keeps_the_balance_field(): void
    {
        $this->spend($this->card(), 300000, '2026-03-05');

        $this->actingAs($this->user)->getJson('/api/v1/cashflow/forecast?days=30')->assertOk()
            ->assertJsonPath('data.0.start_balance', '7000.00')->assertJsonPath('data.0.start_cash', '10000.00')->assertJsonPath('data.0.card_debt', '3000.00')
            ->assertJsonPath('data.0.points.0.expected', '10000.00')->assertJsonPath('data.0.points.5.expected', '7000.00')
            ->assertJsonPath('data.0.card_payments', [['date' => '2026-03-25', 'account_id' => Account::where('type', 'credit_card')->value('id'), 'title' => 'Bonus', 'amount' => '3000.00', 'estimated' => false]])
            ->assertJsonPath('data.0.card_debt_after', '0.00')->assertJsonPath('data.0.end_balance.after_cards', '7000.00');
    }

    public function test_page_lists_card_payments_and_privacy_mode_hides_them(): void
    {
        $this->spend($this->card(), 312345, '2026-03-05');

        $this->actingAs($this->user)->get('/cashflow')->assertOk()->assertSee(__('cashflow.cards.title'))->assertSee('Bonus')->assertSee('3.123,45');
        $this->withCookie('privacy', 'on')->get('/cashflow')->assertOk()->assertSee('Bonus')->assertDontSee('3.123,45');
    }

    public function test_query_count_does_not_grow_with_cards(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->forecast();

            return tap(count(DB::getQueryLog()), fn () => DB::disableQueryLog());
        };
        $this->spend($this->card(), 1000, '2026-03-05');
        $before = $count();
        foreach (range(1, 4) as $day) {
            $this->spend($this->card(['name' => "Kart {$day}", 'statement_day' => $day]), 1000, '2026-03-05');
        }

        $this->assertSame($before, $count());
    }
}
