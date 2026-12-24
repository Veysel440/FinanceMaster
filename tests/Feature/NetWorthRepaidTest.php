<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Debts\Loans;
use App\Services\Debts\PersonalDebts;
use App\Services\NetWorth\NetWorth;
use App\Services\NetWorth\NetWorthTimeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Net varlıkta ödenen borç anaparası: ayrı bilgidir, toplama girmez (ADR 0075). */
class NetWorthRepaidTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-16 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = $this->account('TRY');
        $this->category = Category::factory()->create(['user_id' => $this->user->id]);
    }

    private function account(string $currency, string $type = 'bank'): Account
    {
        $a = Account::factory()->create(['user_id' => $this->user->id, 'currency' => $currency, 'type' => $type, 'opening_balance' => '50000']);
        $a->forceFill(['created_at' => '2026-08-01 09:00:00'])->save();

        return $a;
    }

    /** 12.000 anapara, 12 × 1.100: her taksitte faiz de vardır. */
    private function loan(int $paidBefore = 0, ?Account $account = null, string $firstDue = '2026-10-05'): Loan
    {
        $account ??= $this->bank;

        return app(Loans::class)->create($this->user->id, [
            'account_id' => $account->id, 'category_id' => $this->category->id, 'name' => 'İhtiyaç', 'currency' => $account->currency, 'principal_minor' => 1200000,
            'installment_minor' => 110000, 'installment_count' => 12, 'paid_count' => $paidBefore, 'opened_on' => '2026-09-05', 'first_due_on' => $firstDue,
        ], null, null);
    }

    /** @return array<string, mixed> */
    private function history(int $months = 3): array
    {
        return app(NetWorth::class)->for($this->user->id, 'TRY', $months);
    }

    public function test_principal_is_reported_and_only_interest_lowers_net_worth(): void
    {
        $this->loan();
        $payments = LoanPayment::orderBy('paid_on')->get();
        $h = $this->history();

        $this->assertCount(3, $payments);
        $this->assertSame($payments->pluck('principal_minor')->all(), $h['repaid']);
        $this->assertSame($payments->map(fn (LoanPayment $p) => -$p->interest_minor)->all(), array_map('array_sum', $h['changes']));
        $this->assertSame(NetWorthTimeline::REASONS, array_keys($h['changes'][0]));
        // Borç, ödenen anapara kadar azalır.
        $this->assertSame($h['points'][0]['debts'] - array_sum($h['repaid']), end($h['points'])['debts']);
    }

    public function test_instalments_paid_before_the_loan_was_added_are_left_out(): void
    {
        $this->loan(paidBefore: 2);

        // Ekim ve Kasım elle "ödendi" sayıldı, hesaptan çıkmadı; yalnızca Aralık taksiti ödendi.
        $this->assertSame([0, 0, LoanPayment::whereNotNull('transfer_id')->sole()->principal_minor], $this->history()['repaid']);
    }

    public function test_extra_payment_counts_and_undo_removes_it(): void
    {
        $loan = $this->loan();
        $before = $this->history()['repaid'];
        app(Loans::class)->payExtra($loan, 200000, '2026-12-10', Loans::SHORTER);
        $this->assertSame([$before[0], $before[1], $before[2] + 200000], $this->history()['repaid']);

        app(Loans::class)->undo($loan->refresh());
        $this->assertSame($before, $this->history()['repaid']);
    }

    public function test_money_paid_back_to_a_person_counts_but_a_collected_debt_does_not(): void
    {
        $debts = app(PersonalDebts::class);
        $data = ['person' => 'Deniz', 'amount_minor' => 100000, 'currency' => 'TRY', 'opened_on' => '2026-10-10', 'due_on' => null, 'note' => null];
        $borrowed = $debts->create($this->user->id, [...$data, 'direction' => 'borrowed'], $this->bank->id);
        $lent = $debts->create($this->user->id, [...$data, 'direction' => 'lent'], $this->bank->id);
        $debts->pay($borrowed, 30000, '2026-11-10', $this->bank->id);
        $debts->pay($borrowed, 20000, '2026-12-10', null); // Hesaptan çıkmadı.
        $debts->pay($lent, 40000, '2026-12-11', $this->bank->id);

        $this->assertSame([0, 30000, 0], $this->history()['repaid']);
        $this->assertSame([0, 0, 20000], array_map('array_sum', $this->history()['changes']));
    }

    public function test_card_payment_is_not_debt_principal(): void
    {
        $card = $this->account('TRY', 'credit_card');
        Transfer::forceCreate(['user_id' => $this->user->id, 'from_account_id' => $this->bank->id, 'to_account_id' => $card->id, 'amount_minor' => 50000, 'currency' => 'TRY', 'date' => '2026-12-05']);

        $this->assertSame([0, 0, 0], $this->history()['repaid']);
        $this->actingAs($this->user)->get('/net-worth')->assertOk()->assertDontSee(__('networth.repaid.month'));
    }

    public function test_foreign_principal_uses_the_rate_of_its_month_and_stays_out_without_a_rate(): void
    {
        $this->loan(account: $this->account('USD'), firstDue: '2026-12-05');
        $principal = LoanPayment::sole()->principal_minor;
        $this->assertSame([0, 0, 0], $this->history()['repaid']);

        foreach (['2026-09-30' => 400000, '2026-10-30' => 400000, '2026-11-30' => 400000, '2026-12-16' => 500000] as $day => $buy) {
            DB::table('market_rate_days')->insert(['symbol' => 'usd', 'day' => $day, 'buy' => $buy]);
        }
        $this->assertSame([0, 0, $principal * 50], $this->history()['repaid']);
    }

    public function test_page_and_api_show_it_outside_the_total(): void
    {
        $this->loan();
        $h = $this->history(12);
        $format = fn (int $minor) => '₺'.number_format($minor / 100, 2, ',', '.');

        $this->actingAs($this->user)->get('/net-worth')->assertOk()->assertSeeInOrder([__('networth.changes.total'), __('networth.repaid.month'), $format(end($h['repaid'])), $format(array_sum($h['repaid'])), __('networth.repaid.note')]);
        $this->withCookie('privacy', 'on')->get('/net-worth')->assertOk()->assertSee(__('networth.repaid.month'))->assertDontSee($format(array_sum($h['repaid'])));

        $points = $this->getJson('/api/v1/net-worth?months=12')->assertOk()->json('data.points');
        $this->assertNull($points[0]['debt_repaid']);
        $this->assertSame(array_map(fn (int $m) => number_format($m / 100, 2, '.', ''), $h['repaid']), array_column(array_slice($points, 1), 'debt_repaid'));
        $this->assertArrayNotHasKey('debt_repaid', $points[1]['change']);
    }

    public function test_other_users_payments_are_not_counted(): void
    {
        $this->loan();
        $other = User::factory()->create(['currency' => 'TRY']);
        Account::factory()->create(['user_id' => $other->id]);

        $this->assertSame(0, array_sum(app(NetWorth::class)->for($other->id, 'TRY', 3)['repaid']));
    }
}
