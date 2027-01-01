<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Stock;
use App\Models\StockDay;
use App\Models\StockWatch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Takip listesi, borsa günleri, hesaplayıcılar ve başlangıç bilgisinin API'si (ADR 0099). */
class StockToolsApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['stocks.enabled' => true]);
        $this->travelTo('2027-01-10 10:00:00');
        CarbonImmutable::setTestNow('2027-01-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        Sanctum::actingAs($this->user);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function stock(string $code = 'THYAO'): Stock
    {
        return Stock::create(['figi' => str_pad($code, 12, '0'), 'code' => $code, 'live_code' => $code, 'name' => 'SIRKET '.$code]);
    }

    public function test_a_stock_is_watched_noted_and_unwatched(): void
    {
        $this->stock();
        $this->stock('SISE');
        $this->putJson('/api/v1/stocks/watches', ['code' => 'thyao'])->assertOk()->assertJsonPath('message', 'THYAO takip listene eklendi.');
        $this->putJson('/api/v1/stocks/watches', ['code' => 'THYAO', 'note' => 'Bilançoyu bekle'])->assertOk()->assertJsonPath('data.note', 'Bilançoyu bekle');
        // Not gönderilmezse eldeki kalır.
        $this->putJson('/api/v1/stocks/watches', ['code' => 'THYAO'])->assertOk()->assertJsonPath('data.note', 'Bilançoyu bekle');
        $this->putJson('/api/v1/stocks/watches', ['code' => 'SISE'])->assertOk();
        $this->putJson('/api/v1/stocks/watches', ['code' => 'YOKKI'])->assertNotFound();
        $this->putJson('/api/v1/stocks/watches', ['code' => 'THYAO', 'note' => str_repeat('a', 201)])->assertUnprocessable()->assertJsonValidationErrors('note');

        $id = StockWatch::where('note', 'Bilançoyu bekle')->value('id');
        $this->getJson('/api/v1/stocks/watches')->assertOk()->assertJsonPath('data.*.code', ['SISE', 'THYAO'])
            ->assertJsonPath('data.1', ['id' => $id, 'code' => 'THYAO', 'name' => 'SIRKET THYAO', 'live_code' => 'THYAO', 'note' => 'Bilançoyu bekle']);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/stocks/watches')->assertOk()->assertJsonPath('data', []);
        $this->deleteJson("/api/v1/stocks/watches/{$id}")->assertNotFound();
        Sanctum::actingAs($this->user);
        $this->deleteJson("/api/v1/stocks/watches/{$id}")->assertOk()->assertJsonPath('message', 'THYAO takip listenden çıkarıldı.');
        $this->assertDatabaseCount('stock_watches', 1);
    }

    public function test_the_watchlist_has_a_limit(): void
    {
        foreach (range(1, StockWatch::MAX_PER_USER) as $i) {
            StockWatch::create(['user_id' => $this->user->id, 'stock_id' => $this->stock('A'.str_pad((string) $i, 4, '0', STR_PAD_LEFT))->id]);
        }
        $this->stock();
        $this->putJson('/api/v1/stocks/watches', ['code' => 'THYAO'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->putJson('/api/v1/stocks/watches', ['code' => 'A0001', 'note' => 'sürer'])->assertOk();
    }

    public function test_days_are_listed_added_once_and_deleted_by_their_owner(): void
    {
        $body = ['kind' => 'stock_ipo', 'name' => 'Yeni AŞ', 'on_date' => '2027-01-20'];
        $this->postJson('/api/v1/stocks/days', $body, ['Idempotency-Key' => 'gun-ekleme-1'])->assertCreated();
        $this->postJson('/api/v1/stocks/days', $body, ['Idempotency-Key' => 'gun-ekleme-1'])->assertCreated();
        $id = StockDay::sole()->id;
        $this->getJson('/api/v1/stocks/days')->assertOk()->assertJsonPath('data', [['id' => $id, ...$body]]);
        $this->postJson('/api/v1/stocks/days', [...$body, 'on_date' => '2027-01-09'])->assertUnprocessable()->assertJsonValidationErrors('on_date');
        $this->postJson('/api/v1/stocks/days', [...$body, 'kind' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('kind');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/stocks/days')->assertOk()->assertJsonPath('data', []);
        $this->deleteJson("/api/v1/stocks/days/{$id}")->assertNotFound();
        Sanctum::actingAs($this->user);
        $this->deleteJson("/api/v1/stocks/days/{$id}")->assertOk();
        $this->assertDatabaseCount('stock_days', 0);
    }

    public function test_calculators_return_exact_text_and_save_nothing(): void
    {
        $calc = fn (array $body) => $this->postJson('/api/v1/stocks/calc', $body);

        $leverage = $calc(['kind' => 'kaldirac', 'own' => '50000', 'credit' => '50000', 'margin' => '35'])->assertOk()->assertJsonPath('data.risk', null)->json('data.leverage');
        $this->assertSame(['100000.00', '2', '50.0', ['value' => '76923.08', 'drop_percent' => '23.1'], false], [$leverage['total'], $leverage['times'], $leverage['wipeout_percent'], $leverage['call'], $leverage['debt']]);
        $this->assertSame(['change' => '-30.0', 'left' => '20000.00', 'percent' => '-60.0'], $leverage['rows'][0]);
        $calc(['kind' => 'kaldirac', 'own' => '10000', 'credit' => '90000'])->assertOk()->assertJsonPath('data.leverage.call', null)->assertJsonPath('data.leverage.debt', true)->assertJsonPath('data.leverage.rows.0.left', '-20000.00');

        $calc(['kind' => 'zarar-durdur', 'entry' => '38', 'stop' => '33', 'goal' => '48', 'quantity' => '100'])->assertOk()
            ->assertJsonPath('data.risk', ['cost' => '3800.00', 'loss' => '500.00', 'loss_percent' => '-13.2', 'gain' => '1000.00', 'gain_percent' => '26.3', 'reward' => '2']);
        $calc(['kind' => 'zarar-durdur', 'entry' => '38', 'stop' => '33', 'quantity' => '100'])->assertOk()->assertJsonPath('data.risk.gain', null)->assertJsonPath('data.risk.reward', null);
        $calc(['kind' => 'oranlar', 'price' => '40', 'earnings' => '5', 'dividend' => '2'])->assertOk()->assertJsonPath('data.ratios', ['pe' => '8', 'pb' => null, 'dividend_yield' => '5.0']);
        $calc(['kind' => 'bedelli-bedelsiz', 'lots' => '100', 'last' => '30', 'bonus' => '100', 'rights' => '50', 'rights_price' => '15'])->assertOk()
            ->assertJsonPath('data.split', ['price' => '15.00', 'lots' => '250', 'bonus_lots' => '100', 'rights_lots' => '50', 'cost' => '750.00', 'before' => '3000.00', 'after' => '3750.00', 'skipped_loss' => '0.00']);

        // API yerel yazımı çevirmez: "1.234" bir tam 234'tür, virgül kabul edilmez.
        $calc(['kind' => 'oranlar', 'price' => '1.234', 'earnings' => '1'])->assertOk()->assertJsonPath('data.ratios.pe', '1.23');
        $calc(['kind' => 'oranlar', 'price' => '40,5', 'earnings' => '1'])->assertUnprocessable()->assertJsonValidationErrors('price');
        $calc(['kind' => 'zarar-durdur', 'entry' => '38', 'stop' => '40', 'quantity' => '1'])->assertUnprocessable()->assertJsonValidationErrors('stop');
        $calc(['kind' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $calc([])->assertUnprocessable()->assertJsonValidationErrors('kind');
    }

    public function test_start_and_dividend_limits(): void
    {
        $this->getJson('/api/v1/stocks/start')->assertOk()->assertJsonPath('data.cards', null)->assertJsonPath('data.cash', null)->assertJsonPath('data.fund.chosen', false)->assertJsonPath('data.days', 30);
        Account::create(['user_id' => $this->user->id, 'name' => 'Banka', 'type' => 'bank', 'currency' => 'TRY', 'opening_balance' => '1250.50']);
        $this->getJson('/api/v1/stocks/start')->assertOk()->assertJsonPath('data.cash', ['now' => '1250.50', 'payments' => '0.00', 'income' => '0.00']);

        $this->getJson('/api/v1/stocks/dividend-limits')->assertOk()->assertJsonPath('data', [
            ['year' => 2026, 'limit' => '400000.00', 'gross' => '800000.00'], ['year' => 2027, 'limit' => '500000.00', 'gross' => '1000000.00'],
        ]);
    }

    public function test_everything_is_closed_with_the_section(): void
    {
        config(['stocks.enabled' => false]);
        foreach (['watches', 'days', 'start', 'dividend-limits'] as $path) {
            $this->getJson('/api/v1/stocks/'.$path)->assertNotFound();
        }
        $this->putJson('/api/v1/stocks/watches', ['code' => 'THYAO'])->assertNotFound();
        $this->deleteJson('/api/v1/stocks/watches/1')->assertNotFound();
        $this->postJson('/api/v1/stocks/days', [])->assertNotFound();
        $this->deleteJson('/api/v1/stocks/days/1')->assertNotFound();
        $this->postJson('/api/v1/stocks/calc', [])->assertNotFound();
    }
}
