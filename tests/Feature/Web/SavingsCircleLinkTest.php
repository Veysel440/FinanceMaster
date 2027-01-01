<?php

namespace Tests\Feature\Web;

use App\Domain\Market\MarketSymbol;
use App\Jobs\SendPaymentReminders;
use App\Models\Account;
use App\Models\PortfolioTrade;
use App\Models\SavingsCircle;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\PaymentReminderNotification;
use App\Services\AccountService;
use App\Services\Circles\SavingsCircles;
use App\Services\NetWorth\NetWorth;
use App\Services\NetWorth\Position;
use App\Services\Planning\CashflowForecast;
use App\Services\Planning\PaymentReminders;
use App\Services\Portfolio\PortfolioTrades;
use App\Services\Users\AccountEraser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Gün takibinin hesap, portföy, net varlık, takvim ve hatırlatma bağı (ADR 0094). */
class SavingsCircleLinkTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/savings-circles';

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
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
        return Account::factory()->create(['user_id' => $this->user->id, 'name' => $name, 'currency' => 'TRY', 'type' => 'bank', 'opening_balance' => '100000', 'created_at' => '2026-09-01 10:00:00', ...$data]);
    }

    /** Aylık, beş hisse; toplanmalar 15 Ekim'den başlar. */
    private function circle(string $asset = 'try', string $quantity = '1000', int $turn = 3, string $start = '2026-10-15'): SavingsCircle
    {
        return app(SavingsCircles::class)->save($this->user->id, [
            'name' => 'Komşular', 'asset' => $asset, 'quantity' => (int) ((float) $quantity * 10_000), 'shares' => 1, 'frequency' => 'monthly', 'starts_on' => $start,
        ], 5, [$turn]);
    }

    /** @param  array<string, mixed>  $data */
    private function mark(SavingsCircle $circle, int $number, array $data = [], bool $done = true)
    {
        return $this->from(self::URL)->put(self::URL."/{$circle->id}/donemler/{$number}/isaret", ['done' => $done ? '1' : '0', ...$data]);
    }

    private function balance(Account $account): int
    {
        return app(AccountService::class)->listFor($this->user->id, includeArchived: true)->firstWhere('id', $account->id)->balance->minor;
    }

    private function net(): int
    {
        $points = app(NetWorth::class)->for($this->user->id, 'TRY', 3)['points'];

        return end($points)['net'];
    }

    private function price(string $day, int $buy, string $symbol = 'quarter'): void
    {
        DB::table('market_rate_days')->insert(['symbol' => $symbol, 'day' => $day, 'buy' => $buy * 10_000]);
    }

    private function ledgerIsClean(): void
    {
        $this->artisan('finance:ledger:check')->assertSuccessful()->run();
    }

    public function test_cash_moves_with_the_mark_and_comes_back_with_the_undo(): void
    {
        $circle = $this->circle();
        $this->mark($circle, 1, ['target' => (string) $this->bank->id, 'done_on' => '2026-10-16'])->assertSessionHasNoErrors();
        $this->mark($circle, 1, ['target' => (string) $this->bank->id])->assertSessionHasNoErrors(); // İkinci tıklama ikinci kez yazmaz.
        $transfer = Transfer::sole();
        $this->assertSame([$this->bank->id, null, 100_000, '2026-10-16', 'Komşular, 1. dönem'], [$transfer->from_account_id, $transfer->to_account_id, $transfer->amount->minor, $transfer->date->toDateString(), $transfer->description]);
        $this->assertSame(9_900_000, $this->balance($this->bank));
        $this->assertSame(10_000_000, $this->net()); // Hesaptan çıktı, alacak oldu.

        // Sonraki dönemde son seçilen hesap hazır gelir.
        $round = $circle->fresh()->rounds[2];
        $this->get(self::URL.'?isaretle='.$round->id)->assertOk()->assertSeeText('Eline geçecek: ₺4.000,00')->assertSeeText('hesaba yazıldı')
            ->assertSee('<option value="'.$this->bank->id.'" selected', false);
        // Tutarlar gizliyken bu sayfada da yazılmaz.
        $this->withCookie('privacy', 'on')->get(self::URL.'?isaretle='.$round->id)->assertOk()->assertDontSeeText('4.000,00')->assertDontSeeText('1.000,00');
        $this->withCookie('privacy', 'off')->mark($circle, 3, ['target' => (string) $this->bank->id])->assertSessionHasNoErrors();
        $this->assertSame([10_300_000, 10_000_000], [$this->balance($this->bank), $this->net()]);
        $this->ledgerIsClean();

        // Gelir ve gider yazılmaz; transfer yalnızca günden geri alınır.
        $this->assertDatabaseCount('transactions', 0);
        $this->delete('/transfers/'.$transfer->id)->assertRedirect()->assertSessionHasErrors(['transfer' => __('accounts.transfers.circleHint')]);
        $this->get('/accounts')->assertOk()->assertSeeText('Banka → Gün takibi')->assertSee('#gun-'.$circle->id, false);
        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/transfers')->assertOk()->assertJsonPath('data.0.savings_circle_id', $circle->id)->assertJsonPath('data.0.personal_debt_id', null);
        $this->deleteJson('/api/v1/transfers/'.$transfer->id)->assertStatus(409)->assertJsonPath('code', 'circle_linked');

        $this->actingAs($this->user)->mark($circle, 1, done: false)->assertSessionHasNoErrors();
        $this->assertSame([10_400_000, 1], [$this->balance($this->bank), Transfer::count()]);
        $this->assertNull($circle->fresh()->rounds[0]->done_on);
        $this->delete(self::URL.'/'.$circle->id, ['_confirmed' => '1']);
        $this->assertSame([10_000_000, 0, 0], [$this->balance($this->bank), Transfer::count(), SavingsCircle::count()]);
    }

    public function test_gold_is_bought_from_an_account_and_received_into_the_portfolio(): void
    {
        $this->price('2026-10-10', 9_000);
        $this->price('2026-11-15', 9_500);
        $this->price('2026-12-09', 10_000);
        $circle = $this->circle('quarter', '1', turn: 2);

        $this->mark($circle, 1, ['target' => (string) $this->bank->id])->assertSessionHasErrors('paid');
        $this->assertNull($circle->fresh()->rounds[0]->done_on);
        $this->mark($circle, 1, ['target' => (string) $this->bank->id, 'paid' => '9.200,50'])->assertSessionHasNoErrors();
        $this->assertSame(9_079_950, $this->balance($this->bank));
        $this->assertSame(9_079_950 + 1_000_000, $this->net()); // Alacak bir çeyrek, bugünkü alış fiyatıyla.

        // Alırken hesap seçilemez; portföye o günün alış fiyatıyla girer ve iki kez sayılmaz.
        $this->mark($circle, 2, ['target' => (string) $this->bank->id])->assertSessionHasErrors('target');
        $before = $this->net();
        $this->mark($circle, 2, ['target' => 'portfolio'])->assertSessionHasNoErrors();
        $trade = PortfolioTrade::sole();
        $this->assertSame(['buy', 40_000, 95_000_000, '2026-11-15', null], [$trade->side, $trade->quantity, $trade->price, $trade->traded_on->toDateString(), $trade->transfer_id]);
        $this->assertSame($before, $this->net());
        $result = app(NetWorth::class)->for($this->user->id, 'TRY', 3);
        $circlePosition = collect($result['positions'])->firstWhere('source', Position::CIRCLE);
        $this->assertSame([-3_000_000, 'quarter', $circle->id], [$circlePosition->current(), $circlePosition->type, $circlePosition->id]);
        $this->get('/net-worth')->assertOk()->assertSeeText('Komşular')->assertSeeText('Altın ya da para günü');
        $this->ledgerIsClean();

        // Günden gelen kayıt portföyde tek başına değişmez; elindeki altın günde verilebilir.
        $this->delete('/portfolio/'.$trade->id, ['_confirmed' => '1'])->assertSessionHasErrors('form');
        $this->assertDatabaseCount('portfolio_trades', 1);
        $this->mark($circle, 3, ['target' => 'portfolio', 'done_on' => '2026-12-09'])->assertSessionHasNoErrors();
        $this->assertSame(['buy', 'sell'], PortfolioTrade::orderBy('id')->pluck('side')->all());
        $this->assertSame($before, $this->net());

        // Verilen altın dururken alınan geri alınamaz; önce verilen geri alınır.
        $this->mark($circle, 2, done: false)->assertSessionHasErrors('form');
        $this->assertNotNull($circle->fresh()->rounds[1]->done_on);
        $this->delete(self::URL.'/'.$circle->id, ['_confirmed' => '1']);
        $this->assertSame([0, 0, 10_000_000], [PortfolioTrade::count(), Transfer::count(), $this->net()]);
    }

    /** Hesaba yazılmadan işaretlenen dönemden sonra form yer seçilmeden açılır. */
    public function test_the_form_opens_after_a_round_marked_without_an_account(): void
    {
        $circle = $this->circle();
        $this->mark($circle, 1, ['target' => ''])->assertSessionHasNoErrors();

        $html = (string) $this->get(self::URL.'?isaretle='.$circle->rounds[1]->id)->assertOk()->getContent();
        $this->assertStringContainsString('name="target"', $html);
        $this->assertDoesNotMatchRegularExpression('/<option value="[^"]+"[^>]*\sselected/', $html);
    }

    public function test_gold_that_is_not_held_or_has_no_price_is_refused(): void
    {
        $circle = $this->circle('quarter', '1');
        $this->mark($circle, 1, ['target' => 'portfolio'])->assertSessionHasErrors(['target' => __('circle.error.noPrice')]);
        $this->price('2026-10-15', 9_000);
        $this->mark($circle, 1, ['target' => 'portfolio'])->assertSessionHasErrors('target');
        $this->assertDatabaseCount('portfolio_trades', 0);
        $this->assertNull($circle->fresh()->rounds[0]->done_on);
        $this->mark($circle, 1, ['done_on' => '2026-12-11'])->assertSessionHasErrors('done_on');
        $this->mark($this->circle(), 1, ['target' => 'portfolio'])->assertSessionHasErrors('target');
    }

    public function test_only_own_open_accounts_of_the_same_currency_are_accepted(): void
    {
        $circle = $this->circle();
        $others = [
            $this->account('Dolar', ['currency' => 'USD']), $this->account('Arşiv', ['archived_at' => now()]),
            $this->account('Kart', ['type' => 'credit_card', 'opening_balance' => '0']), Account::factory()->create(['currency' => 'TRY']),
        ];
        foreach ($others as $account) {
            $this->mark($circle, 1, ['target' => (string) $account->id])->assertSessionHasErrors('target');
        }
        $html = $this->get(self::URL.'?isaretle='.$circle->rounds[0]->id)->assertOk();
        $html->assertSeeText('Banka')->assertDontSeeText('Arşiv')->assertDontSeeText('Kart</option>')->assertDontSeeText('Portföyümden');
        $this->assertDatabaseCount('transfers', 0);

        // Arşive kaldırılan hesabın bakiyesi sessizce değişmez.
        $this->mark($circle, 1, ['target' => (string) $this->bank->id])->assertSessionHasNoErrors();
        $this->bank->update(['archived_at' => now()]);
        $this->mark($circle, 1, done: false)->assertSessionHasErrors('form');
        $this->assertDatabaseCount('transfers', 1);
        $this->assertNotNull($circle->fresh()->rounds[0]->done_on);

        $this->actingAs(User::factory()->create())->put(self::URL."/{$circle->id}/donemler/2/isaret", ['done' => '1'])->assertNotFound();
    }

    public function test_net_worth_history_separates_the_price_from_the_money_moved(): void
    {
        foreach (['2026-09-30' => 8_000, '2026-10-30' => 9_000, '2026-11-30' => 10_000, '2026-12-09' => 11_000] as $day => $buy) {
            $this->price($day, $buy);
        }
        $circle = $this->circle('quarter', '1', turn: 5);
        $this->mark($circle, 1, ['target' => (string) $this->bank->id, 'paid' => '9100']);
        $result = app(NetWorth::class)->for($this->user->id, 'TRY', 3);
        $position = collect($result['positions'])->firstWhere('source', Position::CIRCLE);
        $this->assertSame([null, 900_000, 1_000_000, 1_100_000], $position->balances);
        // Ekimde 100 TL makas, sonraki aylarda fiyat artışı; para yer değiştirdi, kapsam değişmedi.
        $this->assertSame([-10_000, 100_000, 100_000], array_column($result['changes'], 'market'));
        $this->assertSame([0, 0, 0], array_column($result['changes'], 'scope'));
        $this->assertTrue($result['exact']);
    }

    public function test_a_finished_circle_leaves_no_claim_even_if_the_amount_changed(): void
    {
        $circle = $this->circle(turn: 1, start: '2026-06-15');
        foreach ([1, 2] as $number) {
            $this->mark($circle, $number);
        }
        $circle->update(['quantity' => 12_000_000]);
        $this->assertSame(-3_000 * 10_000, $circle->fresh()->balance());
        foreach ([3, 4, 5] as $number) {
            $this->mark($circle, $number);
        }
        $this->assertSame(0, $circle->fresh()->balance());
        $this->assertNull(collect(app(NetWorth::class)->for($this->user->id, 'TRY', 12)['positions'])->firstWhere('source', Position::CIRCLE));
    }

    public function test_meetings_reach_the_calendar_forecast_and_reminders(): void
    {
        $cash = $this->circle(turn: 4);   // 15 Aralık: ver, 15 Ocak: al.
        $gold = $this->circle('quarter', '1', turn: 5);
        $gold->rounds()->update(['person' => 'Ayşe']);

        $items = app(CashflowForecast::class)->forecast($this->user->id, 90)[0]['items'];
        // Yalnızca verilecek para; kendi sırası, altın ve günü geçmiş dönemler tahmine girmez.
        $this->assertSame([['circle', '2026-12-15', 100_000], ['circle', '2027-02-15', 100_000]], array_map(fn (array $i) => [$i['source'], $i['date'], $i['amount_minor']], $items));

        $this->get('/calendar?ay=2026-12&gun=2026-12-15')->assertOk()->assertSeeText('Günde vereceğin')->assertSee('#gun-'.$cash->id, false);
        $this->get('/calendar?ay=2027-01&gun=2027-01-15')->assertOk()->assertSeeText('Günde sıra sende')->assertDontSeeText('Ayşe');
        $this->get('/cashflow?gun=90')->assertOk()->assertSeeText('Komşular');
        $this->get('/spending-plan')->assertOk();
        Sanctum::actingAs($this->user);
        $events = $this->getJson('/api/v1/calendar?month=2027-01')->assertOk()->json('data.events');
        $this->assertEqualsCanonicalizing([['circle', null], ['circle_turn', '4000.00']], array_map(fn (array $e) => [$e['kind'], $e['amount']], $events));

        Notification::fake();
        $this->user->update(['payment_reminder_days' => 5]);
        SendPaymentReminders::dispatchSync($this->user->id, '2026-12-10');
        SendPaymentReminders::dispatchSync($this->user->id, '2026-12-11');
        Notification::assertSentToTimes($this->user, PaymentReminderNotification::class, 1);
        Notification::assertSentTo($this->user, PaymentReminderNotification::class, function (PaymentReminderNotification $n) {
            $text = json_encode($n->toArray($this->user), JSON_UNESCAPED_UNICODE)."\n".implode("\n", $n->toMail($this->user)->introLines);
            $this->assertStringContainsString('Komşular (günde vereceğin): 1.000,00 TRY, 15.12.2026 (5 gün sonra)', $text);
            $this->assertStringContainsString('Komşular: toplanma günü 15.12.2026 (5 gün sonra)', $text);
            $this->assertStringNotContainsString('Ayşe', $text);

            return true;
        });
        Queue::fake();
        $this->artisan('finance:send-payment-reminders')->assertSuccessful();
        Queue::assertPushed(SendPaymentReminders::class, fn (SendPaymentReminders $job) => $job->debts);

        // İşaretlenen dönem artık hatırlatılmaz.
        app(SavingsCircles::class)->markMissed($cash, CarbonImmutable::parse('2026-12-16'));
        $this->assertSame([$gold->id], array_column(app(PaymentReminders::class)->upcoming($this->user->id, 7, CarbonImmutable::parse('2026-12-10')), 'ref_id'));
    }

    public function test_links_are_checked_and_erased_with_the_account(): void
    {
        $this->price('2026-10-15', 9_000);
        $cash = $this->circle(turn: 1);
        $this->mark($cash, 1, ['target' => (string) $this->bank->id])->assertSessionHasNoErrors();
        $gold = $this->circle('quarter', '1', turn: 1);
        $this->mark($gold, 1, ['target' => 'portfolio'])->assertSessionHasNoErrors();
        $this->ledgerIsClean();

        DB::table('savings_circle_rounds')->where('id', $cash->rounds[0]->id)->update(['quantity' => 1]);
        DB::table('portfolio_trades')->update(['quantity' => 1]);
        $this->artisan('finance:ledger:check')->assertFailed()->expectsOutputToContain('circle.links')->run();

        app(AccountEraser::class)->erase($this->user);
        foreach (['savings_circle_rounds', 'transfers', 'portfolio_trades', 'users'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
    }

    public function test_a_price_shift_between_buying_and_giving_does_not_touch_other_trades(): void
    {
        $this->price('2026-10-15', 9_000);
        app(PortfolioTrades::class)->create($this->user->id, ['symbol' => MarketSymbol::Quarter, 'side' => 'buy', 'traded_on' => '2026-10-01', 'quantity' => 10_000, 'price' => 80_000_000, 'fee_minor' => 0, 'note' => null], null);
        $circle = $this->circle('quarter', '1');
        $this->mark($circle, 1, ['target' => 'portfolio'])->assertSessionHasNoErrors();
        $this->mark($circle, 1, done: false)->assertSessionHasNoErrors();
        $this->assertSame(['buy', null], [PortfolioTrade::sole()->side, PortfolioTrade::sole()->note]);
    }
}
