<?php

namespace Tests\Feature;

use App\Actions\Transactions\ReversalReason;
use App\Actions\Transactions\ReverseTransaction;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\Category;
use App\Models\SmsReceipt;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountService;
use App\Services\BudgetService;
use App\Services\Insights\SpendingAnomalies;
use App\Services\Insights\YearReview;
use App\Services\Planning\RecurringDetector;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tam ve kısmi iade harcamaya bağlanır (ADR 0071): iade kendi gününün giderini ve bütçesini azaltır. */
class RefundTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $shoes;

    private Category $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-20 10:00:00');
        CarbonImmutable::setTestNow('2026-12-20 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'opening_balance' => '1000', 'card_last_four' => '1234']);
        [$this->shoes, $this->other] = array_map(fn (string $n) => Category::factory()->create(['user_id' => $this->user->id, 'name' => $n]), ['Giyim', 'Diğer']);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        $this->artisan('finance:ledger:check')->assertSuccessful()->run();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $data */
    private function tx(string $amount, string $date = '2026-11-25', array $data = []): Transaction
    {
        return Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->shoes->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $date, 'description' => 'Ayakkabi', ...$data])->refresh();
    }

    private function balance(): int
    {
        return app(AccountService::class)->balanceOf($this->bank->refresh())->minor;
    }

    private function percent(Budget $budget): string
    {
        $status = app(BudgetService::class)->statusFor($budget->refresh());

        return (string) ($status['percent'] ?? $status['percentage']);
    }

    public function test_a_refund_lowers_the_budget_of_its_own_month(): void
    {
        [$november, $december] = array_map(fn (string $m) => Budget::factory()->create(['user_id' => $this->user->id, 'category_id' => $this->shoes->id, 'amount' => '1000', 'month' => $m]), ['2026-11-01', '2026-12-01']);
        $purchase = $this->tx('500');
        $this->tx('400', '2026-12-02');

        $this->postJson("/api/v1/transactions/{$purchase->id}/refunds", ['amount' => '100.50', 'date' => '2026-12-05'])->assertCreated()
            ->assertJsonPath('data.amount', '-100.50')->assertJsonPath('data.is_reversal', true)->assertJsonPath('data.reverses_transaction_id', $purchase->id);
        $this->assertSame(['50.00', '29.95'], [$this->percent($november), $this->percent($december)]);

        // Kalan da iade edilince Aralık'ın gideri eksiye düşer; yüzde sıfırda kalır, Kasım değişmez.
        $this->postJson("/api/v1/transactions/{$purchase->id}/refunds", ['amount' => '399.50', 'date' => '2026-12-06'])->assertCreated();
        $this->assertSame(['50.00', '0.00'], [$this->percent($november), $this->percent($december)]);
        $this->getJson("/api/v1/transactions/{$purchase->id}")->assertJsonPath('data.amount', '500.00')->assertJsonPath('data.refunded_amount', '500.00');
        $this->assertSame(['500.00'], array_values(array_filter(array_column($this->getJson('/api/v1/transactions')->json('data'), 'refunded_amount'), fn (string $a) => $a !== '0.00')));
        $this->postJson("/api/v1/transactions/{$purchase->id}/refunds", ['amount' => '0.01', 'date' => '2026-12-06'])->assertConflict()->assertJsonPath('code', 'reversal_exceeds_amount');
        $this->assertSame('refund', AuditLog::where('action', 'transaction.reversed')->firstOrFail()->after['reason']);
    }

    public function test_a_refund_recorded_as_income_is_converted_not_doubled(): void
    {
        $purchase = $this->tx('500');
        $income = $this->tx('200', '2026-12-05', ['type' => 'income', 'category_id' => $this->other->id, 'source' => 'sms', 'description' => 'IADE']);
        DB::table('sms_receipts')->insert(['user_id' => $this->user->id, 'digest' => str_repeat('a', 64), 'transaction_id' => $income->id, 'created_at' => now()]);
        $before = $this->balance();

        $this->postJson("/api/v1/transactions/{$purchase->id}/refunds", ['income_transaction_id' => $income->id])->assertCreated()
            ->assertJsonPath('data.id', $income->id)->assertJsonPath('data.amount', '-200.00')->assertJsonPath('data.date', '2026-12-05');

        $income->refresh();
        $this->assertSame([$before, 2, $this->shoes->id, 'sms', $purchase->id], [$this->balance(), Transaction::count(), $income->category_id, $income->source, $income->reverses_transaction_id]);
        $this->assertSame($income->id, SmsReceipt::sole()->transaction_id);
        $log = AuditLog::where('action', 'transaction.updated')->sole();
        $this->assertSame(['income', 20000], [$log->before['type'], $log->before['amount_minor']]);
    }

    public function test_an_unfit_income_or_expense_is_refused(): void
    {
        $purchase = $this->tx('500');
        $elsewhere = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
        $stranger = User::factory()->create();
        $foreign = Transaction::factory()->create(['user_id' => $stranger->id, 'account_id' => Account::factory()->create(['user_id' => $stranger->id])->id, 'category_id' => $this->shoes->id, 'type' => 'income', 'amount' => '10', 'date' => '2026-12-01']);
        $post = fn (Transaction $t, array $data) => $this->postJson("/api/v1/transactions/{$t->id}/refunds", $data);

        $post($purchase, ['income_transaction_id' => $this->tx('10', '2026-12-01', ['type' => 'income', 'account_id' => $elsewhere->id])->id])->assertConflict()->assertJsonPath('code', 'income_not_a_refund');
        $post($purchase, ['income_transaction_id' => $this->tx('500.01', '2026-12-01', ['type' => 'income'])->id])->assertConflict()->assertJsonPath('code', 'reversal_exceeds_amount');
        $post($purchase, ['income_transaction_id' => $this->tx('10', '2026-11-24', ['type' => 'income'])->id])->assertConflict()->assertJsonPath('code', 'reversal_before_original');
        $post($purchase, ['income_transaction_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('income_transaction_id');
        $post($purchase, ['income_transaction_id' => $purchase->id])->assertUnprocessable();
        $post($purchase, [])->assertUnprocessable()->assertJsonValidationErrors(['amount', 'date']);
        $post($purchase, ['amount' => '-5', 'date' => '2026-12-01'])->assertUnprocessable();
        $post($this->tx('10', data: ['type' => 'income']), ['amount' => '5', 'date' => '2026-12-01'])->assertConflict()->assertJsonPath('code', 'not_reversible');
        $post($foreign, ['amount' => '5', 'date' => '2026-12-01'])->assertNotFound();
        $this->assertSame(0, Transaction::whereNotNull('reverses_transaction_id')->count());
    }

    /** Her düzenleme bütün iadeleri yeniden yazar: sınırsız iade tek isteği binlerce sorguya çıkarıyordu. */
    public function test_the_api_lists_incomes_that_may_be_the_refund(): void
    {
        $purchase = $this->tx('500');
        $income = fn (string $amount, string $date, array $data = []) => $this->tx($amount, $date, ['type' => 'income', ...$data]);
        $older = $income('20', '2026-12-01');
        $newer = $income('30', '2026-12-05');
        $exact = $income('500', '2026-11-26');
        $income('500.01', '2026-12-01');
        $income('10', '2026-11-24');
        $income('10', '2026-12-01', ['account_id' => Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY'])->id]);

        $url = fn (Transaction $t) => "/api/v1/transactions/{$t->id}/refund-incomes";
        $this->getJson($url($purchase))->assertOk()->assertJsonPath('data.*.id', [$exact->id, $newer->id, $older->id])
            ->assertJsonPath('data.0', ['id' => $exact->id, 'date' => '2026-11-26', 'amount' => '500.00', 'description' => 'Ayakkabi']);
        // Gelir iade edilmez; başkasının işlemi yok görünür.
        $this->getJson($url($newer))->assertOk()->assertExactJson(['data' => []]);
        $this->actingAs(User::factory()->create())->getJson($url($purchase))->assertNotFound();
    }

    public function test_one_purchase_takes_a_limited_number_of_refunds(): void
    {
        $purchase = $this->tx('500');
        $refund = fn () => $this->postJson("/api/v1/transactions/{$purchase->id}/refunds", ['amount' => '0.01', 'date' => '2026-12-05']);
        $refund()->assertCreated();
        $row = (array) DB::table('transactions')->where('reverses_transaction_id', $purchase->id)->sole();
        DB::table('transactions')->insert(array_fill(0, ReverseTransaction::MAX - 2, Arr::except($row, 'id')));

        $refund()->assertCreated();
        $refund()->assertConflict()->assertJsonPath('code', 'too_many_reversals');
        $this->post(route('transactions.refund.store', $purchase->id), ['_once' => Str::random(40), 'amount' => '1,00', 'date' => '2026-12-06'])->assertSessionHasErrors('form');
        $this->assertSame(ReverseTransaction::MAX, $purchase->reversals()->count());
    }

    public function test_the_same_request_key_writes_one_refund(): void
    {
        $purchase = $this->tx('500');
        foreach ([1, 2] as $try) {
            $this->withHeader('Idempotency-Key', 'iade-1')->postJson("/api/v1/transactions/{$purchase->id}/refunds", ['amount' => '100', 'date' => '2026-12-05'])->assertCreated();
        }
        $this->assertSame(1, $purchase->reversals()->count());
    }

    public function test_the_form_offers_the_remaining_amount_and_matching_incomes(): void
    {
        $purchase = $this->tx('500');
        $match = $this->tx('300', '2026-12-05', ['type' => 'income', 'description' => 'Magaza iadesi']);
        $this->tx('900', '2026-12-05', ['type' => 'income', 'description' => 'Maas odemesi']);
        app(ReverseTransaction::class)->handle($purchase, Money::of('150', Currency::TRY), CarbonImmutable::parse('2026-12-01'), ReversalReason::Refund);

        $url = route('transactions.refund', $purchase->id);
        $this->get('/transactions')->assertOk()->assertSee($url)->assertSee('₺150,00 iade edildi');
        $this->get($url)->assertOk()->assertSee('value="350,00"', false)->assertSee('Magaza iadesi')->assertDontSee('Maas odemesi');
        $this->post(route('transactions.refund.store', $purchase->id), ['_once' => Str::random(40), 'amount' => '350,01', 'date' => '2026-12-06'])->assertSessionHasErrors('form');
        $this->post(route('transactions.refund.store', $purchase->id), ['_once' => Str::random(40), 'amount' => '350,00', 'date' => '2026-12-06', 'income_transaction_id' => $match->id])->assertRedirect(route('transactions.index'))->assertSessionHasNoErrors();
        $this->post(route('transactions.refund.store', $purchase->id), ['_once' => Str::random(40), 'amount' => '50,00', 'date' => '2026-12-06'])->assertRedirect(route('transactions.index'));

        $this->assertSame(0, (int) Transaction::where('type', 'expense')->sum('amount_minor'));
        $this->get('/transactions')->assertDontSee($url);
        $this->get($url)->assertRedirect(route('transactions.index'))->assertSessionHasErrors('form');
        $this->get(route('transactions.refund', $purchase->reversals()->firstOrFail()->id))->assertSessionHasErrors('form');
    }

    public function test_a_partly_refunded_purchase_still_counts_as_a_purchase(): void
    {
        app(SpendingAnomalies::class)->scan();
        foreach (range(1, 12) as $i) {
            $this->tx((string) (100 + $i), CarbonImmutable::parse('2026-12-20')->subDays($i * 9)->toDateString(), ['created_at' => now()]);
        }
        $big = $this->tx('5000', '2026-12-19', ['created_at' => now()]);
        $refund = fn (Transaction $t, string $amount, string $on) => app(ReverseTransaction::class)->handle($t, Money::of($amount, Currency::TRY), CarbonImmutable::parse($on), ReversalReason::Refund);
        $refund($big, '10', '2026-12-20');
        $this->travel(10)->minutes();
        app(SpendingAnomalies::class)->scan();
        $this->assertSame([$big->id], DB::table('spending_alerts')->pluck('transaction_id')->all());
        // Yılın en büyükleri kalan tutara göredir.
        $refund($big, '4900', '2026-12-20');
        $this->assertSame(11200, YearReview::build($this->user->id, 'TRY', 2026, CarbonImmutable::parse('2026-12-20'))['biggest'][0]['minor']);

        foreach (['2026-08-05', '2026-09-05', '2026-10-05', '2026-11-05', '2026-12-05'] as $day) {
            $refund($this->tx('300', $day, ['description' => 'Dergi Uyelik', 'category_id' => $this->other->id]), '1', $day);
        }
        $this->assertStringContainsString('Dergi', (string) json_encode(app(RecurringDetector::class)->detect($this->user->id, CarbonImmutable::parse('2026-12-20'))));
    }

    public function test_a_manual_refund_flags_the_bank_message_and_blocks_a_cancellation(): void
    {
        $purchase = $this->tx('500', '2026-12-18', ['description' => 'MIGROS KADIKOY']);
        app(ReverseTransaction::class)->handle($purchase, Money::of('200', Currency::TRY), CarbonImmutable::parse('2026-12-19'), ReversalReason::Refund);

        $this->postJson('/api/v1/sms/preview', ['messages' => [
            '19.12.2026 tarihinde MIGROS KADIKOY isyerinden 200,00 TL iade kartiniza yansitilmistir. Kart ****1234',
            '19.12.2026 tarihli MIGROS KADIKOY isyerindeki 500,00 TL tutarli harcamaniz iptal edilmistir. Kart ****1234',
        ]])->assertOk()->assertJsonPath('data.items.0.type', 'income')->assertJsonPath('data.items.0.possible_duplicate', true)
            ->assertJsonPath('data.items.1.reason', 'reversal_unmatched');
    }
}
