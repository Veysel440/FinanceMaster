<?php

namespace Tests\Feature;

use App\Domain\Market\MarketSymbol;
use App\Models\Account;
use App\Models\PortfolioTrade;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Portfolio\PortfolioTrades;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\RacesProcesses;
use Tests\TestCase;

/** Aynı altın aynı anda iki kez satılamaz (ADR 0040): ayrı süreçler, gerçek kilitler. */
class PortfolioConcurrencyTest extends TestCase
{
    use DatabaseTruncation;
    use RacesProcesses;

    private User $user;

    private Account $bank;

    private PortfolioTrade $buy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'bank', 'currency' => 'TRY', 'opening_balance' => '0']);
        $this->buy = app(PortfolioTrades::class)->create($this->user->id, [
            'symbol' => MarketSymbol::Gold, 'side' => 'buy', 'traded_on' => '2026-01-05',
            'quantity' => 100000, 'price' => 50000000, 'fee_minor' => 0, 'note' => null,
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
        return ['portfolio-sell', ['user' => $this->user->id, 'day' => '2026-02-01', 'quantity' => 100000, 'price' => 60000000, 'account' => $account]];
    }

    public function test_two_sales_of_the_same_gold_leave_one(): void
    {
        $results = $this->race("SELECT id FROM users WHERE id = {$this->user->id} FOR UPDATE", [$this->sell($this->bank->id), $this->sell(null)]);

        $oks = array_column($results, 'ok');
        sort($oks);
        $this->assertSame([false, true], $oks);
        $this->assertSame('quantity', array_values(array_filter($results, fn (array $r) => ! $r['ok']))[0]['code']);
        $linked = PortfolioTrade::where('side', 'sell')->sole()->transfer_id !== null;
        $this->assertSame([$linked ? 1 : 0, $linked ? 6000000 : 0], [Transfer::count(), app(AccountService::class)->balanceOf($this->bank->refresh())->minor]);
    }

    public function test_purchase_is_not_deleted_under_a_sale(): void
    {
        $results = $this->race("SELECT id FROM users WHERE id = {$this->user->id} FOR UPDATE", [$this->sell(null), ['portfolio-delete', ['trade' => $this->buy->id]]]);

        $this->assertCount(1, array_filter(array_column($results, 'ok')));
        $this->assertContains(PortfolioTrade::orderBy('id')->pluck('side')->all(), [['buy', 'sell'], []]);
    }
}
