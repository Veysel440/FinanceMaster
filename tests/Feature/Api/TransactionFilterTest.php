<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TransactionFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);

        $market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
        $rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);

        foreach ([
            [$market, 'Haftalık alışveriş', '2026-11-03', 'expense'],
            [$market, '%50 indirimli fırsat', '2026-11-20', 'expense'],
            [$rent, 'Kasım kirası', '2026-11-01', 'expense'],
            [$rent, 'Aralık kirası', '2026-12-01', 'expense'],
        ] as [$category, $description, $date, $type]) {
            $this->postJson('/api/v1/transactions', [
                'category_id' => $category->id,
                'type' => $type,
                'amount' => '100.00',
                'date' => $date,
                'description' => $description,
            ])->assertCreated();
        }
    }

    /** @return list<string> */
    private function descriptions(string $query): array
    {
        return collect($this->getJson('/api/v1/transactions?'.$query)->assertOk()->json('data'))
            ->pluck('description')->sort()->values()->all();
    }

    public function test_search_matches_description(): void
    {
        $this->assertSame(['Aralık kirası', 'Kasım kirası'], $this->descriptions('q=kira'));
    }

    public function test_search_matches_category_name(): void
    {
        $this->assertSame(['%50 indirimli fırsat', 'Haftalık alışveriş'], $this->descriptions('q=market'));
    }

    public function test_like_wildcards_are_literal(): void
    {
        $this->assertSame(['%50 indirimli fırsat'], $this->descriptions('q='.urlencode('%50')));
        $this->assertSame([], $this->descriptions('q='.urlencode('_')));
    }

    public function test_date_range_is_inclusive(): void
    {
        $this->assertSame(
            ['Haftalık alışveriş', 'Kasım kirası'],
            $this->descriptions('from=2026-11-01&to=2026-11-03'),
        );
    }

    public function test_filters_combine(): void
    {
        $this->assertSame(['Kasım kirası'], $this->descriptions('q=kira&to=2026-11-30'));
    }

    public function test_invalid_range_is_rejected(): void
    {
        $this->getJson('/api/v1/transactions?from=2026-12-01&to=2026-11-01')
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonValidationErrors('to');
    }

    public function test_other_users_rows_never_match(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->assertSame([], $this->descriptions('q=kira'));
    }

    public function test_page_size_is_optional_and_bounded(): void
    {
        $this->getJson('/api/v1/transactions')->assertOk()->assertJsonPath('meta.per_page', 10);

        $this->getJson('/api/v1/transactions?per_page=3&page=2')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta', ['current_page' => 2, 'last_page' => 2, 'per_page' => 3, 'total' => 4]);

        foreach (['0', '51', 'hepsi'] as $invalid) {
            $this->getJson('/api/v1/transactions?per_page='.$invalid)->assertUnprocessable()->assertJsonValidationErrors('per_page');
        }
    }
}
