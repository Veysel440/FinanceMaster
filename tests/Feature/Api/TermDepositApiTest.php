<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\TermDeposit;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Vadeli hesabın API'si (ADR 0095, 0096). */
class TermDepositApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/term-deposits';

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-22 10:00:00');
        CarbonImmutable::setTestNow('2027-01-22 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'bank', 'currency' => 'TRY']);
        Sanctum::actingAs($this->user, ['*']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, mixed> 32 günlük hesap; iki gün önce doldu, net getirisi 3.073,97 TL. */
    private function body(array $overrides = []): array
    {
        return ['bank' => 'Örnek Banka', 'currency' => 'TRY', 'principal' => '100000.00', 'rate' => '42.50', 'tax_rate' => null,
            'opened_on' => '2026-12-19', 'matures_on' => '2027-01-20', 'account_id' => $this->bank->id, ...$overrides];
    }

    /** @param  array<string, mixed>  $overrides */
    private function deposit(array $overrides = []): int
    {
        return (int) $this->postJson(self::URL, $this->body($overrides))->assertCreated()->json('data.id');
    }

    /** @return list<int> Vadeli hesap, transfer ve işlem sayısı. */
    private function counts(): array
    {
        return [TermDeposit::count(), Transfer::count(), Transaction::count()];
    }

    public function test_a_deposit_is_added_once_and_listed_with_its_earnings(): void
    {
        $data = $this->postJson(self::URL, $this->body(), ['Idempotency-Key' => 'vade-1'])->assertCreated()->json('data');
        $this->postJson(self::URL, $this->body(), ['Idempotency-Key' => 'vade-1'])->assertCreated();

        $this->assertSame([1, 1, 0], $this->counts());
        $expected = [
            'id' => $data['id'], 'bank' => 'Örnek Banka', 'currency' => 'TRY', 'principal' => '100000.00', 'rate' => '42.50', 'tax_rate' => null, 'applied_tax_rate' => '17.50',
            'opened_on' => '2026-12-19', 'matures_on' => '2027-01-20', 'days' => 32, 'left' => -2, 'gross' => '3726.03', 'tax' => '652.06', 'net' => '3073.97', 'total' => '103073.97',
            'account_id' => $this->bank->id, 'closed_on' => null, 'received' => null, 'gain' => null,
        ];
        $this->assertSame($expected, $data);
        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => [$expected], 'meta' => ['guarantee' => ['year' => 2027, 'limit' => '1600000.00', 'exceeded' => []]]]);
    }

    public function test_the_guarantee_limit_counts_the_same_bank_together(): void
    {
        $this->deposit(['principal' => '1000000', 'rate' => '0', 'bank' => 'Örnek', 'account_id' => null]);
        $this->deposit(['principal' => '700000.50', 'rate' => '0', 'bank' => 'ÖRNEK', 'account_id' => null]);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('meta.guarantee.exceeded', [['bank' => 'Örnek', 'total' => '1700000.50', 'over' => '100000.50']]);
    }

    public function test_closing_writes_the_income_and_reopening_takes_it_back(): void
    {
        $url = self::URL.'/'.$this->deposit();

        $this->putJson("$url/close", ['closed_on' => '2027-01-20', 'received' => '103073.97', 'account_id' => $this->bank->id])->assertOk()
            ->assertJsonPath('data.closed_on', '2027-01-20')->assertJsonPath('data.received', '103073.97')->assertJsonPath('data.gain', '3073.97');
        $this->assertSame([1, 2, 1], $this->counts());
        $this->assertSame(307_397, Transaction::firstOrFail()->amount_minor);
        // Kapanan hesap yeniden kapatılmaz, düzeltilmez, yenilenmez.
        $this->putJson("$url/close", ['closed_on' => '2027-01-20', 'received' => '1'])->assertUnprocessable()->assertJsonValidationErrorFor('form');
        $this->putJson($url, $this->body())->assertUnprocessable()->assertJsonValidationErrorFor('form');
        $this->postJson("$url/renew", $this->body(['received' => '1', 'opened_on' => '2027-01-20', 'matures_on' => '2027-02-20']))->assertUnprocessable()->assertJsonValidationErrorFor('form');

        $this->putJson("$url/reopen")->assertOk()->assertJsonPath('data.closed_on', null)->assertJsonPath('data.gain', null);
        $this->assertSame([1, 1, 0], $this->counts());

        $this->putJson("$url/close", ['closed_on' => '2027-01-10', 'received' => '99990.00'])->assertOk()->assertJsonPath('data.gain', '-10.00');
        $this->deleteJson($url)->assertOk();
        $this->assertSame([0, 0, 0], $this->counts());
    }

    public function test_renewing_once_closes_the_old_one_and_opens_the_next(): void
    {
        $id = $this->deposit();
        $body = ['bank' => 'Örnek Banka', 'principal' => '103000.00', 'rate' => '40', 'opened_on' => '2027-01-20', 'matures_on' => '2027-02-21', 'received' => '103073.97', 'account_id' => $this->bank->id];
        $url = self::URL."/$id/renew";

        $this->postJson($url, [...$body, 'opened_on' => '2027-01-19'])->assertUnprocessable()->assertJsonValidationErrorFor('opened_on');
        // Para birimi eskisininkidir; gönderilse de değişmez.
        $next = $this->postJson($url, [...$body, 'currency' => 'USD'], ['Idempotency-Key' => 'yenile-1'])->assertCreated()->assertJsonPath('data.currency', 'TRY')->assertJsonPath('data.account_id', $this->bank->id)->json('data');
        $this->postJson($url, [...$body, 'currency' => 'USD'], ['Idempotency-Key' => 'yenile-1'])->assertCreated()->assertJsonPath('data.id', $next['id']);

        $this->assertSame([2, 3, 1], $this->counts());
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.0.id', $next['id'])->assertJsonPath('data.1.id', $id)->assertJsonPath('data.1.gain', '3073.97');
    }

    public function test_an_edit_must_say_what_happens_to_the_account(): void
    {
        $url = self::URL.'/'.$this->deposit();
        $body = $this->body(['principal' => '50000.25']);

        // Alanı bilmeyen istemci bağlı transferi sessizce silmesin.
        unset($body['account_id']);
        $this->putJson($url, $body)->assertUnprocessable()->assertJsonValidationErrorFor('account_id');
        $this->putJson($url, [...$body, 'account_id' => $this->bank->id])->assertOk()->assertJsonPath('data.principal', '50000.25')->assertJsonPath('data.account_id', $this->bank->id);
        $this->assertSame([5_000_025], Transfer::pluck('amount_minor')->all());
        $this->putJson($url, [...$body, 'account_id' => null])->assertOk()->assertJsonPath('data.account_id', null);
        $this->assertSame([1, 0, 0], $this->counts());
    }

    public function test_fields_are_checked(): void
    {
        $dollar = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'bank', 'currency' => 'USD']);
        $foreign = Account::factory()->create(['currency' => 'TRY', 'type' => 'bank']);
        foreach ([
            // API'de sayı noktalı ondalıktır; yerel yazım okunmaz.
            'principal' => ['100.000,50', '0', '1.005', null], 'rate' => ['42,5', '-1', '201', null], 'tax_rate' => ['51', '%5'], 'currency' => ['GBP', null],
            'opened_on' => ['2027-01-23', '19.12.2026'], 'matures_on' => ['2026-12-19', '2036-12-20'], 'bank' => ['', str_repeat('a', 61)], 'account_id' => [$dollar->id, $foreign->id, 'x'],
        ] as $field => $values) {
            foreach ($values as $value) {
                $this->postJson(self::URL, $this->body([$field => $value]))->assertUnprocessable()->assertJsonValidationErrorFor($field);
            }
        }
        $this->postJson(self::URL, $this->body(['opened_on' => '2025-01-01', 'matures_on' => '2025-03-01']))->assertJsonValidationErrorFor('tax_rate');
        $this->assertSame([0, 0, 0], $this->counts());
    }

    public function test_other_users_see_nothing(): void
    {
        $url = self::URL.'/'.$this->deposit();
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data', []);
        $this->putJson($url, $this->body())->assertNotFound();
        $this->postJson("$url/renew", $this->body(['received' => '1', 'opened_on' => '2027-01-20', 'matures_on' => '2027-02-20']))->assertNotFound();
        $this->putJson("$url/close", ['closed_on' => '2027-01-20', 'received' => '1'])->assertNotFound();
        $this->putJson("$url/reopen")->assertNotFound();
        $this->deleteJson($url)->assertNotFound();
        $this->assertSame([1, 1, 0], $this->counts());
        $this->assertNull(TermDeposit::firstOrFail()->closed_on);
    }

    public function test_guests_are_rejected(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson(self::URL)->assertUnauthorized();
        $this->postJson(self::URL, $this->body())->assertUnauthorized();
    }

    public function test_the_list_does_not_query_per_deposit(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::URL)->assertOk();

            return count(DB::getQueryLog());
        };
        $this->deposit();
        $one = $count();
        $this->deposit();
        $this->deposit();
        $this->assertSame($one, $count());
    }
}
