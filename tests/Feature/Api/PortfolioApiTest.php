<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Models\PortfolioTrade;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Portföy (ADR 0040), piyasa fiyatları (ADR 0034) ve taksit denemesi (ADR 0042) API'si. */
class PortfolioApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 10:00:00');
        CarbonImmutable::setTestNow('2026-12-17 10:00:00');
        $this->user = User::factory()->create(['currency' => 'USD', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '100000']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function send(string $method, string $path, array $data = [], ?string $key = null): TestResponse
    {
        return $this->actingAs($this->user)->json($method, '/api/v1'.$path, $data, $key === null ? [] : ['Idempotency-Key' => $key]);
    }

    /** @param  array<string, mixed>  $data */
    private function input(array $data = []): array
    {
        return ['side' => 'buy', 'symbol' => 'gold', 'quantity' => '10', 'price' => '5000.00', 'traded_on' => '2026-11-10', ...$data];
    }

    /** @param  array<string, mixed>  $data */
    private function trade(array $data = []): int
    {
        return $this->send('POST', '/portfolio/trades', $this->input($data))->assertCreated()->json('data.id');
    }

    /** Hem son fiyat hem o günün kaydı; $minutes: kaç dakikadır yenilenemiyor. */
    private function live(string $symbol, int $buy, int $sell, int $minutes = 0, ?int $change = 0): void
    {
        $at = now()->subMinutes($minutes)->utc();
        DB::table('market_rates')->insert(['symbol' => $symbol, 'buy' => $buy, 'sell' => $sell, 'change' => $change, 'source' => 'truncgil', 'quoted_at' => $at, 'fetched_at' => $at]);
        DB::table('market_rate_days')->insert(['symbol' => $symbol, 'day' => '2026-12-17', 'buy' => $buy]);
    }

    private function balance(): string
    {
        return app(AccountService::class)->balanceOf($this->bank->fresh())->toDecimal();
    }

    public function test_empty_portfolio(): void
    {
        $this->send('GET', '/portfolio')->assertOk()
            ->assertJsonPath('data.value', '0.00')
            ->assertJsonPath('data.gain_percent', null)
            ->assertJsonPath('data.stale', false)
            ->assertJsonPath('data.assets', []);
    }

    public function test_overview_shows_value_gain_and_the_price_behind_it(): void
    {
        $this->live('gold', 60_000_000, 61_000_000, 5, -154);
        $this->trade(['fee' => '1000.00']);
        $this->trade(['side' => 'sell', 'quantity' => '2.5', 'price' => '5500', 'traded_on' => '2026-12-01']);

        // Alış 51.000; satılan 2,5 gr'ın maliyeti 12.750, kalan 7,5 gr'ın 38.250. Kullanıcının birimi USD, portföy yine TL.
        $this->send('GET', '/portfolio')->assertOk()
            ->assertJsonPath('data.currency', 'TRY')
            ->assertJsonPath('data.value', '45000.00')
            ->assertJsonPath('data.cost', '38250.00')
            ->assertJsonPath('data.gain', '6750.00')
            ->assertJsonPath('data.gain_percent', '17.6')
            ->assertJsonPath('data.realised_gain', '1000.00')
            ->assertJsonPath('data.stale', false)
            ->assertJsonPath('data.exact', true)
            ->assertJsonPath('data.assets', [[
                'symbol' => 'gold', 'quantity' => '7.5', 'value' => '45000.00', 'cost' => '38250.00', 'average_cost' => '5100.0000',
                'gain' => '6750.00', 'gain_percent' => '17.6', 'share_percent' => '100.0', 'realised_gain' => '1000.00',
                'price' => '6000.0000', 'price_on' => '2026-12-17', 'price_source' => 'market', 'stale' => false, 'exact' => true,
                'rate' => [
                    'symbol' => 'gold', 'currency' => 'TRY', 'buy' => '6000.0000', 'sell' => '6100.0000', 'change' => '-1.54', 'source' => 'truncgil',
                    'quoted_at' => '2026-12-17T09:55:00+00:00', 'fetched_at' => '2026-12-17T09:55:00+00:00', 'stale' => false,
                ],
            ]]);
    }

    public function test_stale_and_missing_prices_are_marked(): void
    {
        $this->live('gold', 60_000_000, 61_000_000, 16);
        $this->trade();
        $this->trade(['symbol' => 'silver', 'quantity' => '100', 'price' => '80']);

        $this->send('GET', '/portfolio')->assertOk()
            ->assertJsonPath('data.stale', true)
            ->assertJsonPath('data.exact', false)
            ->assertJsonPath('data.assets.0.symbol', 'gold')
            ->assertJsonPath('data.assets.0.stale', true)
            ->assertJsonPath('data.assets.0.rate.stale', true)
            ->assertJsonPath('data.assets.1.symbol', 'silver')
            ->assertJsonPath('data.assets.1.stale', true)
            ->assertJsonPath('data.assets.1.exact', false)
            ->assertJsonPath('data.assets.1.price', '80.0000')
            ->assertJsonPath('data.assets.1.price_on', '2026-11-10')
            ->assertJsonPath('data.assets.1.price_source', 'trade')
            ->assertJsonPath('data.assets.1.rate', null);
    }

    public function test_market_rates_are_listed_with_their_age(): void
    {
        $this->live('gold', 60_000_000, 61_000_000, 20, null);
        $this->live('usd', 513_161, 514_200);

        $this->send('GET', '/market-rates')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.symbol', 'gold')
            ->assertJsonPath('data.0.stale', true)
            ->assertJsonPath('data.0.change', null)
            ->assertJsonPath('data.1', [
                'symbol' => 'usd', 'currency' => 'TRY', 'buy' => '51.3161', 'sell' => '51.4200', 'change' => '0.00', 'source' => 'truncgil',
                'quoted_at' => '2026-12-17T10:00:00+00:00', 'fetched_at' => '2026-12-17T10:00:00+00:00', 'stale' => false,
            ]);

        config(['market.enabled' => false]);
        $this->send('GET', '/market-rates')->assertOk()->assertJsonPath('data', []);
    }

    public function test_linked_trades_move_the_balance_without_being_income_or_expense(): void
    {
        $response = $this->send('POST', '/portfolio/trades', $this->input(['fee' => '100.50', 'account_id' => $this->bank->id, 'note' => 'Düğün']))
            ->assertCreated()
            ->assertJsonPath('data.symbol', 'gold')->assertJsonPath('data.side', 'buy')->assertJsonPath('data.traded_on', '2026-11-10')
            ->assertJsonPath('data.quantity', '10')->assertJsonPath('data.price', '5000.0000')->assertJsonPath('data.currency', 'TRY')
            ->assertJsonPath('data.gross', '50000.00')->assertJsonPath('data.fee', '100.50')->assertJsonPath('data.net', '50100.50')
            ->assertJsonPath('data.realised_gain', null)->assertJsonPath('data.account_id', $this->bank->id)->assertJsonPath('data.note', 'Düğün')
            ->assertJsonPath('suggested_price', null);
        $this->assertSame(Transfer::sole()->id, $response->json('data.transfer_id'));
        $this->assertSame('49899.50', $this->balance());

        $sale = $this->send('POST', '/portfolio/trades', $this->input(['side' => 'sell', 'price' => '6000', 'fee' => '50', 'traded_on' => '2026-12-01', 'account_id' => $this->bank->id]))
            ->assertCreated()->assertJsonPath('data.net', '59950.00')->assertJsonPath('data.realised_gain', '9849.50')->json('data.id');
        $this->assertSame('109849.50', $this->balance());
        $this->assertSame(0, Transaction::count());
        $this->send('GET', "/portfolio/trades/{$sale}")->assertOk()->assertJsonPath('data.realised_gain', '9849.50');

        // Satış karşılıksız kalacağı için alış silinemez.
        $this->send('DELETE', "/portfolio/trades/{$response->json('data.id')}")->assertUnprocessable()->assertJsonValidationErrors('form');
        $this->send('DELETE', "/portfolio/trades/{$sale}")->assertOk();
        $this->send('DELETE', "/portfolio/trades/{$response->json('data.id')}")->assertOk();
        $this->assertSame(['100000.00', 0, 0], [$this->balance(), Transfer::count(), PortfolioTrade::count()]);
    }

    public function test_update_keeps_the_fields_that_are_not_sent(): void
    {
        $this->live('gold', 60_000_000, 61_000_000);
        $id = $this->trade(['quantity' => '1.25', 'price' => '5123.4567', 'fee' => '10.50', 'account_id' => $this->bank->id, 'note' => 'Eski']);
        $transfer = Transfer::sole()->id;

        $this->send('PUT', "/portfolio/trades/{$id}", ['note' => 'Yeni'])->assertOk()
            ->assertJsonPath('data.note', 'Yeni')
            ->assertJsonPath('data.quantity', '1.25')
            ->assertJsonPath('data.price', '5123.4567')
            ->assertJsonPath('data.fee', '10.50')
            ->assertJsonPath('data.account_id', $this->bank->id)
            ->assertJsonPath('data.transfer_id', $transfer)
            ->assertJsonPath('suggested_price', null);
        $this->assertSame('93585.18', $this->balance());

        $this->send('PUT', "/portfolio/trades/{$id}", ['quantity' => '2', 'price' => '5000', 'fee' => '0'])->assertOk()->assertJsonPath('data.net', '10000.00');
        $this->assertSame('90000.00', $this->balance());
        $this->send('PUT', "/portfolio/trades/{$id}", ['account_id' => null])->assertOk()->assertJsonPath('data.account_id', null);
        $this->assertSame(['100000.00', 0], [$this->balance(), Transfer::count()]);

        // Adetle alınan altının miktarı da geri okunabilir.
        $coin = $this->trade(['symbol' => 'quarter', 'quantity' => '3', 'price' => '9000']);
        $this->send('PUT', "/portfolio/trades/{$coin}", ['note' => 'Çeyrek'])->assertOk()->assertJsonPath('data.quantity', '3');
    }

    public function test_missing_price_is_filled_only_from_a_current_price_and_reported(): void
    {
        $this->live('gold', 60_000_000, 61_000_000);
        $this->send('POST', '/portfolio/trades', $this->input(['price' => null, 'traded_on' => '2026-12-17']))->assertCreated()
            ->assertJsonPath('data.price', '6100.0000')
            ->assertJsonPath('suggested_price', ['price' => '6100.0000', 'day' => '2026-12-17']);

        $this->travel(16)->minutes();
        CarbonImmutable::setTestNow('2026-12-17 10:16:00');
        $body = $this->input(['traded_on' => '2026-12-17']);
        unset($body['price']);
        $this->send('POST', '/portfolio/trades', $body)->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->send('POST', '/portfolio/trades', $this->input(['price' => null, 'traded_on' => '2026-11-10']))->assertUnprocessable()->assertJsonValidationErrors('price');
        $this->assertSame(1, PortfolioTrade::count());
        $this->send('POST', '/portfolio/trades', [...$body, 'price' => '6050'])->assertCreated()->assertJsonPath('suggested_price', null);
    }

    public function test_trades_are_paginated_and_filtered(): void
    {
        for ($i = 1; $i <= 26; $i++) {
            PortfolioTrade::create(['user_id' => $this->user->id, 'symbol' => 'usd', 'side' => 'buy', 'traded_on' => '2026-11-01', 'quantity' => 10_000 * $i, 'price' => 500_000, 'fee_minor' => 0]);
        }
        $gold = $this->trade();

        $this->send('GET', '/portfolio/trades')->assertOk()->assertJsonCount(25, 'data')
            ->assertJsonPath('data.0.id', $gold)
            ->assertJsonPath('meta', ['current_page' => 1, 'last_page' => 2, 'per_page' => 25, 'total' => 27]);
        $this->send('GET', '/portfolio/trades?page=2')->assertOk()->assertJsonCount(2, 'data');
        $this->send('GET', '/portfolio/trades?symbol=gold')->assertOk()->assertJsonCount(1, 'data');
        $this->send('GET', '/portfolio/trades?symbol=bitcoin')->assertUnprocessable()->assertJsonValidationErrors('symbol');
    }

    public function test_repeated_request_with_the_same_key_writes_once(): void
    {
        $body = $this->input(['account_id' => $this->bank->id]);
        $id = $this->send('POST', '/portfolio/trades', $body, 'alis-1')->assertCreated()->json('data.id');
        $this->send('POST', '/portfolio/trades', $body, 'alis-1')->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $id);

        $this->assertSame([1, 1, '50000.00'], [PortfolioTrade::count(), Transfer::count(), $this->balance()]);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidTrades(): array
    {
        return [
            'eldekinden fazla satış' => [['side' => 'sell'], 'quantity'],
            'bilinmeyen varlık' => [['symbol' => 'bitcoin'], 'symbol'],
            'yerel yazım' => [['price' => '5.000,00'], 'price'],
            'beş ondalık' => [['quantity' => '1.00001'], 'quantity'],
            'yarım çeyrek' => [['symbol' => 'quarter', 'quantity' => '1.5'], 'quantity'],
            'sıfır' => [['quantity' => '0'], 'quantity'],
            'gelecek gün' => [['traded_on' => '2026-12-18'], 'traded_on'],
            'masraf' => [['fee' => '-1'], 'fee'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('invalidTrades')]
    public function test_invalid_trades_are_rejected(array $data, string $field): void
    {
        $this->send('POST', '/portfolio/trades', $this->input($data))->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors($field);
        $this->assertSame(0, PortfolioTrade::count());
    }

    public function test_only_own_open_lira_accounts_are_accepted(): void
    {
        $accounts = [
            Account::factory()->currency('USD')->create(['user_id' => $this->user->id]),
            Account::factory()->archived()->create(['user_id' => $this->user->id]),
            Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card']),
            Account::factory()->create(),
        ];
        foreach ($accounts as $account) {
            $this->send('POST', '/portfolio/trades', $this->input(['account_id' => $account->id]))->assertUnprocessable()->assertJsonValidationErrors('account_id');
        }

        $id = $this->trade(['account_id' => $this->bank->id]);
        $this->bank->update(['archived_at' => now()]);
        $this->send('PUT', "/portfolio/trades/{$id}", ['quantity' => '11'])->assertUnprocessable();
        $this->send('DELETE', "/portfolio/trades/{$id}")->assertUnprocessable()->assertJsonValidationErrors('form');
        $this->send('PUT', "/portfolio/trades/{$id}", ['note' => 'Not'])->assertOk();
        $this->assertSame('50000.00', $this->balance());
    }

    public function test_another_users_trades_look_missing_everywhere(): void
    {
        $id = $this->trade(['account_id' => $this->bank->id]);
        $before = PortfolioTrade::sole()->getAttributes();
        $this->user = User::factory()->create();

        foreach ([['GET', []], ['PUT', ['note' => 'Ele geçirildi']], ['PUT', $this->input()], ['DELETE', []]] as [$method, $data]) {
            $this->send($method, "/portfolio/trades/{$id}", $data)->assertNotFound()->assertJsonPath('code', 'not_found');
        }
        $this->send('GET', '/portfolio/trades')->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.total', 0);
        $this->send('GET', '/portfolio')->assertOk()->assertJsonPath('data.assets', [])->assertJsonPath('data.value', '0.00');

        $this->assertSame($before, PortfolioTrade::sole()->getAttributes());
        $this->assertSame('50000.00', $this->balance());
    }

    public function test_every_endpoint_requires_a_session(): void
    {
        foreach ([
            ['GET', '/portfolio'], ['GET', '/portfolio/trades'], ['POST', '/portfolio/trades'], ['GET', '/portfolio/trades/1'], ['PUT', '/portfolio/trades/1'],
            ['DELETE', '/portfolio/trades/1'], ['GET', '/market-rates'], ['POST', '/installment-plans/trial'],
        ] as [$method, $path]) {
            $this->json($method, '/api/v1'.$path)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        }
    }

    // --- Taksit denemesi ---

    /** @param  array<string, mixed>  $data */
    private function card(array $data = []): Account
    {
        return Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card', 'statement_day' => 15, 'payment_due_days' => 10, 'credit_limit' => '50000', ...$data]);
    }

    public function test_trial_calculates_without_saving(): void
    {
        $card = $this->card();
        Category::factory()->create(['user_id' => $this->user->id]);

        $data = $this->send('POST', '/installment-plans/trial', [
            'account_id' => $card->id, 'amount' => '1000.00', 'installment_count' => 3, 'purchase_date' => '2026-12-17', 'cash_price' => '900.00',
        ])->assertOk()
            ->assertJsonPath('data.currency', 'TRY')
            ->assertJsonPath('data.chosen.installment_count', 3)
            ->assertJsonPath('data.chosen.total', '1000.00')
            ->assertJsonPath('data.chosen.first_installment', '333.34')
            ->assertJsonPath('data.chosen.installment', '333.33')
            ->assertJsonPath('data.chosen.verdict', 'ok')
            ->assertJsonPath('data.chosen.first_negative_on', null)
            ->assertJsonPath('data.chosen.lowest.balance', '99000.00')
            ->assertJsonPath('data.peak_before', '0.00')
            ->assertJsonPath('data.limit', ['available' => '50000.00', 'after' => '49000.00'])
            ->assertJsonPath('data.base.verdict', 'ok')
            ->assertJsonPath('data.max_total', '50000.00')
            ->assertJsonPath('data.cash.price', '900.00')
            ->assertJsonPath('data.cash.extra', '100.00')
            ->json('data');

        $this->assertSame([1, 3, 6, 9, 12], array_column($data['options'], 'installment_count'));
        $this->assertSame('900.00', $data['options'][0]['total']);
        $this->assertGreaterThan(0, bccomp($data['cash']['monthly_rate'], '0', 2));
        $this->assertSame(1000.0, array_sum(array_map(floatval(...), array_column($data['months'], 'added'))));
        $this->assertSame([0, 0, 0], [InstallmentPlan::count(), Transaction::count(), Transfer::count()]);
    }

    public function test_trial_uses_the_card_currency_and_accepts_only_own_open_cards(): void
    {
        $body = ['amount' => '100', 'installment_count' => 2, 'purchase_date' => '2026-12-17'];
        $eur = $this->card(['currency' => 'EUR', 'credit_limit' => null]);
        $this->send('POST', '/installment-plans/trial', [...$body, 'account_id' => $eur->id])->assertOk()
            ->assertJsonPath('data.currency', 'EUR')->assertJsonPath('data.limit', null)->assertJsonPath('data.cash', null);

        foreach ([$this->card(['archived_at' => now()]), $this->bank, Account::factory()->create(['type' => 'credit_card'])] as $account) {
            $this->send('POST', '/installment-plans/trial', [...$body, 'account_id' => $account->id])->assertUnprocessable()->assertJsonValidationErrors('account_id');
        }
        $this->send('POST', '/installment-plans/trial', [...$body, 'account_id' => $eur->id, 'amount' => '1.000,00'])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->send('POST', '/installment-plans/trial', [...$body, 'account_id' => $eur->id, 'purchase_date' => '2026-12-16'])->assertUnprocessable()->assertJsonValidationErrors('purchase_date');
    }

    public function test_history_starts_at_the_first_trade_and_ends_today(): void
    {
        $this->live('gold', 60_000_000, 61_000_000);
        $this->send('GET', '/portfolio')->assertJsonPath('data.history.points', [['date' => '2026-12-17', 'value' => '0.00', 'cost' => '0.00']]);
        $this->trade(['traded_on' => '2026-10-10']);

        // Ekim ve kasım sonunun kaydı yok: kullanıcının kendi alış fiyatı. Bugünün fiyatı yeterince yenidir.
        $this->send('GET', '/portfolio')->assertOk()
            ->assertJsonPath('data.exact', true)
            ->assertJsonPath('data.history', ['exact' => false, 'points' => [
                ['date' => '2026-10-31', 'value' => '50000.00', 'cost' => '50000.00'],
                ['date' => '2026-11-30', 'value' => '50000.00', 'cost' => '50000.00'],
                ['date' => '2026-12-17', 'value' => '60000.00', 'cost' => '50000.00'],
            ]]);
    }
}
