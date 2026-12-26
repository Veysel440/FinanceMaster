<?php

namespace Tests\Feature\Web;

use App\Http\Middleware\SubmitOnce;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Stock;
use App\Models\StockEvent;
use App\Models\StockTrade;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\NetWorth\NetWorth;
use App\Services\Planning\EmergencyFund;
use App\Services\Stocks\StockPortfolio;
use App\Support\BusinessDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Hisse portföyü (ADR 0078): açılış, alış, satış, bölünme, bedelli, elle fiyat ve bunların bağları. */
class StockPortfolioPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Stock $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['stocks.enabled' => true]);
        $this->travelTo('2026-12-17 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Aracı kurum', 'type' => 'bank', 'opening_balance' => '100000', 'created_at' => '2026-09-05 10:00:00']);
        $this->stock = Stock::create(['code' => 'THYAO', 'live_code' => 'THYAO', 'name' => 'TURK HAVA YOLLARI AO']);
    }

    private function send(string $method, string $url, array $data = []): TestResponse
    {
        return $this->actingAs($this->user)->from($this->path())->call($method, $url, [SubmitOnce::FIELD => Str::random(40), ...$data]);
    }

    private function path(string $more = ''): string
    {
        return "/stocks/{$this->stock->id}{$more}";
    }

    /** 100 lot, 50 TL, 10 Kasım. */
    private function trade(string $side = 'buy', array $over = []): TestResponse
    {
        return $this->send('POST', $this->path('/kayit'), ['side' => $side, 'traded_on' => '2026-11-10', 'quantity' => '100', 'price' => '50', 'fee' => '', 'cost' => '', 'account_id' => '', 'note' => '', ...$over]);
    }

    private function added(string $side = 'buy', array $over = []): StockTrade
    {
        $this->trade($side, $over)->assertSessionHasNoErrors()->assertRedirect($this->path());

        return StockTrade::orderByDesc('id')->firstOrFail();
    }

    /** Önizler, sonra önizlemenin verdiği onayla kaydeder. */
    private function split(array $data, ?StockEvent $event = null, ?array $oldPrices = null): TestResponse
    {
        [$method, $url] = $event === null ? ['POST', $this->path('/bolunme')] : ['PUT', "/stocks/bolunme/{$event->id}"];
        $preview = $this->send($method, $url, $data)->assertSessionHasNoErrors()->baseResponse->getSession()->get('preview');
        $this->assertIsArray($preview);
        $old = $oldPrices ?? array_column($preview['old'], 'day');
        $response = $this->send($method, $url, [...$data, 'old_prices' => $old, 'confirm' => $preview['confirm']]);

        // İşaret değiştiyse sonuç da değişir: bir kez daha gösterilir.
        return ($again = $response->baseResponse->getSession()->get('preview')) === null || $oldPrices === null
            ? $response : $this->send($method, $url, [...$data, 'old_prices' => $old, 'confirm' => $again['confirm']]);
    }

    /** @return array{0: int, 1: int, 2: int, 3: int} Lot, değer, maliyet, satış kârı. */
    private function state(): array
    {
        $asset = app(StockPortfolio::class)->for($this->user->id, [BusinessDate::today()], $this->stock->id)['assets'][0];

        return [intdiv($asset->quantity(), 10_000), $asset->value(), $asset->cost(), $asset->gain()];
    }

    private function balance(): int
    {
        return app(AccountService::class)->balanceOf($this->bank->refresh())->minor;
    }

    public function test_opening_brings_the_market_value_without_touching_accounts(): void
    {
        $this->added('opening', ['quantity' => '500', 'price' => '60', 'cost' => '21.185', 'account_id' => $this->bank->id]);

        $this->assertSame([500, 3_000_000, 2_118_500, 0], $this->state());
        $this->assertSame([0, 10_000_000], [Transfer::count(), $this->balance()]);
        $this->get($this->path())->assertOk()->assertSee('₺30.000,00')->assertSee('₺42,37')->assertSee('₺8.815,00')->assertSee('eski');

        // Takipten önceki kâr piyasa kazancı değildir: eklenen varlığın parçasıdır.
        $h = app(NetWorth::class)->for($this->user->id, 'TRY', 3);
        $november = $h['changes'][count($h['changes']) - 2];
        $this->assertSame([3_000_000, 0], [$november['scope'], $november['market']]);
        $position = collect($h['positions'])->firstWhere('source', 'stock');
        $this->assertSame(['THYAO', 'stock', $this->stock->id, '2026-11-10', 3_000_000], [$position->name, $position->type, $position->id, $position->valuedOn, $position->current()]);
    }

    public function test_trades_move_the_chosen_account_and_are_not_income_or_expense(): void
    {
        $buy = $this->added(over: ['fee' => '10', 'account_id' => $this->bank->id]);
        $this->assertSame(10_000_000 - 501_000, $this->balance());
        $before = app(NetWorth::class)->for($this->user->id, 'TRY', 1)['points'];
        $this->assertSame(10_000_000 - 1_000, end($before)['net']);

        $sale = $this->added('sell', ['quantity' => '40', 'price' => '55', 'fee' => '5', 'traded_on' => '2026-12-01', 'account_id' => $this->bank->id]);
        $this->assertSame([60, 330_000, 300_600, 219_500 - 200_400], $this->state());
        $this->assertSame(10_000_000 - 501_000 + 219_500, $this->balance());
        $this->assertSame(0, Transaction::count());

        // Not düzeltmek transfere dokunmaz; adet değişince transfer yenilenir.
        $form = ['traded_on' => '2026-12-01', 'quantity' => '40', 'price' => '55', 'fee' => '5', 'account_id' => $this->bank->id, 'note' => 'nota'];
        $this->get("/stocks/kayit/{$sale->id}")->assertOk()->assertSee('value="40"', false)->assertSee('value="55"', false);
        $this->send('PUT', "/stocks/kayit/{$sale->id}", $form)->assertSessionHasNoErrors();
        $this->assertSame([$sale->transfer_id, 'nota'], [$sale->refresh()->transfer_id, $sale->note]);
        $this->send('PUT', "/stocks/kayit/{$sale->id}", ['quantity' => '50'] + $form)->assertSessionHasNoErrors();
        $this->assertNotSame($sale->transfer_id, $sale->refresh()->transfer_id);
        $this->assertSame([2, 10_000_000 - 501_000 + 274_500], [Transfer::count(), $this->balance()]);

        $this->send('DELETE', "/stocks/kayit/{$buy->id}")->assertSessionHasErrors('form');
        $this->send('DELETE', "/stocks/kayit/{$sale->id}")->assertSessionHasNoErrors();
        $this->send('DELETE', "/stocks/kayit/{$buy->id}")->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 10_000_000], [StockTrade::count(), Transfer::count(), $this->balance()]);
        $this->artisan('finance:ledger:check')->assertSuccessful();
        $this->assertSame(['stock_trade.created', 'stock_trade.created', 'stock_trade.updated', 'stock_trade.updated', 'stock_trade.deleted', 'stock_trade.deleted'],
            AuditLog::where('subject_type', 'stock_trade')->orderBy('id')->pluck('action')->all());
    }

    public function test_split_is_shown_before_it_is_saved(): void
    {
        $this->added();
        $this->send('PUT', '/stocks/fiyatlar', ['day' => '2026-12-02', 'prices' => [$this->stock->id => '50']])->assertSessionHasNoErrors();
        $data = ['split_on' => '2026-12-01', 'bonus' => '%100', 'cut' => ''];

        $this->send('POST', $this->path('/bolunme'), $data)->assertRedirect($this->path().'#ekle');
        $this->assertSame([0, [100, 500_000, 500_000, 0]], [StockEvent::count(), $this->state()]);
        $this->withSession(['preview' => session('preview')])->get($this->path('?islem=bolunme'))->assertOk()
            ->assertSee('200 lot')->assertSee('2 Aralık 2026')->assertSee('value="2026-12-02"', false);

        $this->split($data)->assertSessionHasNoErrors()->assertRedirect($this->path());
        $this->assertSame([200, 500_000, 500_000, 0], $this->state());
        // Bölünme gününden sonra yazılmış eski fiyat bölünmüş hâline çevrildi.
        $this->assertSame(250_000, DB::table('stock_prices')->value('price'));
        $this->assertSame(10_000_000, StockEvent::sole()->bonus_ratio);
        $this->get($this->path())->assertOk()->assertSee('%100 bedelsiz');
    }

    /** 19,12 TL'den 100 lot; 10 Aralık'ta %300 bedelli, 1 TL, son gün 20 Aralık. Bugün 17 Aralık. */
    private function rightsIssue(array $over = []): StockEvent
    {
        $this->added(over: ['price' => '19,12']);
        $this->split([...self::RIGHTS, ...$over])->assertSessionHasNoErrors()->assertRedirect($this->path());

        return StockEvent::sole();
    }

    private const RIGHTS = ['split_on' => '2026-12-10', 'bonus' => '', 'cut' => '', 'rights' => '%300', 'rights_price' => '1', 'rights_until' => '2026-12-20'];

    public function test_rights_are_valued_then_used_and_sold(): void
    {
        $this->added(over: ['price' => '19,12']);
        $this->get($this->path())->assertDontSee('hak-kullan');
        $this->send('POST', $this->path('/bolunme'), self::RIGHTS);
        $this->withSession(['preview' => session('preview')])->get($this->path('?islem=bolunme'))->assertOk()->assertSeeInOrder(['Kullanılmamış hak', '0 lot', '300 lot', '₺1.912,00', '₺1.912,00']);
        $this->split(self::RIGHTS)->assertSessionHasNoErrors();

        // Karar verilmediyse değer bölünmeden önceki gibidir: 100 lot × 5,53 + 300 hak × 4,53.
        $this->assertSame([100, 191_200, 191_200, 0], $this->state());
        $this->get($this->path())->assertOk()->assertSee('Kullanmadığın 300 lot hakkın var; ₺1.359,00 değeri')->assertSee('%300 bedelli (₺1,00, son gün 20 Ara 2026)')->assertSee('islem=hak-kullan');
        $this->get('/portfolio')->assertOk()->assertSee('100 lot + 300 lot hak');
        $this->get($this->path('?islem=hak-kullan&hepsi=1'))->assertOk()->assertSee('value="300"', false)->assertDontSee('name="price"', false);

        // Kullanım fiyatı bedellinin kaydındandır; istekle gelen fiyat sayılmaz.
        $use = $this->added('rights_buy', ['traded_on' => '2026-12-15', 'quantity' => '200', 'price' => '99', 'account_id' => $this->bank->id]);
        $this->assertSame([10_000, 10_000_000 - 20_000], [$use->price, $this->balance()]);
        $sale = $this->added('rights_sell', ['traded_on' => '2026-12-16', 'quantity' => '100', 'price' => '4,53', 'fee' => '3', 'account_id' => $this->bank->id]);
        $this->assertSame([300, 165_900, 191_200 + 20_000 - 45_000, 0], $this->state());
        $this->assertSame([10_000_000 - 20_000 + 45_000, 0], [$this->balance(), Transaction::count()]);
        $this->get($this->path())->assertOk()->assertSee('THYAO hak kullanımı')->assertSee('THYAO hak satışı')->assertDontSee('Kullanmadığın');
        $this->get('/accounts')->assertOk()->assertSee('THYAO hak kullanımı');
        $this->artisan('finance:ledger:check')->assertSuccessful();

        $this->get("/stocks/kayit/{$use->id}")->assertOk()->assertSee('value="200"', false)->assertDontSee('name="price"', false);
        $this->send('PUT', "/stocks/kayit/{$use->id}", ['traded_on' => '2026-12-15', 'quantity' => '150', 'account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $this->assertSame([150 * 10_000, 10_000], [$use->refresh()->quantity, $use->price]);
        $this->send('DELETE', "/stocks/kayit/{$sale->id}")->assertSessionHasNoErrors();
        $this->send('DELETE', "/stocks/kayit/{$use->id}")->assertSessionHasNoErrors();
        $this->assertSame([[100, 191_200, 191_200, 0], 10_000_000, 0], [$this->state(), $this->balance(), Transfer::count()]);
    }

    public function test_rights_beyond_what_was_given_are_refused(): void
    {
        $this->added(over: ['price' => '19,12']);
        $day = ['traded_on' => '2026-12-15'];
        $this->trade('rights_buy', $day)->assertSessionHasErrors(['traded_on' => '15 Aralık 2026 günü kullanabileceğin bir hak görünmüyor. Önce bedelliyi kaydet.']);
        $this->trade('rights_sell', ['price' => '4'] + $day)->assertSessionHasErrors('traded_on');
        $this->split(self::RIGHTS)->assertSessionHasNoErrors();

        $this->trade('rights_buy', ['quantity' => '300,0001'] + $day)->assertSessionHasErrors(['quantity' => '15 Aralık 2026 günü 300,0001 lot hak yazılmış görünüyor ama 300 lot hakkın kalmıştı.']);
        $this->trade('rights_buy', ['traded_on' => '2026-12-09'])->assertSessionHasErrors('traded_on');
        $this->added('rights_buy', ['quantity' => '100'] + $day);

        // Kullanılmış hakkın dayandığı bedelli silinemez, fiyatı ve son günü geriye alınamaz.
        $event = StockEvent::sole();
        $this->send('DELETE', "/stocks/bolunme/{$event->id}")->assertSessionHasErrors('form');
        foreach ([['rights_price' => '2'], ['rights_until' => '2026-12-14'], ['rights' => '99'], ['rights' => '', 'rights_price' => '', 'rights_until' => '', 'bonus' => '300']] as $change) {
            $this->send('PUT', "/stocks/bolunme/{$event->id}", [...self::RIGHTS, ...$change])->assertSessionHasErrors('form');
        }
        // Hak beklerken yeni bölünme yazılamaz.
        $this->send('POST', $this->path('/bolunme'), ['split_on' => '2026-12-16', 'bonus' => '100', 'cut' => ''])->assertSessionHasErrors('form');
        $this->assertSame([1, 2, 300 * 100_000], [StockEvent::count(), StockTrade::count(), $event->refresh()->rights_ratio]);
        $this->assertSame([200, 201_200, 201_200, 0], $this->state());
    }

    public function test_expired_rights_lose_their_value_but_can_still_be_recorded(): void
    {
        $this->rightsIssue();
        $this->travelTo('2026-12-25 10:00:00');

        $this->assertSame([100, 55_300, 191_200, 0], $this->state());
        $this->get($this->path())->assertOk()->assertSee('300 lot hakkının süresi 20 Aralık 2026 günü doldu');
        $this->get('/portfolio')->assertOk()->assertDontSee('lot hak');
        $this->get($this->path('?islem=hak-kullan'))->assertOk()->assertSee('value="2026-12-20"', false);
        $this->trade('rights_buy', ['traded_on' => '2026-12-21', 'quantity' => '300'])->assertSessionHasErrors(['traded_on' => 'Bu hakkın son günü 20 Aralık 2026; kaydın günü ondan sonra olamaz.']);
        $this->added('rights_buy', ['traded_on' => '2026-12-20', 'quantity' => '300']);
        $this->assertSame([400, 221_200, 221_200, 0], $this->state());

        config(['stocks.enabled' => false]);
        $this->get($this->path())->assertOk()->assertSee('THYAO hak kullanımı')->assertDontSee('islem=');
    }

    public function test_rights_left_after_selling_every_share_stay_in_the_total(): void
    {
        $this->rightsIssue();
        $this->added('sell', ['traded_on' => '2026-12-11', 'price' => '5,53']);

        $this->assertSame([0, 135_900, 0, 55_300 - 191_200], $this->state());
        $this->get('/portfolio')->assertOk()->assertSee('0 lot + 300 lot hak')->assertSee('₺1.359,00')->assertDontSee('Sattıkların:');
        foreach ([$this->path(), '/stocks/fiyatlar', '/net-worth', '/emergency-fund', '/'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/stocks/fiyatlar')->assertSee('THYAO');
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function badRights(): array
    {
        return [
            'oran unutulmuş' => [['rights' => '', 'bonus' => '100'], 'rights'],
            'fiyat yok' => [['rights_price' => ''], 'rights_price'], 'sıfır fiyat' => [['rights_price' => '0'], 'rights_price'], 'son gün yok' => [['rights_until' => ''], 'rights_until'],
            'son gün bölünmeden önce' => [['rights_until' => '2026-12-09'], 'rights_until'], 'son gün çok uzak' => [['rights_until' => '2027-06-09'], 'rights_until'],
            'çok büyük' => [['rights' => '100001'], 'rights'], 'harf' => [['rights' => 'x'], 'rights'], 'sıfır' => [['rights' => '0'], 'bonus'],
        ];
    }

    #[DataProvider('badRights')]
    public function test_impossible_rights_issues_are_refused(array $over, string $field): void
    {
        $this->added();
        $this->send('POST', $this->path('/bolunme'), [...self::RIGHTS, ...$over])->assertSessionHasErrors($field)->assertSessionMissing('preview');
        $this->assertSame(0, StockEvent::count());
    }

    public function test_price_marked_as_new_is_left_alone(): void
    {
        $this->added();
        $this->send('PUT', '/stocks/fiyatlar', ['day' => '2026-12-02', 'prices' => [$this->stock->id => '50']]);

        $this->split(['split_on' => '2026-12-01', 'bonus' => '100', 'cut' => ''], oldPrices: [])->assertSessionHasNoErrors()->assertRedirect($this->path());

        $this->assertSame([200, 1_000_000, 500_000, 0], $this->state());
    }

    public function test_changed_split_is_previewed_again_and_can_be_edited(): void
    {
        $this->added();
        $this->send('POST', $this->path('/bolunme'), ['split_on' => '2026-12-01', 'bonus' => '100', 'cut' => '']);
        $confirm = session('preview')['confirm'];
        $this->send('POST', $this->path('/bolunme'), ['split_on' => '2026-12-01', 'bonus' => '200', 'cut' => '', 'confirm' => $confirm])->assertSessionHas('preview');
        $this->assertSame(0, StockEvent::count());

        $this->split(['split_on' => '2026-12-01', 'bonus' => '100', 'cut' => ''])->assertSessionHasNoErrors();
        $event = StockEvent::sole();
        $this->get("/stocks/bolunme/{$event->id}")->assertOk()->assertSee('value="100"', false);
        $this->split(['split_on' => '2026-12-01', 'bonus' => '400', 'cut' => '80'], $event)->assertSessionHasNoErrors();
        $this->assertSame([100, 500_000, 500_000, 0], $this->state());
        $this->get("/stocks/bolunme/{$event->id}")->assertOk()->assertSee('value="400"', false)->assertSee('value="80"', false);

        $this->send('DELETE', "/stocks/bolunme/{$event->id}")->assertSessionHasNoErrors();
        $this->assertSame([0, [100, 500_000, 500_000, 0]], [StockEvent::count(), $this->state()]);
    }

    /** Bölünmenin günü ileri alınınca, eski günüyle bölünmüş son fiyat "eski fiyat" sanılmamalı. */
    public function test_moving_a_split_to_its_real_day_does_not_split_the_new_price_again(): void
    {
        $this->added();
        $this->split(['split_on' => '2026-12-01', 'bonus' => '100', 'cut' => '']);
        $this->send('PUT', '/stocks/fiyatlar', ['day' => '2026-12-08', 'prices' => [$this->stock->id => '25']])->assertSessionHasNoErrors();

        $moved = ['split_on' => '2026-12-05', 'bonus' => '100', 'cut' => ''];
        $this->send('PUT', '/stocks/bolunme/'.StockEvent::sole()->id, $moved)->assertSessionHas('preview.old', []);
        $this->split($moved, StockEvent::sole())->assertSessionHasNoErrors();

        $this->assertSame([200, 500_000, 500_000, 0], $this->state());
    }

    public function test_price_of_an_opening_goes_with_its_record(): void
    {
        $form = ['traded_on' => '2026-12-01', 'price' => '600', 'cost' => '5000'];
        $wrong = $this->added('opening', $form);
        $twin = $this->added('opening', ['quantity' => '10'] + $form);
        $prices = fn () => DB::table('stock_prices')->orderBy('day')->pluck('price', 'day')->all();

        $this->send('DELETE', "/stocks/kayit/{$wrong->id}")->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-01' => 6_000_000], $prices());
        $this->send('PUT', "/stocks/kayit/{$twin->id}", ['traded_on' => '2026-11-20', 'quantity' => '10', 'price' => '60', 'cost' => '500'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-11-20' => 600_000], $prices());
        $this->send('DELETE', "/stocks/kayit/{$twin->id}")->assertSessionHasNoErrors();
        $this->assertSame([], $prices());
    }

    public function test_split_used_by_a_later_sale_cannot_be_deleted(): void
    {
        $this->added();
        $this->split(['split_on' => '2026-12-01', 'bonus' => '100', 'cut' => ''])->assertSessionHasNoErrors();
        $this->added('sell', ['quantity' => '200', 'price' => '26', 'traded_on' => '2026-12-02']);

        $this->send('DELETE', '/stocks/bolunme/'.StockEvent::sole()->id)->assertSessionHasErrors(['form' => '2 Aralık 2026 günü 200 lot satılmış görünüyor ama o gün elinde 100 lot var.']);

        $this->assertSame([0, 0, 0, 20_000], $this->state());
        foreach ([$this->path(), '/portfolio', '/net-worth', '/'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/portfolio')->assertSee('Elinde kalan hisse yok.')->assertSee('Sattıkların:');
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function badSplits(): array
    {
        return [
            'oran yok' => [['bonus' => '', 'cut' => ''], 'bonus'], 'sıfır oran' => [['bonus' => '0', 'cut' => '0'], 'bonus'],
            'hepsi silinir' => [['bonus' => '', 'cut' => '100'], 'cut'], 'neredeyse hepsi' => [['bonus' => '', 'cut' => '99,95'], 'cut'],
            'çok büyük' => [['bonus' => '100001', 'cut' => ''], 'bonus'], 'fazla ondalık' => [['bonus' => '1,123456', 'cut' => ''], 'bonus'],
            'yarın' => [['split_on' => '2026-12-18'], 'split_on'], 'elde yokken' => [['split_on' => '2026-11-10'], 'split_on'], 'aynı gün ikincisi' => [['split_on' => '2026-12-05'], 'split_on'],
        ];
    }

    #[DataProvider('badSplits')]
    public function test_impossible_splits_are_refused(array $over, string $field): void
    {
        $this->added();
        $this->split(['split_on' => '2026-12-05', 'bonus' => '10', 'cut' => ''])->assertSessionHasNoErrors();

        $this->send('POST', $this->path('/bolunme'), [...['split_on' => '2026-12-01', 'bonus' => '100', 'cut' => ''], ...$over])->assertSessionHasErrors($field);

        $this->assertSame(1, StockEvent::count());
    }

    public function test_a_price_that_looks_like_a_missed_split_is_asked_first(): void
    {
        $this->added();
        $later = ['traded_on' => '2026-12-10', 'price' => '25'];
        $this->trade(over: $later)->assertSessionHasErrors('price');
        $this->get($this->path('?islem=alis'))->assertOk()->assertSee('name="confirm_price" value="250000"', false)->assertSee('₺50,00');
        // Onay yazılan fiyata aittir.
        $this->trade(over: ['price' => '20', 'confirm_price' => '250000'] + $later)->assertSessionHasErrors('price');
        $this->added(over: ['confirm_price' => '250000'] + $later);

        $row = ['day' => '2026-12-17', 'prices' => [$this->stock->id => '50']];
        $this->send('PUT', '/stocks/fiyatlar', $row)->assertSessionHasErrors("prices.{$this->stock->id}");
        $this->assertSame(0, DB::table('stock_prices')->count());
        $this->send('PUT', '/stocks/fiyatlar', [...$row, 'confirm' => [$this->stock->id => '500000']])->assertSessionHasNoErrors();
        // Aynı günün yanlış fiyatı düzeltilirken bir gün öncekiyle karşılaştırılır.
        $this->send('PUT', '/stocks/fiyatlar', ['day' => '2026-12-17', 'prices' => [$this->stock->id => '26']])->assertSessionHasNoErrors();
        $this->assertSame([200, 520_000, 750_000, 0], $this->state());

        // Kaydın kendi fiyatı değişmiyorsa yeniden sorulmaz.
        $trade = StockTrade::orderByDesc('id')->firstOrFail();
        $this->send('PUT', "/stocks/kayit/{$trade->id}", ['traded_on' => '2026-12-10', 'quantity' => '100', 'price' => '25', 'fee' => '', 'account_id' => '', 'note' => 'n'])->assertSessionHasNoErrors();
    }

    public function test_bulk_prices_are_written_together_or_not_at_all(): void
    {
        $sise = Stock::create(['code' => 'SISE', 'live_code' => 'SISE']);
        $kchol = Stock::create(['code' => 'KCHOL', 'live_code' => 'KCHOL']);
        $this->added();
        $this->send('POST', "/stocks/{$sise->id}/kayit", ['side' => 'buy', 'traded_on' => '2026-12-15', 'quantity' => '10', 'price' => '40'])->assertSessionHasNoErrors();
        $this->get('/stocks/fiyatlar')->assertOk()->assertSee('THYAO')->assertSee('SISE')->assertDontSee('KCHOL');
        $this->get('/portfolio')->assertOk()->assertSee('THYAO için yazılan fiyat 7 günden eski')->assertSee('₺5.400,00');

        $save = fn (array $prices, string $day = '2026-12-17') => $this->send('PUT', '/stocks/fiyatlar', ['day' => $day, 'prices' => $prices]);
        $save([$this->stock->id => '52,5', $sise->id => ''])->assertSessionHasNoErrors()->assertRedirect(route('portfolio.index').'#hisseler');
        $this->assertSame([525_000], DB::table('stock_prices')->pluck('price')->all());

        $save([$this->stock->id => '', $sise->id => ''])->assertSessionHasErrors('form');
        $save([$this->stock->id => '53', $kchol->id => '10'])->assertSessionHasErrors('form');
        $save([$this->stock->id => '53', $sise->id => 'x'])->assertSessionHasErrors("prices.{$sise->id}");
        $save([$this->stock->id => '53'], '2026-12-18')->assertSessionHasErrors('day');
        $this->assertSame([525_000], DB::table('stock_prices')->pluck('price')->all());
        $this->send('PUT', '/stocks/fiyatlar', ['day' => '2026-12-17', 'single' => '1', 'prices' => [$this->stock->id => '53']])->assertRedirect($this->path());
        $this->assertSame([530_000], DB::table('stock_prices')->pluck('price')->all());
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function badTrades(): array
    {
        return [
            'lot yok' => [['quantity' => '0'], 'quantity'], 'lot büyük' => [['quantity' => '100000000'], 'quantity'], 'harf' => [['price' => 'abc'], 'price'],
            'fiyat büyük' => [['price' => '1000000'], 'price'], 'tutar küçük' => [['quantity' => '0,0001', 'price' => '0,01'], 'quantity'], 'yarın' => [['traded_on' => '2026-12-18'], 'traded_on'],
            'çok eski' => [['traded_on' => '1999-12-31'], 'traded_on'], 'tür' => [['side' => 'gift'], 'side'], 'eksi masraf' => [['fee' => '-1'], 'fee'],
            'elde yok' => [['side' => 'sell'], 'quantity'], 'masraf satışı yutar' => [['side' => 'sell', 'fee' => '5000'], 'fee'], 'açılışın maliyeti yok' => [['side' => 'opening'], 'cost'],
            'uzun not' => [['note' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'], 'note'],
        ];
    }

    #[DataProvider('badTrades')]
    public function test_impossible_trades_are_refused(array $over, string $field): void
    {
        $this->trade(over: $over)->assertSessionHasErrors($field);

        $this->assertSame([0, 0], [StockTrade::count(), DB::table('stock_prices')->count()]);
    }

    public function test_only_own_open_lira_accounts_can_be_chosen(): void
    {
        $card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card']);
        $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $archived = Account::factory()->create(['user_id' => $this->user->id, 'archived_at' => now()]);
        $foreign = Account::factory()->create();
        foreach ([$card, $usd, $archived, $foreign] as $account) {
            $this->trade(over: ['account_id' => $account->id])->assertSessionHasErrors('account_id');
        }
        $this->assertSame(0, StockTrade::count());
    }

    public function test_records_of_others_do_not_exist(): void
    {
        $trade = $this->added();
        $this->split(['split_on' => '2026-12-01', 'bonus' => '100', 'cut' => '']);
        $event = StockEvent::sole();
        $owner = $this->user;
        $this->user = User::factory()->create();

        foreach (["/stocks/kayit/{$trade->id}", "/stocks/bolunme/{$event->id}"] as $url) {
            $this->actingAs($this->user)->get($url)->assertNotFound();
            $this->send('DELETE', $url)->assertNotFound();
        }
        $this->send('PUT', "/stocks/kayit/{$trade->id}", ['traded_on' => '2026-11-10', 'quantity' => '1', 'price' => '50'])->assertNotFound();
        $this->send('PUT', "/stocks/bolunme/{$event->id}", ['split_on' => '2026-12-01', 'bonus' => '5'])->assertNotFound();
        $this->send('PUT', '/stocks/fiyatlar', ['day' => '2026-12-17', 'prices' => [$this->stock->id => '1']])->assertSessionHasErrors('form');
        $this->get($this->path())->assertOk()->assertSee('Bu hissede kaydın yok')->assertDontSee('200 lot');
        $this->user = $owner;
        $this->assertSame([200, 500_000, 500_000, 0], $this->state());
    }

    public function test_turning_the_feature_off_keeps_records_visible(): void
    {
        $trade = $this->added(over: ['account_id' => $this->bank->id]);
        config(['stocks.enabled' => false]);

        $this->get($this->path())->assertOk()->assertSee('₺5.000,00')->assertDontSee('islem=');
        $this->get('/portfolio')->assertOk()->assertSee('THYAO')->assertDontSee('/stocks/fiyatlar');
        $this->get('/accounts')->assertOk()->assertDontSee('/stocks/kayit');
        $this->trade()->assertNotFound();
        $this->get("/stocks/kayit/{$trade->id}")->assertNotFound();
        $this->get('/stocks/fiyatlar')->assertNotFound();
        $this->send('PUT', '/stocks/fiyatlar', ['day' => '2026-12-17', 'prices' => [$this->stock->id => '1']])->assertNotFound();
        $this->send('POST', $this->path('/bolunme'), ['split_on' => '2026-12-01', 'bonus' => '5'])->assertNotFound();
        $this->actingAs(User::factory()->create())->get($this->path())->assertNotFound();
    }

    public function test_linked_transfer_is_managed_from_the_record(): void
    {
        $trade = $this->added(over: ['account_id' => $this->bank->id]);

        $this->get('/accounts')->assertOk()->assertSee("/stocks/kayit/{$trade->id}")->assertSee('THYAO alışı');
        $this->send('DELETE', "/transfers/{$trade->transfer_id}")->assertSessionHasErrors(['transfer' => __('accounts.transfers.stockHint')]);
        $this->getJson('/api/v1/transfers')->assertOk()->assertJsonPath('data.0.stock_trade_id', $trade->id)->assertJsonPath('data.0.portfolio_trade_id', null);
        $this->deleteJson("/api/v1/transfers/{$trade->transfer_id}")->assertConflict()->assertJsonPath('code', 'stock_linked');
        $this->assertSame(1, Transfer::count());

        $this->bank->update(['archived_at' => now()]);
        $this->send('DELETE', "/stocks/kayit/{$trade->id}")->assertSessionHasErrors('form');
        $this->assertSame(1, StockTrade::count());
    }

    public function test_stock_can_be_counted_in_the_emergency_fund(): void
    {
        $this->added();
        $symbol = StockPortfolio::symbol($this->stock->id);
        $this->get('/emergency-fund')->assertOk()->assertSee('value="'.$symbol.'"', false)->assertSee('THYAO');

        $this->putJson('/api/v1/emergency-fund/settings', ['currency' => 'TRY', 'assets' => [$symbol]])->assertOk();
        $this->assertSame(500_000, app(EmergencyFund::class)->for($this->user->id, 'TRY', BusinessDate::today())['invested_minor']);
        $this->actingAs(User::factory()->create())->putJson('/api/v1/emergency-fund/settings', ['currency' => 'TRY', 'assets' => [$symbol]])->assertUnprocessable();
    }

    public function test_pages_speak_english_and_portfolio_adds_stocks_to_the_total(): void
    {
        $this->user->forceFill(['locale' => 'en'])->save();
        $this->added(over: ['price' => '50.25', 'traded_on' => '2026-12-16']);
        DB::table('portfolio_trades')->insert(['user_id' => $this->user->id, 'symbol' => 'gold', 'side' => 'buy', 'traded_on' => '2026-12-16', 'quantity' => 10_000, 'price' => 50_000_000, 'fee_minor' => 0]);

        $this->get('/portfolio')->assertOk()->assertSee('10,025.00')->assertSee('100 shares')->assertSee('Update prices');
        foreach (['elimde', 'alis', 'satis', 'bolunme', 'fiyat'] as $form) {
            $html = (string) $this->get($this->path('?islem='.$form.'&hepsi=1'))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(?:stocks|portfolio)\.[a-z]+\.[a-zA-Z]+/', strip_tags($html), $form);
            $this->assertSame($form === 'satis', str_contains($html, 'value="100"'));
        }

        $this->split(['split_on' => '2026-12-17', 'bonus' => '', 'cut' => '', 'rights' => '20', 'rights_price' => '1.5', 'rights_until' => '2027-01-08'])->assertSessionHasNoErrors();
        $this->get('/portfolio')->assertOk()->assertSee('100 shares + rights for 20 shares');
        foreach (['', '?islem=bolunme', '?islem=hak-kullan&hepsi=1', '?islem=hak-sat&hepsi=1'] as $query) {
            $html = (string) $this->get($this->path($query))->assertOk()->assertSee('unused rights for 20 shares')->assertSee('20% rights issue')->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(?:stocks|portfolio)\.[a-z]+\.[a-zA-Z]+/', strip_tags($html), $query);
            $this->assertSame(str_contains($query, 'hepsi'), str_contains($html, 'value="20"'));
        }
    }

    public function test_a_day_is_valued_by_the_price_known_on_that_day(): void
    {
        $this->added(over: ['traded_on' => '2026-09-10']);
        foreach (['2026-09-28' => '55', '2026-10-05' => '60', '2026-10-30' => '64', '2026-12-16' => '70'] as $day => $price) {
            $this->send('PUT', '/stocks/fiyatlar', ['day' => $day, 'prices' => [$this->stock->id => $price]])->assertSessionHasNoErrors();
        }
        $this->split(['split_on' => '2026-11-20', 'bonus' => '100', 'cut' => ''], oldPrices: [])->assertSessionHasNoErrors();

        $dates = array_map(fn (string $d) => BusinessDate::today()->setDateFrom(new \DateTime($d)), ['2026-08-31', '2026-09-30', '2026-10-31', '2026-11-30', '2026-12-17']);
        $asset = app(StockPortfolio::class)->for($this->user->id, $dates)['assets'][0];

        $this->assertSame([0, 550_000, 640_000, 640_000, 1_400_000], $asset->values);
        $this->assertSame([0, 100, 100, 200, 200], array_map(fn (int $q) => intdiv($q, 10_000), $asset->quantities));
    }
}
