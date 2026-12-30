<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\NetWorthItem;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Kredi API'si (ADR 0043): iş kuralları web ile aynı serviste, burada sözleşme, yetki ve tekrar güvenliği denenir. */
class LoanApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 10:00:00');
        CarbonImmutable::setTestNow('2026-12-17 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'opening_balance' => '100000']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Faizler']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** 12.000, 12 × 1.200; ilk taksit 17 Ocak 2027. @param  array<string, mixed>  $data */
    private function input(array $data = []): array
    {
        return [
            'name' => 'İhtiyaç kredisi', 'amount' => '12000.00', 'installment' => '1200.00', 'installment_count' => 12,
            'first_due_on' => '2027-01-17', 'account_id' => $this->bank->id, 'category_id' => $this->category->id, ...$data,
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function loan(array $data = []): int
    {
        return $this->send('POST', '/loans', $this->input($data))->assertCreated()->json('data.id');
    }

    private function send(string $method, string $path, array $data = [], ?string $key = null): TestResponse
    {
        return $this->actingAs($this->user)->json($method, '/api/v1'.$path, $data, $key === null ? [] : ['Idempotency-Key' => $key]);
    }

    private function balance(?Account $account = null): string
    {
        return app(AccountService::class)->balanceOf(($account ?? $this->bank)->fresh())->toDecimal();
    }

    /** Tablolara hiçbir şey yazılmadı mı? @return array{int, int, int, int} */
    private function counts(): array
    {
        return [Loan::count(), LoanPayment::count(), Transfer::count(), Transaction::count()];
    }

    public function test_loan_is_created_with_its_schedule_and_the_money_enters_the_account(): void
    {
        $response = $this->send('POST', '/loans', $this->input(['amount' => '1200.00', 'installment' => '100.00', 'deposit_account_id' => $this->bank->id]))
            ->assertCreated()
            ->assertJsonPath('data.currency', 'TRY')
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.principal', '1200.00')
            ->assertJsonPath('data.remaining', '1200.00')
            ->assertJsonPath('data.remaining_interest', '0.00')
            ->assertJsonPath('data.monthly_rate', '0.00')
            ->assertJsonPath('data.installment_count', 12)
            ->assertJsonPath('data.paid_count', 0)
            ->assertJsonPath('data.opened_on', '2026-12-17')
            ->assertJsonPath('data.next_due_on', '2027-01-17')
            ->assertJsonPath('data.ends_on', '2027-12-17')
            ->assertJsonPath('data.closed_on', null)
            ->assertJsonPath('data.account', 'Banka')
            ->assertJsonPath('data.category', 'Faizler')
            ->assertJsonPath('data.payments', [])
            ->assertJsonPath('data.can_undo', false)
            ->assertJsonCount(12, 'data.upcoming')
            ->assertJsonPath('data.upcoming.0', ['number' => 1, 'due_on' => '2027-01-17', 'amount' => '100.00', 'principal' => '100.00', 'interest' => '0.00', 'remaining' => '1100.00'])
            ->assertJsonPath('data.upcoming.11.remaining', '0.00');

        $this->assertSame('101200.00', $this->balance());
        $this->assertSame(Transfer::sole()->id, $response->json('data.transfer_id'));
        $this->assertSame(0, Transaction::count());
    }

    public function test_past_installments_count_as_paid_and_todays_is_taken_from_the_account(): void
    {
        $id = $this->loan(['first_due_on' => '2026-10-17']);
        $loan = $this->send('GET', "/loans/{$id}")->assertOk()
            ->assertJsonPath('data.paid_count', 3)
            ->assertJsonPath('data.payments.0.number', 3)
            ->assertJsonPath('data.payments.0.paid_on', '2026-12-17')
            ->assertJsonPath('data.payments.0.amount', '1200.00')
            ->assertJsonPath('data.payments.2.transfer_id', null)
            ->assertJsonPath('data.payments.2.transaction_id', null)
            ->json('data');

        $this->assertSame('98800.00', $this->balance());
        $this->assertSame('1200.00', bcadd($loan['payments'][0]['principal'], $loan['payments'][0]['interest'], 2));
        $this->assertSame(Transaction::sole()->amount->toDecimal(), $loan['payments'][0]['interest']);
        // Ödenen ve kalan anapara payları kredinin tamamını, kalan faiz kalan taksitleri verir.
        $sum = fn (string $list, string $key) => array_reduce($loan[$list], fn (string $c, array $row) => bcadd($c, $row[$key], 2), '0');
        $this->assertSame('12000.00', bcadd($sum('payments', 'principal'), $sum('upcoming', 'principal'), 2));
        $this->assertSame($loan['remaining'], $sum('upcoming', 'principal'));
        $this->assertSame($loan['remaining_interest'], $sum('upcoming', 'interest'));
        $this->assertSame('10800.00', bcadd($loan['remaining'], $loan['remaining_interest'], 2));
    }

    public function test_past_installments_can_be_posted_and_an_elsewhere_tracked_debt_is_replaced(): void
    {
        $item = NetWorthItem::create(['user_id' => $this->user->id, 'name' => 'Eski kredi', 'kind' => 'loan', 'currency' => 'TRY']);
        $this->loan(['first_due_on' => '2026-10-17', 'post_past' => true, 'replaces_id' => $item->id]);

        $this->assertSame('96400.00', $this->balance());
        $this->assertSame('2026-12-17', substr((string) $item->fresh()->closed_on, 0, 10));
    }

    public function test_interest_category_is_opened_once_when_not_given(): void
    {
        $first = $this->send('POST', '/loans', $this->input(['category_id' => null]))->assertCreated()->json('data.category_id');
        $second = $this->send('POST', '/loans', $this->input(['category_id' => null]))->assertCreated()->json('data.category_id');

        $this->assertSame($first, $second);
        $this->assertSame(2, Category::where('user_id', $this->user->id)->count());
    }

    public function test_list_totals_are_per_currency_and_use_the_loan_currency(): void
    {
        $usd = Account::factory()->currency('USD')->create(['user_id' => $this->user->id, 'opening_balance' => '500']);
        $this->loan(['amount' => '1200.00', 'installment' => '100.00']);
        $this->loan(['amount' => '600.00', 'installment' => '100.00', 'installment_count' => 6, 'account_id' => $usd->id, 'first_due_on' => '2026-12-20']);
        $closed = $this->loan(['amount' => '300.00', 'installment' => '100.00', 'installment_count' => 3]);
        $this->send('POST', "/loans/{$closed}/close", ['amount' => '300.00', 'paid_on' => '2026-12-17'])->assertOk();

        $this->send('GET', '/loans')->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.currency', 'USD')
            ->assertJsonPath('data.0.remaining', '600.00')
            ->assertJsonPath('data.2.status', 'closed')
            ->assertJsonMissingPath('data.0.payments')
            ->assertJsonMissingPath('data.0.upcoming')
            ->assertJsonPath('meta.totals', [
                ['currency' => 'TRY', 'remaining' => '1200.00', 'monthly' => '100.00', 'remaining_interest' => '0.00'],
                ['currency' => 'USD', 'remaining' => '600.00', 'monthly' => '100.00', 'remaining_interest' => '0.00'],
            ]);
    }

    public function test_update_changes_only_the_sent_fields(): void
    {
        $id = $this->loan();
        $cash = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'cash']);

        $this->send('PUT', "/loans/{$id}", ['name' => 'Taşıt'])->assertOk()
            ->assertJsonPath('data.name', 'Taşıt')
            ->assertJsonPath('data.account_id', $this->bank->id)
            ->assertJsonPath('data.category_id', $this->category->id);
        $this->send('PUT', "/loans/{$id}", ['account_id' => $cash->id, 'amount' => '1.00'])->assertOk()
            ->assertJsonPath('data.name', 'Taşıt')
            ->assertJsonPath('data.account_id', $cash->id)
            ->assertJsonPath('data.principal', '12000.00');
        $this->send('PUT', "/loans/{$id}", ['category_id' => null])->assertUnprocessable()->assertJsonValidationErrors('category_id');
    }

    public function test_extra_payment_lowers_the_debt_and_undo_restores_it(): void
    {
        $id = $this->loan(['amount' => '1200.00', 'installment' => '100.00']);

        $this->send('POST', "/loans/{$id}/extra-payments", ['amount' => '250.50', 'paid_on' => '2026-12-17', 'effect' => 'shorter'])
            ->assertCreated()
            ->assertJsonPath('data.remaining', '949.50')
            ->assertJsonPath('data.installment', '100.00')
            ->assertJsonPath('data.last_installment', '49.50')
            ->assertJsonPath('data.installment_count', 10)
            ->assertJsonPath('data.can_undo', true)
            ->assertJsonPath('data.payments.0.number', null)
            ->assertJsonPath('data.payments.0.principal', '250.50')
            ->assertJsonPath('data.payments.0.interest', '0.00');
        $this->assertSame('99749.50', $this->balance());

        $this->send('POST', "/loans/{$id}/undo")->assertOk()
            ->assertJsonPath('data.remaining', '1200.00')
            ->assertJsonPath('data.installment_count', 12)
            ->assertJsonPath('data.can_undo', false);
        $this->assertSame('100000.00', $this->balance());
        $this->send('POST', "/loans/{$id}/undo")->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors('form');

        $this->send('POST', "/loans/{$id}/extra-payments", ['amount' => '600.00', 'paid_on' => '2026-12-17', 'effect' => 'lighter'])
            ->assertCreated()
            ->assertJsonPath('data.installment', '50.00')
            ->assertJsonPath('data.installment_count', 12);
    }

    public function test_close_writes_the_excess_as_interest(): void
    {
        $id = $this->loan();

        $this->send('POST', "/loans/{$id}/close", ['amount' => '11999.99', 'paid_on' => '2026-12-17'])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->send('POST', "/loans/{$id}/extra-payments", ['amount' => '12000', 'paid_on' => '2026-12-17', 'effect' => 'shorter'])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertSame([1, 0, 0, 0], $this->counts());

        $this->send('POST', "/loans/{$id}/close", ['amount' => '12150.00', 'paid_on' => '2026-12-17'])->assertOk()
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.closed_on', '2026-12-17')
            ->assertJsonPath('data.next_due_on', null)
            ->assertJsonPath('data.remaining', '0.00')
            ->assertJsonPath('data.remaining_interest', '0.00')
            ->assertJsonPath('data.upcoming', [])
            ->assertJsonPath('data.payments.0.principal', '12000.00')
            ->assertJsonPath('data.payments.0.interest', '150.00');
        $this->assertSame('87850.00', $this->balance());
        $this->send('POST', "/loans/{$id}/extra-payments", ['amount' => '10', 'paid_on' => '2026-12-17', 'effect' => 'shorter'])->assertUnprocessable()->assertJsonValidationErrors('form');
    }

    public function test_deleting_a_loan_restores_the_balance(): void
    {
        $id = $this->loan(['deposit_account_id' => $this->bank->id]);
        $this->send('POST', "/loans/{$id}/close", ['amount' => '12150.00', 'paid_on' => '2026-12-17'])->assertOk();

        $this->send('DELETE', "/loans/{$id}")->assertOk();
        $this->assertSame('100000.00', $this->balance());
        $this->assertSame([0, 0, 0, 0], $this->counts());
        $this->send('GET', "/loans/{$id}")->assertNotFound()->assertJsonPath('code', 'not_found');
    }

    public function test_repeated_requests_with_the_same_key_write_once(): void
    {
        $body = $this->input(['deposit_account_id' => $this->bank->id]);
        $first = $this->send('POST', '/loans', $body, 'kredi-1')->assertCreated();
        $id = $first->json('data.id');
        $this->send('POST', '/loans', $body, 'kredi-1')->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $id);
        $this->assertSame([1, 0, 1, 0], $this->counts());

        $extra = ['amount' => '1000', 'paid_on' => '2026-12-17', 'effect' => 'shorter'];
        $this->send('POST', "/loans/{$id}/extra-payments", $extra)->assertCreated();
        $this->send('POST', "/loans/{$id}/extra-payments", $extra, 'ara-1')->assertCreated();
        $this->send('POST', "/loans/{$id}/extra-payments", $extra, 'ara-1')->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame('110000.00', $this->balance());

        // Anahtarsız ikinci istek bir önceki ara ödemeyi de geri alırdı.
        $this->send('POST', "/loans/{$id}/undo", [], 'geri-1')->assertOk();
        $this->send('POST', "/loans/{$id}/undo", [], 'geri-1')->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame('111000.00', $this->balance());

        $this->send('POST', "/loans/{$id}/close", ['amount' => '11000', 'paid_on' => '2026-12-17'], 'kapat-1')->assertOk();
        $this->send('POST', "/loans/{$id}/close", ['amount' => '11000', 'paid_on' => '2026-12-17'], 'kapat-1')->assertOk()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame('100000.00', $this->balance());
        $this->assertSame(2, LoanPayment::count());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidLoans(): array
    {
        return [
            'yerel yazım' => [['amount' => '12.000,00'], 'amount'],
            'üç ondalık' => [['installment' => '1200.005'], 'installment'],
            'taksitler tutardan az' => [['installment' => '999.99'], 'installment'],
            'taksit sayısı' => [['installment_count' => 361], 'installment_count'],
            'uzak ilk taksit' => [['first_due_on' => '2027-12-18'], 'first_due_on'],
            'gelecekte açılmış' => [['opened_on' => '2026-12-18'], 'opened_on'],
            'adsız' => [['name' => ' '], 'name'],
            'olmayan hesap' => [['account_id' => 999999], 'account_id'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('invalidLoans')]
    public function test_invalid_loans_are_rejected(array $data, string $field): void
    {
        $this->send('POST', '/loans', $this->input($data))->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors($field);
        $this->assertSame([0, 0, 0, 0], $this->counts());
    }

    public function test_accounts_must_match_the_currency_and_be_open(): void
    {
        $usd = Account::factory()->currency('USD')->create(['user_id' => $this->user->id]);
        $archived = Account::factory()->archived()->create(['user_id' => $this->user->id]);
        $card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card']);
        $foreign = Account::factory()->create();

        $this->send('POST', '/loans', $this->input(['deposit_account_id' => $usd->id]))->assertUnprocessable()->assertJsonValidationErrors('deposit_account_id');
        foreach ([$archived, $card, $foreign] as $account) {
            $this->send('POST', '/loans', $this->input(['account_id' => $account->id]))->assertUnprocessable()->assertJsonValidationErrors('account_id');
            $this->send('POST', '/loans', $this->input(['deposit_account_id' => $account->id]))->assertUnprocessable()->assertJsonValidationErrors('deposit_account_id');
        }
        $this->send('POST', '/loans', $this->input(['category_id' => Category::factory()->create(['user_id' => $foreign->user_id])->id]))->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->assertSame([0, 0, 0, 0], $this->counts());

        $id = $this->loan();
        $this->send('PUT', "/loans/{$id}", ['account_id' => $usd->id])->assertUnprocessable()->assertJsonValidationErrors('account_id');
        $this->bank->update(['archived_at' => now()]);
        $this->send('POST', "/loans/{$id}/close", ['amount' => '12000', 'paid_on' => '2026-12-17'])->assertUnprocessable()->assertJsonValidationErrors('form');
        // Bağlı hesap arşivdeyken ad yine düzeltilebilir.
        $this->send('PUT', "/loans/{$id}", ['name' => 'Yeni ad'])->assertOk();
        $this->assertSame([1, 0, 0, 0], $this->counts());
    }

    /** @return list<array{string, string, array<string, mixed>}> */
    private function recordEndpoints(int $id): array
    {
        $pay = ['amount' => '100', 'paid_on' => '2026-12-17'];

        return [
            ['GET', "/loans/{$id}", []],
            ['PUT', "/loans/{$id}", ['name' => 'Ele geçirildi']],
            ['DELETE', "/loans/{$id}", []],
            ['POST', "/loans/{$id}/extra-payments", [...$pay, 'effect' => 'shorter']],
            ['POST', "/loans/{$id}/close", [...$pay, 'amount' => '99999']],
            ['POST', "/loans/{$id}/undo", []],
        ];
    }

    public function test_another_users_loan_looks_missing_everywhere(): void
    {
        $id = $this->loan();
        $this->send('POST', "/loans/{$id}/extra-payments", ['amount' => '500', 'paid_on' => '2026-12-17', 'effect' => 'shorter'])->assertCreated();
        $before = [$this->balance(), Loan::sole()->getAttributes()];
        $owner = $this->user;
        $this->user = User::factory()->create();

        foreach ($this->recordEndpoints($id) as [$method, $path, $data]) {
            $mine = $this->send($method, $path, $data)->assertNotFound()->assertJsonPath('code', 'not_found');
            $missing = $this->send($method, str_replace("/{$id}", '/999999', $path), $data)->assertNotFound();
            $this->assertSame($missing->json('message'), $mine->json('message'), "{$method} {$path}");
        }
        $this->send('GET', '/loans')->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.totals', []);

        $this->user = $owner;
        $this->assertSame($before, [$this->balance(), Loan::sole()->getAttributes()]);
    }

    public function test_every_endpoint_requires_a_session(): void
    {
        foreach ([['GET', '/loans', []], ['POST', '/loans', []], ...$this->recordEndpoints(1)] as [$method, $path, $data]) {
            $this->json($method, '/api/v1'.$path, $data)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        }
    }

    /** Faiz kategorisi dilden ve adından bağımsız bulunur; dil değişince ikincisi açılmaz. */
    public function test_interest_category_is_found_by_its_key_in_every_language(): void
    {
        $first = $this->loan(['category_id' => null]);
        $category = Loan::findOrFail($first)->category_id;
        $this->assertDatabaseHas('categories', ['id' => $category, 'name' => 'Kredi faizi', 'system_key' => 'loan_interest']);

        $this->user->update(['locale' => 'en']);
        $this->assertSame($category, Loan::findOrFail($this->loan(['category_id' => null]))->category_id);
        Category::whereKey($category)->update(['name' => 'Banka faizi']);
        $this->assertSame($category, Loan::findOrFail($this->loan(['category_id' => null]))->category_id);
        $this->assertSame(1, Category::where('user_id', $this->user->id)->whereNotNull('system_key')->count());
    }

    /** Anahtardan önce açılmış kategori yeniden kullanılır; başkasınınkine ve farklı adlıya dokunulmaz. */
    public function test_older_interest_category_is_adopted_not_duplicated(): void
    {
        $other = User::factory()->create();
        Category::factory()->create(['user_id' => $other->id, 'name' => 'Loan interest']);
        $unused = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Loan interest']);
        $used = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kredi faizi']);
        $this->loan(['category_id' => $used->id]);
        $this->user->update(['locale' => 'en']);

        $this->assertSame($used->id, Loan::findOrFail($this->loan(['category_id' => null]))->category_id);
        $this->assertSame([$used->id], Category::whereNotNull('system_key')->pluck('id')->all());
        $this->assertSame('Loan interest', $unused->fresh()->name);
    }

    public function test_rejected_loan_leaves_no_empty_category(): void
    {
        $this->bank->update(['archived_at' => now()]);
        $this->send('POST', '/loans', $this->input(['category_id' => null, 'account_id' => $this->bank->id, 'replaces_id' => 999999]))->assertStatus(422);
        $this->assertDatabaseMissing('categories', ['system_key' => 'loan_interest']);
    }

    /** Tek kredi: 12 × 1.200, kalan faiz 2.400. Sonuç web'deki hesabın aynısıdır, kayıt yazılmaz. */
    public function test_payoff_trial_compares_plans_without_writing(): void
    {
        $try = fn (array $data) => $this->send('POST', '/loans/payoff', ['currency' => 'TRY', ...$data]);
        $this->json('POST', '/api/v1/loans/payoff', ['currency' => 'TRY', 'monthly' => '100'])->assertUnauthorized();
        $try(['monthly' => '100'])->assertUnprocessable()->assertJsonValidationErrors(['currency' => 'Bu para biriminde açık kredin yok.']);
        $big = $this->loan();

        $try([])->assertUnprocessable()->assertJsonValidationErrors('monthly');
        $try(['monthly' => '0', 'once' => '0.00'])->assertUnprocessable()->assertJsonValidationErrors('monthly');
        $try(['monthly' => '10.005'])->assertUnprocessable()->assertJsonValidationErrors('monthly');
        $try(['monthly' => '-1', 'currency' => 'GBP'])->assertUnprocessable()->assertJsonValidationErrors(['monthly', 'currency']);

        // Bütün borç bugün ödenirse faiz kalmaz.
        $try(['once' => '12000'])->assertOk()
            ->assertJsonPath('data.currency', 'TRY')
            ->assertJsonPath('data.base', ['ends_on' => '2027-12-17', 'interest' => '2400.00'])
            ->assertJsonPath('data.best', 'rate')->assertJsonCount(1, 'data.plans')
            ->assertJsonPath('data.plans.0.order', 'rate')->assertJsonPath('data.plans.0.months_saved', 11)
            ->assertJsonPath('data.plans.0.interest', '0.00')->assertJsonPath('data.plans.0.interest_saved', '2400.00');

        $small = $this->loan(['name' => 'Küçük kredi', 'amount' => '2000', 'installment' => '400', 'installment_count' => 6]);
        $dollars = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD', 'opening_balance' => '0']);
        $this->loan(['name' => 'Dolar kredisi', 'account_id' => $dollars->id]);
        $before = $this->counts();
        $plans = $try(['monthly' => '500'])->assertOk()->json('data.plans');
        $this->assertSame(['rate', 'small'], array_column($plans, 'order'));
        $this->assertEqualsCanonicalizing([$big, $small], array_column($plans[1]['loans'], 'id'), 'Başka birimdeki kredi girmez');
        $this->assertSame($small, $plans[1]['loans'][0]['id']);
        $this->assertGreaterThan(0, $plans[0]['months_saved']);
        $this->assertSame($before, $this->counts());

        // Başkasının kredisi görünmez.
        $this->user = User::factory()->create(['locale' => 'tr']);
        $try(['monthly' => '500'])->assertUnprocessable()->assertJsonValidationErrors('currency');
    }

    public function test_a_recurring_expense_equal_to_the_installment_is_reported(): void
    {
        $id = $this->loan();
        $this->send('GET', "/loans/{$id}")->assertOk()->assertJsonPath('meta.duplicate_rule', null);

        $rule = $this->send('POST', '/recurring-rules', ['account_id' => $this->bank->id, 'category_id' => $this->category->id, 'type' => 'expense', 'amount' => '1200.00', 'description' => 'Kredi taksiti', 'frequency' => 'monthly', 'start_date' => '2027-01-17'])->assertCreated()->json('data.id');
        $this->send('GET', "/loans/{$id}")->assertJsonPath('meta.duplicate_rule', ['id' => $rule, 'name' => 'Kredi taksiti']);

        $this->send('PUT', "/recurring-rules/{$rule}", ['paused' => true])->assertOk();
        $this->send('GET', "/loans/{$id}")->assertJsonPath('meta.duplicate_rule', null);
    }
}
