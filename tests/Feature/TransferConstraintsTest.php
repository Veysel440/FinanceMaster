<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * ADR 0070 göçü: transfer kuralları veritabanındadır ve kirli veride göç durur.
 * Göç şema değiştirir (örtük commit); bu yüzden işlem yerine tablo boşaltma.
 */
class TransferConstraintsTest extends TestCase
{
    use DatabaseTruncation;

    private const RULES = [
        'eksi tutar' => ['transfers_amount_positive', 'transfer.amount', ['amount_minor' => -500]],
        'sıfır tutar' => ['transfers_amount_positive', 'transfer.amount', ['amount_minor' => 0]],
        'aynı hesap' => ['transfers_accounts_differ', 'transfer.accounts', ['to' => 'lira']],
        'iki ucu boş' => ['transfers_has_account', 'transfer.accounts', ['from' => null, 'to' => null]],
        'veren hesabın birimi' => ['transfers_from_account_currency_foreign', 'transfer.account_match', ['from' => 'dolar']],
        'alan hesabın birimi' => ['transfers_to_account_currency_foreign', 'transfer.account_match', ['to' => 'dolar']],
    ];

    /** @var array<string, int> */
    private array $accounts;

    private Migration $migration;

    /** Sonraki göç de hesabın (id, currency) anahtarını kullanır; geri alma ondan başlar. */
    private Migration $later;

    /** Döviz bozdurma göçü alan hesabın kısıtını değiştirir; ilk o geri alınır. */
    private Migration $exchange;

