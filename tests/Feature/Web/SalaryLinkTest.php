<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\Rent;
use App\Models\SalaryEntry;
use App\Models\SalaryLink;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\PaymentReminderNotification;
use App\Services\Planning\PaymentReminders;
use App\Services\Planning\PlannedItems;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Maaşın düzenli gelire bağlanması (ADR 0101). Brüt 100.000 TL'nin 2027 netleri: ocak–şubat 77.295, mart 76.545, nisan 73.045 TL. */
class SalaryLinkTest extends TestCase
{
    use RefreshDatabase;

    private const JANUARY = 7_729_528;

    private const MARCH = 7_654_528;

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->at('2027-01-10');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr', 'payment_reminder_days' => 3]);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '1000']);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(string $day): void
    {
        $this->travelTo($day.' 10:00:00');
        CarbonImmutable::setTestNow($day.' 10:00:00');
    }

    /** @param  array<string, mixed>  $change */
    private function salary(array $change = [], ?User $user = null): RecurringRule
    {
        $user ??= $this->user;

        return RecurringRule::create([
            'user_id' => $user->id, 'account_id' => $this->bank->id, 'category_id' => Category::factory()->create(['user_id' => $user->id, 'name' => 'Maaş'])->id,
            'type' => 'income', 'amount' => '77295.28', 'description' => 'Aylık maaş', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2027-01-28', ...$change,
        ]);
    }

    private function gross(string $month, int $minor): void
    {
        SalaryEntry::create(['user_id' => $this->user->id, 'month' => $month.'-01', 'kind' => 'salary', 'gross_minor' => $minor]);
    }

    private function linked(bool $previous = false, array $change = []): SalaryLink
    {
        $this->gross('2027-01', 10_000_000);

        return SalaryLink::create(['user_id' => $this->user->id, 'recurring_rule_id' => $this->salary($change)->id, 'previous_month' => $previous]);
    }

    /** @return array<string, array{int, bool}> Ödeme günü => [kuruş, tahmini] */
    private function planned(string $until): array
    {
        $items = app(PlannedItems::class)->until($this->user->id, CarbonImmutable::parse($until), CarbonImmutable::today());

        return array_combine(array_map(fn ($i) => $i['date']->toDateString(), $items), array_map(fn ($i) => [$i['amount_minor'], $i['estimated']], $items));
    }

    public function test_the_forecast_follows_the_calculated_net_and_the_rule_stays(): void
    {
        $link = $this->linked();
        // Bir kuruşluk yuvarlama farkı yeni tutar sayılmaz.
        $this->assertSame(['2027-01-28' => [self::JANUARY, false], '2027-02-28' => [self::JANUARY, false], '2027-03-28' => [self::MARCH, true]], $this->planned('2027-03-31'));
        $this->assertSame(self::JANUARY, $link->rule->refresh()->amount->minor);
        $this->assertDatabaseCount('transactions', 0);
        $this->get('/cashflow?gun=90')->assertOk()->assertSee('Aylık maaş (tahmini)');
    }

