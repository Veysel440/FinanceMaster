<?php

namespace Tests\Feature;

use App\Actions\Transactions\CreateTransaction;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\ReversalReason;
use App\Actions\Transactions\ReverseTransaction;
use App\Actions\Transactions\UpdateTransaction;
use App\Actions\Transfers\CreateTransfer;
use App\Actions\Transfers\DeleteTransfer;
use App\Domain\Market\MarketSymbol;
use App\Domain\Money\Currency;
use App\Domain\Money\IntegerMath;
use App\Domain\Money\Money;
use App\Domain\Stocks\StockBook;
use App\Models\Account;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\PersonalDebt;
use App\Models\PortfolioTrade;
use App\Models\Stock;
use App\Models\StockEvent;
use App\Models\StockTrade;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Debts\Loans;
use App\Services\Debts\PersonalDebts;
use App\Services\NetWorth\NetWorth;
use App\Services\Portfolio\Portfolio;
use App\Services\Portfolio\PortfolioTrades;
use App\Services\Stocks\StockPortfolio;
use App\Services\Stocks\StockTrades;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

/**
 * Rastgele (ama tohumu sabit) işlem dizileri. Beklenen bakiye testte ayrı bir
 * defterde tam sayıyla tutulur; uygulamanın hesabı her adımda onunla karşılaştırılır.
 * Bir tohum kırılırsa aynı tohum aynı diziyi yeniden üretir.
 */
class FinancialInvariantsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    /** @var list<Account> TRY, TRY, TRY, USD */
    private array $accounts;

    /** @var list<Category> */
    private array $categories;

    /** @var array<int, int> Hesap → beklenen bugünkü bakiye. */
    private array $expected = [];

    private Randomizer $random;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 12:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->actingAs($this->user);
        $this->categories = array_map(fn (string $n) => Category::create(['user_id' => $this->user->id, 'name' => $n]), ['Market', 'Ulaşım', 'Kredi']);
        foreach ([['Banka', 'TRY', '5000'], ['Kart', 'TRY', '0'], ['Birikim', 'TRY', '-125.55'], ['Dolar', 'USD', '300']] as [$name, $currency, $opening]) {
            $account = Account::create(['user_id' => $this->user->id, 'name' => $name, 'type' => 'bank', 'currency' => $currency, 'opening_balance' => $opening]);
            $this->accounts[] = $account;
            $this->expected[$account->id] = $account->opening_balance->minor;
        }
    }

    /** @return array<string, array{int}> */
    public static function seeds(): array
    {
        return ['tohum 1' => [1], 'tohum 20261215' => [20261215], 'tohum 987654' => [987654]];
    }

    #[DataProvider('seeds')]
    public function test_balances_follow_every_random_operation(int $seed): void
    {
        $this->random = new Randomizer(new Mt19937($seed));
        /** @var list<array{0: Transaction|Transfer, 1: array<int, int>}> $live */
        $live = [];

        for ($step = 1; $step <= 40; $step++) {
            $op = $live === [] ? 0 : $this->random->getInt(0, 9);
            if ($op <= 3) {
                $live[] = $this->randomTransaction();
            } elseif ($op <= 6) {
                $before = $this->netWorth();
                [$transfer, $effect] = $this->randomTransfer();
                $live[] = [$transfer, $effect];
                $this->assertSame($before, $this->netWorth(), "Aynı para biriminde transfer net varlığı değiştirdi (adım {$step}).");
            } else {
                $at = $this->random->getInt(0, count($live) - 1);
                [$record, $effect] = $live[$at];
                if ($record instanceof Transaction && $op === 7) {
                    $live[$at] = $this->changeAmount($record, $effect);
                } else {
                    $record instanceof Transfer ? app(DeleteTransfer::class)->handle($record) : app(DeleteTransaction::class)->handle($record);
                    $this->apply($effect, -1);
                    array_splice($live, $at, 1);
                }
            }
            $this->assertBalances("tohum {$seed}, adım {$step}");
        }

        // Bölünmüş işlemde ana kategorinin kalanı + paylar = tutar: kategori toplamları gideri tam verir.
        app(CreateTransaction::class)->handle($this->user->id, [
            'account_id' => $this->accounts[1]->id, 'category_id' => $this->categories[0]->id, 'type' => 'expense', 'amount' => '100.01', 'date' => '2026-12-15',
            'splits' => [['category_id' => $this->categories[1]->id, 'amount' => '33.34'], ['category_id' => $this->categories[2]->id, 'amount' => '66.66']],
        ]);
        $split = Transaction::latest('id')->firstOrFail();
        foreach ([3335, 1201] as $minor) {
            app(ReverseTransaction::class)->handle($split, Money::ofMinor($minor, Currency::TRY), CarbonImmutable::parse('2026-12-15'), ReversalReason::BankCancellation);
        }
        $spent = (int) DB::table('transactions')->where('type', 'expense')->where('currency', 'TRY')->where('date', '<=', '2026-12-15')->sum('amount_minor');
        $shares = $this->getJson('/api/v1/reports/category-breakdown?start_date=2026-01-01&end_date=2026-12-15')->assertOk()->json('data.data');
        $this->assertSame($spent, array_sum(array_map(Money::parseMinor(...), $shares)));

        $this->artisan('finance:ledger:check')->assertSuccessful();

        // Hepsi geri alınınca başlangıçtaki açılış bakiyelerine dönülür.
        $split->reversals()->get()->push($split)->each(fn (Transaction $t) => app(DeleteTransaction::class)->handle($t));
        foreach ($live as [$record]) {
            $record instanceof Transfer ? app(DeleteTransfer::class)->handle($record) : app(DeleteTransaction::class)->handle($record);
        }
        foreach ($this->accounts as $account) {
            $this->expected[$account->id] = $account->opening_balance->minor;
        }
        $this->assertBalances('hepsi silindi');
    }

    #[DataProvider('seeds')]
    public function test_loans_keep_principal_interest_and_undo_exact(int $seed): void
    {
        $this->random = new Randomizer(new Mt19937($seed));
        $loans = app(Loans::class);
        $account = $this->accounts[0];

        for ($i = 0; $i < 4; $i++) {
            $principal = $this->random->getInt(500_000, 9_000_000);
            $count = $this->random->getInt(3, 24);
            $installment = intdiv($principal, $count) + $this->random->getInt(1, intdiv($principal, 50));
            $empty = $this->state();
            $loan = $loans->create($this->user->id, [
                'account_id' => $account->id, 'category_id' => $this->categories[2]->id, 'name' => 'Kredi '.$i, 'currency' => 'TRY',
                'principal_minor' => $principal, 'installment_minor' => $installment, 'installment_count' => $count, 'paid_count' => 0,
                'opened_on' => '2026-08-20', 'first_due_on' => '2026-09-20',
            ], $account->id, null);
            $this->assertLoan($loan);

            $extra = $this->random->getInt(100, intdiv($loan->fresh()->remaining(), 2));
            $before = $this->state();
            $loans->payExtra($loan->fresh(), $extra, '2026-12-14', $this->random->getInt(0, 1) === 1 ? Loans::SHORTER : Loans::LIGHTER);
            $this->assertLoan($loan);
            $loans->undo($loan->fresh());
            $this->assertSame($before, $this->state(), 'Ara ödemenin geri alınması eski durumu vermeli.');

            $loans->close($loan->fresh(), $loan->fresh()->remaining() + $this->random->getInt(0, 5000), '2026-12-15');
            $this->assertLoan($loan);
            $this->assertSame(0, $loan->fresh()->remaining());
            $this->artisan('finance:ledger:check')->assertSuccessful();
            $loans->undo($loan->fresh());
            $this->assertSame($before, $this->state(), 'Erken kapamanın geri alınması eski durumu vermeli.');

            $loans->delete($loan->fresh());
            $this->assertSame($empty, $this->state(), 'Silinen kredi hesapta iz bırakmamalı.');
        }
    }

    #[DataProvider('seeds')]
    public function test_personal_debts_never_go_below_zero_and_undo_exact(int $seed): void
    {
        $this->random = new Randomizer(new Mt19937($seed));
        $debts = app(PersonalDebts::class);

        foreach (['lent', 'borrowed'] as $direction) {
            $empty = $this->state();
            $amount = $this->random->getInt(1000, 5_000_000);
            $debt = $debts->create($this->user->id, ['person' => 'Elif', 'direction' => $direction, 'amount_minor' => $amount, 'currency' => 'TRY', 'opened_on' => '2026-11-01', 'due_on' => null, 'note' => null], $this->accounts[0]->id);
            // Para borca dönüştü; net varlık aynı kaldı.
            $this->assertSame($empty['net'], $this->netWorth());

            $before = $this->state();
            $payment = $debts->pay($debt, $this->random->getInt(1, $amount), '2026-12-01', $this->accounts[2]->id);
            $this->assertSame($empty['net'], $this->netWorth());
            $left = PersonalDebt::findOrFail($debt->id)->remaining();
            $this->assertSame($amount - $payment->amount_minor, $left);
            try {
                $debts->pay($debt, $left + 1, '2026-12-02', null);
                $this->fail('Kalandan fazlası ödenemez.');
            } catch (ValidationException) {
                $this->assertSame($left, PersonalDebt::findOrFail($debt->id)->remaining());
            }
            $this->artisan('finance:ledger:check')->assertSuccessful();
            $debts->deletePayment($debt, $payment);
            $this->assertSame($before, $this->state());
            $debts->delete($debt);
            $this->assertSame($empty, $this->state());
        }
    }

    #[DataProvider('seeds')]
    public function test_portfolio_never_sells_more_than_held_and_undo_exact(int $seed): void
    {
        $this->random = new Randomizer(new Mt19937($seed));
        $trades = app(PortfolioTrades::class);
        $empty = $this->state();
        $held = 0;
        $done = [];

        for ($i = 0; $i < 20; $i++) {
            $sell = $held > 0 && $this->random->getInt(0, 1) === 1;
            // Zaman ileri gider: her satış o güne kadar eldekiyle karşılaştırılır.
            $row = ['symbol' => MarketSymbol::Quarter, 'side' => $sell ? 'sell' : 'buy', 'traded_on' => CarbonImmutable::parse('2026-11-01')->addDays($i)->toDateString(),
                'price' => $this->random->getInt(1_000_000, 90_000_000), 'fee_minor' => $this->random->getInt(0, 500), 'note' => null];
            $quantity = $this->random->getInt(1, $sell ? $held : 5_000_000);
            if ($sell) {
                try {
                    $trades->create($this->user->id, [...$row, 'quantity' => $held + 1], $this->accounts[0]->id);
                    $this->fail('Eldekinden fazlası satılamaz.');
                } catch (ValidationException) {
                    $this->assertSame(count($done), PortfolioTrade::count());
                }
            }
            $done[] = $trades->create($this->user->id, [...$row, 'quantity' => $quantity], $this->accounts[0]->id);
            $held += $sell ? -$quantity : $quantity;
            $assets = app(Portfolio::class)->for($this->user->id, [CarbonImmutable::parse('2026-12-15')])['assets'];
            $this->assertSame($held, $assets[0]->quantity());
        }

        // Gelir ve gider yazılmaz; yalnızca para yer değiştirir.
        $this->assertSame(0, Transaction::count());
        $this->artisan('finance:ledger:check')->assertSuccessful();
        foreach (array_reverse($done) as $trade) {
            $trades->delete($trade);
        }
        $this->assertSame($empty, $this->state());
    }

    #[DataProvider('seeds')]
    public function test_stocks_never_sell_more_than_held_and_undo_exact(int $seed): void
    {
        $this->random = new Randomizer(new Mt19937($seed));
        $trades = app(StockTrades::class);
        $stock = Stock::create(['code' => 'THYAO', 'live_code' => 'THYAO']);
        $empty = $this->state();
        $undo = [];
        $held = $cash = 0;
        $asset = fn () => app(StockPortfolio::class)->for($this->user->id, [CarbonImmutable::parse('2026-12-15')], $stock->id)['assets'][0];

        for ($i = 0; $i < 20; $i++) {
            $day = CarbonImmutable::parse('2026-11-01')->addDays($i)->toDateString();
            $kind = $held === 0 ? 0 : $this->random->getInt(0, 3);
            if ($kind === 3) {
                // Bedelli: hakkın bir kısmı kullanılır, kalanı satılır.
                $ratio = $this->random->getInt(1_000_000, 20_000_000);
                $event = $trades->saveEvent($this->user->id, $stock, null, ['split_on' => $day, 'merge_ratio' => null, 'bonus_ratio' => null, 'rights_ratio' => $ratio, 'rights_price' => 10_000, 'rights_until' => $day]);
                $undo[] = fn () => $trades->deleteEvent($event);
                $rights = IntegerMath::mulDiv($held, $ratio, StockBook::RATIO);
                $used = $this->random->getInt(0, $rights);
                foreach ([['rights_buy', $used, 10_000], ['rights_sell', $rights - $used, 50_000]] as [$side, $quantity, $price]) {
                    if ($quantity >= 1000) {
                        $trade = $trades->create($this->user->id, $stock, ['side' => $side, 'traded_on' => $day, 'quantity' => $quantity, 'price' => $price, 'cost_minor' => null, 'fee_minor' => 0, 'note' => null], $this->accounts[0]->id);
                        $held += $side === 'rights_buy' ? $quantity : 0;
                        $cash += $trade->cash();
                        $undo[] = fn () => $trades->delete($trade);
                    }
                }
            } elseif ($kind === 2) {
                $bonus = $this->random->getInt(1, 20_000_000);
                $event = $trades->saveEvent($this->user->id, $stock, null, ['split_on' => $day, 'merge_ratio' => null, 'bonus_ratio' => $bonus]);
                $held += IntegerMath::mulDiv($held, $bonus, StockBook::RATIO);
                $undo[] = fn () => $trades->deleteEvent($event);
            } else {
                $row = ['side' => $kind === 1 ? 'sell' : 'buy', 'traded_on' => $day, 'price' => $this->random->getInt(100_000, 9_000_000), 'cost_minor' => null, 'fee_minor' => $this->random->getInt(0, 5), 'note' => null];
                if ($kind === 1) {
                    try {
                        $trades->create($this->user->id, $stock, [...$row, 'quantity' => $held + 1], $this->accounts[0]->id);
                        $this->fail('Eldekinden fazlası satılamaz.');
                    } catch (ValidationException) {
                        $this->assertSame($held, $asset()->quantity());
                    }
                }
                $quantity = $this->random->getInt(min(1000, $held ?: 1000), $kind === 1 ? $held : 50_000_000);
                $trade = $trades->create($this->user->id, $stock, [...$row, 'quantity' => $quantity], $this->accounts[0]->id);
                $held += $kind === 1 ? -$quantity : $quantity;
                $cash += $trade->cash();
                $undo[] = fn () => $trades->delete($trade);
            }
            $now = $asset();
            $this->assertSame([$held, $now->gain() - $cash], [$now->quantity(), $now->cost()]);
        }

        $this->assertSame(0, Transaction::count());
        $this->artisan('finance:ledger:check')->assertSuccessful();
        foreach (array_reverse($undo) as $step) {
            $step();
        }
        $this->assertSame($empty, $this->state());
    }

    public function test_changing_the_default_currency_does_not_touch_existing_records(): void
    {
        $this->random = new Randomizer(new Mt19937(7));
        for ($i = 0; $i < 10; $i++) {
            $this->randomTransaction();
        }
        $rows = fn () => [DB::table('transactions')->orderBy('id')->get(['amount_minor', 'currency', 'account_id'])->toArray(), DB::table('accounts')->orderBy('id')->get(['currency', 'opening_balance_minor'])->toArray()];
        $before = $rows();

        $this->putJson('/api/v1/settings', ['currency' => 'EUR', 'locale' => 'tr'])->assertOk();

        $this->assertSame('EUR', $this->user->fresh()->currency);
        $this->assertEquals($before, $rows());
        $this->assertBalances('varsayılan para birimi değişti');
    }

    public function test_repeated_request_creates_no_second_record(): void
    {
        $body = ['from_account_id' => $this->accounts[0]->id, 'to_account_id' => $this->accounts[1]->id, 'amount' => '12.34', 'date' => '2026-12-10'];
        $first = $this->postJson('/api/v1/transfers', $body, ['Idempotency-Key' => 'ayni-istek'])->assertCreated()->json('data.id');
        $this->assertSame($first, $this->postJson('/api/v1/transfers', $body, ['Idempotency-Key' => 'ayni-istek'])->assertCreated()->json('data.id'));

        $this->assertSame(1, Transfer::count());
        $this->apply([$this->accounts[0]->id => -1234, $this->accounts[1]->id => 1234]);
        $this->assertBalances('tekrarlanan istek');
    }

    /** @return array{0: Transaction, 1: array<int, int>} */
    private function randomTransaction(): array
    {
        $account = $this->accounts[$this->random->getInt(0, 3)];
        $type = $this->random->getInt(0, 1) === 1 ? 'income' : 'expense';
        $minor = $this->random->getInt(2, 2_000_000);
        $date = $this->date();
        $data = ['account_id' => $account->id, 'category_id' => $this->categories[0]->id, 'type' => $type, 'amount' => $this->decimal($minor), 'date' => $date];
        if ($type === 'expense' && $this->random->getInt(0, 2) === 0) {
            // Paylar tutardan küçüktür; kalanı ana kategorinindir.
            $data['splits'] = [['category_id' => $this->categories[1]->id, 'amount' => $this->decimal($this->random->getInt(1, $minor - 1))]];
        }
        $transaction = app(CreateTransaction::class)->handle($this->user->id, $data);
        $effect = $date > '2026-12-15' ? [] : [$account->id => $type === 'income' ? $minor : -$minor];
        $this->apply($effect);

        return [$transaction, $effect];
    }

    /** @return array{0: Transfer, 1: array<int, int>} */
    private function randomTransfer(): array
    {
        $from = $this->random->getInt(0, 2);
        $to = ($from + $this->random->getInt(1, 2)) % 3;
        $minor = $this->random->getInt(1, 2_000_000);
        $date = $this->date();
        $transfer = app(CreateTransfer::class)->handle($this->user->id, ['from_account_id' => $this->accounts[$from]->id, 'to_account_id' => $this->accounts[$to]->id, 'amount' => $this->decimal($minor), 'date' => $date]);
        $effect = $date > '2026-12-15' ? [] : [$this->accounts[$from]->id => -$minor, $this->accounts[$to]->id => $minor];
        $this->apply($effect);

        return [$transfer, $effect];
    }

    /**
     * @param  array<int, int>  $effect
     * @return array{0: Transaction, 1: array<int, int>}
     */
    private function changeAmount(Transaction $transaction, array $effect): array
    {
        $transaction = $transaction->fresh();
        if ($transaction->splits()->exists()) {
            return [$transaction, $effect]; // Bölünmüş işlemin tutarı paylarıyla birlikte değişir; kendi testi var.
        }
        $minor = $this->random->getInt(1, 2_000_000);
        $transaction = app(UpdateTransaction::class)->handle($transaction, ['amount' => $this->decimal($minor)]);
        $this->apply($effect, -1);
        $new = array_map(fn (int $old) => $old < 0 ? -$minor : $minor, $effect);
        $this->apply($new);

        return [$transaction, $new];
    }

    /** Yaklaşık onda biri ileri tarihli: bugünkü bakiyeyi etkilememeli. */
    private function date(): string
    {
        return CarbonImmutable::parse('2026-12-15')->addDays($this->random->getInt(-90, 10))->toDateString();
    }

    private function decimal(int $minor): string
    {
        return intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    /** @param  array<int, int>  $effect */
    private function apply(array $effect, int $sign = 1): void
    {
        foreach ($effect as $id => $minor) {
            $this->expected[$id] += $sign * $minor;
        }
    }

    /** @return array<int, int> Toplu sorgunun bakiyeleri; tekli sorguyla da aynı olmalı. */
    private function balances(): array
    {
        $service = app(AccountService::class);
        $balances = [];
        foreach ($service->listFor($this->user->id) as $account) {
            $balances[$account->id] = $account->balance->minor;
            $this->assertSame($account->balance->minor, $service->balanceOf($account)->minor);
        }
        ksort($balances);

        return $balances;
    }

    private function assertBalances(string $where): void
    {
        $this->assertSame($this->expected, $this->balances(), $where);
    }

    private function netWorth(): int
    {
        $points = app(NetWorth::class)->for($this->user->id, 'TRY', 1)['points'];

        return end($points)['net'];
    }

    /** @return array{net: int, balances: array<int, int>, counts: list<int>} */
    private function state(): array
    {
        return ['net' => $this->netWorth(), 'balances' => $this->balances(), 'counts' => [Transaction::count(), Transfer::count(), LoanPayment::count(), PortfolioTrade::count(), StockTrade::count(), StockEvent::count()]];
    }

    /** Anapara + faiz = hesaptan çıkan para; ödenen anapara + kalan = kredi tutarı. */
    private function assertLoan(Loan $loan): void
    {
        $loan = Loan::findOrFail($loan->id);
        $payments = LoanPayment::where('loan_id', $loan->id)->orderBy('id')->get();
        $this->assertNotEmpty($payments);
        $this->assertSame($loan->principal_minor, (int) $payments->sum('principal_minor') + $loan->remaining());
        foreach ($payments as $p) {
            $this->assertGreaterThanOrEqual(0, $p->interest_minor);
            $this->assertSame($p->principal_minor, $p->transfer_id === null ? 0 : (int) DB::table('transfers')->where('id', $p->transfer_id)->value('amount_minor'));
            $this->assertSame($p->interest_minor, $p->transaction_id === null ? 0 : (int) DB::table('transactions')->where('id', $p->transaction_id)->value('amount_minor'));
        }
        // Planın tamamı, taksit taksit, anaparayı tam kapatır.
        $schedule = $loan->schedule();
        $sum = 0;
        for ($n = 1; $n <= $schedule->count; $n++) {
            $sum += $schedule->payment($n)['principal'];
        }
        $this->assertSame($schedule->principal, $sum);
    }
}
