<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use App\Services\Planning\RecurringDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Sık açılan sayfaların sorguları yalnızca kullanıcının kendi kayıtlarını okumalı. */
class TransactionIndexTest extends TestCase
{
    use RefreshDatabase;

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
}