    public function test_only_a_linked_salary_costs_the_forecast_a_query(): void
    {
        $link = $this->linked();
        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->planned('2027-03-31');

            return count(DB::getQueryLog());
        };
        $linked = $queries();
        $link->delete();
        $this->assertSame($linked - 1, $queries());
    }

    public function test_a_payment_for_the_month_before_uses_that_month(): void
    {
        $this->linked(previous: true, change: ['start_date' => '2027-02-01', 'amount' => '70000']);
        // 1 Nisan'da yatan mart maaşıdır.
        $this->assertSame(['2027-02-01' => [self::JANUARY, true], '2027-03-01' => [self::JANUARY - 1, true], '2027-04-01' => [self::MARCH, true]], $this->planned('2027-04-01'));
    }

    public function test_an_unknown_month_keeps_the_rule_and_an_ended_salary_is_not_expected(): void
    {
        $this->linked(previous: true);
        // 28 Ocak'ta yatan 2026 aralık maaşıdır: o ay için maaş yazılmamış.
        $this->assertSame(['2027-01-28' => [self::JANUARY, false]], $this->planned('2027-01-31'));
        $this->get('/salary')->assertOk()->assertSee('O ayın neti hesaplanamıyor');

        $this->gross('2027-02', 0);
        $this->assertSame(['2027-01-28', '2027-02-28'], array_keys($this->planned('2027-06-30')));
        // 2028'in kuralları yok: kural olduğu gibi sürer.
        $this->assertArrayHasKey('2028-03-28', $this->planned('2028-03-31'));
    }

    public function test_linking_offers_only_fixed_monthly_lira_income_of_the_owner(): void
    {
        $this->gross('2027-01', 10_000_000);
        $this->get('/salary')->assertOk()->assertSee('Bağlanacak bir düzenli gelir yok');

        $good = $this->salary();
        $tenant = $this->salary(['description' => 'Ev kirası']);
        Rent::create(['user_id' => $this->user->id, 'recurring_rule_id' => $tenant->id, 'started_on' => '2025-01-01']);
        $dollars = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $bad = [$tenant, $this->salary(['type' => 'expense']), $this->salary(['frequency' => 'weekly']), $this->salary(['amount_varies' => true]), $this->salary(['account_id' => $dollars->id]), $this->salary([], User::factory()->create())];
        foreach ($bad as $rule) {
            $this->put('/salary/link', ['recurring_rule_id' => $rule->id, 'previous_month' => '0'])->assertSessionHasErrors('recurring_rule_id', null, 'link');
        }
        $this->put('/salary/link', ['recurring_rule_id' => $good->id, 'previous_month' => 'x'])->assertSessionHasErrors('previous_month', null, 'link');
        $this->assertDatabaseCount('salary_links', 0);

        $this->put('/salary/link', ['recurring_rule_id' => $good->id, 'previous_month' => '1'])->assertSessionHasNoErrors()->assertRedirect('/salary#duzenli-gelir');
        $this->assertTrue(SalaryLink::sole()->previous_month);
        $this->delete('/salary/link')->assertRedirect('/salary#duzenli-gelir');
        $this->assertDatabaseCount('salary_links', 0);
        $this->assertModelExists($good);
    }

    public function test_only_the_seen_date_and_amount_can_be_approved(): void
    {
        $link = $this->linked(change: ['start_date' => '2027-03-28']);
        $this->get('/salary')->assertOk()->assertSee('Sıradaki maaşımı ₺76.545,28 yap')->assertSee('value="76545.28"', false);
        $this->withCookie('privacy', 'on')->get('/salary')->assertOk()->assertDontSee('76545.28')->assertDontSee('76.545');

        foreach ([['2027-02-28', '76545.28'], ['2027-03-28', '99999.00'], ['2027-03-28', '77295.28']] as [$on, $amount]) {
            $this->post('/salary/link/apply', ['on' => $on, 'amount' => $amount])->assertSessionHasErrors('amount', null, 'link');
        }
        $this->assertSame(self::JANUARY, $link->rule->refresh()->amount->minor);

        $this->post('/salary/link/apply', ['on' => '2027-03-28', 'amount' => '76545.28'])->assertSessionHasNoErrors();
        $this->assertSame(self::MARCH, $link->rule->refresh()->amount->minor);
        $this->get('/salary')->assertOk()->assertSee('hesaplanan netle aynı')->assertDontSee('Sıradaki maaşımı');
        // İkinci gönderim bir şey değiştirmez.
        $this->post('/salary/link/apply', ['on' => '2027-03-28', 'amount' => '76545.28'])->assertSessionHasErrors('amount', null, 'link');

        $this->at('2027-03-28');
        $this->artisan('finance:generate-recurring')->assertSuccessful();
        $this->assertSame(self::MARCH, Transaction::sole()->amount->minor);
    }

    public function test_others_and_stopped_rules_cannot_be_approved(): void
    {
        $link = $this->linked(change: ['start_date' => '2027-03-28']);
        $this->actingAs(User::factory()->create())->post('/salary/link/apply', ['on' => '2027-03-28', 'amount' => '76545.28'])->assertNotFound();
        $this->delete('/salary/link');
        $this->assertModelExists($link);

        $link->rule->update(['paused_at' => now()]);
        $this->actingAs($this->user)->post('/salary/link/apply', ['on' => '2027-03-28', 'amount' => '76545.28'])->assertSessionHasErrors('amount', null, 'link');
        $this->get('/salary')->assertOk()->assertSee('durdurulmuş ya da bitmiş');

        // Düzenli gelir silinince bağ da gider.
        $link->rule->delete();
        $this->assertModelMissing($link);
    }

    public function test_the_change_is_reminded_once_when_the_net_changes(): void
    {
        Notification::fake();
        $link = $this->linked(change: ['start_date' => '2027-02-28']);
        $due = fn (string $today) => app(PaymentReminders::class)->upcoming($this->user->id, 3, CarbonImmutable::parse($today), false, false, false, true);
        // Şubatın neti ocakla aynı: haber yok.
        $this->at('2027-02-26');
        $this->assertSame([], $due('2027-02-26'));

        $link->rule->update(['start_date' => '2027-03-28']);
        $this->assertSame([], $due('2027-03-24'));
        $this->at('2027-03-26');
        $this->assertSame([['kind' => 'salary_change', 'ref_id' => $link->id, 'due_on' => '2027-03-28', 'title' => 'Aylık maaş', 'amount_minor' => self::MARCH, 'currency' => 'TRY', 'estimated' => true]], $due('2027-03-26'));
        $this->artisan('finance:send-payment-reminders')->assertSuccessful();
        $this->artisan('finance:send-payment-reminders')->assertSuccessful();
        Notification::assertSentToTimes($this->user, PaymentReminderNotification::class, 1);
        Notification::assertSentTo($this->user, PaymentReminderNotification::class, function ($n) {
            $data = $n->toArray($this->user);

            return $data['title'] === 'Net maaşın değişiyor' && $data['body'] === 'Aylık maaş: sıradaki ödeme 28.03.2027 (2 gün sonra), yeni net 76.545,28 TRY (tahmini); Maaş ve vergi dilimi sayfasında onaylayabilirsin'
                && $n->toMail($this->user)->subject === 'Net maaşın değişiyor: Aylık maaş';
        });

        // Onaylanan değişiklik hatırlatılmaz.
        $link->rule->update(['amount' => '76545.28']);
        $this->assertSame([], $due('2027-03-26'));
    }
}
