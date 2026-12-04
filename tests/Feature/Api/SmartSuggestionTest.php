<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SmartSuggestionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private Category $market;

    private Category $bills;

    private Category $salary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-15 09:00:00');
        CarbonImmutable::setTestNow('2026-03-15 09:00:00');

        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'opening_balance' => '0']);
        $this->market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
        $this->bills = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Fatura']);
        $this->salary = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Maaş']);
    }

    private function tx(string $date, string $description, string $amount = '100', ?Category $category = null, string $type = 'expense', ?Account $account = null): Transaction
    {
        return Transaction::factory()->create([
            'user_id' => $this->user->id,
            'account_id' => ($account ?? $this->account)->id,
            'category_id' => ($category ?? $this->bills)->id,
            'type' => $type,
            'amount' => $amount,
            'date' => $date,
            'description' => $description,
        ]);
    }

    /** @param  list<string>  $dates */
    private function series(array $dates, string $description, string $amount = '100', ?Category $category = null, string $type = 'expense'): void
    {
        foreach ($dates as $date) {
            $this->tx($date, $description, $amount, $category, $type);
        }
    }

    private function suggest(string $description, ?string $type = null): TestResponse
    {
        return $this->actingAs($this->user)->getJson('/api/v1/categories/suggest?'.http_build_query(array_filter(['description' => $description, 'type' => $type])));
    }

    // --- Kategori önerisi ---

    public function test_category_is_suggested_from_the_same_description(): void
    {
        $this->tx('2026-03-01', 'MİGROS ŞUBE 1234', '250', $this->market);

        $this->suggest('Migros şube')
            ->assertOk()
            ->assertJsonPath('data.category_id', $this->market->id)
            ->assertJsonPath('data.match', 'exact');
    }

    public function test_prefix_and_first_word_matches(): void
    {
        $this->tx('2026-03-01', 'Elektrik faturası', '900', $this->bills);
        $this->tx('2026-03-02', 'Migros', '250', $this->market);

        $this->suggest('elek')->assertJsonPath('data.category_id', $this->bills->id)->assertJsonPath('data.match', 'prefix');
        $this->suggest('Migros Jet 55')->assertJsonPath('data.category_id', $this->market->id)->assertJsonPath('data.match', 'word');
        $this->suggest('el')->assertJsonPath('data.category_id', null)->assertJsonPath('data.match', null);
        $this->suggest('Kırtasiye')->assertJsonPath('data.category_id', null);
    }

    public function test_latest_category_wins_and_same_type_is_preferred(): void
    {
        $this->tx('2026-02-01', 'Ödeme', '100', $this->market);
        $this->tx('2026-03-01', 'Ödeme', '100', $this->bills);
        $this->tx('2026-03-05', 'Ödeme', '100', $this->salary, 'income');

        $this->suggest('Ödeme', 'expense')->assertJsonPath('data.category_id', $this->bills->id);
        $this->suggest('Ödeme', 'income')->assertJsonPath('data.category_id', $this->salary->id);
        $this->suggest('Ödeme')->assertJsonPath('data.category_id', $this->salary->id);
    }

    public function test_category_suggestion_only_learns_from_own_transactions(): void
    {
        $other = User::factory()->create();
        Transaction::factory()->create(['user_id' => $other->id, 'description' => 'Netflix', 'date' => '2026-03-01']);

        $this->suggest('Netflix')->assertOk()->assertJsonPath('data.category_id', null);
        $this->actingAs($this->user)->getJson('/api/v1/categories/suggest')->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->suggest('x', 'transfer')->assertUnprocessable()->assertJsonValidationErrors('type');
    }

    // --- Düzenli ödeme tespiti ---

    private function suggestions(): TestResponse
    {
        return $this->actingAs($this->user)->getJson('/api/v1/recurring-rules/suggestions')->assertOk();
    }

    public function test_monthly_series_is_suggested_with_next_date(): void
    {
        $this->series(['2025-12-05', '2026-01-05', '2026-02-05', '2026-03-05'], 'NETFLIX.COM', '229.99');

        $this->suggestions()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.description', 'NETFLIX.COM')
            ->assertJsonPath('data.0.frequency', 'monthly')
            ->assertJsonPath('data.0.amount', '229.99')
            ->assertJsonPath('data.0.amount_varies', false)
            ->assertJsonPath('data.0.occurrences', 4)
            ->assertJsonPath('data.0.last_date', '2026-03-05')
            ->assertJsonPath('data.0.next_date', '2026-04-05')
            ->assertJsonPath('data.0.category_id', $this->bills->id)
            ->assertJsonPath('data.0.account_id', $this->account->id);
    }

    public function test_varying_bill_and_one_early_payment_are_tolerated(): void
    {
        // Elektrik her ay 8'inde; bir kez 2'sinde ödenmiş. Tutar değişken.
        $this->series(['2025-11-08', '2025-12-08'], 'Elektrik', '1450');
        $this->tx('2026-01-02', 'Elektrik', '2100');
        $this->tx('2026-02-08', 'Elektrik', '1800');
        $this->tx('2026-03-08', 'Elektrik', '1600');

        $this->suggestions()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.amount', '1800.00') // son üçün ortancası
            ->assertJsonPath('data.0.amount_varies', true)
            ->assertJsonPath('data.0.next_date', '2026-04-08');
    }

    public function test_weekly_series_is_suggested(): void
    {
        $this->series(['2026-02-20', '2026-02-27', '2026-03-06', '2026-03-13'], 'Pilates dersi', '400');

        $this->suggestions()
            ->assertJsonPath('data.0.frequency', 'weekly')
            ->assertJsonPath('data.0.next_date', '2026-03-20');
    }

    public function test_irregular_series_are_not_suggested(): void
    {
        // Sık ama düzensiz market alışverişi.
        $this->series(['2026-02-01', '2026-02-04', '2026-02-11', '2026-02-13', '2026-02-25', '2026-03-02'], 'Market', '300');
        // Aylık ama tutarı çok değişen eğlence.
        $this->tx('2026-01-20', 'Konser', '600');
        $this->tx('2026-02-20', 'Konser', '2600');
        $this->tx('2026-03-10', 'Konser', '900');
        // Yalnızca iki kayıt.
        $this->series(['2026-02-01', '2026-03-01'], 'Spotify', '59.99');
        // Bitmiş seri: son kayıt üç ay önce.
        $this->series(['2025-10-10', '2025-11-10', '2025-12-10'], 'Eski spor salonu', '700');

        $this->suggestions()->assertJsonCount(0, 'data');
    }

    public function test_series_covered_by_a_rule_is_skipped(): void
    {
        $this->series(['2025-12-01', '2026-01-01', '2026-02-01', '2026-03-01'], 'Aylık maaş', '50000', $this->salary, 'income');
        $this->series(['2025-12-02', '2026-01-02', '2026-02-02', '2026-03-02'], 'Ev kirası', '15000', $this->bills);

        $this->suggestions()->assertJsonCount(2, 'data')->assertJsonPath('data.0.description', 'Ev kirası'); // giderler önce

        // Aynı açıklamalı kural maaşı kapsar; aynı kategoride benzer tutarlı kural kirayı.
        foreach ([['Aylık maaş', 'income', $this->salary, '50000'], ['Kira ödemesi', 'expense', $this->bills, '15500']] as [$desc, $type, $cat, $amount]) {
            RecurringRule::create([
                'user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $cat->id,
                'type' => $type, 'amount' => $amount, 'description' => $desc, 'frequency' => 'monthly',
                'interval' => 1, 'start_date' => '2026-04-01',
            ]);
        }

        $this->suggestions()->assertJsonCount(0, 'data');
    }

    public function test_suggestions_require_authentication(): void
    {
        $this->getJson('/api/v1/recurring-rules/suggestions')->assertUnauthorized();
        $this->getJson('/api/v1/categories/suggest?description=x')->assertUnauthorized();
    }

    public function test_only_own_active_accounts_are_scanned(): void
    {
        $archived = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY', 'opening_balance' => '0']);
        foreach (['2025-12-05', '2026-01-05', '2026-02-05', '2026-03-05'] as $date) {
            $this->tx($date, 'Eski kart aidatı', '50', null, 'expense', $archived);
        }
        $archived->update(['archived_at' => now()]);

        $other = User::factory()->create();
        foreach (['2025-12-05', '2026-01-05', '2026-02-05', '2026-03-05'] as $date) {
            Transaction::factory()->create(['user_id' => $other->id, 'type' => 'expense', 'amount' => '99', 'date' => $date, 'description' => 'Netflix']);
        }

        $this->suggestions()->assertJsonCount(0, 'data');
    }
}
