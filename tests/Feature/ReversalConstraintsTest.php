<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\SmsReceipt;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\RacesProcesses;
use Tests\TestCase;

/**
 * ADR 0071 göçü ve yarışları: işaret ve para birimi kuralları veritabanındadır,
 * kirli veride göç durur, aynı anda gelen iki iptalden biri geçer.
 */
class ReversalConstraintsTest extends TestCase
{
    use DatabaseTruncation;
    use RacesProcesses;

    private User $user;

    private Account $bank;

    private Account $dollar;

    private Category $category;

    private Migration $migration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'card_last_four' => '1234']);
        $this->dollar = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id]);
        $this->migration = require database_path('migrations/2027_01_21_090000_add_reversals_to_transactions.php');
        $this->openPeer();
    }

    protected function tearDown(): void
    {
        $this->closePeer();
        // Yarıda kalan test sonrakilere eski şemayı bırakmasın.
        if (! Schema::hasColumn('transactions', 'reverses_transaction_id')) {
            DB::table('transactions')->delete();
            $this->migration->up();
        }
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $change */
    private function insert(array $change = []): int
    {
        return DB::table('transactions')->insertGetId([
            'user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->category->id,
            'type' => 'expense', 'amount_minor' => 500, 'currency' => 'TRY', 'date' => '2026-12-15', ...$change,
        ]);
    }

    private function split(int $transaction, int $minor): int
    {
        return DB::table('transaction_splits')->insertGetId(['user_id' => $this->user->id, 'transaction_id' => $transaction, 'category_id' => Category::factory()->create(['user_id' => $this->user->id])->id, 'amount_minor' => $minor]);
    }

    public function test_the_database_rejects_broken_rows(): void
    {
        $id = $this->insert();
        $reversal = $this->insert(['amount_minor' => -200, 'reverses_transaction_id' => $id]);
        $this->split($id, 100);

        foreach ([
            'eksi gider' => ['transactions_amount_sign', fn () => $this->insert(['amount_minor' => -1])],
            'sıfır' => ['transactions_amount_sign', fn () => $this->insert(['amount_minor' => 0])],
            'artı ters kayıt' => ['transactions_amount_sign', fn () => $this->insert(['reverses_transaction_id' => $id])],
            'gelir ters kaydı' => ['transactions_amount_sign', fn () => $this->insert(['type' => 'income', 'amount_minor' => -1, 'reverses_transaction_id' => $id])],
            'olmayan işlemin ters kaydı' => ['transactions_reverses_transaction_id_foreign', fn () => $this->insert(['amount_minor' => -1, 'reverses_transaction_id' => $id + 999])],
            'hesabın para birimi' => ['transactions_account_currency_foreign', fn () => $this->insert(['currency' => 'USD'])],
            'sıfır pay' => ['transaction_splits_amount_not_zero', fn () => $this->split($id, 0)],
            'ters kaydı olan işlemi silmek' => ['transactions_reverses_transaction_id_foreign', fn () => DB::table('transactions')->where('id', $id)->delete()],
        ] as $case => [$constraint, $write]) {
            try {
                $write();
                $this->fail("Yazılmamalıydı: {$case}");
            } catch (QueryException $e) {
                $this->assertStringContainsString($constraint, $e->getMessage(), $case);
            }
        }
        $this->assertSame([$id, $reversal], DB::table('transactions')->orderBy('id')->pluck('id')->all());
    }

    public function test_dirty_data_stops_the_migration_and_the_check_lists_the_rows(): void
    {
        $this->migration->down();

        foreach ([
            ['transactions_amount_sign', 'transaction.amount', fn () => $this->insert(['amount_minor' => -1])],
            ['transactions_account_currency_foreign', 'transaction.account_match', fn () => $this->insert(['account_id' => $this->dollar->id])],
            ['transaction_splits_amount_not_zero', 'split.amount', fn () => tap($this->insert(), fn (int $id) => $this->split($id, 0))],
        ] as [$constraint, $rule, $write]) {
            $id = $write();
            $before = DB::table('transactions')->get()->toArray();
            try {
                $this->migration->up();
                $this->fail("Göç durmalıydı: {$constraint}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString("{$constraint}=1", $e->getMessage());
            }
            $this->assertFalse(Schema::hasColumn('transactions', 'reverses_transaction_id'));
            $this->assertEquals($before, DB::table('transactions')->get()->toArray());

            // Göç durduğunda sütun yoktur; komut yine çalışır.
            $this->assertSame(1, Artisan::call('finance:ledger:check', ['--json' => true]));
            $this->assertSame([$rule => [$id]], array_column(json_decode(Artisan::output(), true)['findings'], 'ids', 'rule'));
            DB::table('transactions')->delete();
        }
    }

    public function test_the_migration_is_reversible_until_a_reversal_exists(): void
    {
        $id = $this->insert();
        $this->split($id, 100);
        $schema = fn () => array_map(fn (string $t) => preg_replace('/ AUTO_INCREMENT=\d+/', '', implode('', (array) DB::selectOne("SHOW CREATE TABLE {$t}"))), ['transactions', 'transaction_splits', 'accounts']);
        $with = $schema();
        $rows = DB::table('transactions')->get()->toArray();

        $this->migration->down();
        $without = implode('', $schema());
        foreach (['reverses_transaction_id', 'amount_sign', 'account_currency', 'amount_not_zero'] as $trace) {
            $this->assertStringNotContainsString($trace, $without);
        }
        $this->migration->up();
        $this->assertSame($with, $schema());
        $this->assertEquals($rows, DB::table('transactions')->get()->toArray());

        $this->insert(['amount_minor' => -500, 'reverses_transaction_id' => $id]);
        try {
            $this->migration->down();
            $this->fail('Ters kayıt varken geri alınmamalıydı.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('1 ters kayıt', $e->getMessage());
        }
        $this->assertSame($with, $schema());
    }

    public function test_two_concurrent_reversals_cannot_exceed_the_purchase(): void
    {
        $id = $this->insert();

        $results = $this->race("SELECT id FROM transactions WHERE id = {$id} FOR UPDATE", array_fill(0, 2, ['reverse-transaction', ['transaction' => $id, 'minor' => 300, 'day' => '2026-12-16']]));

        $this->assertEqualsCanonicalizing([true, false], array_column($results, 'ok'));
        $this->assertContains('reversal_exceeds_amount', array_column($results, 'code'));
        $this->assertSame(200, (int) DB::table('transactions')->sum('amount_minor'));
    }

    public function test_two_concurrent_cancellation_messages_write_one_reversal(): void
    {
        $id = $this->insert(['amount_minor' => 123456, 'description' => 'MIGROS KADIKOY']);
        $text = 'tarihli MIGROS KADIKOY isyerindeki 1.234,56 TL tutarli harcamaniz iptal edilmistir. Kart ****1234';
        $op = fn (string $message) => ['sms', ['user' => $this->user->id, 'now' => '2026-12-16 09:00:00', 'items' => [[
            'message' => $message, 'action' => 'reverse', 'account_id' => $this->bank->id, 'category_id' => null, 'date' => '2026-12-16',
        ]]]];

        // Aynı SMS iki cihazdan ve aynı iptalin iki ayrı metni.
        $results = $this->race("SELECT id FROM users WHERE id = {$this->user->id} FOR UPDATE", [$op("16.12.2026 {$text}"), $op("16.12.2026 {$text}"), $op("Sayin musteri, 16.12.2026 {$text}")]);

        $this->assertCount(1, array_filter(array_column($results, 'ok')), json_encode($results));
        $this->assertSame([123456, -123456], Transaction::orderBy('id')->get()->map(fn (Transaction $t) => $t->amount->minor)->all());
        $this->assertSame(1, SmsReceipt::count());
    }
}
