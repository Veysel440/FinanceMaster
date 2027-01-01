<?php

namespace Tests\Feature\Console;

use App\Models\Account;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Yükseltmeden önceki denetim, daha yeni tabloları olmayan eski sürümün şemasında da çalışır (ADR 0070). */
class CheckLedgerOldSchemaTest extends TestCase
{
    use DatabaseTruncation;

    protected function tearDown(): void
    {
        // Sonraki testlere eski şema kalmasın.
        DB::table('transfers')->delete();
        Artisan::call('migrate', ['--force' => true]);
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    private function rollBackTo(string $firstMissing): void
    {
        $later = array_filter(glob(database_path('migrations/*.php')) ?: [], fn (string $f) => basename($f) >= $firstMissing);
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--force' => true, '--step' => count($later)]), Artisan::output());
    }

    /** @return array{int, string} */
    private function check(): array
    {
        return [Artisan::call('finance:ledger:check'), Artisan::output()];
    }

    /** @return array<string, array{string, int, bool}> */
    public static function versions(): array
    {
        return [
            'borçlar gelmeden' => ['2027_01_05', 5, true],
            'bölünmüş işlem ve portföy gelmeden' => ['2027_01_01', 9, false],
        ];
    }

    #[DataProvider('versions')]
    public function test_it_runs_before_newer_tables_exist(string $firstMissing, int $skipped, bool $oneEnded): void
    {
        $user = User::factory()->create(['currency' => 'TRY']);
        [$from, $to] = Account::factory()->count(2)->create(['user_id' => $user->id, 'currency' => 'TRY'])->all();
        $this->rollBackTo($firstMissing);
        $this->assertFalse(Schema::hasTable('personal_debts'));

        [$code, $output] = $this->check();
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString("Tablosu henüz olmayan {$skipped} kural atlandı", $output);

        // Eldeki tabloların kuralları atlanmaz.
        $transfer = ['user_id' => $user->id, 'from_account_id' => $from->id, 'to_account_id' => $to->id, 'currency' => 'TRY', 'amount_minor' => 100, 'date' => '2026-12-10'];
        DB::table('transfers')->insert(['amount_minor' => 0] + $transfer);
        if ($oneEnded) {
            DB::table('transfers')->insert(['to_account_id' => null] + $transfer);
        }
        [$code, $output] = $this->check();
        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('transfer.amount', $output);
        $this->assertSame($oneEnded, str_contains($output, 'transfer.owner '), $output);
    }

    /** Gün tablosu bağ sütunlarından önce de vardı: tablo olsa da kuralı atlanır. */
    public function test_it_runs_before_circle_rounds_are_linked(): void
    {
        $this->rollBackTo('2027_02_07');
        $this->assertTrue(Schema::hasTable('savings_circle_rounds'));
        [$code, $output] = $this->check();
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Tablosu henüz olmayan 2 kural atlandı: circle.links, deposit.links', $output);
    }

    public function test_it_runs_before_term_deposits_are_linked(): void
    {
        $this->rollBackTo('2027_02_09');
        $this->assertTrue(Schema::hasTable('term_deposits'));
        [$code, $output] = $this->check();
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Tablosu henüz olmayan 1 kural atlandı: deposit.links', $output);
    }

    public function test_a_table_lost_after_its_migration_is_not_skipped(): void
    {
        Schema::rename('transaction_splits', 'kayip');
        try {
            $this->expectException(QueryException::class);
            $this->check();
        } finally {
            Schema::rename('kayip', 'transaction_splits');
        }
    }
}
