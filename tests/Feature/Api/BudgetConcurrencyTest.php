<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetService;
use App\Support\BusinessDate;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Bütçe eşiği yarışı (ADR 0005), iki gerçek bağlantıyla ve deterministik:
 * istek A anlık görüntüsünü aldıktan sonra istek B bir gider commit eder.
 * A eşik kararını verirken B'nin giderini görmeli; REPEATABLE READ'de
 * görmez ve %100 eşiği hiç kaydedilmez.
 *
 * Veri commit edilmeli (öbür bağlantı görsün), bu yüzden işlem yerine
 * tablo boşaltma kullanılır: test öncesinde ve sonrasında.
 */
class BudgetConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    private const PEER = 'mysql_peer';

    protected function tearDown(): void
    {
        DB::purge(self::PEER);
        // Trait yalnızca testten önce boşaltır; commit edilen satırlar
        // sonraki (işlemle geri alınan) testlere sızmasın diye sonra da.
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    public function test_threshold_decision_sees_expense_committed_by_a_concurrent_request(): void
    {
        $today = BusinessDate::today();
        $user = User::factory()->create(['currency' => 'TRY']);
        $category = Category::factory()->create(['user_id' => $user->id]);
        $account = Account::factory()->create(['user_id' => $user->id]);
        $budget = Budget::factory()->create([
            'user_id' => $user->id, 'category_id' => $category->id,
            'amount' => '1000', 'month' => $today->startOfMonth()->toDateString(),
        ]);
        config(['database.connections.'.self::PEER => config('database.connections.mysql')]);
        $peer = DB::connection(self::PEER);

        DB::beginTransaction();
        try {
            // A: ilk tutarlı okuma. REPEATABLE READ'de anlık görüntü burada sabitlenir.
            Transaction::where('user_id', $user->id)->count();

            // B: başka bir istek 600 TL'lik gideri yazıp commit eder.
            $peer->table('transactions')->insert([
                'user_id' => $user->id, 'account_id' => $account->id, 'category_id' => $category->id,
                'type' => 'expense', 'amount_minor' => 60000, 'currency' => 'TRY', 'source' => 'manual',
                'date' => $today->toDateString(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            // A: kendi 500 TL'lik giderini yazar; toplam 1.100 TL, %110.
            $mine = Transaction::create([
                'user_id' => $user->id, 'account_id' => $account->id, 'category_id' => $category->id,
                'type' => 'expense', 'amount' => '500', 'date' => $today->toDateString(),
            ]);
            app(BudgetService::class)->recordCrossedThresholds($mine);
            DB::commit();
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertSame(
            [100],
            BudgetAlert::where('budget_id', $budget->id)->where('status', BudgetAlert::PENDING)->pluck('threshold')->all(),
            'Eşzamanlı gider görülmeli ve %100 uyarısı kaydedilmeli.',
        );
    }
}
