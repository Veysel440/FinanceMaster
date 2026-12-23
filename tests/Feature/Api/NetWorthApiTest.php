<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\NetWorthItem;
use App\Models\User;
use App\Services\NetWorth\NetWorthItems;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Net varlık uçları (ADR 0036): toplam, geçmiş, kur bayrakları ve elle izlenen kalemler. */
class NetWorthApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/net-worth';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
    }

    private function item(?User $user = null, string $kind = 'vehicle', string $day = '2026-10-01', int $minor = 5000000, string $currency = 'TRY', string $name = 'Araba'): NetWorthItem
    {
        return app(NetWorthItems::class)->create(($user ?? $this->user)->id, ['name' => $name, 'kind' => $kind, 'currency' => $currency], $day, $minor);
    }

    /** @return array<string, mixed> */
    private function payload(array $extra = []): array
    {
        return ['name' => 'Ev', 'kind' => 'home', 'currency' => 'TRY', 'amount' => '4250000.50', 'valued_on' => '2026-12-01', ...$extra];
    }

    /** @return list<array{string, string, array<string, mixed>}> Kaleme bağlı bütün uçlar. */
    private function itemEndpoints(NetWorthItem $item): array
    {
        $url = self::URL."/items/{$item->id}";

        return [
            ['GET', $url, []],
            ['PUT', $url, ['name' => 'Ele geçti', 'closed_on' => null]],
            ['PUT', $url.'/values', ['amount' => '1', 'valued_on' => '2026-12-01']],
            ['DELETE', $url.'/values/'.$item->values()->value('id'), []],
            ['DELETE', $url, []],
        ];
    }

    public function test_guest_gets_401(): void
    {
        foreach ([['GET', self::URL, []], ['GET', self::URL.'/items', []], ['POST', self::URL.'/items', $this->payload()], ...$this->itemEndpoints($this->item())] as [$method, $url, $data]) {
            $this->json($method, $url, $data)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
        }
        $this->assertSame(1, NetWorthItem::count());
    }

    public function test_total_history_and_reasons(): void
    {
        Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'opening_balance' => '1000', 'created_at' => '2026-10-05 10:00:00']);
        $car = $this->item();
        $this->item(kind: 'loan', minor: 2000000, name: 'Kredi');
        app(NetWorthItems::class)->setValue($car, '2026-12-10', 5500000);

        $r = $this->actingAs($this->user)->getJson(self::URL.'?months=6')->assertOk()->assertJsonPath('meta.months', 6)->json('data');
        $this->assertSame(
            ['TRY', '56000.00', '20000.00', '36000.00', true, false, []],
            [$r['currency'], $r['assets'], $r['debts'], $r['net'], $r['exact'], $r['stale'], $r['missing_currencies']],
        );
        $this->assertSame(['2026-10-31', '2026-11-30', '2026-12-16'], array_column($r['points'], 'date'));
        $this->assertSame(['31000.00', '31000.00', '36000.00'], array_column($r['points'], 'net'));
        $this->assertNull($r['points'][0]['change']);
        $this->assertSame(
            ['savings' => '0.00', 'installments' => '0.00', 'valuation' => '5000.00', 'market' => '0.00', 'fx' => '0.00', 'scope' => '0.00'],
            $r['points'][2]['change'],
        );
        $this->assertSame([
            ['account', 'Banka', 'bank', false, '1000.00', '1000.00', null],
            ['item', 'Araba', 'vehicle', false, '55000.00', '55000.00', '2026-12-10'],
            ['item', 'Kredi', 'loan', true, '-20000.00', '-20000.00', '2026-10-01'],
        ], array_map(fn (array $p) => [$p['source'], $p['name'], $p['type'], $p['is_debt'], $p['amount'], $p['value'], $p['valued_on']], $r['positions']));
        $this->assertSame($car->id, $r['positions'][1]['ref_id']);
    }

    public function test_user_without_records_gets_zeroes(): void
    {
        $this->actingAs($this->user)->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.net', '0.00')->assertJsonPath('data.positions', [])->assertJsonCount(1, 'data.points')->assertJsonPath('meta.months', 12);
    }

    public function test_foreign_currency_is_converted_and_unknown_rate_is_reported(): void
    {
        $this->item(kind: 'investment', minor: 100000, currency: 'USD', name: 'Fon');
        $this->item(kind: 'investment', minor: 70000, currency: 'EUR', name: 'Euro fonu');
        DB::table('market_rate_days')->insert([['symbol' => 'usd', 'day' => '2026-10-30', 'buy' => 400000], ['symbol' => 'usd', 'day' => '2026-12-15', 'buy' => 500000]]);

        $r = $this->actingAs($this->user)->getJson(self::URL)->assertOk()->json('data');
        // Euronun kuru yok: 700 EUR toplama girmez ve bu söylenir.
        $this->assertSame(['50000.00', '50000.00', ['EUR'], true], [$r['net'], $r['assets'], $r['missing_currencies'], $r['stale']]);
        $this->assertSame([['1000.00', 'USD', '50000.00'], ['700.00', 'EUR', null]], array_map(fn (array $p) => [$p['amount'], $p['currency'], $p['value']], $r['positions']));
        $this->assertSame('10000.00', $r['points'][count($r['points']) - 1]['change']['fx']);
        // Kasım sonunun kuru 12 günden eski.
        $this->assertFalse($r['exact']);
    }

    public function test_fresh_rate_is_not_stale(): void
    {
        $this->item(kind: 'investment', minor: 100000, currency: 'USD');
        DB::table('market_rate_days')->insert(['symbol' => 'usd', 'day' => '2026-12-16', 'buy' => 500000]);
        DB::table('market_rates')->insert(['symbol' => 'usd', 'buy' => 500000, 'sell' => 500100, 'change' => 0, 'source' => 'truncgil', 'quoted_at' => now()->utc(), 'fetched_at' => now()->utc()]);
        $this->actingAs($this->user)->getJson(self::URL)->assertJsonPath('data.stale', false);

        $this->travel(20)->minutes();
        $this->getJson(self::URL)->assertJsonPath('data.stale', true);
    }

    public function test_months_are_limited(): void
    {
        $this->item(day: '2020-01-01');
        $this->actingAs($this->user)->getJson(self::URL.'?months=24')->assertOk()->assertJsonCount(25, 'data.points');
        foreach (['0', '25', 'x'] as $bad) {
            $this->getJson(self::URL."?months={$bad}")->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors('months');
        }
        $this->getJson(self::URL.'?months[]=1')->assertUnprocessable();
    }

    public function test_item_is_created_and_listed_with_its_own_currency(): void
    {
        $this->actingAs($this->user)->postJson(self::URL.'/items', $this->payload(['currency' => 'USD', 'user_id' => 999]))->assertCreated()
            ->assertJsonPath('data.amount', '4250000.50')->assertJsonPath('data.currency', 'USD')->assertJsonPath('data.valued_on', '2026-12-01')
            ->assertJsonPath('data.is_debt', false)->assertJsonPath('data.closed_on', null)->assertJsonPath('data.values.0.amount', '4250000.50');
        $item = NetWorthItem::sole();
        $this->assertSame([$this->user->id, 425000050], [$item->user_id, $item->latestValue->amount_minor]);
        $this->assertSame(['net_worth_item.created', 'net_worth_value.created'], AuditLog::where('user_id', $this->user->id)->orderBy('id')->pluck('action')->all());

        $this->item(User::factory()->create(), name: 'Başkasının');
        $this->getJson(self::URL.'/items')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ev')->assertJsonMissingPath('data.0.values');
    }

    public function test_repeated_create_with_the_same_key_adds_one_item(): void
    {
        $send = fn () => $this->actingAs($this->user)->withHeader('Idempotency-Key', 'nv-1')->postJson(self::URL.'/items', $this->payload())->assertCreated();
        $first = $send();
        $second = $send()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame([1, 1], [NetWorthItem::count(), DB::table('net_worth_values')->count()]);
    }

    public function test_every_amount_that_passes_validation_can_be_read(): void
    {
        foreach (['+5' => '5.00', '.5' => '0.50', '5.' => '5.00'] as $sent => $stored) {
            $this->actingAs($this->user)->postJson(self::URL.'/items', $this->payload(['amount' => $sent]))->assertCreated()->assertJsonPath('data.amount', $stored);
        }
        $this->postJson(self::URL.'/items', $this->payload(['amount' => 150.5]))->assertCreated()->assertJsonPath('data.amount', '150.50');
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalid(): iterable
    {
        yield 'ad boş' => [['name' => ''], 'name'];
        yield 'ad uzun' => [['name' => str_repeat('a', 81)], 'name'];
        yield 'tür' => [['kind' => 'gemi'], 'kind'];
        yield 'birim' => [['currency' => 'GBP'], 'currency'];
        yield 'eksi tutar' => [['amount' => '-5'], 'amount'];
        yield 'yerel yazım' => [['amount' => '1.234,56'], 'amount'];
        yield 'üç ondalık' => [['amount' => '1.234'], 'amount'];
        yield 'çok büyük' => [['amount' => '1000000000'], 'amount'];
        yield 'tutar dizi' => [['amount' => ['1']], 'amount'];
        yield 'ileri tarih' => [['valued_on' => '2026-12-17'], 'valued_on'];
        yield 'yerel tarih' => [['valued_on' => '01.12.2026'], 'valued_on'];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('invalid')]
    public function test_invalid_input_is_rejected(array $data, string $field): void
    {
        $this->actingAs($this->user)->postJson(self::URL.'/items', $this->payload($data))
            ->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors($field);
        $this->assertSame(0, NetWorthItem::count());
    }

    public function test_value_is_replaced_on_the_same_day_and_last_one_is_kept(): void
    {
        $item = $this->item(kind: 'loan');
        $url = self::URL."/items/{$item->id}/values";
        $this->actingAs($this->user)->putJson($url, ['amount' => '400', 'valued_on' => '2026-12-10'])->assertOk()->assertJsonPath('data.amount', '400.00');
        $this->putJson($url, ['amount' => '0', 'valued_on' => '2026-12-10'])->assertOk()->assertJsonPath('data.amount', '0.00')
            ->assertJsonPath('data.values', [
                ['id' => $item->values()->orderBy('valued_on')->value('id'), 'valued_on' => '2026-10-01', 'amount' => '50000.00'],
                ['id' => $item->values()->max('id'), 'valued_on' => '2026-12-10', 'amount' => '0.00'],
            ]);
        $this->putJson($url, ['amount' => '1', 'valued_on' => '2026-12-17'])->assertJsonValidationErrors('valued_on');

        [$first, $second] = $item->values()->pluck('id')->all();
        $this->deleteJson("{$url}/{$second}")->assertOk()->assertJsonPath('data.amount', '50000.00');
        $this->deleteJson("{$url}/{$second}")->assertNotFound();
        $this->deleteJson("{$url}/{$first}")->assertUnprocessable()->assertJsonValidationErrors('form');
        $this->assertSame(1, $item->values()->count());
    }

    public function test_item_is_closed_reopened_and_deleted(): void
    {
        $item = $this->item();
        $url = self::URL."/items/{$item->id}";
        $this->actingAs($this->user)->putJson($url, ['name' => 'Eski araba', 'closed_on' => '2026-12-05'])->assertOk()
            ->assertJsonPath('data.name', 'Eski araba')->assertJsonPath('data.closed_on', '2026-12-05');
        $this->getJson(self::URL)->assertJsonPath('data.net', '0.00');
        $this->getJson(self::URL.'/items')->assertJsonPath('data.0.closed_on', '2026-12-05');

        // Unutulan alan kapanmış kalemi sessizce açmaz.
        $this->putJson($url, ['name' => 'Eski araba'])->assertUnprocessable()->assertJsonValidationErrors('closed_on');
        $this->putJson($url, ['name' => 'Eski araba', 'closed_on' => null])->assertOk()->assertJsonPath('data.closed_on', null);
        $this->putJson($url, ['name' => 'X', 'closed_on' => '2027-01-01'])->assertJsonValidationErrors('closed_on');

        $this->deleteJson($url)->assertOk();
        $this->getJson($url)->assertNotFound();
        $this->assertSame([0, 0], [NetWorthItem::count(), DB::table('net_worth_values')->count()]);
    }

    public function test_item_limit_is_enforced(): void
    {
        DB::table('net_worth_items')->insert(array_fill(0, NetWorthItem::MAX_PER_USER, ['user_id' => $this->user->id, 'name' => 'x', 'kind' => 'home', 'currency' => 'TRY']));
        $this->actingAs($this->user)->postJson(self::URL.'/items', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertSame(NetWorthItem::MAX_PER_USER, NetWorthItem::count());
    }

    public function test_other_users_items_look_missing(): void
    {
        $theirs = $this->item(User::factory()->create());
        $mine = $this->item(name: 'Benimki');
        $this->actingAs($this->user);
        foreach ($this->itemEndpoints($theirs) as [$method, $url, $data]) {
            $this->json($method, $url, $data)->assertNotFound()->assertJsonPath('code', 'not_found');
        }
        // Kendi kaleminin adresi üzerinden de başkasının değerine ulaşılamaz.
        $this->deleteJson(self::URL."/items/{$mine->id}/values/".$theirs->values()->value('id'))->assertNotFound();
        $this->assertSame(['Araba', 1], [$theirs->fresh()->name, $theirs->values()->count()]);
        $this->getJson(self::URL)->assertJsonPath('data.net', '50000.00');
    }
}
