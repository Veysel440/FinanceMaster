<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_requires_authentication(): void
    {
        $this->getJson('/api/v1/reports/summary')->assertStatus(401);
    }

    public function test_summary_returns_correct_totals(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'income',
            'amount' => 3000,
            'date' => now()->format('Y-m-d'),
        ]);
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount' => 1200,
            'date' => now()->format('Y-m-d'),
        ]);

        $token = $user->createToken('t')->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/api/v1/reports/summary?period=monthly');

        $response->assertStatus(200);
        $this->assertEquals(3000, $response->json('data.income'));
        $this->assertEquals(1200, $response->json('data.expense'));
        $this->assertEquals(1800, $response->json('data.balance'));
    }

    public function test_date_filter_excludes_out_of_range_transactions(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount' => 500,
            'date' => '2025-05-15',
        ]);
        // out of range
        Transaction::factory()->create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'type' => 'expense',
            'amount' => 999,
            'date' => '2025-06-01',
        ]);

        $token = $user->createToken('t')->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/api/v1/reports/summary?period=custom&start_date=2025-05-01&end_date=2025-05-31');

        $response->assertStatus(200);
        $this->assertEquals(500, $response->json('data.expense'));
    }

    public function test_category_breakdown_groups_only_own_expenses(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $groceries = Category::factory()->create(['user_id' => $user->id, 'name' => 'Market']);
        $rent = Category::factory()->create(['user_id' => $user->id, 'name' => 'Kira']);

        $today = now()->format('Y-m-d');
        foreach ([[$groceries, 'expense', 200], [$groceries, 'expense', 50], [$rent, 'expense', 1000], [$rent, 'income', 999]] as [$cat, $type, $amount]) {
            Transaction::factory()->create([
                'user_id' => $user->id, 'category_id' => $cat->id, 'type' => $type, 'amount' => $amount, 'date' => $today,
            ]);
        }
        Transaction::factory()->create([
            'user_id' => $other->id, 'category_id' => $groceries->id, 'type' => 'expense', 'amount' => 777, 'date' => $today,
        ]);

        $response = $this->withToken($user->createToken('t')->plainTextToken)
            ->getJson('/api/v1/reports/category-breakdown?period=monthly');

        $response->assertStatus(200);
        $totals = array_combine($response->json('data.labels'), $response->json('data.data'));
        $this->assertCount(2, $totals);
        $this->assertEquals(250, $totals['Market']);
        $this->assertEquals(1000, $totals['Kira']);
    }

    public function test_daily_returns_only_own_expenses_grouped_by_day(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        foreach ([[$user, 'expense', 100, '2026-11-03'], [$user, 'expense', 50.5, '2026-11-03'],
            [$user, 'income', 9000, '2026-11-03'], [$user, 'expense', 20, '2026-11-30'],
            [$user, 'expense', 999, '2026-12-01'], [$other, 'expense', 777, '2026-11-03']] as [$u, $type, $amount, $date]) {
            Transaction::factory()->create([
                'user_id' => $u->id, 'category_id' => $category->id, 'type' => $type, 'amount' => $amount, 'date' => $date,
            ]);
        }

        $this->actingAs($user)->getJson('/api/v1/reports/daily?month=2026-11')
            ->assertOk()
            ->assertJsonPath('data.month', '2026-11')
            ->assertJsonPath('data.days', ['2026-11-03' => 150.5, '2026-11-30' => 20]);

        $this->actingAs($user)->getJson('/api/v1/reports/daily?month=11-2026')->assertUnprocessable();
    }

    /** Eski sayı alanları çizim içindir; kesin tutar metin alanındadır. */
    public function test_reports_carry_exact_amount_texts_next_to_the_old_numbers(): void
    {
        $user = User::factory()->create(['currency' => 'TRY']);
        $category = Category::factory()->create(['user_id' => $user->id, 'name' => 'Market']);
        $today = now()->format('Y-m-d');
        foreach ([['expense', '0.10'], ['expense', '0.20'], ['expense', '90000000000.07'], ['income', '1250.50']] as [$type, $amount]) {
            Transaction::factory()->create(['user_id' => $user->id, 'category_id' => $category->id, 'type' => $type, 'amount' => $amount, 'date' => $today]);
        }
        $this->actingAs($user);

        $this->getJson('/api/v1/reports/category-breakdown?period=monthly')->assertOk()
            ->assertJsonPath('data.amounts', ['90000000000.37'])->assertJsonPath('data.currency', 'TRY')->assertJsonPath('data.data', [90000000000.37]);
        $this->getJson('/api/v1/reports/daily')->assertOk()
            ->assertJsonPath('data.amounts', [$today => '90000000000.37'])->assertJsonPath('data.currency', 'TRY');
        $this->getJson('/api/v1/reports/trend?period=monthly')->assertOk()
            ->assertJsonPath('data.income_amounts', ['1250.50'])->assertJsonPath('data.expense_amounts', ['90000000000.37'])
            ->assertJsonPath('data.income', [1250.5])->assertJsonPath('data.currency', 'TRY');
    }

    /** Boş bırakılan dönem null gelir ve 500 veriyordu; gönderilmemiş gibi aylık sayılır. */
    public function test_an_empty_period_means_monthly(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['summary', 'category-breakdown', 'trend'] as $report) {
            $this->assertSame($this->getJson("/api/v1/reports/{$report}")->assertOk()->json(), $this->getJson("/api/v1/reports/{$report}?period=")->assertOk()->json());
        }
    }
}
