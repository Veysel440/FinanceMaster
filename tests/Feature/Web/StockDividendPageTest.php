<?php

namespace Tests\Feature\Web;

use App\Actions\Transactions\ReverseTransaction;
use App\Http\Middleware\SubmitOnce;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Stock;
use App\Models\StockTrade;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountService;
use App\Services\NetWorth\NetWorth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Temettü ve toplam getiri (ADR 0081): hisseye bağlı gelir, kayıtlı gelirin bağlanması, bağın kalkması. */
class StockDividendPageTest extends TestCase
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
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Aracı kurum', 'type' => 'bank', 'currency' => 'TRY', 'opening_balance' => '100000', 'created_at' => '2026-09-05 10:00:00']);
        $this->stock = Stock::create(['code' => 'THYAO', 'live_code' => 'THYAO', 'name' => 'TURK HAVA YOLLARI AO']);
    }

    protected function tearDown(): void
    {
        $this->artisan('finance:ledger:check')->assertSuccessful()->run();
        parent::tearDown();
    }

    private function send(string $method, string $url, array $data = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->user)->from($this->path())->call($method, $url, [SubmitOnce::FIELD => Str::random(40), ...$data]);
    }

    private function path(string $more = ''): string
    {
        return "/stocks/{$this->stock->id}{$more}";
    }

    private function trade(string $side, string $day, string $lots, string $price, array $over = [], ?User $as = null): void
    {
        $this->send('POST', $this->path('/kayit'), ['side' => $side, 'traded_on' => $day, 'quantity' => $lots, 'price' => $price, ...$over], $as)->assertSessionHasNoErrors();
    }

    private function dividend(array $over = [], ?User $as = null): TestResponse
    {
        return $this->send('POST', $this->path('/temettu'), ['amount' => '850', 'date' => '2026-12-16', 'account_id' => $this->bank->id, 'note' => '', ...$over], $as);
    }

    private function income(array $over = []): Transaction
    {
        $category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Diğer gelir '.Str::random(5)]);

        return Transaction::create([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $category->id, 'type' => 'income', 'amount' => '340.50',
            'date' => '2026-12-15', 'description' => 'EFT TEMETTU ODEMESI', ...$over,
        ]);
    }

    private function balance(): int
    {
        return app(AccountService::class)->balanceOf($this->bank->refresh())->minor;
    }

    /** Planın kabul ölçütü: brüt 1.000 TL, hak gününde satılmış, sonra ödenmiş; hesaba geçen 850 gelir yazılır. */
    public function test_a_dividend_paid_after_the_last_sale_is_income(): void
    {
        $this->trade('buy', '2026-11-10', '100', '50');
        $this->trade('sell', '2026-12-14', '100', '52');
        $this->dividend()->assertSessionHasNoErrors()->assertRedirect($this->path());

        $row = Transaction::with('category')->sole();
        $this->assertSame(['income', 85_000, 'TRY', '2026-12-16', $this->stock->id, 'THYAO temettüsü', 'Temettü', Category::DIVIDEND], [
            $row->type, $row->amount->minor, $row->currency, $row->date->toDateString(), $row->stock_id, $row->description, $row->category?->name, $row->category?->system_key,
        ]);
        $this->assertSame(10_085_000, $this->balance());
        $this->assertSame(1, AuditLog::where('action', 'transaction.created')->count());
        // 200 satış kârı + 850 temettü.
        $this->get($this->path())->assertOk()->assertSee('Temettüler')->assertSee('₺850,00')->assertSeeInOrder(['Toplam getiri', '₺1.050,00']);
    }

    public function test_total_return_adds_the_parts_and_net_worth_counts_the_money_once(): void
    {
        // Maliyet 5.000 + 1.000; 40 lot satışta (60 − 50) × 40 = 400 kâr; kalan 60 lotun değeri 3.300, maliyeti 3.000.
        $this->trade('buy', '2026-11-10', '100', '50', ['account_id' => $this->bank->id]);
        $this->get($this->path())->assertOk()->assertDontSee('Toplam getiri');
        $this->trade('sell', '2026-12-01', '40', '60', ['account_id' => $this->bank->id, 'confirm_price' => '600000']);
        $this->send('PUT', '/stocks/fiyatlar', ['day' => '2026-12-16', 'prices' => [$this->stock->id => '55']])->assertSessionHasNoErrors();
        $this->dividend(['amount' => '120,50'])->assertSessionHasNoErrors();
        $this->dividend(['amount' => '79,50', 'date' => '2026-12-10', 'note' => 'ikinci taksit'])->assertSessionHasNoErrors();

        // 300 + 400 + 200.
        $this->get($this->path())->assertOk()->assertSee('ikinci taksit')->assertSeeInOrder(['Satışlardan kâr', '₺400,00', 'Temettü', '₺200,00', 'Toplam getiri', '₺900,00']);
        $this->get('/portfolio')->assertOk()->assertSeeInOrder(['Temettü', '₺200,00', 'Toplam getiri', '₺900,00']);

        // Hesap: 100.000 − 5.000 + 2.400 + 200; hisse 3.300. Net varlık = 100.000 + toplam getiri.
        $this->assertSame(9_760_000, $this->balance());
        $points = app(NetWorth::class)->for($this->user->id, 'TRY', 1)['points'];
        $this->assertSame(10_090_000, end($points)['net']);
    }

    public function test_a_loss_is_called_a_loss(): void
    {
        $this->trade('buy', '2026-11-10', '100', '50');
        $this->send('PUT', '/stocks/fiyatlar', ['day' => '2026-12-16', 'prices' => [$this->stock->id => '45']])->assertSessionHasNoErrors();
        $this->dividend(['amount' => '100'])->assertSessionHasNoErrors();
        $this->get($this->path())->assertOk()->assertSeeInOrder(['Toplam kayıp', '₺400,00']);
        $this->get('/portfolio')->assertOk()->assertSeeInOrder(['Toplam kayıp', '₺400,00']);
    }

    public function test_income_already_in_the_ledger_is_linked_not_written_again(): void
    {
        $this->trade('buy', '2026-11-10', '100', '50');
        $income = $this->income();
        $this->get($this->path('?islem=temettu'))->assertOk()->assertSee('EFT TEMETTU ODEMESI')->assertSee('₺340,50');
        // Öteki alanlar boş ya da hatalı olsa da kullanılmaz.
        $this->dividend(['income_transaction_id' => $income->id, 'amount' => '', 'date' => 'x', 'account_id' => ''])->assertSessionHasNoErrors()->assertRedirect($this->path());

        $after = $income->fresh();
        $this->assertSame([1, $this->stock->id, 34_050, '2026-12-15', $income->category_id, 'EFT TEMETTU ODEMESI'], [
            Transaction::count(), $after->stock_id, $after->amount->minor, $after->date->toDateString(), $after->category_id, $after->description,
        ]);
        $this->assertSame(0, Category::whereNotNull('system_key')->count());
        $this->assertSame(1, AuditLog::where('action', 'transaction.updated')->count());
        $this->get($this->path('?islem=temettu'))->assertOk()->assertDontSee('income_transaction_id');
        $this->dividend(['income_transaction_id' => $income->id])->assertSessionHasErrors('income_transaction_id');

        // Bağı kaldırmak geliri silmez.
        $this->send('DELETE', "/stocks/temettu/{$income->id}")->assertRedirect($this->path())->assertSessionHas('status', 'Bağ kaldırıldı; gelir kaydın duruyor.');
        $this->assertSame([null, 34_050], [$income->fresh()->stock_id, $income->fresh()->amount->minor]);
        $this->send('DELETE', "/stocks/temettu/{$income->id}")->assertNotFound();
    }

    public function test_only_own_lira_income_can_be_linked(): void
    {
        $this->trade('buy', '2026-11-10', '100', '50');
        $dollar = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'bank', 'currency' => 'USD', 'opening_balance' => '100']);
        $other = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $foreign = $this->income();
        $this->trade('buy', '2026-11-10', '100', '50', as: $other);
        $this->dividend(['income_transaction_id' => $foreign->id], $other)->assertSessionHasErrors('income_transaction_id');
        $this->dividend(as: $other)->assertSessionHasErrors('account_id');
        foreach ([$this->income(['type' => 'expense']), $this->income(['account_id' => $dollar->id])] as $wrong) {
            $this->dividend(['income_transaction_id' => $wrong->id])->assertSessionHasErrors('income_transaction_id');
        }
        $this->assertSame(0, Transaction::whereNotNull('stock_id')->count());

        $this->dividend(['income_transaction_id' => $foreign->id])->assertSessionHasNoErrors();
        $this->send('DELETE', "/stocks/temettu/{$foreign->id}", as: $other)->assertNotFound();
        $this->assertSame($this->stock->id, $foreign->fresh()->stock_id);
        $this->actingAs($other)->get($this->path())->assertOk()->assertDontSee('Temettüler');
    }

    /** Temettü TL gelirdir: gelir olmaktan ya da TL olmaktan çıkan kayıt hisseye bağlı kalmaz. */
    public function test_the_link_ends_when_the_record_stops_being_lira_income(): void
    {
        $this->trade('buy', '2026-11-10', '100', '50');
        $dollar = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'bank', 'currency' => 'USD', 'opening_balance' => '100']);
        $expense = $this->income(['type' => 'expense', 'amount' => '500', 'date' => '2026-12-01']);
        $edit = fn (Transaction $t, array $over) => $this->send('PUT', "/transactions/{$t->id}", [
            'type' => 'income', 'amount' => '340,50', 'date' => '2026-12-15', 'category_id' => $t->category_id, 'account_id' => $this->bank->id, 'description' => 'd', ...$over,
        ])->assertSessionHasNoErrors();

        [$a, $b, $c] = [$this->income(['stock_id' => $this->stock->id]), $this->income(['stock_id' => $this->stock->id]), $this->income(['stock_id' => $this->stock->id])];
        $this->get("/transactions/{$a->id}/duzenle")->assertOk()->assertSee('Bu gelir THYAO temettüsü.');
        $edit($a, ['amount' => '400']);
        $this->assertSame([$this->stock->id, 40_000], [$a->fresh()->stock_id, $a->fresh()->amount->minor]);
        $edit($a, ['type' => 'expense']);
        $edit($b, ['account_id' => $dollar->id]);
        app(ReverseTransaction::class)->fromIncome($expense, $c);
        $this->assertSame([null, null, null], array_map(fn (Transaction $t) => $t->fresh()->stock_id, [$a, $b, $c]));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function badDividends(): array
    {
        return [
            'tutar yok' => [['amount' => ''], 'amount'], 'sıfır' => [['amount' => '0'], 'amount'], 'eksi' => [['amount' => '-5'], 'amount'], 'dizi' => [['amount' => ['5']], 'amount'],
            'yarın' => [['date' => '2026-12-18'], 'date'], 'çok eski' => [['date' => '1999-12-31'], 'date'], 'gün yok' => [['date' => ''], 'date'],
            'hesap yok' => [['account_id' => ''], 'account_id'], 'olmayan hesap' => [['account_id' => '999999'], 'account_id'], 'olmayan gelir' => [['income_transaction_id' => '999999'], 'income_transaction_id'],
            'dizi gelir' => [['income_transaction_id' => ['1']], 'income_transaction_id'], 'uzun not' => [['note' => str_repeat('a', 121)], 'note'],
        ];
    }

    #[DataProvider('badDividends')]
    public function test_bad_input_writes_nothing(array $over, string $field): void
    {
        $this->trade('buy', '2026-11-10', '100', '50');
        $this->dividend($over)->assertSessionHasErrors($field);
        $this->assertSame([0, 0], [Transaction::count(), Category::whereNotNull('system_key')->count()]);
    }

    public function test_card_and_foreign_currency_accounts_and_untracked_stocks_are_refused(): void
    {
        $this->dividend()->assertSessionHasErrors('form');
        $this->trade('buy', '2026-11-10', '100', '50');
        foreach ([['type' => 'credit_card', 'currency' => 'TRY'], ['type' => 'bank', 'currency' => 'USD']] as $kind) {
            $account = Account::factory()->create(['user_id' => $this->user->id, ...$kind]);
            $this->dividend(['account_id' => $account->id])->assertSessionHasErrors('account_id');
        }
        $this->assertSame(0, Transaction::count());
    }

    public function test_the_same_form_is_saved_once(): void
    {
        $this->trade('buy', '2026-11-10', '100', '50');
        $once = [SubmitOnce::FIELD => Str::random(40)];
        $this->dividend($once)->assertSessionHasNoErrors();
        $this->dividend($once);
        $this->assertSame(1, Transaction::count());
    }

    /** Kategori anahtarıyla bulunur; adı ve dili değişse de ikincisi açılmaz, eski "Temettü" kategorisi benimsenir. */
    public function test_the_category_is_adopted_and_reused(): void
    {
        $mine = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Temettü']);
        $this->trade('buy', '2026-11-10', '100', '50');
        $this->dividend()->assertSessionHasNoErrors();
        $mine->update(['name' => 'Kâr payı']);
        $this->user->forceFill(['locale' => 'en'])->save();
        $this->dividend(['date' => '2026-12-17'])->assertSessionHasNoErrors();
        $this->assertSame([$mine->id], Transaction::distinct()->pluck('category_id')->all());
        $this->assertSame(1, Category::whereNotNull('system_key')->count());
    }

    public function test_a_price_older_than_the_dividend_is_asked_for_again(): void
    {
        $this->trade('buy', '2026-12-10', '100', '50');
        $this->dividend(['date' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->get($this->path())->assertOk()->assertDontSee('temettüden önce yazdın');
        $this->dividend(['date' => '2026-12-16'])->assertSessionHasNoErrors();
        $this->get($this->path())->assertOk()->assertSee('temettüden önce yazdın');
        $this->send('PUT', '/stocks/fiyatlar', ['day' => '2026-12-17', 'prices' => [$this->stock->id => '48']])->assertSessionHasNoErrors();
        $this->get($this->path())->assertOk()->assertDontSee('temettüden önce yazdın');
    }

    /** Kayıtlar silinse de gelir ve bağı durur; portföy toplamına ise maliyeti olmayan hissenin temettüsü girmez. */
    public function test_dividends_outlive_the_trades(): void
    {
        $this->trade('buy', '2026-11-10', '100', '50');
        $this->dividend()->assertSessionHasNoErrors();
        $this->send('DELETE', '/stocks/kayit/'.StockTrade::value('id'))->assertSessionHasNoErrors();
        $this->get($this->path())->assertOk()->assertSee('Temettüler')->assertSee('₺850,00')->assertDontSee('Toplam getiri');
        $this->get('/portfolio')->assertOk()->assertDontSee('Toplam getiri');
    }

    public function test_writing_is_closed_while_the_feature_is_off(): void
    {
        $this->trade('buy', '2026-11-10', '100', '50');
        $this->dividend()->assertSessionHasNoErrors();
        config(['stocks.enabled' => false]);
        $this->dividend()->assertNotFound();
        $this->send('DELETE', '/stocks/temettu/'.Transaction::value('id'))->assertNotFound();
        $this->get($this->path())->assertOk()->assertSee('Temettüler')->assertDontSee('Bağı kaldır')->assertDontSee('islem=temettu');
    }
}
