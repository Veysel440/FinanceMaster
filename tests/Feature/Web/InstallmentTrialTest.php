<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Cards\InstallmentTrial;
use App\View\LoadChart;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Almadan önce dene (ADR 0042): yük, limit, nakit, seçenekler, yetki ve gizlilik. */
class InstallmentTrialTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Account $card;

    private Category $tech;

    private CarbonImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        $this->today = CarbonImmutable::parse('2026-12-10');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Vadesiz', 'opening_balance' => '10000']);
        $this->card = $this->makeCard();
        $this->tech = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Elektronik']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $overrides */
    private function makeCard(array $overrides = []): Account
    {
        return Account::factory()->create([
            'user_id' => $this->user->id, 'name' => 'Ana kart', 'type' => 'credit_card',
            'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000', ...$overrides,
        ]);
    }

    /** @return array<string, mixed> */
    private function trial(int $total, int $count, ?int $cash = null, ?string $date = null, ?Account $card = null): array
    {
        return app(InstallmentTrial::class)->run($card ?? $this->card, $total, $count, CarbonImmutable::parse($date ?? '2026-12-10'), $cash, $this->today);
    }

    /** @param  array<string, mixed>  $overrides */
    private function send(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->user)->from('/cards/dene')->post('/cards/dene', [
            'account_id' => $this->card->id, 'amount' => '12.000', 'installment_count' => '12', 'purchase_date' => '2026-12-10', ...$overrides,
        ]);
    }

    private function existingPlan(string $amount, int $count, string $date): void
    {
        $this->actingAs($this->user)->post('/cards/taksit', [
            '_once' => Str::random(40), 'account_id' => $this->card->id, 'category_id' => $this->tech->id,
            'amount' => $amount, 'installment_count' => (string) $count, 'purchase_date' => $date,
        ])->assertSessionHasNoErrors();
    }

    // --- Hesap ---

    public function test_money_leaves_on_the_due_date(): void
    {
        // 3 × 4.000; 1. taksit 15 Aralık ekstresi → 25 Aralık, sonra 25 Ocak ve 25 Şubat.
        $result = $this->trial(1_200_000, 3);

        $this->assertSame('short', $result['chosen']['verdict']);
        $this->assertSame('2027-02-25', $result['chosen']['first_negative']);
        $this->assertSame(['date' => '2027-02-25', 'minor' => -200_000], $result['chosen']['lowest']);
        $this->assertSame('ok', $result['base']['verdict']);
    }

    public function test_purchase_after_the_closing_day_is_paid_a_month_later(): void
    {
        $result = $this->trial(1_100_000, 2, date: '2026-12-16');

        $this->assertSame('2027-02-25', $result['chosen']['first_negative']);
    }

    public function test_card_without_statement_day_is_paid_on_the_purchase_day(): void
    {
        $card = $this->makeCard(['name' => 'Kesimsiz', 'statement_day' => null, 'payment_due_days' => null, 'credit_limit' => null]);

        $result = $this->trial(1_100_000, 2, card: $card);

        $this->assertNull($result['limit']);
        $this->assertSame('2027-01-10', $result['chosen']['first_negative']);
    }

    public function test_existing_card_debt_and_installments_move_to_their_due_dates(): void
    {
        // 1.000 borç açık dönemde (25 Aralık); kalan taksitler 25 Ocak ve 25 Şubat.
        $this->existingPlan('3.000', 3, '2026-12-10');

        $result = $this->trial(200, 2);
        $this->assertSame('ok', $result['base']['verdict']);
        $this->assertSame(['date' => '2027-02-25', 'minor' => 700_000], $result['base']['lowest']);
        $this->assertSame(100_000 + 100, $result['chosen']['peak']['minor']);
    }

    /** Ekstre borcu kendi son ödeme gününde, açık dönem borcu bir sonrakinde hesaptan çıkar. */
    public function test_statement_and_open_period_debt_leave_on_separate_days(): void
    {
        // 15 Kasım ekstresi 31 gün sonra, 16 Aralık'ta; açık dönem 15 Aralık ekstresiyle 15 Ocak'ta ödenir.
        $this->card->update(['payment_due_days' => 31]);
        // Kayıtlı ama harcamasız iki ay: hiç kayıt olmayan ay sıfır sayılmaz (ADR 0047).
        foreach (['2026-09-05', '2026-10-05'] as $date) {
            Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->tech->id, 'type' => 'income', 'amount' => '0.01', 'date' => $date]);
        }
        foreach (['2026-11-10' => '4000', '2026-12-05' => '7000'] as $date => $amount) {
            Transaction::factory()->create([
                'user_id' => $this->user->id, 'account_id' => $this->card->id, 'category_id' => $this->tech->id,
                'type' => 'expense', 'amount' => $amount, 'date' => $date,
            ]);
        }

        // 10.000 − 4.000 − 7.000: açık dönemin son ödeme gününde eksiye düşer.
        $this->assertSame('2027-01-15', $this->trial(200, 2)['base']['first_negative']);

        // Kesimsiz kartta alışveriş günü ödenir. 15'inde 10.000 yeter, ertesi gün ekstre ödenince yetmez;
        // ekstre gününde kalan 6.000'i tam kullanan alışveriş ise açık dönemin ödemesine kadar yeter.
        $noCycle = $this->makeCard(['name' => 'Kesimsiz', 'statement_day' => null, 'payment_due_days' => null, 'credit_limit' => null]);
        $this->assertSame('2026-12-16', $this->trial(2_000_000, 2, date: '2026-12-15', card: $noCycle)['chosen']['first_negative']);
        $this->assertSame('2027-01-15', $this->trial(1_200_000, 2, date: '2026-12-16', card: $noCycle)['chosen']['first_negative']);
    }

    public function test_salary_before_the_due_date_covers_the_installment(): void
    {
        RecurringRule::create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->tech->id, 'type' => 'income', 'amount' => '4000',
            'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-12-20',
        ]);

        $result = $this->trial(1_200_000, 3);

        $this->assertSame('ok', $result['chosen']['verdict']);
    }

    public function test_load_stacks_current_and_new_installments(): void
    {
        $this->existingPlan('3.000', 3, '2026-12-10');

        $result = $this->trial(1_200_000, 12);

        $this->assertCount(12, $result['months']);
        // Aralık taksiti zaten yazıldı; Ocak ve Şubat'ta 1.000 eski + 1.000 yeni.
        $this->assertSame(['month' => '2026-12', 'current' => 0, 'added' => 100_000], $result['months'][0]);
        $this->assertSame(['month' => '2027-01', 'current' => 100_000, 'added' => 100_000], $result['months'][1]);
        $this->assertSame(['month' => '2027-01', 'minor' => 200_000], $result['chosen']['peak']);
        $this->assertSame(100_000, $result['peak_before']);
        $this->assertSame('2027-11-15', $result['chosen']['ends_on']);
    }

    public function test_long_plans_extend_the_chart(): void
    {
        $result = $this->trial(3_600_000, 36);

        $this->assertCount(36, $result['months']);
        $this->assertSame(3_600_000, array_sum(array_column($result['months'], 'added')));
    }

    public function test_limit_counts_the_whole_purchase(): void
    {
        $this->assertSame(['available' => 5_000_000, 'after' => 0], $this->trial(5_000_000, 12)['limit']);
        $this->assertNotSame('limit', $this->trial(5_000_000, 12)['chosen']['verdict']);
        $this->assertSame('limit', $this->trial(5_000_001, 12)['chosen']['verdict']);
    }

    public function test_options_include_the_chosen_count_and_cash_price(): void
    {
        $result = $this->trial(600_000, 5, 570_000);

        $this->assertSame([1, 3, 5, 6, 9, 12], array_column($result['options'], 'count'));
        $this->assertSame(570_000, $result['options'][0]['total']);
        $this->assertSame(120_000, $result['options'][2]['monthly']);
        $this->assertSame(30_000, $result['cash']['extra']);
        $this->assertGreaterThan(0, $result['cash']['basis_points']);
    }

    public function test_options_that_cannot_be_split_are_left_out(): void
    {
        $this->assertSame([1, 3], array_column($this->trial(5, 3)['options'], 'count'));
    }

    /** Üst sınır gerçekten sınırdır: o tutar yeter, aylık bir kuruş fazlası yetmez. */
    public function test_max_total_is_the_tipping_point(): void
    {
        $this->existingPlan('3.000', 3, '2026-12-10');
        foreach ([2, 3, 7, 12] as $count) {
            $max = $this->trial(100_000, $count)['max_total'];
            $this->assertNotSame('short', $this->trial($max, $count)['chosen']['verdict'], "{$count} taksit");
            $this->assertSame('short', $this->trial($max + $count, $count)['chosen']['verdict'], "{$count} taksit");
        }
    }

    public function test_high_spending_makes_it_tight(): void
    {
        // Üç ayın ikisi sakin, biri yüksek: beklenen çizgi sıfır harcama, kötümser çizgi günde 100.
        // Kayıtlı ama harcamasız iki ay: hiç kayıt olmayan ay sıfır sayılmaz (ADR 0047).
        foreach (['2026-09-05', '2026-10-05'] as $date) {
            Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->tech->id, 'type' => 'income', 'amount' => '0.01', 'date' => $date]);
        }
        Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->tech->id,
            'type' => 'expense', 'amount' => '3000', 'date' => '2026-11-05',
        ]);

        $this->assertSame('tight', $this->trial(100_000, 2)['chosen']['verdict']);
    }

    public function test_other_currencies_do_not_mix(): void
    {
        $usd = $this->makeCard(['name' => 'Dolar', 'currency' => 'USD', 'credit_limit' => '1000']);
        $this->existingPlan('3.000', 3, '2026-12-10');

        $result = $this->trial(10_000, 2, card: $usd);

        $this->assertSame('USD', $result['currency']);
        $this->assertSame(0, array_sum(array_column($result['months'], 'current')));
        $this->assertSame('short', $result['chosen']['verdict']);
    }

    /** Denenen taksitler gerçekten kaydedilen planla aynı günlere ve kuruşlara düşer. */
    public function test_trial_matches_the_saved_plan(): void
    {
        $trial = $this->trial(100_001, 3);
        $this->existingPlan('1.000,01', 3, '2026-12-10');
        $plan = InstallmentPlan::firstOrFail();

        $this->assertSame($trial['chosen']['first'], $plan->schedule()->amount(1)->minor);
        $this->assertSame($trial['chosen']['monthly'], $plan->schedule()->amount(3)->minor);
        $this->assertSame($trial['chosen']['ends_on'], $plan->schedule()->date(3)->toDateString());
    }

    public function test_bars_keep_small_parts_visible_and_fit(): void
    {
        $bars = LoadChart::bars([['month' => '2026-12', 'current' => 1_000_000, 'added' => 1], ['month' => '2027-01', 'current' => 0, 'added' => 0]]);

        $this->assertSame(2, $bars[0]['added_height']);
        $this->assertLessThanOrEqual(90, $bars[0]['current_height'] + $bars[0]['added_height']);
        $this->assertSame(0, $bars[1]['current_height']);
    }

    // --- Sayfa ---

    public function test_page_shows_the_result_and_saves_nothing(): void
    {
        $this->send(['cash_price' => '11.000'])->assertRedirect('/cards/dene');

        $this->actingAs($this->user)->get('/cards/dene')->assertOk()
            ->assertSee('₺12.000,00 · 12 taksit')->assertSee('Son taksit 15 Kasım 2027')
            ->assertSee('₺38.000,00')->assertSee('Peşin mi, taksit mi?')->assertSee('%9,09');
        $this->assertSame(0, InstallmentPlan::count());
        $this->assertSame(0, Transaction::count());
    }

    public function test_first_visit_shows_the_form_only(): void
    {
        $this->actingAs($this->user)->get('/cards/dene')->assertOk()->assertSee('Tutarı yaz, sonucu gör')->assertDontSee('Kaç taksit?');
        $this->actingAs($this->user)->get('/cards')->assertOk()->assertSee('/cards/dene', false);
    }

    public function test_english_page(): void
    {
        $this->user->update(['locale' => 'en']);
        $this->send(['amount' => '12,000.00']);

        $this->actingAs($this->user->fresh())->get('/cards/dene')->assertOk()
            ->assertSee('12 instalments')->assertSee('How many instalments?')->assertDontSee('cards.trial.');
    }

    public function test_save_link_fills_the_real_form_without_the_amount_in_the_url(): void
    {
        $this->send(['amount' => '1.234,56', 'installment_count' => '9', 'purchase_date' => '2027-01-05']);

        $page = $this->actingAs($this->user)->get('/cards/dene')->assertOk();
        $this->assertStringContainsString('/cards?deneme=1#taksit-baslik', $page->getContent());
        $form = $this->actingAs($this->user)->get('/cards?deneme=1')->assertOk()->getContent();
        $this->assertStringContainsString('value="1234,56"', $form);
        $this->assertMatchesRegularExpression('/<option value="9"\s+selected/', $form);
        // Gelecekteki gün gerçek kayda taşınmaz: plan bugünden ileri açılamaz.
        $this->assertStringContainsString('value="2026-12-10"', $form);
        $this->assertStringNotContainsString('value="1234,56"', $this->actingAs($this->user)->get('/cards')->getContent());
    }

    public function test_trial_is_forgotten_once_the_purchase_is_saved(): void
    {
        $this->send();
        $this->existingPlan('12.000', 12, '2026-12-10');

        $this->actingAs($this->user)->get('/cards/dene')->assertSee('Tutarı yaz, sonucu gör');
    }

    public function test_old_trial_date_moves_to_today(): void
    {
        $this->send();
        $this->travelTo('2026-12-18 10:00:00');
        CarbonImmutable::setTestNow('2026-12-18 10:00:00');

        $this->actingAs($this->user)->get('/cards/dene')->assertOk()->assertSee('value="2026-12-18"', false);
    }

    public function test_privacy_mode_hides_amounts_and_chart(): void
    {
        $this->send(['cash_price' => '11.000']);

        $page = $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/cards/dene')->assertOk()
            ->assertDontSee('₺12.000,00')->assertDontSee('₺38.000,00')->assertDontSee('Aylara göre taksit yükü');
        $this->assertStringNotContainsString('12000,00', $page->getContent());
        $this->assertStringNotContainsString('11000,00', $page->getContent());
        $this->assertStringNotContainsString('12000,00', $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/cards?deneme=1')->assertOk()->getContent());
    }

    // --- Güvenlik ---

    public function test_invalid_input_is_rejected(): void
    {
        $other = Account::factory()->create(['user_id' => User::factory()->create()->id, 'type' => 'credit_card', 'statement_day' => 5, 'payment_due_days' => 10]);
        $archived = $this->makeCard(['name' => 'Eski', 'archived_at' => now()]);

        foreach ([
            ['account_id', (string) $other->id], ['account_id', (string) $this->bank->id], ['account_id', (string) $archived->id],
            ['amount', '0'], ['amount', '-5'], ['amount', '10,005x'], ['amount', ''], ['amount', ['1']],
            ['installment_count', '1'], ['installment_count', '37'], ['installment_count', '2.5'],
            ['purchase_date', '2026-12-09'], ['purchase_date', '2027-06-11'], ['purchase_date', 'yarın'],
            ['cash_price', '0'], ['cash_price', 'abc'],
        ] as [$field, $value]) {
            $this->send([$field => $value])->assertRedirect('/cards/dene')->assertSessionHasErrors($field);
            $this->actingAs($this->user)->get('/cards/dene')->assertOk()->assertDontSee('Kaç taksit?');
        }
        $this->send(['amount' => '0,05', 'installment_count' => '6'])->assertSessionHasErrors('amount');
        $this->send(['cash_price' => ''])->assertSessionHasNoErrors();
    }

    public function test_stored_trial_never_reaches_another_users_card(): void
    {
        $this->send();
        $stranger = User::factory()->create();
        Account::factory()->create(['user_id' => $stranger->id, 'type' => 'credit_card', 'statement_day' => 5, 'payment_due_days' => 10]);

        $this->actingAs($stranger)->get('/cards/dene')->assertOk()->assertDontSee('Kaç taksit?')->assertDontSee('Ana kart');
    }

    public function test_archived_card_drops_the_trial_and_no_card_goes_back(): void
    {
        $this->send();
        $this->card->update(['archived_at' => now()]);

        $this->actingAs($this->user)->get('/cards/dene')->assertRedirect('/cards');
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/cards/dene')->assertRedirect('/login');
        $this->post('/cards/dene')->assertRedirect('/login');
    }

    public function test_query_count_does_not_grow_with_cards_and_plans(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->trial(1_200_000, 12);

            return tap(count(DB::getQueryLog()), fn () => DB::disableQueryLog());
        };
        $this->existingPlan('3.000', 3, '2026-12-10');
        $before = $count();
        foreach (range(1, 4) as $i) {
            $this->makeCard(['name' => "Kart {$i}"]);
            $this->existingPlan('6.000', 6, '2026-12-10');
        }

        $this->assertSame($before, $count());
    }
}
