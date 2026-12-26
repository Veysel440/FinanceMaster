<?php

namespace Tests\Feature;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Stock;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/** ADR 0081 göçü: hisse kayıt tabloları kalkar, gerçek kullanıcının kaydı sessizce silinmez. */
class StockRecordsMigrationTest extends TestCase
{
    use DatabaseTruncation;

    private Migration $migration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migration = require database_path('migrations/2027_01_27_090000_drop_stock_records.php');
        $this->migration->down();
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('stock_trades')) {
            DB::table('stock_trades')->delete();
            DB::table('stock_levels')->delete();
            $this->migration->up();
        }
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    /** Hesaptan ödenmiş bir alış ve bir seviye. */
    private function record(User $user): Transfer
    {
        $stock = Stock::firstOrCreate(['live_code' => 'THYAO'], ['code' => 'THYAO']);
        $account = Account::factory()->create(['user_id' => $user->id, 'currency' => 'TRY']);
        $transfer = Transfer::create(['user_id' => $user->id, 'from_account_id' => $account->id, 'to_account_id' => null, 'amount' => Money::of('300.00', Currency::TRY), 'date' => '2026-12-20', 'description' => 'THYAO alışı']);
        DB::table('stock_trades')->insert(['user_id' => $user->id, 'stock_id' => $stock->id, 'side' => 'buy', 'traded_on' => '2026-12-20', 'quantity' => 10_000, 'price' => 3_000_000, 'transfer_id' => $transfer->id]);
        DB::table('stock_levels')->insert(['user_id' => $user->id, 'stock_id' => $stock->id, 'set_on' => '2026-12-20', 'support' => 10_000]);

        return $transfer;
    }

    public function test_records_of_a_real_user_stop_the_migration(): void
    {
        $transfer = $this->record(User::factory()->create());
        try {
            $this->migration->up();
            $this->fail('Kullanıcının kaydı varken göç durmalı.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('stock_trades', $e->getMessage());
        }
        $this->assertSame([1, 1], [DB::table('stock_trades')->count(), DB::table('stock_levels')->count()]);
        $this->assertNotNull($transfer->fresh());
    }

    public function test_demo_records_go_with_their_transfers_and_other_transfers_stay(): void
    {
        $demo = User::factory()->create();
        $demo->forceFill(['is_demo' => true])->save();
        $linked = $this->record($demo);
        [$from, $to] = Account::factory()->count(2)->create(['user_id' => $demo->id, 'currency' => 'TRY'])->all();
        $other = Transfer::create(['user_id' => $demo->id, 'from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => Money::of('50.00', Currency::TRY), 'date' => '2026-12-20', 'description' => null]);

        $this->migration->up();

        foreach (['stock_trades', 'stock_events', 'stock_prices', 'stock_levels'] as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }
        $this->assertSame([null, $other->id], [$linked->fresh(), $other->fresh()?->id]);
        $this->assertSame(['THYAO'], Stock::pluck('code')->all());
    }
}
