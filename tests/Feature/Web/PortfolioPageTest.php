<?php

namespace Tests\Feature\Web;

use App\Domain\Market\MarketSymbol;
use App\Http\Middleware\SubmitOnce;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\PortfolioTrade;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\NetWorth\NetWorth;
use App\Services\Portfolio\PortfolioTrades;
use App\Services\Reconciliation\Reconciliations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Altın ve döviz portföyü (ADR 0040): kayıt, kâr, hesap ve net varlık bağı, yetki, gizlilik. */
class PortfolioPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-17 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'type' => 'bank', 'opening_balance' => '100000', 'created_at' => '2026-09-05 10:00:00']);
    }

    private function send(string $method, string $url, array $data = []): TestResponse
    {
        return $this->actingAs($this->user)->from('/portfolio')->call($method, $url, [SubmitOnce::FIELD => Str::random(40), ...$data]);
    }

    /** @return array<string, mixed> */
    private function data(array $over = []): array
    {
        return ['side' => 'buy', 'symbol' => 'gold', 'quantity' => '10', 'price' => '5.000', 'fee' => '', 'traded_on' => '2026-11-10', 'account_id' => '', 'note' => '', ...$over];
    }

    private function add(array $over = []): PortfolioTrade
    {
        $this->send('POST', '/portfolio', $this->data($over))->assertSessionHasNoErrors()->assertRedirect('/portfolio');

        return PortfolioTrade::orderByDesc('id')->firstOrFail();
    }

    private function rate(string $symbol, string $day, int $buy): void
    {
        DB::table('market_rate_days')->insert(['symbol' => $symbol, 'day' => $day, 'buy' => $buy]);
    }

    private function live(string $symbol, int $buy, int $sell): void
    {
        DB::table('market_rates')->insert(['symbol' => $symbol, 'buy' => $buy, 'sell' => $sell, 'change' => 0, 'source' => 'truncgil', 'quoted_at' => now()->utc(), 'fetched_at' => now()->utc()]);
    }

    private function balance(?Account $account = null): int
    {
        return app(AccountService::class)->balanceOf(($account ?? $this->bank)->refresh())->minor;
    }

    private function page(string $query = ''): TestResponse
    {
        return $this->actingAs($this->user)->get('/portfolio'.$query)->assertOk();
    }

    public function test_empty_page_offers_the_form(): void
    {
        $this->page()->assertSee('Henüz kayıt yok')->assertSee('Alış ya da satış ekle')->assertDontSee('Elindekiler');
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/portfolio')->assertRedirect('/login');
    }

    public function test_purchase_shows_value_cost_and_gain(): void
    {
        $this->rate('gold', '2026-12-17', 60000000);
        $trade = $this->add(['fee' => '1.000', 'note' => 'Düğün']);

        $this->assertSame([100000, 50000000, 100000, null], [$trade->quantity, $trade->price, $trade->fee_minor, $trade->transfer_id]);
        // 10 gr: değer 60.000, maliyet 51.000, kâr 9.000 (%17,6).
        $this->page()->assertSee('₺60.000,00')->assertSee('₺51.000,00')->assertSee('₺9.000,00')->assertSee('+%17,6')
            ->assertSee('ortalama ₺5.100,00')->assertSee('şimdi ₺6.000,00')->assertSee('10 gr × ₺5.000,00')->assertSee('Düğün')
            ->assertDontSee('Satışlardan');
        $this->assertSame(10000000, $this->balance());
        $this->assertSame(['portfolio_trade.created'], AuditLog::where('user_id', $this->user->id)->where('subject_type', 'portfolio_trade')->pluck('action')->all());
    }

    public function test_sale_gain_is_separate_from_the_gain_on_the_rest(): void
    {
        $this->rate('gold', '2026-12-17', 60000000);
        $this->add();
        $sale = $this->add(['side' => 'sell', 'quantity' => '4', 'price' => '4500', 'traded_on' => '2026-12-01']);

        // Satış: 18.000 − 20.000 = −2.000. Kalan 6 gr: 36.000 − 30.000 = +6.000.
        $this->page()->assertSee('Satışlardan zarar')->assertSee('₺2.000,00 zarar')->assertSee('₺6.000,00')->assertSee('Eldekilerin kârı');
        $this->assertSame('sell', $sale->side);
    }

    public function test_linked_purchase_lowers_the_balance_without_being_an_expense(): void
    {
        $trade = $this->add(['account_id' => $this->bank->id, 'fee' => '100,50']);

        $this->assertSame(10000000 - 5010050, $this->balance());
        $this->assertSame(0, Transaction::count());
        $transfer = Transfer::sole();
        $this->assertSame([$this->bank->id, null, 5010050, '2026-11-10', 'Gram altın alışı'], [$transfer->from_account_id, $transfer->to_account_id, $transfer->amount->minor, $transfer->date->toDateString(), $transfer->description]);
        $this->assertSame($transfer->id, $trade->transfer_id);

        $this->add(['side' => 'sell', 'quantity' => '10', 'price' => '6000', 'fee' => '50', 'traded_on' => '2026-12-01', 'account_id' => $this->bank->id]);
        $this->assertSame(10000000 - 5010050 + 5995000, $this->balance());
        $this->actingAs($this->user)->get('/accounts')->assertOk()->assertSee('Banka → Portföy')->assertSee('Portföy → Banka')->assertSee(route('portfolio.edit', $trade->id));
    }

    public function test_edit_moves_money_with_the_record(): void
    {
        $cash = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'cash', 'currency' => 'TRY', 'opening_balance' => '70000']);
        $trade = $this->add(['account_id' => $this->bank->id]);

        $this->send('PUT', "/portfolio/{$trade->id}", $this->data(['quantity' => '12', 'account_id' => $cash->id]))->assertSessionHasNoErrors()->assertRedirect('/portfolio');
        $this->assertSame([10000000, 1000000, 1], [$this->balance(), $this->balance($cash), Transfer::count()]);

        // Yalnız not değişince transfere dokunulmaz.
        $transferId = Transfer::sole()->id;
        $this->send('PUT', "/portfolio/{$trade->id}", $this->data(['quantity' => '12', 'account_id' => $cash->id, 'note' => 'Yeni not']))->assertSessionHasNoErrors();
        $this->assertSame([$transferId, 'Yeni not'], [Transfer::sole()->id, $trade->refresh()->note]);

        // Hesap bağı kaldırılınca para geri gelir.
        $this->send('PUT', "/portfolio/{$trade->id}", $this->data(['quantity' => '12']))->assertSessionHasNoErrors();
        $this->assertSame([7000000, 0, null], [$this->balance($cash), Transfer::count(), $trade->refresh()->transfer_id]);
    }

    public function test_delete_gives_the_money_back(): void
    {
        $trade = $this->add(['account_id' => $this->bank->id]);
        $this->send('DELETE', "/portfolio/{$trade->id}")->assertRedirect('/portfolio')->assertSessionHasNoErrors();
        $this->assertSame([10000000, 0, 0], [$this->balance(), Transfer::count(), PortfolioTrade::count()]);
        $this->assertSame(['portfolio_trade.created', 'portfolio_trade.deleted', 'transfer.created', 'transfer.deleted'],
            AuditLog::where('user_id', $this->user->id)->whereIn('subject_type', ['portfolio_trade', 'transfer'])->orderBy('action')->pluck('action')->all());
    }

    public function test_linked_transfer_cannot_be_deleted_alone(): void
    {
        $this->add(['account_id' => $this->bank->id]);
        $id = Transfer::sole()->id;

        $this->send('DELETE', "/transfers/{$id}")->assertSessionHasErrors(['transfer' => 'Altın ya da döviz kaydına bağlı. Portföydeki kaydı düzelt ya da sil.']);
        Sanctum::actingAs($this->user);
        $this->deleteJson("/api/v1/transfers/{$id}")->assertStatus(409)->assertJsonPath('code', 'portfolio_linked');
        $this->getJson('/api/v1/transfers')->assertOk()->assertJsonPath('data.0.to_account_id', null)->assertJsonPath('data.0.portfolio_trade_id', PortfolioTrade::sole()->id);
        $this->assertSame(1, Transfer::count());
    }

    public function test_selling_more_than_held_on_that_day_is_refused(): void
    {
        $this->add();
        $sell = ['side' => 'sell', 'quantity' => '10', 'traded_on' => '2026-12-01', 'account_id' => $this->bank->id];
        $this->send('POST', '/portfolio', $this->data([...$sell, 'quantity' => '10,5']))
            ->assertSessionHasErrors(['quantity' => '1 Aralık 2026 günü 10,5 gr satılmış görünüyor ama o gün elinde 10 gr var.']);
        $this->actingAs($this->user)->withCookie('privacy', 'on')->post('/portfolio', [SubmitOnce::FIELD => Str::random(40), ...$this->data([...$sell, 'quantity' => '10,5'])])
            ->assertSessionHasErrors(['quantity' => '1 Aralık 2026 günü ••• gr satılmış görünüyor ama o gün elinde ••• gr var.']);
        $this->withCookie('privacy', 'off');
        // Alıştan önceki gün elde hiç yoktu.
        $this->send('POST', '/portfolio', $this->data([...$sell, 'quantity' => '1', 'traded_on' => '2026-11-09']))->assertSessionHasErrors('quantity');
        $this->assertSame([1, 0, 10000000], [PortfolioTrade::count(), Transfer::count(), $this->balance()]);

        $this->add($sell);
        // Satışı karşılayan alış silinemez, azaltılamaz, başka varlığa çevrilemez.
        $buy = PortfolioTrade::where('side', 'buy')->sole();
        $this->send('DELETE', "/portfolio/{$buy->id}")->assertSessionHasErrors('form');
        $this->send('PUT', "/portfolio/{$buy->id}", $this->data(['quantity' => '9']))->assertSessionHasErrors('quantity');
        $this->send('PUT', "/portfolio/{$buy->id}", $this->data(['symbol' => 'silver']))->assertSessionHasErrors('quantity');
        $this->send('PUT', "/portfolio/{$buy->id}", $this->data(['traded_on' => '2026-12-02']))->assertSessionHasErrors('quantity');
        $this->assertSame([100000, 'gold', '2026-11-10'], [$buy->refresh()->quantity, $buy->symbol->value, $buy->traded_on->toDateString()]);
    }

    public function test_same_day_purchase_covers_a_sale_entered_first(): void
    {
        $day = ['traded_on' => '2026-12-01'];
        $this->add(['quantity' => '1', ...$day]);
        $sale = $this->add(['side' => 'sell', 'quantity' => '1', ...$day]);
        // Aynı günün alışı satıştan sonra girilse de defterde öncedir.
        $this->add(['quantity' => '5', ...$day]);
        $this->send('PUT', "/portfolio/{$sale->id}", $this->data(['side' => 'sell', 'quantity' => '6', ...$day]))->assertSessionHasNoErrors();
        $this->page()->assertSee('Elinde kalan bir şey yok');
    }

    public function test_every_write_locks_the_account_and_then_the_user(): void
    {
        $trade = $this->add(['account_id' => $this->bank->id]);
        $writes = [
            fn () => app(PortfolioTrades::class)->create($this->user->id, ['symbol' => MarketSymbol::Gold, 'side' => 'buy', 'traded_on' => '2026-12-01', 'quantity' => 1, 'price' => 1000000, 'fee_minor' => 0, 'note' => null], $this->bank->id),
            fn () => app(PortfolioTrades::class)->update($trade, ['symbol' => MarketSymbol::Gold, 'side' => 'buy', 'traded_on' => '2026-12-01', 'quantity' => 2, 'price' => 1000000, 'fee_minor' => 0, 'note' => null], $this->bank->id),
            fn () => app(PortfolioTrades::class)->delete($trade),
        ];
        foreach ($writes as $write) {
            DB::enableQueryLog();
            $write();
            $locks = array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => str_ends_with($q, 'for update')));
            DB::flushQueryLog();
            DB::disableQueryLog();
            $this->assertStringContainsString('`accounts`', $locks[0] ?? '');
            $this->assertStringContainsString('`users`', $locks[1] ?? '');
        }
    }

    public function test_blank_price_uses_the_price_of_that_day(): void
    {
        $this->live('gold', 60000000, 60500000);
        $this->rate('gold', '2026-12-17', 60000000);
        $this->rate('gold', '2026-12-04', 58000000);

        // Bugün: alırken satış, satarken alış fiyatı. Geçmişte o güne kadarki son kayıt.
        $this->assertSame(60500000, $this->add(['price' => '', 'traded_on' => '2026-12-17'])->price);
        $this->assertSame(60000000, $this->add(['side' => 'sell', 'quantity' => '1', 'price' => '', 'traded_on' => '2026-12-17'])->price);
        $this->assertSame(58000000, $this->add(['price' => '', 'traded_on' => '2026-12-16'])->price);
        // 12 günden eski kayıt ve hiç olmayan gün o günün fiyatı sayılmaz.
        $this->send('POST', '/portfolio', $this->data(['price' => '', 'traded_on' => '2026-12-03']))->assertSessionHasErrors(['price' => 'O gün için kayıtlı fiyat yok; birim fiyatı yaz.']);
        $this->send('POST', '/portfolio', $this->data(['price' => '', 'symbol' => 'silver', 'traded_on' => '2026-12-17']))->assertSessionHasErrors('price');
    }

    public function test_a_price_that_cannot_be_refreshed_is_not_used_for_new_trades(): void
    {
        $this->travelTo('2026-12-11 10:00:00');
        $this->live('gold', 60000000, 60500000);
        $this->rate('gold', '2026-12-11', 60000000);
        $this->travelTo('2026-12-17 10:00:00'); // Kaynağa altı gündür ulaşılamıyor.

        $this->send('POST', '/portfolio', $this->data(['price' => '', 'traded_on' => '2026-12-17']))->assertSessionHasErrors(['price' => 'Fiyat şu an yenilenemiyor; birim fiyatı yaz.']);
        // Ulaşılamayan gün tatil değildir: önceki fiyat o günün sayılmaz. Kaydı olan gün kullanılabilir.
        $this->send('POST', '/portfolio', $this->data(['price' => '', 'traded_on' => '2026-12-15']))->assertSessionHasErrors('price');
        $this->assertSame(60000000, $this->add(['price' => '', 'traded_on' => '2026-12-11'])->price);
        // Fiyat elle yazılabilir; değer yaklaşık olduğu söylenerek gösterilir.
        $this->assertSame(61000000, $this->add(['price' => '6.100', 'traded_on' => '2026-12-17'])->price);
        $page = $this->page()->assertSee('Gram altın için fiyat şu an yenilenemiyor')->assertSee('Birim fiyatı kendin yaz');
        $this->assertStringNotContainsString('data-buy=', $page->getContent());
        $this->actingAs($this->user)->get('/net-worth')->assertOk()->assertSee(__('networth.stale'));
    }

    public function test_weekend_price_is_used_and_its_day_is_said(): void
    {
        // Pazar: kaynağa ulaşılıyor ama piyasa saati cumadan.
        $this->travelTo('2026-12-18 17:00:00');
        $this->rate('usd', '2026-12-18', 430000);
        $this->live('usd', 430000, 431000);
        $this->travelTo('2026-12-20 12:00:00');
        DB::table('market_rates')->update(['fetched_at' => now()->utc(), 'source' => 'tcmb']);

        $this->page()->assertSee('piyasa saati 18 Ara')->assertSee('Kaynak: Merkez Bankası');
        $this->send('POST', '/portfolio', $this->data(['symbol' => 'usd', 'price' => '', 'traded_on' => '2026-12-20']))
            ->assertSessionHas('status', 'Alış kaydedildi. Birim fiyat ₺43,10 olarak yazıldı (18 Aralık 2026 fiyatı); farklıysa kaydı düzelt.');
        $this->assertSame(430000, $this->add(['symbol' => 'usd', 'price' => '', 'traded_on' => '2026-12-19'])->price);
        $this->page()->assertDontSee('şu an yenilenemiyor. Değer');

        // Yedek kaynak yarım saatte bir sorulur: iki sorgu arasında bayat sayılmaz, sorgu kaçınca sayılır.
        $this->travelTo('2026-12-20 12:40:00');
        $this->page()->assertDontSee('şu an yenilenemiyor. Değer');
        $this->travelTo('2026-12-20 12:46:00');
        $this->page()->assertSee('şu an yenilenemiyor. Değer');
    }

    public function test_own_trade_price_is_hidden_in_privacy_mode(): void
    {
        $this->add(['price' => '4321', 'traded_on' => '2026-12-10']);
        $this->page()->assertSee('4.321,00');
        $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/portfolio')->assertOk()->assertDontSee('4.321,00');
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalid(): array
    {
        return [
            'işlem yok' => [['side' => 'hold'], 'side'],
            'bilinmeyen varlık' => [['symbol' => 'btc'], 'symbol'],
            'varlık dizi' => [['symbol' => ['gold']], 'symbol'],
            'miktar sıfır' => [['quantity' => '0,0000'], 'quantity'],
            'miktar eksi' => [['quantity' => '-1'], 'quantity'],
            'miktar dizi' => [['quantity' => ['1']], 'quantity'],
            'beş ondalık' => [['quantity' => '1,23456'], 'quantity'],
            'yarım çeyrek' => [['symbol' => 'quarter', 'quantity' => '1,5'], 'quantity'],
            'milyon gramdan çok' => [['quantity' => '1000000'], 'quantity'],
            'fiyat sıfır' => [['price' => '0'], 'price'],
            'fiyat dizi' => [['price' => ['5']], 'price'],
            'fiyat üslü' => [['price' => '5e3'], 'price'],
            'masraf eksi' => [['fee' => '-5'], 'fee'],
            'toplam çok büyük' => [['quantity' => '999999', 'price' => '99999999'], 'quantity'],
            'toplam kuruş bile değil' => [['quantity' => '0,0001', 'price' => '0,0001'], 'quantity'],
            'ileri tarih' => [['traded_on' => '2026-12-18'], 'traded_on'],
            'çok eski' => [['traded_on' => '1999-12-31'], 'traded_on'],
            'bozuk tarih' => [['traded_on' => '2026-02-30'], 'traded_on'],
            'uzun not' => [['note' => 'x'.'123456789012345678901234567890123456789012345678901234567890123456789012345678901234567890123456789012345678901234567890'], 'note'],
            'hesap dizi' => [['account_id' => ['1']], 'account_id'],
            'olmayan hesap' => [['account_id' => '999999'], 'account_id'],
        ];
    }

    #[DataProvider('invalid')]
    public function test_invalid_input_is_refused_and_the_form_still_opens(array $over, string $field): void
    {
        $this->send('POST', '/portfolio', $this->data($over))->assertRedirect('/portfolio')->assertSessionHasErrors($field);
        $this->assertSame(0, PortfolioTrade::count());
        $this->page();
    }

    public function test_sale_fee_must_stay_below_the_sale(): void
    {
        $this->add();
        $sell = ['side' => 'sell', 'quantity' => '1', 'price' => '100', 'traded_on' => '2026-12-01'];
        $this->send('POST', '/portfolio', $this->data([...$sell, 'fee' => '100']))->assertSessionHasErrors('fee');
        $this->assertSame(1, $this->add([...$sell, 'fee' => '99,99'])->toTrade()->cash());
    }

    public function test_only_own_open_tl_accounts_can_be_linked(): void
    {
        $make = fn (array $over) => Account::factory()->create(['user_id' => $this->user->id, 'type' => 'bank', 'currency' => 'TRY', ...$over]);
        foreach ([
            $make(['user_id' => User::factory()->create()->id]), $make(['currency' => 'USD']), $make(['type' => 'credit_card']), $make(['archived_at' => now()]),
        ] as $account) {
            $this->send('POST', '/portfolio', $this->data(['account_id' => $account->id]))->assertSessionHasErrors('account_id');
        }
        $this->assertSame([0, 0], [PortfolioTrade::count(), Transfer::count()]);
        $this->page()->assertSee('USD hesabın var.');
    }

    public function test_archived_account_balance_never_changes(): void
    {
        $trade = $this->add(['account_id' => $this->bank->id]);
        $this->bank->update(['archived_at' => now()]);

        $this->actingAs($this->user)->get("/portfolio/{$trade->id}")->assertOk()->assertSee('Banka (arşivde)');
        $same = $this->data(['account_id' => $this->bank->id, 'note' => 'Arşivden sonra']);
        $this->send('PUT', "/portfolio/{$trade->id}", $same)->assertSessionHasNoErrors();
        $this->send('PUT', "/portfolio/{$trade->id}", [...$same, 'quantity' => '9'])->assertSessionHasErrors('account_id');
        $this->send('PUT', "/portfolio/{$trade->id}", $this->data())->assertSessionHasErrors('form');
        $this->send('DELETE', "/portfolio/{$trade->id}")->assertSessionHasErrors('form');
        $this->assertSame([1, 5000000], [Transfer::count(), $this->balance()]);
    }

    public function test_other_users_records_look_missing(): void
    {
        $trade = $this->add();
        $this->user = User::factory()->create(['locale' => 'tr']);
        $this->send('GET', "/portfolio/{$trade->id}")->assertNotFound();
        $this->send('PUT', "/portfolio/{$trade->id}", $this->data(['quantity' => '1']))->assertNotFound();
        $this->send('DELETE', "/portfolio/{$trade->id}")->assertNotFound();
        $this->page()->assertSee('Henüz kayıt yok');
        $this->assertSame(100000, $trade->refresh()->quantity);
    }

    public function test_request_cannot_name_another_user_or_transfer(): void
    {
        $other = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $other->id, 'currency' => 'TRY']);
        $transferId = DB::table('transfers')->insertGetId(['user_id' => $other->id, 'from_account_id' => $account->id, 'to_account_id' => null, 'amount_minor' => 1, 'currency' => 'TRY', 'to_amount_minor' => 1, 'to_currency' => 'TRY', 'date' => '2026-12-01']);
        $trade = $this->add(['user_id' => $other->id, 'transfer_id' => $transferId, 'id' => 5000]);
        $this->assertSame([$this->user->id, null, false], [$trade->user_id, $trade->transfer_id, $trade->id === 5000]);
    }

    public function test_writes_are_rate_limited(): void
    {
        foreach (range(1, 30) as $i) {
            $this->send('POST', '/portfolio', ['side' => 'x']);
        }
        $this->send('POST', '/portfolio', $this->data())->assertStatus(429);
        $this->assertSame(0, PortfolioTrade::count());
    }

    public function test_double_submit_is_one_record(): void
    {
        $data = [SubmitOnce::FIELD => Str::random(40), ...$this->data(['account_id' => $this->bank->id])];
        $this->send('POST', '/portfolio', $data)->assertRedirect('/portfolio');
        $this->send('POST', '/portfolio', $data)->assertRedirect('/portfolio');
        $this->assertSame([1, 1], [PortfolioTrade::count(), Transfer::count()]);
    }

    public function test_record_limit(): void
    {
        $row = ['user_id' => $this->user->id, 'symbol' => 'usd', 'side' => 'buy', 'traded_on' => '2026-11-01', 'quantity' => 10000, 'price' => 500000];
        foreach (array_chunk(array_fill(0, PortfolioTrade::MAX_PER_USER, $row), 500) as $rows) {
            DB::table('portfolio_trades')->insert($rows);
        }
        $this->send('POST', '/portfolio', $this->data())->assertSessionHasErrors('form');
        $this->assertSame(PortfolioTrade::MAX_PER_USER, PortfolioTrade::count());
    }

    public function test_note_is_escaped(): void
    {
        $this->add(['note' => '<script>alert(1)</script>']);
        $this->page()->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;alert(1)', false);
    }

    public function test_privacy_mode_hides_amounts_and_quantities(): void
    {
        $this->rate('gold', '2026-12-17', 60000000);
        $this->add(['quantity' => '12,5', 'fee' => '777']);
        $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/portfolio')->assertOk()
            ->assertSee('₺•••')->assertSee('••• gr')->assertSee('şimdi ₺6.000,00')
            ->assertDontSee('12,5 gr')->assertDontSee('₺75.000,00')->assertDontSee('777')->assertDontSee('ortalama ₺')->assertDontSee('<polyline', false);
    }

    public function test_filter_and_english(): void
    {
        $this->add(['note' => 'altın notu']);
        $this->add(['symbol' => 'usd', 'quantity' => '1.250', 'price' => '42,1234', 'note' => 'dolar notu']);
        $this->page('?varlik=usd')->assertSee('dolar notu')->assertDontSee('altın notu')->assertSee('1.250 USD × ₺42,12');
        $this->page('?varlik=silver')->assertSee('Bu varlığın kaydı yok.');
        $this->page('?varlik[]=usd')->assertSee('altın notu');
        $this->user->update(['locale' => 'en']);
        $this->page()->assertSee('What you hold')->assertSee('1,250 USD');
    }

    public function test_net_worth_includes_the_portfolio_and_reasons_add_up(): void
    {
        $this->rate('gold', '2026-10-31', 50000000);
        $this->rate('gold', '2026-11-30', 54000000);
        $this->rate('gold', '2026-12-17', 60000000);
        // Kasımda hesaptan 10 gr, 5.100 TL'den; değeri ay sonunda 54.000.
        $this->add(['price' => '5100', 'account_id' => $this->bank->id]);

        $h = app(NetWorth::class)->for($this->user->id, 'TRY', 3, CarbonImmutable::parse('2026-12-17'));
        $this->assertSame(['2026-09-30', '2026-10-31', '2026-11-30', '2026-12-17'], $h['dates']);
        $this->assertSame([10000000, 10000000, 4900000 + 5400000, 4900000 + 6000000], array_column($h['points'], 'net'));
        // Hesaptan çıkan 51.000 ile portföye giren 51.000 birbirini götürür.
        $this->assertSame([0, 300000], [$h['changes'][1]['scope'], $h['changes'][1]['market']]);
        $this->assertSame([0, 600000], [$h['changes'][2]['scope'], $h['changes'][2]['market']]);

        // Aynı ay alınıp satılan: eldeki yok, masraf ve makas yine nedenini bulur.
        $this->add(['symbol' => 'usd', 'quantity' => '100', 'price' => '42', 'traded_on' => '2026-12-02', 'account_id' => $this->bank->id]);
        $this->add(['symbol' => 'usd', 'side' => 'sell', 'quantity' => '100', 'price' => '41', 'traded_on' => '2026-12-03', 'account_id' => $this->bank->id]);
        $h = app(NetWorth::class)->for($this->user->id, 'TRY', 3, CarbonImmutable::parse('2026-12-17'));
        $this->assertSame([0, 590000], [$h['changes'][2]['scope'], $h['changes'][2]['market']]);
        foreach ($h['changes'] as $k => $change) {
            $this->assertSame($h['points'][$k + 1]['net'] - $h['points'][$k]['net'], array_sum($change));
        }

        $this->actingAs($this->user)->get('/net-worth')->assertOk()->assertSee('Gram altın')->assertSee('Altın, döviz ve hisse fiyatı')->assertSee(route('portfolio.index'));
    }

    public function test_before_price_history_own_prices_are_used_and_said(): void
    {
        $this->add(['traded_on' => '2026-08-10', 'price' => '4000']);
        $this->rate('gold', '2026-12-16', 60000000);
        // Ağustos–kasım ay sonları kendi fiyatıyla, bugün kayıtlı fiyatla.
        $this->page()->assertSee('₺40.000,00')->assertSee('₺60.000,00')->assertSee('16 Ara fiyatı')->assertSee('kendi alış ve satış fiyatların kullanıldı');
    }

    public function test_reconciliation_lists_the_linked_movement(): void
    {
        $this->add(['account_id' => $this->bank->id]);
        $moves = app(Reconciliations::class)->movements($this->bank->refresh(), '2026-12-17');
        $this->assertSame([[-5000000, '→ Gram altın alışı']], array_map(fn ($m) => [$m->minor, $m->name], $moves));
    }

    public function test_page_query_count_does_not_grow_with_records(): void
    {
        $count = function (): int {
            DB::enableQueryLog();
            $this->page();
            $n = count(DB::getQueryLog());
            DB::flushQueryLog();
            DB::disableQueryLog();

            return $n;
        };
        $this->add();
        $count();
        $few = $count();
        foreach (['usd', 'eur', 'quarter', 'silver'] as $symbol) {
            $this->add(['symbol' => $symbol, 'account_id' => $this->bank->id, 'quantity' => '2', 'price' => '40']);
        }
        $this->assertSame($few, $count());
    }
}