    private bool $constrained = true;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create(['currency' => 'TRY']);
        foreach (['lira' => 'TRY', 'birikim' => 'TRY', 'dolar' => 'USD'] as $name => $currency) {
            $this->accounts[$name] = Account::factory()->create(['user_id' => $user->id, 'currency' => $currency])->id;
        }
        $this->accounts['user'] = $user->id;
        $this->migration = require database_path('migrations/2027_01_20_090000_constrain_transfers.php');
        $this->later = require database_path('migrations/2027_01_21_090000_add_reversals_to_transactions.php');
        $this->exchange = require database_path('migrations/2027_01_23_090000_add_exchange_to_transfers.php');
    }

    protected function tearDown(): void
    {
        // Yarıda kalan test sonrakilere kısıtsız şema bırakmasın.
        DB::table('transfers')->delete();
        if (! $this->constrained) {
            $this->migration->up();
        }
        if (! Schema::hasColumn('transactions', 'reverses_transaction_id')) {
            $this->later->up();
        }
        if (! Schema::hasColumn('transfers', 'to_currency')) {
            $this->exchange->up();
        }
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $change */
    private function transfer(array $change = []): int
    {
        $row = ['from' => 'lira', 'to' => 'birikim', 'amount_minor' => 500, 'currency' => 'TRY', ...$change];

        return DB::table('transfers')->insertGetId([
            'user_id' => $this->accounts['user'], 'from_account_id' => $this->accounts[$row['from']] ?? null, 'to_account_id' => $this->accounts[$row['to']] ?? null,
            'amount_minor' => $row['amount_minor'], 'currency' => $row['currency'], 'date' => '2026-12-15',
            ...(Schema::hasColumn('transfers', 'to_currency') ? ['to_amount_minor' => $row['amount_minor'], 'to_currency' => $row['currency']] : []),
        ]);
    }

    public function test_the_database_rejects_every_broken_transfer(): void
    {
        $this->transfer();
        $this->transfer(['from' => null]);
        $this->transfer(['to' => null]);

        foreach (self::RULES as $case => [$constraint, , $change]) {
            try {
                $this->transfer($change);
                $this->fail("Yazılmamalıydı: {$case}");
            } catch (QueryException $e) {
                $this->assertStringContainsString(str_replace('transfers_to_account_', 'transfers_received_', $constraint), $e->getMessage(), $case);
            }
        }
        $this->assertSame(3, DB::table('transfers')->count());

        // Hesabın para birimi transferi varken değişemez.
        $this->expectException(QueryException::class);
        DB::table('accounts')->where('id', $this->accounts['lira'])->update(['currency' => 'EUR']);
    }

    public function test_dirty_data_stops_the_migration_and_the_check_lists_the_rows(): void
    {
        $this->exchange->down();
        $this->later->down();
        $this->migration->down();
        $this->constrained = false;

        foreach (self::RULES as $case => [$constraint, $rule, $change]) {
            $id = $this->transfer($change);
            $before = DB::table('transfers')->get()->toArray();
            try {
                $this->migration->up();
                $this->constrained = true;
                $this->fail("Göç durmalıydı: {$case}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString("{$constraint}=1", $e->getMessage(), $case);
                $this->assertStringContainsString('finance:ledger:check', $e->getMessage());
            }
            $this->assertEquals($before, DB::table('transfers')->get()->toArray(), $case);

            $this->assertSame(1, Artisan::call('finance:ledger:check', ['--json' => true]));
            $findings = json_decode(Artisan::output(), true)['findings'];
            $this->assertSame([$id], array_column($findings, 'ids', 'rule')[$rule] ?? null, $case);
            DB::table('transfers')->delete();
        }
    }

    public function test_the_migration_is_reversible_and_keeps_the_rows(): void
    {
        $this->transfer();
        $this->transfer(['from' => null]);
        // Bu göçlerin dokunmadığı sütunlar; giren tutarın sütunları geri almada zaten kalkar.
        $read = fn () => DB::table('transfers')->orderBy('id')->get(['id', 'user_id', 'from_account_id', 'to_account_id', 'amount_minor', 'currency', 'date', 'description', 'created_at', 'updated_at'])->toArray();
        $rows = $read();
        $schema = fn () => [(array) DB::selectOne('SHOW CREATE TABLE transfers'), (array) DB::selectOne('SHOW CREATE TABLE accounts')];
        $strip = fn (array $tables) => array_map(fn (array $t) => preg_replace('/ AUTO_INCREMENT=\d+/', '', implode('', $t)), $tables);
        $this->exchange->down();
        $this->later->down();
        $with = $strip($schema());

        $this->migration->down();
        $this->constrained = false;
        $without = $strip($schema());
        $this->assertStringNotContainsString('_positive', $without[0]);
        $this->assertStringNotContainsString('account_currency', $without[0]);
        $this->assertStringNotContainsString('id_currency', $without[1]);
        $this->assertStringContainsString('KEY `transfers_from_account_id_foreign` (`from_account_id`)', $without[0]);

        $this->migration->up();
        $this->constrained = true;
        $this->assertSame($with, $strip($schema()));
        $this->assertEquals($rows, $read());
    }

    public function test_the_exchange_migration_is_reversible_but_never_drops_a_received_amount(): void
    {
        $schema = fn () => preg_replace('/ AUTO_INCREMENT=\d+/', '', implode('', (array) DB::selectOne('SHOW CREATE TABLE transfers')));
        $id = $this->transfer(['to' => 'birikim']);
        $with = $schema();
        $this->exchange->down();
        $this->assertStringNotContainsString('to_amount_minor', $schema());
        $this->assertStringContainsString('transfers_to_account_currency_foreign', $schema());
        $this->exchange->up();
        $this->assertSame($with, $schema());
        $this->assertSame([500, 'TRY'], [(int) DB::table('transfers')->find($id)->to_amount_minor, DB::table('transfers')->find($id)->to_currency]);

        DB::table('transfers')->where('id', $id)->update(['to_account_id' => $this->accounts['dolar'], 'to_amount_minor' => 12, 'to_currency' => 'USD']);
        try {
            $this->exchange->down();
            $this->fail('Geri alma durmalıydı.');
        } catch (RuntimeException) {
            $this->assertSame(12, (int) DB::table('transfers')->find($id)->to_amount_minor);
        }
    }
}
