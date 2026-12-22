<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\PersonalDebt;
use App\Models\PersonalDebtPayment;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Kişilerle borç API'si (ADR 0043): sözleşme, hesap bağı, yetki ve tekrar güvenliği. */
class PersonalDebtApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-17 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '10000']);
    }

    private function send(string $method, string $path, array $data = [], ?string $key = null): TestResponse
    {
        return $this->actingAs($this->user)->json($method, '/api/v1'.$path, $data, $key === null ? [] : ['Idempotency-Key' => $key]);
    }

    /** @param  array<string, mixed>  $data */
    private function input(array $data = []): array
    {
        return [
            'person' => 'Ayşe', 'direction' => 'lent', 'amount' => '5000.00', 'currency' => 'TRY',
            'opened_on' => '2026-12-01', 'due_on' => '2026-12-20', 'account_id' => $this->bank->id, ...$data,
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function debt(array $data = []): int
    {
        return $this->send('POST', '/personal-debts', $this->input($data))->assertCreated()->json('data.id');
    }

    private function balance(): string
    {
        return app(AccountService::class)->balanceOf($this->bank->fresh())->toDecimal();
    }

    /** @return array{int, int, int, int} */
    private function counts(): array
    {
        return [PersonalDebt::count(), PersonalDebtPayment::count(), Transfer::count(), Transaction::count()];
    }

    public function test_money_lent_leaves_the_account_and_comes_back_with_payments(): void
    {
        $response = $this->send('POST', '/personal-debts', $this->input(['note' => 'Kira']))->assertCreated()
            ->assertJsonPath('data.person', 'Ayşe')
            ->assertJsonPath('data.direction', 'lent')
            ->assertJsonPath('data.amount', '5000.00')
            ->assertJsonPath('data.paid', '0.00')
            ->assertJsonPath('data.remaining', '5000.00')
            ->assertJsonPath('data.currency', 'TRY')
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.opened_on', '2026-12-01')
            ->assertJsonPath('data.due_on', '2026-12-20')
            ->assertJsonPath('data.note', 'Kira')
            ->assertJsonPath('data.payments', []);
        $id = $response->json('data.id');
        $this->assertSame('5000.00', $this->balance());
        $this->assertSame(Transfer::sole()->id, $response->json('data.transfer_id'));

        $this->send('POST', "/personal-debts/{$id}/payments", ['amount' => '2000.50', 'paid_on' => '2026-12-10', 'account_id' => $this->bank->id])
            ->assertCreated()
            ->assertJsonPath('data.paid', '2000.50')
            ->assertJsonPath('data.remaining', '2999.50')
            ->assertJsonPath('data.payments.0.amount', '2000.50')
            ->assertJsonPath('data.payments.0.paid_on', '2026-12-10');
        $this->assertSame('7000.50', $this->balance());

        $this->send('POST', "/personal-debts/{$id}/payments", ['amount' => '2999.51', 'paid_on' => '2026-12-17'])->assertUnprocessable()->assertJsonValidationErrors('amount');
        // Hesap seçilmezse borç kapanır, bakiye değişmez.
        $this->send('POST', "/personal-debts/{$id}/payments", ['amount' => '2999.50', 'paid_on' => '2026-12-17'])->assertCreated()
            ->assertJsonPath('data.status', 'settled')->assertJsonPath('data.remaining', '0.00')->assertJsonPath('data.payments.1.transfer_id', null);
        $this->assertSame('7000.50', $this->balance());
        $this->assertSame([1, 2, 2, 0], $this->counts());
    }

    public function test_deleting_payments_and_debts_restores_the_balance(): void
    {
        $id = $this->debt(['direction' => 'borrowed']);
        $this->assertSame('15000.00', $this->balance());
        $payment = $this->send('POST', "/personal-debts/{$id}/payments", ['amount' => '1000', 'paid_on' => '2026-12-17', 'account_id' => $this->bank->id])->json('data.payments.0.id');
        $this->assertSame('14000.00', $this->balance());

        $this->send('DELETE', "/personal-debts/{$id}/payments/{$payment}")->assertOk()->assertJsonPath('data.remaining', '5000.00')->assertJsonPath('data.payments', []);
        $this->assertSame('15000.00', $this->balance());
        $this->send('DELETE', "/personal-debts/{$id}/payments/{$payment}")->assertNotFound()->assertJsonPath('code', 'not_found');

        $this->send('DELETE', "/personal-debts/{$id}")->assertOk();
        $this->assertSame('10000.00', $this->balance());
        $this->assertSame([0, 0, 0, 0], $this->counts());
        $this->send('GET', "/personal-debts/{$id}")->assertNotFound();
    }

    public function test_list_totals_are_per_currency_and_skip_settled_debts(): void
    {
        $this->debt(['due_on' => null]);
        $this->debt(['direction' => 'borrowed', 'amount' => '700', 'account_id' => null]);
        $this->debt(['direction' => 'borrowed', 'amount' => '250.25', 'currency' => 'USD', 'account_id' => null, 'due_on' => '2026-12-18']);
        $settled = $this->debt(['amount' => '90', 'currency' => 'EUR', 'account_id' => null]);
        $this->send('POST', "/personal-debts/{$settled}/payments", ['amount' => '90', 'paid_on' => '2026-12-17'])->assertCreated();

        $this->send('GET', '/personal-debts')->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.currency', 'USD')
            ->assertJsonPath('data.0.remaining', '250.25')
            ->assertJsonPath('data.3.due_on', null)
            ->assertJsonPath('meta.totals', [
                ['currency' => 'TRY', 'borrowed' => '700.00', 'lent' => '5000.00'],
                ['currency' => 'USD', 'borrowed' => '250.25', 'lent' => '0.00'],
            ]);
    }

    public function test_update_changes_only_the_sent_fields(): void
    {
        $id = $this->debt(['note' => 'Kira']);

        $this->send('PUT', "/personal-debts/{$id}", ['person' => 'Ayşe K.', 'amount' => '1', 'direction' => 'borrowed'])->assertOk()
            ->assertJsonPath('data.person', 'Ayşe K.')
            ->assertJsonPath('data.due_on', '2026-12-20')
            ->assertJsonPath('data.note', 'Kira')
            ->assertJsonPath('data.amount', '5000.00')
            ->assertJsonPath('data.direction', 'lent');
        $this->send('PUT', "/personal-debts/{$id}", ['due_on' => null, 'note' => null])->assertOk()
            ->assertJsonPath('data.person', 'Ayşe K.')->assertJsonPath('data.due_on', null)->assertJsonPath('data.note', null);
        $this->send('PUT', "/personal-debts/{$id}", ['due_on' => '2026-11-30'])->assertUnprocessable()->assertJsonValidationErrors('due_on');
        $this->assertSame('5000.00', $this->balance());
    }

    public function test_repeated_requests_with_the_same_key_write_once(): void
    {
        $id = $this->send('POST', '/personal-debts', $this->input(), 'borc-1')->assertCreated()->json('data.id');
        $this->send('POST', '/personal-debts', $this->input(), 'borc-1')->assertCreated()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('data.id', $id);

        $payment = ['amount' => '1000', 'paid_on' => '2026-12-17', 'account_id' => $this->bank->id];
        $this->send('POST', "/personal-debts/{$id}/payments", $payment, 'odeme-1')->assertCreated();
        $this->send('POST', "/personal-debts/{$id}/payments", $payment, 'odeme-1')->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame([1, 1, 2, 0], $this->counts());
        $this->assertSame('6000.00', $this->balance());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidDebts(): array
    {
        return [
            'gelecek gün' => [['opened_on' => '2026-12-18'], 'opened_on'],
            'geri ödeme önce' => [['due_on' => '2026-11-01'], 'due_on'],
            'sıfır' => [['amount' => '0'], 'amount'],
            'yerel yazım' => [['amount' => '5.000,00'], 'amount'],
            'yön' => [['direction' => 'x'], 'direction'],
            'birim' => [['currency' => 'GBP'], 'currency'],
            'birim hesaba uymuyor' => [['currency' => 'USD'], 'account_id'],
            'dizi' => [['person' => ['a']], 'person'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('invalidDebts')]
    public function test_invalid_debts_are_rejected(array $data, string $field): void
    {
        $this->send('POST', '/personal-debts', $this->input($data))->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors($field);
        $this->assertSame([0, 0, 0, 0], $this->counts());
    }

    public function test_accounts_must_be_open_own_and_in_the_debt_currency(): void
    {
        $id = $this->debt();
        $accounts = [
            'USD' => Account::factory()->currency('USD')->create(['user_id' => $this->user->id]),
            'arşiv' => Account::factory()->archived()->create(['user_id' => $this->user->id]),
            'kart' => Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card']),
            'başkasının' => Account::factory()->create(),
        ];
        foreach ($accounts as $name => $account) {
            $this->assertSame(422, $this->send('POST', '/personal-debts', $this->input(['account_id' => $account->id]))->assertJsonValidationErrors('account_id')->status(), $name);
            $this->send('POST', "/personal-debts/{$id}/payments", ['amount' => '10', 'paid_on' => '2026-12-17', 'account_id' => $account->id])->assertUnprocessable()->assertJsonValidationErrors('account_id');
        }
        $this->send('POST', "/personal-debts/{$id}/payments", ['amount' => '10', 'paid_on' => '2026-11-30'])->assertUnprocessable()->assertJsonValidationErrors('paid_on');

        // Arşivdeki hesabın bakiyesi sessizce değişmez.
        $this->bank->update(['archived_at' => now()]);
        $this->send('DELETE', "/personal-debts/{$id}")->assertUnprocessable()->assertJsonValidationErrors('form');
        $this->assertSame([1, 0, 1, 0], $this->counts());
        $this->assertSame('5000.00', $this->balance());
    }

    /** @return list<array{string, string, array<string, mixed>}> */
    private function recordEndpoints(int $id, int $payment): array
    {
        return [
            ['GET', "/personal-debts/{$id}", []],
            ['PUT', "/personal-debts/{$id}", ['person' => 'Ele geçirildi']],
            ['POST', "/personal-debts/{$id}/payments", ['amount' => '10', 'paid_on' => '2026-12-17']],
            ['DELETE', "/personal-debts/{$id}/payments/{$payment}", []],
            ['DELETE', "/personal-debts/{$id}", []],
        ];
    }

    public function test_another_users_debt_looks_missing_everywhere(): void
    {
        $id = $this->debt();
        $payment = $this->send('POST', "/personal-debts/{$id}/payments", ['amount' => '100', 'paid_on' => '2026-12-17', 'account_id' => $this->bank->id])->json('data.payments.0.id');
        $before = [$this->counts(), $this->balance(), PersonalDebt::sole()->getAttributes()];
        $this->user = User::factory()->create();

        foreach ($this->recordEndpoints($id, $payment) as [$method, $path, $data]) {
            $this->send($method, $path, $data)->assertNotFound()->assertJsonPath('code', 'not_found');
        }
        $this->send('GET', '/personal-debts')->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.totals', []);
        // Kendi borcunun adresinden başkasının ödemesi de silinmez.
        $own = $this->debt(['account_id' => null]);
        $this->send('DELETE', "/personal-debts/{$own}/payments/{$payment}")->assertNotFound();
        PersonalDebt::whereKey($own)->delete();

        $this->assertSame($before, [$this->counts(), $this->balance(), PersonalDebt::sole()->getAttributes()]);
    }

    public function test_every_endpoint_requires_a_session(): void
    {
        foreach ([['GET', '/personal-debts', []], ['POST', '/personal-debts', []], ...$this->recordEndpoints(1, 1)] as [$method, $path, $data]) {
            $this->json($method, '/api/v1'.$path, $data)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        }
    }
}
