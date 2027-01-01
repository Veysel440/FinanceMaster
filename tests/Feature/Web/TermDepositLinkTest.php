<?php

namespace Tests\Feature\Web;

use App\Jobs\SendPaymentReminders;
use App\Models\Account;
use App\Models\Category;
use App\Models\TermDeposit;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\PaymentReminderNotification;
use App\Services\AccountService;
use App\Services\NetWorth\NetWorth;
use App\Services\NetWorth\Position;
use App\Services\Planning\CashflowForecast;
use App\Services\Users\AccountEraser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Vadeli hesabın hesap, net varlık, takvim ve hatırlatma bağı (ADR 0096). */
class TermDepositLinkTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/term-deposits';

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-01-22 10:00:00');
        CarbonImmutable::setTestNow('2027-01-22 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = $this->account('Banka');
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $data */
    private function account(string $name, array $data = []): Account
    {
        return Account::factory()->create(['user_id' => $this->user->id, 'name' => $name, 'currency' => 'TRY', 'type' => 'bank', 'opening_balance' => '200000', 'created_at' => '2026-09-01 10:00:00', ...$data]);
    }

    /** @return array<string, mixed> 32 günlük hesap; iki gün önce doldu, net getirisi 3.073,97 TL. */
    private function form(array $overrides = []): array
    {
        return ['_once' => Str::random(40), 'bank' => 'Örnek Banka', 'currency' => 'TRY', 'principal' => '100.000', 'rate' => '42,5', 'tax_rate' => '',
            'opened_on' => '2026-12-19', 'matures_on' => '2027-01-20', 'account_id' => (string) $this->bank->id, ...$overrides];
    }

    /** @param  array<string, mixed>  $overrides */
    private function deposit(array $overrides = []): TermDeposit
    {
        $this->post(self::URL, $this->form($overrides))->assertSessionHasNoErrors()->assertRedirect(self::URL);

        return TermDeposit::latest('id')->firstOrFail();
    }

    private function balance(?Account $account = null): int
    {
        return app(AccountService::class)->listFor($this->user->id, includeArchived: true)->firstWhere('id', ($account ?? $this->bank)->id)->balance->minor;
    }

    private function ledgerIsClean(): void
    {
        $this->artisan('finance:ledger:check')->assertSuccessful();
    }

    public function test_the_principal_moves_and_only_the_return_is_income(): void
    {
        $deposit = $this->deposit();
        $this->assertSame(100_000_00, $this->balance());
        $this->assertSame(0, Transaction::count());
        $this->ledgerIsClean();

        $this->get(self::URL.'?kapat='.$deposit->id)->assertOk()->assertSee('<option value="'.$this->bank->id.'" selected>Banka (TRY)</option>', false);
        $this->put(self::URL.'/'.$deposit->id.'/kapat', ['closed_on' => '2027-01-20', 'received' => '103.073,97', 'account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $this->assertSame(203_073_97, $this->balance());
        $interest = Transaction::sole();
        $this->assertSame(['income', 3_073_97, '2027-01-20', $deposit->id, 'deposit', 'Vadeli hesap getirisi'],
            [$interest->type, $interest->amount->minor, $interest->date->toDateString(), $interest->term_deposit_id, $interest->source, $interest->category->name]);
        $this->assertSame([100_000_00, 100_000_00], Transfer::pluck('amount_minor')->all());
        $this->ledgerIsClean();

        // Yeniden açınca dönen para ve getirisi, silince yatan para da geri alınır.
        $this->put(self::URL.'/'.$deposit->id.'/ac')->assertSessionHasNoErrors();
        $this->assertSame([100_000_00, 0, 1], [$this->balance(), Transaction::count(), Transfer::count()]);
        $this->ledgerIsClean();
        $this->put(self::URL.'/'.$deposit->id.'/kapat', ['closed_on' => '2027-01-20', 'received' => '103.073,97', 'account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $this->delete(self::URL.'/'.$deposit->id, ['_confirmed' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([200_000_00, 0, 0, 0], [$this->balance(), Transaction::count(), Transfer::count(), TermDeposit::count()]);
        // Aynı kategori yeniden kullanılır.
        $this->assertSame(1, Category::where('system_key', Category::DEPOSIT_INTEREST)->count());
    }

    public function test_without_an_account_nothing_but_the_record_is_written(): void
    {
        $deposit = $this->deposit(['account_id' => '']);
        $this->put(self::URL.'/'.$deposit->id.'/kapat', ['closed_on' => '2027-01-20', 'received' => '103.073,97', 'account_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame([200_000_00, 0, 0], [$this->balance(), Transaction::count(), Transfer::count()]);
        $this->ledgerIsClean();
    }

    public function test_breaking_early_below_the_principal_writes_no_income(): void
    {
        $deposit = $this->deposit(['matures_on' => '2027-06-20']);
        $this->put(self::URL.'/'.$deposit->id.'/kapat', ['closed_on' => '2027-01-10', 'received' => '99.990', 'account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $this->assertSame([199_990_00, 0], [$this->balance(), Transaction::count()]);
        $this->ledgerIsClean();
    }

    public function test_renewing_passes_the_money_through_the_account(): void
    {
        $deposit = $this->deposit();
        $next = $this->form(['opened_on' => '2027-01-20', 'matures_on' => '2027-02-21', 'principal' => '103.000', 'received' => '103.073,97']);
        $this->post(self::URL.'/'.$deposit->id.'/yenile', $next)->assertSessionHasNoErrors();
        $this->assertSame([100_073_97, 3_073_97], [$this->balance(), Transaction::sole()->amount->minor]);
        $new = TermDeposit::latest('id')->firstOrFail();
        $this->assertSame([103_000_00, null], [$new->openTransfer->amount->minor, $new->closed_on]);
        $this->ledgerIsClean();

        // Yenisi reddedilirse eskisi de kapanmaz.
        $foreign = Account::factory()->create(['currency' => 'TRY', 'type' => 'bank']);
        $this->travelTo('2027-02-22 10:00:00');
        CarbonImmutable::setTestNow('2027-02-22 10:00:00');
        $this->from(self::URL)->post(self::URL.'/'.$new->id.'/yenile', $this->form(['opened_on' => '2027-02-21', 'matures_on' => '2027-03-21', 'received' => '104.000', 'account_id' => $foreign->id]))
            ->assertSessionHasErrors('account_id');
        $this->assertSame([null, 2, 3], [$new->refresh()->closed_on, TermDeposit::count(), Transfer::count()]);
    }

    public function test_editing_moves_the_principal_with_the_record(): void
    {
        $deposit = $this->deposit();
        $transfer = $deposit->open_transfer_id;
        $this->put(self::URL.'/'.$deposit->id, $this->form(['rate' => '40']))->assertSessionHasNoErrors();
        $this->assertSame($transfer, $deposit->refresh()->open_transfer_id);

        $other = $this->account('Öbür');
        $this->put(self::URL.'/'.$deposit->id, $this->form(['principal' => '50.000', 'account_id' => $other->id]))->assertSessionHasNoErrors();
        $this->assertSame([200_000_00, 150_000_00, 1], [$this->balance(), $this->balance($other), Transfer::count()]);
        $this->ledgerIsClean();

        // Arşivdeki hesabın bakiyesi sessizce değişmez; karşılığı aynı kalan düzeltme yine yazılır.
        $other->update(['archived_at' => now()]);
        $this->get(self::URL.'?duzenle='.$deposit->id)->assertOk()->assertSee('selected>Öbür (TRY)', false);
        $this->put(self::URL.'/'.$deposit->id, $this->form(['principal' => '50.000', 'rate' => '41', 'account_id' => $other->id]))->assertSessionHasNoErrors();
        $this->assertSame(4100, $deposit->refresh()->rate);
        $this->from(self::URL)->put(self::URL.'/'.$deposit->id, $this->form(['principal' => '60.000', 'account_id' => '']))->assertSessionHasErrors('form');
        $this->from(self::URL)->delete(self::URL.'/'.$deposit->id, ['_confirmed' => '1'])->assertSessionHasErrors('form');
        $this->assertSame([50_000_00, 1], [$deposit->refresh()->principal_minor, Transfer::count()]);
    }

    public function test_cards_other_currencies_and_other_people_s_accounts_are_refused(): void
    {
        $foreign = Account::factory()->create(['currency' => 'TRY', 'type' => 'bank']);
        foreach ([$this->account('Kart', ['type' => 'credit_card']), $this->account('Dolar', ['currency' => 'USD']), $this->account('Eski', ['archived_at' => now()]), $foreign] as $account) {
            $this->from(self::URL)->post(self::URL, $this->form(['account_id' => $account->id]))->assertSessionHasErrors('account_id');
        }
        $this->assertSame([0, 0], [TermDeposit::count(), Transfer::count()]);
        $this->deposit(['currency' => 'USD', 'principal' => '1.000', 'account_id' => Account::where('name', 'Dolar')->value('id')]);
        $this->assertSame('USD', Transfer::sole()->currency);
        $this->ledgerIsClean();
    }

    public function test_linked_records_are_managed_from_the_deposit(): void
    {
        $deposit = $this->deposit();
        $this->put(self::URL.'/'.$deposit->id.'/kapat', ['closed_on' => '2027-01-20', 'received' => '103.073,97', 'account_id' => $this->bank->id])->assertSessionHasNoErrors();
        [$transfer, $interest] = [Transfer::firstOrFail(), Transaction::sole()];

        $this->get('/accounts')->assertOk()->assertSee(self::URL.'#vade-'.$deposit->id, false)->assertSeeText('Banka → Vadeli hesap');
        $this->from('/accounts')->delete('/transfers/'.$transfer->id, ['_confirmed' => '1'])->assertSessionHasErrors(['transfer' => __('accounts.transfers.depositHint')]);
        $this->get('/transactions')->assertOk()->assertSeeText('vadeli hesap');
        $this->get('/transactions/'.$interest->id.'/duzenle')->assertOk()->assertSeeText('Bu kayıt bir vadeli hesabın getirisi');

        Sanctum::actingAs($this->user);
        $this->deleteJson('/api/v1/transfers/'.$transfer->id)->assertStatus(409)->assertJsonPath('code', 'deposit_linked');
        $this->deleteJson('/api/v1/transactions/'.$interest->id)->assertStatus(409)->assertJsonPath('code', 'deposit_managed');
        $this->getJson('/api/v1/transfers')->assertOk()->assertJsonPath('data.0.term_deposit_id', $deposit->id)->assertJsonPath('data.0.savings_circle_id', null);
        $this->getJson('/api/v1/transactions/'.$interest->id)->assertOk()->assertJsonPath('data.term_deposit_id', $deposit->id);
        $this->assertSame([2, 1], [Transfer::count(), Transaction::count()]);
    }

    public function test_money_on_deposit_stays_in_net_worth_until_it_returns(): void
    {
        $this->deposit();
        $result = app(NetWorth::class)->for($this->user->id, 'TRY', 2);
        $position = collect($result['positions'])->firstWhere('source', Position::DEPOSIT);
        $this->assertSame([null, 100_000_00, 100_000_00], $position->balances);
        // Yer değiştiren para net varlığı değiştirmez.
        $this->assertSame([200_000_00, 200_000_00, 200_000_00], array_column($result['points'], 'net'));
        $this->assertSame([0, 0], array_column($result['changes'], 'scope'));
        $this->get('/net-worth')->assertOk()->assertSeeText('Örnek Banka')->assertSee(self::URL.'#vade-', false);

        $deposit = TermDeposit::sole();
        $this->put(self::URL.'/'.$deposit->id.'/kapat', ['closed_on' => '2027-01-20', 'received' => '103.073,97', 'account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $result = app(NetWorth::class)->for($this->user->id, 'TRY', 2);
        $this->assertSame([200_000_00, 200_000_00, 203_073_97], array_column($result['points'], 'net'));
        // Getiri tasarruftur; kalemin kapanması kapsamı değiştirmez.
        $this->assertSame([[0, 0], [0, 3_073_97]], [array_column($result['changes'], 'scope'), array_column($result['changes'], 'savings')]);
        $this->assertNull(collect($result['positions'])->firstWhere('source', Position::DEPOSIT));
    }

    public function test_maturity_reaches_the_calendar_and_reminders_but_not_the_forecast(): void
    {
        $late = $this->deposit(['bank' => 'Dolmuş']);
        $soon = $this->deposit(['bank' => 'Yakın', 'matures_on' => '2027-01-25', 'account_id' => '']);

        // Yenileneceği ya da çekileceği bilinmez; eline geçecek para tahmine yazılmaz.
        $this->assertNotContains('deposit', array_column(app(CashflowForecast::class)->forecast($this->user->id, 30)[0]['items'] ?? [], 'source'));
        $this->get('/calendar?ay=2027-01&gun=2027-01-25')->assertOk()->assertSeeText('Vadeli hesabın vadesi')->assertSee(self::URL.'#vade-'.$soon->id, false);
        Sanctum::actingAs($this->user);
        $events = collect($this->getJson('/api/v1/calendar?month=2027-01')->assertOk()->json('data.events'))->where('kind', 'deposit')->values();
        $this->assertSame([['2027-01-22', $late->id, '103073.97'], ['2027-01-25', $soon->id, $this->text($soon->total())]], $events->map(fn (array $e) => [$e['date'], $e['ref_id'], $e['amount']])->all());
        $this->assertSame([], $this->getJson('/api/v1/calendar?month=2026-12')->json('data.events'));

        $this->user->update(['payment_reminder_days' => 5]);
        Notification::fake();
        SendPaymentReminders::dispatchSync($this->user->id, '2027-01-22');
        SendPaymentReminders::dispatchSync($this->user->id, '2027-01-23');
        Notification::assertSentToTimes($this->user, PaymentReminderNotification::class, 1);
        Notification::assertSentTo($this->user, PaymentReminderNotification::class, function (PaymentReminderNotification $n) {
            $mail = $n->toMail($this->user);
            $this->assertSame(['Vadeli hesabın vadesi doluyor', 'Vadeli hesabın vadesi: Yakın'], [$n->toArray($this->user)['title'], $mail->subject]);
            $this->assertStringContainsString('Yakın (vadesi dolan hesap): ', implode("\n", $mail->introLines));
            $this->assertStringNotContainsString('Dolmuş', implode("\n", $mail->introLines));

            return true;
        });
        Queue::fake();
        $this->artisan('finance:send-payment-reminders')->assertSuccessful();
        Queue::assertPushed(SendPaymentReminders::class, fn (SendPaymentReminders $job) => $job->debts);
    }

    public function test_links_are_checked_and_erased_with_the_account(): void
    {
        $deposit = $this->deposit();
        $this->put(self::URL.'/'.$deposit->id.'/kapat', ['closed_on' => '2027-01-20', 'received' => '103.073,97', 'account_id' => $this->bank->id])->assertSessionHasNoErrors();
        DB::table('term_deposits')->update(['received_minor' => 103_073_98]);
        $this->artisan('finance:ledger:check')->assertFailed()->expectsOutputToContain('deposit.links')->run();

        app(AccountEraser::class)->erase($this->user);
        foreach (['term_deposits', 'transfers', 'transactions', 'users'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
    }

    private function text(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
