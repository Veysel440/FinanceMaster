<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Users\DataExporter;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Dosya yazılırken başka bir bağlantı kayıt eklerse dosya yine tutarlıdır; yalıtım düzeyi kalıcı değişmez. */
class DataExportSnapshotTest extends TestCase
{
    use DatabaseTruncation;

    protected function tearDown(): void
    {
        DB::purge('mysql_peer');
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    public function test_a_record_committed_during_the_export_is_left_out_entirely(): void
    {
        $user = User::factory()->create(['currency' => 'TRY']);
        $account = Account::create(['user_id' => $user->id, 'name' => 'Banka', 'type' => 'bank', 'currency' => 'TRY', 'opening_balance' => '1000']);
        $category = Category::create(['user_id' => $user->id, 'name' => 'Market']);
        $row = ['user_id' => $user->id, 'account_id' => $account->id, 'category_id' => $category->id, 'type' => 'expense', 'amount_minor' => 10000, 'currency' => 'TRY', 'date' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()];
        DB::table('transactions')->insert($row);

        config(['database.connections.mysql_peer' => config('database.connections.mysql')]);
        $written = false;
        DB::listen(function (QueryExecuted $query) use (&$written, $row) {
            // Bakiyeler okundu, işlemler henüz okunmadı: tam bu arada bir harcama kaydedilir.
            if (! $written && $query->connectionName !== 'mysql_peer' && str_contains($query->sql, 'from `categories`')) {
                $written = true;
                DB::connection('mysql_peer')->table('transactions')->insert($row);
            }
        });

        $out = fopen('php://memory', 'w+b');
        app(DataExporter::class)->write($user, $out);
        rewind($out);
        $doc = json_decode((string) stream_get_contents($out), true, flags: JSON_THROW_ON_ERROR);

        $this->assertTrue($written);
        $this->assertSame(2, Transaction::count());
        $this->assertCount(1, $doc['transactions']);
        $this->assertSame('900.00', $doc['accounts'][0]['balance']);

        // Sonraki işlemler yine READ COMMITTED: başkasının yeni kaydı görünür.
        DB::transaction(function () use ($row) {
            $this->assertSame(2, Transaction::count());
            DB::connection('mysql_peer')->table('transactions')->insert($row);
            $this->assertSame(3, Transaction::count());
        });
    }
}
