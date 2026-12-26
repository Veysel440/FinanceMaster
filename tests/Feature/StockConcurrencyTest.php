<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Stock;
use App\Models\StockTrade;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Stocks\StockTrades;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\Support\RacesProcesses;
use Tests\TestCase;

/** Son lotlar aynı anda iki kez satılamaz (ADR 0078): ayrı süreçler, gerçek kilitler. */
class StockConcurrencyTest extends TestCase
{
    use DatabaseTruncation;
    use RacesProcesses;

    private User $user;

    private Account $bank;

    private Stock $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'bank', 'currency' => 'TRY', 'opening_balance' => '0']);
        $this->stock = Stock::create(['code' => 'THYAO', 'live_code' => 'THYAO']);
        app(StockTrades::class)->create($this->user->id, $this->stock, [
            'side' => 'buy', 'traded_on' => '2026-01-05', 'quantity' => 1_000_000, 'price' => 500_000, 'cost_minor' => null, 'fee_minor' => 0, 'note' => null,
        ], null);
        $this->openPeer();
    }

    protected function tearDown(): void
    {
        $this->closePeer();
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function sell(?int $account): array
    {
        return ['stock-sell', ['user' => $this->user->id, 'stock' => $this->stock->id, 'day' => '2026-02-01', 'quantity' => 1_000_000, 'price' => 600_000, 'account' => $account]];
    }

    public function test_two_sales_of_the_last_lots_leave_one(): void
    {
        $results = $this->race("SELECT id FROM users WHERE id = {$this->user->id} FOR UPDATE", [$this->sell($this->bank->id), $this->sell(null)]);

        $oks = array_column($results, 'ok');
        sort($oks);
        $this->assertSame([false, true], $oks);
        $this->assertSame('quantity', array_values(array_filter($results, fn (array $r) => ! $r['ok']))[0]['code']);
        $linked = StockTrade::where('side', 'sell')->sole()->transfer_id !== null;
        $this->assertSame([$linked ? 1 : 0, $linked ? 600_000 : 0], [Transfer::count(), app(AccountService::class)->balanceOf($this->bank->refresh())->minor]);
    }

    /** Kalan hakkı biri kullanırken öteki satamaz. */
    public function test_the_last_rights_are_spent_once(): void
    {
        app(StockTrades::class)->saveEvent($this->user->id, $this->stock, null, [
            'split_on' => '2026-01-20', 'merge_ratio' => null, 'bonus_ratio' => null, 'rights_ratio' => 10_000_000, 'rights_price' => 10_000, 'rights_until' => '2026-02-10',
        ]);
        $spend = function (string $side, int $price): array {
            [$op, $args] = $this->sell($this->bank->id);

            return [$op, ['side' => $side, 'price' => $price] + $args];
        };
        $results = $this->race("SELECT id FROM users WHERE id = {$this->user->id} FOR UPDATE", [$spend('rights_buy', 10_000), $spend('rights_sell', 240_000)]);

        $oks = array_column($results, 'ok');
        sort($oks);
        $this->assertSame([false, true], $oks);
        $this->assertSame([1, 1], [StockTrade::whereIn('side', ['rights_buy', 'rights_sell'])->count(), Transfer::count()]);
    }

    public function test_prices_written_together_do_not_lock_each_other_out(): void
    {
        $other = Stock::create(['code' => 'SISE', 'live_code' => 'SISE']);
        app(StockTrades::class)->create($this->user->id, $other, ['side' => 'buy', 'traded_on' => '2026-01-05', 'quantity' => 10_000, 'price' => 400_000, 'cost_minor' => null, 'fee_minor' => 0, 'note' => null], null);
        $write = fn (array $prices) => ['stock-price', ['user' => $this->user->id, 'day' => '2026-02-01', 'prices' => $prices]];

        $results = $this->race("SELECT id FROM users WHERE id = {$this->user->id} FOR UPDATE", [
            $write([$this->stock->id => 510_000, $other->id => 410_000]), $write([$other->id => 420_000, $this->stock->id => 520_000]),
        ]);

        $this->assertSame([true, true], array_column($results, 'ok'));
        $this->assertContains(DB::table('stock_prices')->orderBy('stock_id')->pluck('price')->all(), [[510_000, 410_000], [520_000, 420_000]]);
    }
}
