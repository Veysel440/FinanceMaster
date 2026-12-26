<?php

namespace Tests\Feature\Console;

use App\Actions\Transactions\ReversalReason;
use App\Actions\Transactions\ReverseTransaction;
use App\Domain\Market\MarketSymbol;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Category;
use App\Models\Goal;
use App\Models\Loan;
use App\Models\PersonalDebt;
use App\Models\Stock;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Debts\Loans;
use App\Services\Debts\PersonalDebts;
use App\Services\Demo\DemoData;
use App\Services\Portfolio\PortfolioTrades;
use App\Services\Stocks\StockTrades;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Muhasebe değişmezlerinin salt okunur denetimi (ADR 0070). Veritabanının da koruduğu satır kuralları: TransferConstraintsTest, ReversalConstraintsTest. */
class CheckLedgerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 12:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
    }

    /** @return array{int, list<array{rule: string, title: string, count: int, ids: list<int>}>} */
    private function check(): array
    {
        $code = Artisan::call('finance:ledger:check', ['--json' => true]);

        return [$code, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['findings']];
    }

    /** Her kural için en az bir kayıt: bölünmüş işlem, kredi, kişi borcu, portföy ve hedef. */
    private function records(): void
    {
        $bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '100000']);
        [$market, $home, $interest] = Category::factory()->count(3)->create(['user_id' => $this->user->id])->all();
        $this->actingAs($this->user)->postJson('/api/v1/transactions', [
            'account_id' => $bank->id, 'category_id' => $market->id, 'type' => 'expense', 'amount' => '100.00', 'date' => '2026-12-10',
            'splits' => [['category_id' => $home->id, 'amount' => '99.99']],
        ])->assertCreated();
        app(Loans::class)->create($this->user->id, ['account_id' => $bank->id, 'category_id' => $interest->id, 'name' => 'Kredi', 'currency' => 'TRY',
            'principal_minor' => 1_200_000, 'installment_minor' => 110_000, 'installment_count' => 12, 'paid_count' => 0, 'opened_on' => '2026-10-01', 'first_due_on' => '2026-11-01'], $bank->id, null);
        $debts = app(PersonalDebts::class);
        $debt = $debts->create($this->user->id, ['person' => 'Elif', 'direction' => 'lent', 'amount_minor' => 50_000, 'currency' => 'TRY', 'opened_on' => '2026-11-01', 'due_on' => null, 'note' => null], $bank->id);
        $debts->pay($debt, 50_000, '2026-12-01', $bank->id);
        app(PortfolioTrades::class)->create($this->user->id, ['symbol' => MarketSymbol::Quarter, 'side' => 'buy', 'traded_on' => '2026-12-01', 'quantity' => 10_000, 'price' => 90_000_000, 'fee_minor' => 5, 'note' => null], $bank->id);
        app(StockTrades::class)->create($this->user->id, Stock::create(['code' => 'THYAO', 'live_code' => 'THYAO']), [
            'side' => 'buy', 'traded_on' => '2026-12-01', 'quantity' => 100_000, 'price' => 3_001_234, 'cost_minor' => null, 'fee_minor' => 5, 'note' => null,
        ], $bank->id);
        $refunded = Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $bank->id, 'category_id' => $market->id, 'type' => 'expense', 'amount' => '50', 'date' => '2026-12-10']);
        app(ReverseTransaction::class)->handle($refunded, Money::ofMinor(5_000, Currency::TRY), CarbonImmutable::parse('2026-12-12'), ReversalReason::BankCancellation);
        $goal = $this->postJson('/api/v1/goals', ['title' => 'Tatil', 'target_amount' => '12000', 'end_date' => '2027-12-31'])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/goals/{$goal}/contributions", ['amount' => '250', 'date' => '2026-12-10'])->assertCreated();
    }

    public function test_healthy_records_pass_and_nothing_is_written(): void
    {
        $this->records();
        app(DemoData::class)->populate(User::factory()->create(['currency' => 'TRY']), 5);
        $writes = 0;
        DB::listen(function ($query) use (&$writes) {
            $writes += (int) (preg_match('/^\s*(insert|update|delete|replace|alter)/i', $query->sql) === 1);
        });

        $this->assertSame([0, []], $this->check());
        $this->artisan('finance:ledger:check')->expectsOutputToContain('Bütün kurallar sağlanıyor: 21 kural denetlendi.')->assertSuccessful();
        $this->assertSame(0, $writes);
    }

    /** @return array<string, array{list<string>, string, string}> */
    public static function breaks(): array
    {
        return [
            'ters kaydın kategorisi' => [['reversal.match'], 'transactions', 'UPDATE transactions r JOIN transaction_splits s ON s.transaction_id = {id} SET r.category_id = s.category_id WHERE r.reverses_transaction_id IS NOT NULL'],
            'ters kaydın tarihi' => [['reversal.match'], 'transactions', "UPDATE transactions SET date = '2026-12-01' WHERE reverses_transaction_id IS NOT NULL AND id > {id}"],
            'fazla iptal' => [['reversal.total'], 'transactions', 'UPDATE transactions SET amount_minor = -5001 WHERE reverses_transaction_id IS NOT NULL AND id > {id}'],
            'bölme payının işareti' => [['split.amount'], 'transaction_splits', 'UPDATE transaction_splits SET amount_minor = -1 WHERE id = {id}'],
            'pay toplamı' => [['split.total'], 'transaction_splits', 'UPDATE transaction_splits SET amount_minor = 10000 WHERE id = {id}'],
            'ana kategori payı' => [['split.main_category'], 'transaction_splits', 'UPDATE transactions t JOIN transaction_splits s ON s.transaction_id = t.id SET t.category_id = s.category_id WHERE s.id = {id}'],
            'faiz' => [['loan.interest'], 'loan_payments', 'UPDATE loan_payments SET interest_minor = interest_minor + 1 WHERE id = {id}'],
            'kredi tutarı' => [['transfer.owner_amount', 'loan.principal'], 'loans', 'UPDATE loans SET principal_minor = 1 WHERE id = {id}'],
            'kapanan kredi' => [['loan.principal'], 'loans', "UPDATE loans SET closed_on = '2026-12-01' WHERE id = {id}"],
            'fazla borç ödemesi' => [['transfer.owner_amount', 'debt.payments'], 'personal_debt_payments', 'UPDATE personal_debt_payments SET amount_minor = 50001 WHERE id = {id}'],
            'sahipsiz transfer' => [['transfer.owner'], 'personal_debts', 'UPDATE personal_debts SET transfer_id = NULL WHERE id = {id}'],
            'portföy' => [['portfolio.transfer'], 'portfolio_trades', 'UPDATE portfolio_trades SET fee_minor = fee_minor + 1 WHERE id = {id}'],
            'hisse' => [['stock.transfer'], 'stock_trades', 'UPDATE stock_trades SET fee_minor = fee_minor + 1 WHERE id = {id}'],
            'hisseden kopan transfer' => [['transfer.owner'], 'stock_trades', 'UPDATE stock_trades SET transfer_id = NULL WHERE id = {id}'],
            'temettü gider olamaz' => [['dividend.income'], 'loan_payments', 'UPDATE transactions SET stock_id = (SELECT MIN(id) FROM stocks) WHERE id = (SELECT transaction_id FROM loan_payments WHERE id = {id})'],
            'hedef' => [['goal.total'], 'goals', 'UPDATE goals SET current_amount_minor = current_amount_minor + 1 WHERE id = {id}'],
        ];
    }

    /** @param  list<string>  $rules */
    #[DataProvider('breaks')]
    public function test_each_broken_rule_is_reported_and_left_as_is(array $rules, string $table, string $sql): void
    {
        $this->records();
        $id = (int) DB::table($table)->orderBy('id')->value('id');
        $this->assertSame(1, DB::update(str_replace('{id}', (string) $id, $sql)));
        $before = DB::table($table)->orderBy('id')->get()->toArray();

        [$code, $findings] = $this->check();

        $this->assertSame([1, $rules], [$code, array_column($findings, 'rule')]);
        $this->assertSame(array_fill(0, count($rules), 1), array_column($findings, 'count'));
        $this->assertEquals($before, DB::table($table)->orderBy('id')->get()->toArray());
        $this->artisan('finance:ledger:check')->expectsOutputToContain('Hiçbir kayıt değiştirilmedi.')->assertFailed();
    }

    public function test_output_carries_no_name_or_amount(): void
    {
        $this->records();
        PersonalDebt::query()->update(['amount_minor' => 1234567, 'person' => 'Gizli Kişi']);
        Loan::query()->update(['principal_minor' => 7654321, 'name' => 'Gizli Kredi']);
        Goal::query()->update(['current_amount_minor' => 998877, 'title' => 'Gizli Hedef']);

        Artisan::call('finance:ledger:check');
        $text = Artisan::output();

        $this->assertStringContainsString('goal.total', $text);
        foreach (['Gizli', '1234567', '7654321', '998877'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
    }

    public function test_examples_are_limited_but_the_count_is_complete(): void
    {
        $this->records();
        // Bir kuruşluk harcamanın 25 kez iki kuruşluk iptali.
        $row = (array) DB::table('transactions')->where('type', 'expense')->whereNull('loan_id')->first();
        $last = (int) DB::table('transactions')->max('id');
        for ($i = 1; $i <= 25; $i++) {
            DB::table('transactions')->insert([...$row, 'id' => $last + $i, 'amount_minor' => 1]);
            DB::table('transactions')->insert([...$row, 'id' => $last + 100 + $i, 'amount_minor' => -2, 'reverses_transaction_id' => $last + $i]);
        }

        [, $findings] = $this->check();
        $this->assertSame([25, 10], [$findings[0]['count'], count($findings[0]['ids'])]);
    }
}
