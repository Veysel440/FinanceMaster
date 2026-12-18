<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\PersonalDebt;
use App\Models\PersonalDebtPayment;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Debts\Loans;
use App\Services\Debts\PersonalDebts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\RacesProcesses;
use Tests\TestCase;

/** Aynı taksit ya da aynı borç iki kez ödenmez (ADR 0043): ayrı süreçler, gerçek kilitler. */
class DebtConcurrencyTest extends TestCase
{
    use DatabaseTruncation;
    use RacesProcesses;

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'bank', 'currency' => 'TRY', 'opening_balance' => '100000']);
        $this->openPeer();
    }

    protected function tearDown(): void
    {
        $this->closePeer();
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    private function loan(): Loan
    {
        return app(Loans::class)->create($this->user->id, [
            'account_id' => $this->bank->id, 'category_id' => Category::factory()->create(['user_id' => $this->user->id])->id,
            'name' => 'Kredi', 'currency' => 'TRY', 'principal_minor' => 1_200_000, 'installment_minor' => 120_000, 'installment_count' => 12,
            'paid_count' => 0, 'opened_on' => '2026-01-10', 'first_due_on' => '2026-02-10',
        ], null, null, CarbonImmutable::parse('2026-01-10'));
    }

    private function balance(): int
    {
        return app(AccountService::class)->balanceOf($this->bank->refresh())->minor;
    }

    public function test_the_same_installment_is_posted_once(): void
    {
        $post = ['loan-post', ['loan' => $this->loan()->id, 'day' => '2026-03-10']];
        $results = $this->race("SELECT id FROM accounts WHERE id = {$this->bank->id} FOR UPDATE", [$post, $post]);

        $posted = array_column($results, 'result');
        sort($posted);
        $this->assertSame([0, 2], $posted);
        $this->assertSame([2, 2, 2], [LoanPayment::count(), Transfer::count(), Transaction::count()]);
        $this->assertSame(10_000_000 - 240_000, $this->balance());
    }

    public function test_closing_and_posting_never_pay_twice(): void
    {
        $id = $this->loan()->id;
        $this->race("SELECT id FROM accounts WHERE id = {$this->bank->id} FOR UPDATE", [
            ['loan-post', ['loan' => $id, 'day' => '2026-02-10']], ['loan-close', ['loan' => $id, 'minor' => 1_250_000, 'day' => '2026-02-10']],
        ]);

        $this->assertLessThanOrEqual(1_200_000, (int) LoanPayment::sum('principal_minor'));
        $this->assertSame(10_000_000 - (int) LoanPayment::sum('principal_minor') - (int) LoanPayment::sum('interest_minor'), $this->balance());
    }

    /** Silme ödemeyi beklerken açılan transfer sahipsiz kalmaz. */
    public function test_deleting_while_paying_leaves_nothing_behind(): void
    {
        $debt = app(PersonalDebts::class)->create($this->user->id, [
            'person' => 'Ayşe', 'direction' => 'lent', 'currency' => 'TRY', 'amount_minor' => 50_000, 'opened_on' => '2026-01-10', 'due_on' => null, 'note' => null,
        ], $this->bank->id);
        $loan = $this->loan();
        $lock = "SELECT id FROM accounts WHERE id = {$this->bank->id} FOR UPDATE";
        $this->race($lock, [['loan-post', ['loan' => $loan->id, 'day' => '2026-03-10']], ['loan-delete', ['loan' => $loan->id]]]);
        $this->race($lock, [['debt-pay', ['debt' => $debt->id, 'minor' => 20_000, 'day' => '2026-02-01', 'account' => $this->bank->id]], ['debt-delete', ['debt' => $debt->id]]]);

        // Önce silme kazanırsa ödeme, önce ödeme kazanırsa silme hepsini kaldırır ya da reddeder.
        $left = [...Loan::pluck('transfer_id'), ...LoanPayment::pluck('transfer_id'), ...PersonalDebt::pluck('transfer_id'), ...PersonalDebtPayment::pluck('transfer_id')];
        $this->assertEqualsCanonicalizing(array_values(array_filter($left)), Transfer::pluck('id')->all());
        $this->assertEqualsCanonicalizing(LoanPayment::pluck('transaction_id')->filter()->values()->all(), Transaction::pluck('id')->all());
    }

    public function test_undo_never_removes_a_plan_that_already_has_a_new_installment(): void
    {
        $loan = $this->loan();
        app(Loans::class)->payExtra($loan, 300_000, '2026-01-10', Loans::SHORTER, CarbonImmutable::parse('2026-01-10'));
        $this->race("SELECT id FROM accounts WHERE id = {$this->bank->id} FOR UPDATE", [
            ['loan-post', ['loan' => $loan->id, 'day' => '2026-02-10']], ['loan-undo', ['loan' => $loan->id]],
        ]);

        $loan->refresh();
        $this->assertSame($loan->principal_minor - (int) LoanPayment::sum('principal_minor'), $loan->remaining());
        $this->assertSame(1, LoanPayment::whereNotNull('number')->count());
    }

    public function test_a_debt_is_not_repaid_twice(): void
    {
        $debt = app(PersonalDebts::class)->create($this->user->id, [
            'person' => 'Ayşe', 'direction' => 'lent', 'currency' => 'TRY', 'amount_minor' => 50_000, 'opened_on' => '2026-01-10', 'due_on' => null, 'note' => null,
        ], null);
        $pay = fn (?int $account) => ['debt-pay', ['debt' => $debt->id, 'minor' => 50_000, 'day' => '2026-02-01', 'account' => $account]];
        $results = $this->race("SELECT id FROM personal_debts WHERE id = {$debt->id} FOR UPDATE", [$pay($this->bank->id), $pay($this->bank->id)]);

        $oks = array_column($results, 'ok');
        sort($oks);
        $this->assertSame([false, true], $oks);
        $this->assertSame([1, 1, 10_050_000], [PersonalDebtPayment::count(), Transfer::count(), $this->balance()]);
    }
}
