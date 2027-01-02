<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use App\Models\ZakatPayment;
use App\Models\ZakatSetting;
use App\Models\ZakatYear;
use App\Notifications\PaymentReminderNotification;
use App\Services\AccountService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Zekâtın takvime, hatırlatmaya ve hesaba bağlanması (ADR 0103). */
class ZakatLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->at('2027-01-10');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr', 'payment_reminder_days' => 3]);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'type' => 'bank', 'currency' => 'TRY', 'opening_balance' => '50000.00']);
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

    /** @param  array<string, mixed>  $more */
    private function pay(array $more = []): TestResponse
    {
        return $this->actingAs($this->user)->post('/zakat/payments', ['_once' => Str::random(40), 'kind' => 'zakat', 'amount' => '4.000,50', 'paid_on' => '2027-01-08', 'note' => 'Komşu', 'account_id' => $this->bank->id, ...$more]);
    }

    public function test_giving_from_an_account_writes_one_expense_that_zakat_manages(): void
    {
        $this->pay()->assertSessionHasNoErrors();
        $expense = Transaction::sole();
        $this->assertSame(['expense', 4_000_50, '2027-01-08', 'zakat', 'Zekât', 'Zekât ve bağış', ZakatPayment::sole()->id],
            [$expense->type, $expense->amount->minor, $expense->date->toDateString(), $expense->source, $expense->description, $expense->category->name, $expense->zakat_payment_id]);
        $this->assertSame(45_999_50, app(AccountService::class)->balanceOf($this->bank)->minor);
        $this->get('/zakat')->assertOk()->assertSeeText('8 Ocak 2027 · Banka · Komşu');
        $this->get('/transactions')->assertOk()->assertSeeText('zekât');
        $this->get('/transactions/'.$expense->id.'/duzenle')->assertOk()->assertSeeText('Bu gider Zekât sayfasından yazıldı');

        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/transactions/'.$expense->id)->assertOk()->assertJsonPath('data.zakat_payment_id', $expense->zakat_payment_id);
        $this->deleteJson('/api/v1/transactions/'.$expense->id)->assertStatus(409)->assertJsonPath('code', 'zakat_managed');
        $this->artisan('finance:ledger:check')->assertSuccessful();
        DB::table('transactions')->update(['amount_minor' => 1]);
        $this->artisan('finance:ledger:check')->assertFailed()->expectsOutputToContain('zakat.links')->run();
    }

    public function test_deleting_the_record_deletes_its_expense_and_cash_gifts_touch_no_account(): void
    {
        $this->pay(['account_id' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('transactions', 0);
        $this->pay(['kind' => 'sadaka'])->assertSessionHasNoErrors();
        $payment = ZakatPayment::where('kind', 'sadaka')->sole();
        $this->delete('/zakat/payments/'.$payment->id)->assertOk();
        $this->assertDatabaseCount('transactions', 1);
        $this->delete('/zakat/payments/'.$payment->id, ['_confirmed' => '1'])->assertRedirect('/zakat');
        $this->assertSame([0, 1], [Transaction::count(), ZakatPayment::count()]);
        $this->assertSame(50_000_00, app(AccountService::class)->balanceOf($this->bank)->minor);
    }

    public function test_only_an_own_open_lira_account_is_accepted(): void
    {
        $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD', 'name' => 'Dolarım']);
        $old = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'archived_at' => now()]);
        $theirs = Account::factory()->create(['user_id' => User::factory()->create()->id, 'currency' => 'TRY']);
        foreach ([$usd->id, $old->id, $theirs->id, 'x'] as $id) {
            $this->pay(['account_id' => $id])->assertSessionHasErrors('account_id');
        }
        $this->assertDatabaseCount('zakat_payments', 0);
        $this->assertStringNotContainsString('value="'.$usd->id.'" ', (string) Str::of($this->get('/zakat')->getContent())->match('/<select[^>]*name="account_id".*?<\/select>/s'));
    }

    public function test_the_day_is_on_the_calendar_until_the_year_is_settled(): void
    {
        ZakatSetting::create(['user_id' => $this->user->id, 'started_on' => '2026-02-08']); // 354 gün: 28 Ocak 2027.
        $this->actingAs($this->user)->get('/calendar?ay=2027-01&gun=2027-01-28')->assertOk()->assertSeeText('Zekât günü')->assertSeeText('Kamerî yılın dolduğu gün')->assertSee('/zakat"', false);
        Sanctum::actingAs($this->user);
        $event = collect($this->getJson('/api/v1/calendar?month=2027-01')->assertOk()->json('data.events'))->firstWhere('kind', 'zakat_due');
        $this->assertSame(['2027-01-28', null, 2027], [$event['date'], $event['amount'], $event['ref_id']]);

        ZakatYear::create(['user_id' => $this->user->id, 'due_on' => '2027-01-28', 'recorded_on' => '2027-01-28', 'nisab_minor' => 1, 'assets_minor' => 1, 'debts_minor' => 0, 'amount_minor' => 1]);
        $this->assertNotContains('zakat_due', array_column($this->getJson('/api/v1/calendar?month=2027-01')->json('data.events'), 'kind'));
    }

    public function test_it_is_reminded_fifteen_days_before_and_on_the_day_once_each(): void
    {
        ZakatSetting::create(['user_id' => $this->user->id, 'started_on' => '2026-02-08']);
        $expected = [
            '2027-01-12' => null,
            '2027-01-13' => ['Yaklaşıyor: Zekât günü', 'Zekât günün yaklaşıyor', 'Zekât günü: 28.01.2027 (15 gün sonra); hesabını Zekât sayfasında görebilirsin'],
            '2027-01-27' => null,
            '2027-01-28' => ['Bugün: Zekât günü', 'Bugün zekât günün', 'Zekât günü: bugün; yılın zekâtını Zekât sayfasında kesinleştirebilirsin'],
            '2027-01-29' => null,
        ];
        foreach ($expected as $day => $texts) {
            Notification::fake();
            $this->at($day);
            $this->artisan('finance:send-payment-reminders')->assertSuccessful();
            $this->artisan('finance:send-payment-reminders')->assertSuccessful();
            if ($texts === null) {
                Notification::assertNothingSent();

                continue;
            }
            Notification::assertSentToTimes($this->user, PaymentReminderNotification::class, 1);
            Notification::assertSentTo($this->user, PaymentReminderNotification::class, function (PaymentReminderNotification $n) use ($texts) {
                $data = $n->toArray($this->user);
                $this->assertSame($texts, [$n->toMail($this->user)->subject, $data['title'], $data['body']]);

                return true;
            });
        }
    }
}
