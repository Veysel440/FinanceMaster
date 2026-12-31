<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Bütçe listesi: durumlar tek toplam sorgusuyla ve tek tek hesaplamayla aynı sonuçla gelir. */
class BudgetListTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['currency' => 'TRY']);
    }

    private function budget(Category $category, string $month, string $amount = '1000', string $currency = 'TRY'): Budget
    {
        return Budget::factory()->create([
            'user_id' => $this->user->id, 'category_id' => $category->id,
            'amount' => $amount, 'month' => $month.'-01', 'currency' => $currency,
        ]);
    }

    private function spend(Category $category, string $date, string $amount, string $type = 'expense', ?User $user = null, string $currency = 'TRY'): void
    {
        $owner = $user ?? $this->user;
        Transaction::factory()->create([
            'user_id' => $owner->id,
            'account_id' => Account::factory()->create(['user_id' => $owner->id, 'currency' => $currency])->id,
            'category_id' => $category->id, 'type' => $type, 'amount' => $amount,
            'currency' => $currency, 'date' => $date,
        ]);
    }

    private function listQueryCount(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->user)->getJson('/api/v1/budgets')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_query_count_does_not_grow_with_the_number_of_budgets(): void
    {
        // Süren dönemin bütçesi ileri tarihli harcamayı da okur: ilk ölçümde de bulunmalı.
        $this->travelTo('2026-03-15 10:00:00');
        $first = Category::factory()->create(['user_id' => $this->user->id]);
        $this->budget($first, '2026-03');
        $this->spend($first, '2026-03-05', '10');
        $one = $this->listQueryCount();

        for ($i = 1; $i <= 12; $i++) {
            $category = Category::factory()->create(['user_id' => $this->user->id]);
            $this->budget($category, '2026-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT));
            $this->spend($category, '2026-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).'-10', '5');
        }

        $this->assertSame($one, $this->listQueryCount());
    }

    public function test_list_matches_single_budget_calculation_across_edge_cases(): void
    {
        $market = Category::factory()->default()->create(['name' => 'Market']);
        $rent = Category::factory()->create(['user_id' => $this->user->id]);
        $travel = Category::factory()->create(['user_id' => $this->user->id]);
        $other = User::factory()->create();

        $march = $this->budget($market, '2026-03', '500');
        $april = $this->budget($market, '2026-04', '500');
        $usd = $this->budget($travel, '2026-03', '100', 'USD');
        $rentMarch = $this->budget($rent, '2026-03', '100');
        $empty = $this->budget($rent, '2026-05', '100');

        $this->spend($market, '2026-03-01', '100');           // ayın ilk günü
        $this->spend($market, '2026-03-31', '50.25');         // ayın son günü
        $this->spend($market, '2026-04-01', '7');             // sonraki ay
        $this->spend($market, '2026-02-28', '999');           // önceki ay: hiçbir bütçeye girmez
        $this->spend($market, '2026-03-10', '3000', 'income'); // gelir sayılmaz
        $this->spend($market, '2026-03-10', '4000', user: $other); // ortak kategori, başka kullanıcı
        $this->spend($market, '2026-03-12', '30', currency: 'USD'); // TRY bütçesine girmez
        $this->spend($travel, '2026-03-12', '30', currency: 'USD');
        $this->spend($travel, '2026-03-13', '20');             // USD bütçesine TRY gider girmez
        $this->spend($rent, '2026-03-02', '150');             // limit aşıldı

        $response = $this->actingAs($this->user)->getJson('/api/v1/budgets')->assertOk();
        $byId = collect($response->json('data'))->keyBy('id');

        $expected = [
            $march->id => ['150.25', 'ok'],
            $april->id => ['7.00', 'ok'],
            $usd->id => ['30.00', 'ok'],
            $rentMarch->id => ['150.00', 'exceeded'],
            $empty->id => ['0.00', 'ok'],
        ];
        $service = app(BudgetService::class);
        foreach ($expected as $id => [$spent, $status]) {
            $this->assertSame($spent, $byId[$id]['status']['spent'], "bütçe {$id}");
            $this->assertSame($status, $byId[$id]['status']['status'], "bütçe {$id}");
            // Tekil hesaplamayla (göster/güncelle uç noktaları) birebir aynı.
            $this->assertSame($service->statusFor(Budget::findOrFail($id)), $byId[$id]['status']);
        }
    }

    public function test_list_never_contains_other_users_budgets(): void
    {
        $other = User::factory()->create();
        Budget::factory()->create(['user_id' => $other->id, 'category_id' => Category::factory()->create(['user_id' => $other->id])->id]);

        $this->actingAs($this->user)->getJson('/api/v1/budgets')->assertOk()->assertJsonCount(0, 'data');
    }
}
