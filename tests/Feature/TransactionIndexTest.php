<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\TransactionRule;
use App\Models\User;
use App\Services\Insights\FinancialInsights;
use App\Services\Planning\RecurringDetector;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Sık açılan sayfaların sorguları yalnızca kullanıcının kendi kayıtlarını okumalı. */
class TransactionIndexTest extends TestCase
{
    use DatabaseTruncation; // ANALYZE açık işlemi kapatır: geri alma veriyi silmez.

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        // Son kullanıcının 2.000, diğerlerinin 50 işlemi var: yanlış dizin bütün tabloyu ya da bütün geçmişi okur.
        foreach (User::factory()->count(40)->create(['currency' => 'TRY']) as $i => $user) {
            $account = Account::factory()->create(['user_id' => $user->id, 'currency' => 'TRY']);
            $category = Category::factory()->create(['user_id' => $user->id]);
            $rows = array_map(fn (int $n) => [
                'user_id' => $user->id, 'account_id' => $account->id, 'category_id' => $category->id, 'type' => 'expense',
                'amount_minor' => 1000 + $n, 'currency' => 'TRY', 'date' => now()->subDays($n)->toDateString(), 'description' => 'Alışveriş '.$n,
                'source' => 'manual', 'created_at' => now(), 'updated_at' => now(),
            ], range(1, $i === 39 ? 2000 : 50));
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('transactions')->insert($chunk);
            }
            $this->user = $user;
        }
        DB::statement('ANALYZE TABLE transactions');
    }

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    public function test_latest_records_come_from_the_index_in_order(): void
    {
        $plan = DB::selectOne('EXPLAIN select * from transactions where user_id = ? order by date desc, id desc limit 6', [$this->user->id]);
        $this->assertSame('transactions_user_date_index', $plan->key);
        $this->assertStringNotContainsString('filesort', (string) $plan->Extra);
    }

    public function test_recurring_detection_does_not_read_other_users(): void
    {
        DB::enableQueryLog();
        app(RecurringDetector::class)->detect($this->user->id);
        $query = collect(DB::getQueryLog())->first(fn (array $q) => str_contains($q['query'], 'from `transactions`'));
        $plan = DB::selectOne('EXPLAIN '.$query['query'], $query['bindings']);

        $this->assertStringNotContainsString('recurring_rule_id', (string) $plan->key);
        $this->assertNotNull($plan->key);
    }

    /**
     * Hiç iade yokken dizinin bütün değerleri boştur ve istatistik onları aynı sayar. MySQL dizini
     * bırakıp geri alınan tutar için her işlemde bütün tabloyu okuyordu (10 bin işlemde sayfa 6 sn).
     */
    public function test_refunded_amounts_never_scan_the_table(): void
    {
        $this->withoutVite();
        $rule = TransactionRule::forceCreate(['user_id' => $this->user->id, 'name' => 'Market', 'match_type' => 'contains', 'pattern' => 'Alışveriş 1', 'category_id' => Category::factory()->create(['user_id' => $this->user->id])->id]);
        $this->actingAs($this->user);
        DB::enableQueryLog();
        foreach (['/transactions', '/recurring', '/subscriptions', '/year-review', "/rules/{$rule->id}/uygula"] as $page) {
            $this->get($page)->assertOk();
        }
        $this->postJson('/api/v1/sms/preview', ['messages' => ['Kartinizdan MIGROS isyerinde 1.001,00 TL harcama yapilmistir.']])->assertOk();
        app(FinancialInsights::class)->refresh($this->user);
        DB::disableQueryLog();

        $seen = 0;
        foreach (DB::getQueryLog() as ['query' => $sql, 'bindings' => $bindings]) {
            if (! str_contains($sql, 'reverses_transaction_id')) {
                continue;
            }
            foreach (DB::select('EXPLAIN '.$sql, $bindings) as $row) {
                if ($row->select_type === 'DEPENDENT SUBQUERY') {
                    $seen++;
                    $this->assertSame('transactions_reverses_transaction_id_foreign', $row->key, $sql);
                }
            }
        }
        $this->assertGreaterThanOrEqual(6, $seen);
    }
}
