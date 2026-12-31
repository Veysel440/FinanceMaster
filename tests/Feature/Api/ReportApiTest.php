<?php

namespace Tests\Feature\Api;

use App\Models\Account;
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

    public function test_period_report_compares_equal_periods_in_one_currency(): void
    {
        $url = '/api/v1/reports/period';
        $this->getJson($url)->assertUnauthorized();
        $this->travelTo('2026-12-10 10:00:00');
        $user = User::factory()->create(['currency' => 'TRY']);
        [$food, $rent] = [Category::factory()->create(['user_id' => $user->id, 'name' => 'Market']), Category::factory()->create(['user_id' => $user->id, 'name' => 'Kira'])];
        $try = Account::factory()->create(['user_id' => $user->id]);
        $usd = Account::factory()->create(['user_id' => $user->id, 'currency' => 'USD']);
        foreach ([[$try, $food, 'expense', '300', '2026-12-05'], [$try, $food, 'expense', '200', '2026-11-05'], [$try, $food, 'expense', '999', '2026-11-11'], [$try, $rent, 'expense', '100', '2026-12-01'],
            [$try, $rent, 'expense', '400', '2026-11-01'], [$try, $food, 'income', '1000', '2026-12-02'], [$usd, $food, 'expense', '7.50', '2026-12-03']] as [$account, $category, $type, $amount, $date]) {
            Transaction::factory()->create(['user_id' => $user->id, 'account_id' => $account->id, 'category_id' => $category->id, 'type' => $type, 'amount' => $amount, 'date' => $date]);
        }
        Transaction::factory()->create(['type' => 'expense', 'amount' => '777', 'date' => '2026-12-05']);

        $data = $this->actingAs($user)->getJson($url)->assertOk()->json('data');
        $this->assertSame(['TRY', '2026-12-01', '2026-12-10', '2026-11-01', '2026-11-10'], [$data['currency'], $data['from'], $data['to'], $data['compared_from'], $data['compared_to']]);
        $this->assertSame(['1000.00', '400.00', '600.00', '0.00', '600.00', '-600.00', null, -33, 60, 1],
            [$data['income'], $data['expense'], $data['net'], $data['previous_income'], $data['previous_expense'], $data['previous_net'], $data['income_change'], $data['expense_change'], $data['saving_rate'], $data['other_currency_count']]);
        $this->assertSame([['category_id' => $food->id, 'name' => 'Market', 'amount' => '300.00', 'share' => 75, 'change' => 50], ['category_id' => $rent->id, 'name' => 'Kira', 'amount' => '100.00', 'share' => 25, 'change' => -75]], $data['categories']);
        $this->assertSame([['name' => 'Market', 'amount' => '100.00'], ['name' => 'Kira', 'amount' => '300.00']], [$data['rising'], $data['falling']]);
        $this->assertCount(12, $data['trend']);
        $this->assertSame(['month' => '2026-11', 'income' => '0.00', 'expense' => '1599.00'], $data['trend'][10]);

        $this->getJson("$url?currency=USD&period=custom&from=2026-12-03&to=2026-12-03")->assertOk()
            ->assertJsonPath('data.expense', '7.50')->assertJsonPath('data.compared_from', '2026-12-02')->assertJsonPath('data.other_currency_count', 0);
    }

    public function test_period_report_rejects_bad_ranges(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $this->actingAs(User::factory()->create());
        foreach (['period=custom' => 'from', 'period=custom&from=2026-12-02&to=2026-12-01' => 'to', 'period=custom&from=2025-01-01&to=2026-01-02' => 'to', 'period=custom&from=1999-01-01&to=1999-02-01' => 'from', 'period=custom&from=2027-12-01&to=2027-12-11' => 'to', 'period=decade' => 'period', 'currency=GBP' => 'currency'] as $query => $field) {
            $this->getJson("/api/v1/reports/period?$query")->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->getJson('/api/v1/reports/period?period=custom&from=2025-01-01&to=2026-01-01')->assertOk();
    }
}
