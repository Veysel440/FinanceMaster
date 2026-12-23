<?php

namespace Tests\Feature\Api;

use App\Actions\Transactions\UpdateTransaction;
use App\Models\Account;
use App\Models\Category;
use App\Models\Reconciliation;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Mutabakat uçları (ADR 0037): karşılaştırma, tamamlama, düzeltme, geçmiş ve yetki. */
class ReconciliationApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Maaş', 'opening_balance' => '1000']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
    }

    private function tx(string $amount, string $day = '2026-12-10', string $note = 'Alışveriş', ?Account $account = null): Transaction
    {
        return Transaction::create([
            'user_id' => $this->user->id, 'account_id' => ($account ?? $this->account)->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $day, 'description' => $note,
        ]);
    }

    private function url(string $tail = '', ?Account $account = null): string
    {
        return '/api/v1/accounts/'.($account ?? $this->account)->id.'/reconciliation'.$tail;
    }

    private function start(string $balance, string $day = '2026-12-16', ?Account $account = null): TestResponse
    {
        return $this->actingAs($this->user)->postJson($this->url('', $account), ['bank_balance' => $balance, 'statement_on' => $day]);
    }

    /** @return list<array{string, string, array<string, mixed>}> */
    private function endpoints(Account $account, int $reconciliation): array
    {
        return [
            ['GET', $this->url('', $account), []],
            ['GET', $this->url('s', $account), []],
            ['POST', $this->url('', $account), ['bank_balance' => '1', 'statement_on' => '2026-12-16']],
            ['POST', $this->url('/complete', $account), ['action' => 'record', 'difference' => '100.00']],
            ['DELETE', $this->url('s/'.$reconciliation, $account), []],
        ];
    }

    public function test_guest_gets_401(): void
    {
        $open = Reconciliation::create(['user_id' => $this->user->id, 'account_id' => $this->account->id, 'statement_on' => '2026-12-16', 'bank_balance_minor' => 90000]);
        foreach ($this->endpoints($this->account, $open->id) as [$method, $url, $data]) {
            $this->json($method, $url, $data)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        }
        $this->assertSame([1, 0], [Reconciliation::count(), Transaction::count()]);
    }

    public function test_first_visit_is_empty(): void
    {
        $this->actingAs($this->user)->getJson($this->url())->assertOk()
            ->assertExactJson(['data' => ['account_id' => $this->account->id, 'currency' => 'TRY', 'open' => null, 'last' => null, 'drift' => '0.00', 'changed' => [], 'waiting' => []]]);
    }

    public function test_equal_balance_completes_at_once(): void
    {
        $this->tx('250');
        $this->start('750.00')->assertOk()->assertJsonPath('data.open', null)->assertJsonPath('data.last.bank_balance', '750.00')
            ->assertJsonPath('data.last.currency', 'TRY')->assertJsonPath('data.last.statement_on', '2026-12-16')->assertJsonPath('data.last.adjustment', '0.00');
        $this->assertNotNull(Reconciliation::sole()->completed_at);
    }

    public function test_gap_is_explained_and_closed_by_pending(): void
    {
        $this->tx('100', '2026-12-01');
        $late = $this->tx('45.90', '2026-12-15', 'Kahve');
        $open = $this->start('900.00')->assertOk()->assertJsonPath('data.last', null)->json('data.open');
        $movement = ['key' => 't'.$late->id, 'type' => 'transaction', 'ref_id' => $late->id, 'date' => '2026-12-15', 'name' => 'Kahve', 'amount' => '-45.90'];
        $this->assertSame(['854.10', '-45.90', true], [$open['book_balance'], $open['difference'], $open['can_fix_opening']]);
        $this->assertSame($movement, $open['movements'][0]);
        $this->assertSame(['kind' => 'pending', 'solved_by_pending' => true, 'movements' => [$movement], 'correct_amount' => null, 'bank_until' => null], $open['suggestions'][0]);

        $this->postJson($this->url('/complete'), ['action' => 'match'])->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors('form');
        $this->postJson($this->url('/complete'), ['action' => 'match', 'pending' => ['t'.$late->id]])->assertOk()
            ->assertJsonPath('data.open', null)->assertJsonPath('data.drift', '0.00')->assertJsonPath('data.waiting', [$movement]);
        $this->assertSame(2, Transaction::count());
    }

    public function test_replayed_completion_writes_one_adjustment(): void
    {
        $this->tx('100');
        $this->start('850.25')->assertJsonPath('data.open.difference', '49.75');
        $send = fn () => $this->actingAs($this->user)->withHeader('Idempotency-Key', 'mut-1')
            ->postJson($this->url('/complete'), ['action' => 'record', 'difference' => '49.75'])->assertOk();

        $first = $send()->assertJsonPath('data.last.adjustment', '-49.75')->assertJsonPath('data.drift', '0.00');
        $second = $send()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($first->json(), $second->json());
        $this->assertSame([2, 1], [Transaction::count(), Reconciliation::count()]);
        $row = Transaction::latest('id')->first();
        $this->assertSame(['expense', '49.75', '2026-12-16'], [$row->type, $row->amount->toDecimal(), $row->date->toDateString()]);
        $this->assertSame(85025, app(AccountService::class)->balanceOf($this->account)->minor);
    }

    public function test_adjustment_is_refused_when_records_changed_meanwhile(): void
    {
        $this->start('900')->assertJsonPath('data.open.difference', '100.00');
        $this->tx('30');
        $this->postJson($this->url('/complete'), ['action' => 'record', 'difference' => '100.00'])->assertUnprocessable()->assertJsonValidationErrors('form');
        $this->assertSame(1, Transaction::count());
        $this->postJson($this->url('/complete'), ['action' => 'record', 'difference' => '70.00'])->assertOk();
    }

    public function test_opening_balance_can_be_fixed_only_the_first_time(): void
    {
        $this->start('1200');
        $this->postJson($this->url('/complete'), ['action' => 'opening', 'difference' => '-200.00'])->assertOk()->assertJsonPath('data.last.adjustment', '200.00');
        $this->assertSame([120000, 0], [$this->account->fresh()->opening_balance->minor, Transaction::count()]);

        $this->start('1300')->assertJsonPath('data.open.can_fix_opening', false);
        $this->postJson($this->url('/complete'), ['action' => 'opening', 'difference' => '-100.00'])->assertUnprocessable()->assertJsonValidationErrors('form');
        $this->assertSame(120000, $this->account->fresh()->opening_balance->minor);
    }

    public function test_foreign_and_card_accounts_keep_their_currency_and_sign(): void
    {
        $dollar = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD', 'opening_balance' => '500']);
        $this->start('520.50', account: $dollar)->assertJsonPath('data.currency', 'USD')->assertJsonPath('data.open.difference', '-20.50');
        $this->postJson($this->url('/complete', $dollar), ['action' => 'record', 'difference' => '-20.50'])->assertOk()->assertJsonPath('data.last.currency', 'USD');
        $row = Transaction::sole();
        $this->assertSame(['income', '20.50', 'USD'], [$row->type, $row->amount->toDecimal(), $row->currency]);

        $card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card', 'opening_balance' => '0']);
        $this->tx('1250.50', account: $card);
        $this->start('-1250.50', account: $card)->assertJsonPath('data.last.bank_balance', '-1250.50');
        $this->getJson($this->url())->assertJsonPath('data.last', null);
    }

    public function test_later_change_of_a_confirmed_record_is_reported(): void
    {
        $row = $this->tx('100', '2026-12-01', 'Fatura');
        $this->start('900', '2026-12-10');
        $this->travel(1)->hours();
        app(UpdateTransaction::class)->handle($row, ['amount' => '150']);

        $r = $this->getJson($this->url())->assertOk()->assertJsonPath('data.drift', '-50.00')->json('data.changed.0');
        $this->assertSame(['transaction_updated', $row->id, 'Fatura'], [$r['action'], $r['id'], $r['name']]);
    }

    public function test_history_is_paginated_and_only_the_last_one_can_be_removed(): void
    {
        $this->start('1000', '2026-12-01');
        $this->start('1000', '2026-12-05');
        $this->start('1.00', '2026-12-10')->assertJsonPath('data.open.reconciliation.statement_on', '2026-12-10');
        $r = $this->getJson($this->url('s'))->assertOk()->assertJsonPath('meta', ['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 2])->json('data');
        $this->assertSame(['2026-12-05', '2026-12-01'], array_column($r, 'statement_on'));

        $this->deleteJson($this->url('s/'.$r[1]['id']))->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->deleteJson($this->url('s/'.Reconciliation::whereNull('completed_at')->value('id')))->assertOk()->assertJsonPath('data.open', null);
        $this->deleteJson($this->url('s/'.$r[0]['id']))->assertOk()->assertJsonPath('data.last.statement_on', '2026-12-01');
        $this->assertSame(1, Reconciliation::count());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidStarts(): iterable
    {
        yield 'bakiye yok' => [['bank_balance' => null], 'bank_balance'];
        yield 'yerel yazım' => [['bank_balance' => '1.250,50'], 'bank_balance'];
        yield 'çok büyük' => [['bank_balance' => '-1000000000'], 'bank_balance'];
        yield 'dizi' => [['bank_balance' => ['1']], 'bank_balance'];
        yield 'ileri tarih' => [['statement_on' => '2026-12-17'], 'statement_on'];
        yield 'bozuk tarih' => [['statement_on' => '2026-02-30'], 'statement_on'];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('invalidStarts')]
    public function test_invalid_start_is_rejected(array $data, string $field): void
    {
        $this->actingAs($this->user)->postJson($this->url(), ['bank_balance' => '1', 'statement_on' => '2026-12-16', ...$data])
            ->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors($field);
        $this->assertSame(0, Reconciliation::count());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidCompletions(): iterable
    {
        yield 'çare yok' => [[], 'action'];
        yield 'bilinmeyen çare' => [['action' => 'delete'], 'action'];
        yield 'fark yok' => [['action' => 'record'], 'difference'];
        yield 'fark boş' => [['action' => 'opening', 'difference' => null], 'difference'];
        yield 'fark bozuk' => [['action' => 'record', 'difference' => '1,5'], 'difference'];
        yield 'anahtar bozuk' => [['action' => 'match', 'pending' => ['x1']], 'pending.0'];
        yield 'bekleyen metin' => [['action' => 'match', 'pending' => 't1'], 'pending'];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('invalidCompletions')]
    public function test_invalid_completion_is_rejected(array $data, string $field): void
    {
        $this->start('900');
        $this->postJson($this->url('/complete'), $data)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertNull(Reconciliation::sole()->completed_at);
    }

    public function test_completion_needs_an_open_one_and_day_cannot_go_back(): void
    {
        $this->actingAs($this->user)->postJson($this->url('/complete'), ['action' => 'match'])->assertUnprocessable()->assertJsonValidationErrors('form');
        $this->start('1000', '2026-12-10');
        $this->start('1000', '2026-12-09')->assertUnprocessable()->assertJsonValidationErrors('statement_on');
    }

    public function test_other_users_and_archived_accounts_look_missing(): void
    {
        $other = User::factory()->create();
        $theirs = Account::factory()->create(['user_id' => $other->id, 'opening_balance' => '1000']);
        $open = Reconciliation::create(['user_id' => $other->id, 'account_id' => $theirs->id, 'statement_on' => '2026-12-16', 'bank_balance_minor' => 90000]);
        $archived = Account::factory()->archived()->create(['user_id' => $this->user->id]);
        $this->actingAs($this->user);
        foreach ([...$this->endpoints($theirs, $open->id), ...$this->endpoints($archived, $open->id)] as [$method, $url, $data]) {
            $this->json($method, $url, $data)->assertNotFound()->assertJsonPath('code', 'not_found');
        }
        // Kendi hesabının adresi üzerinden de başkasının mutabakatı silinemez.
        $this->deleteJson($this->url('s/'.$open->id))->assertNotFound();
        $this->assertSame([90000, null, 0], [$open->refresh()->bank_balance_minor, $open->completed_at, Transaction::count()]);
    }
}
