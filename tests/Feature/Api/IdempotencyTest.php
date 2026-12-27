<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\IdempotencyKey;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdempotencyTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function payload(Category $category, string $amount = '75.00'): array
    {
        return ['category_id' => $category->id, 'type' => 'expense', 'amount' => $amount, 'date' => now()->toDateString()];
    }

    public function test_same_key_and_body_is_processed_once_and_replayed(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        $first = $this->actingAs($user)->withHeader('Idempotency-Key', 'cift-tik-1')
            ->postJson('/api/v1/transactions', $this->payload($category))
            ->assertCreated();

        $second = $this->actingAs($user)->withHeader('Idempotency-Key', 'cift-tik-1')
            ->postJson('/api/v1/transactions', $this->payload($category))
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, Transaction::count());
    }

    /** Açılış birikimi olan hedef, yanıtı telefona ulaşmayan istek yinelenince ikinci kez açılmaz. */
    public function test_goal_is_opened_once_for_the_same_key(): void
    {
        $user = User::factory()->create();
        $goal = ['title' => 'Tatil', 'target_amount' => '1000.00', 'current_amount' => '250.00', 'end_date' => now()->addYear()->toDateString()];

        $this->actingAs($user)->withHeader('Idempotency-Key', 'hedef-1')->postJson('/api/v1/goals', $goal)->assertCreated();
        $this->actingAs($user)->withHeader('Idempotency-Key', 'hedef-1')->postJson('/api/v1/goals', $goal)
            ->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame(1, Goal::count());
        $this->assertSame(1, GoalContribution::count());
    }

    public function test_same_key_with_different_body_is_rejected(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->withHeader('Idempotency-Key', 'k-2')
            ->postJson('/api/v1/transactions', $this->payload($category))->assertCreated();

        $this->actingAs($user)->withHeader('Idempotency-Key', 'k-2')
            ->postJson('/api/v1/transactions', $this->payload($category, '80.00'))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'idempotency_key_reused');

        $this->assertSame(1, Transaction::count());
    }

    public function test_failed_request_releases_the_key(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->withHeader('Idempotency-Key', 'k-3')
            ->postJson('/api/v1/transactions', [...$this->payload($category), 'amount' => '-5'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed');

        $this->assertSame(0, IdempotencyKey::count());

        // Düzeltilmiş istek aynı anahtarla gönderilebilir.
        $this->actingAs($user)->withHeader('Idempotency-Key', 'k-3')
            ->postJson('/api/v1/transactions', $this->payload($category))
            ->assertCreated()
            ->assertHeaderMissing('Idempotent-Replayed');
    }

    public function test_keys_are_scoped_per_user(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $aliceCategory = Category::factory()->create(['user_id' => $alice->id]);
        $bobCategory = Category::factory()->create(['user_id' => $bob->id]);

        $this->actingAs($alice)->withHeader('Idempotency-Key', 'ortak')
            ->postJson('/api/v1/transactions', $this->payload($aliceCategory))->assertCreated();
        $this->actingAs($bob)->withHeader('Idempotency-Key', 'ortak')
            ->postJson('/api/v1/transactions', $this->payload($bobCategory))
            ->assertCreated()
            ->assertHeaderMissing('Idempotent-Replayed');

        $this->assertSame(1, Transaction::where('user_id', $bob->id)->count());
    }

    public function test_in_progress_key_returns_conflict(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        $payload = $this->payload($category);

        // İlk istek hâlâ işleniyor: anahtar kayıtlı ama tamamlanmamış.
        IdempotencyKey::create([
            'user_id' => $user->id, 'key' => 'k-4',
            'request_hash' => hash('sha256', 'POST api/v1/transactions '.json_encode($payload)),
        ]);

        $this->actingAs($user)->withHeader('Idempotency-Key', 'k-4')
            ->postJson('/api/v1/transactions', $payload)
            ->assertStatus(409)
            ->assertJsonPath('code', 'idempotency_in_progress');
    }

    public function test_invalid_key_is_rejected(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->withHeader('Idempotency-Key', 'boşluk var')
            ->postJson('/api/v1/transactions', $this->payload($category))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'idempotency_key_invalid');
    }

    public function test_without_header_requests_are_processed_normally(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->postJson('/api/v1/transactions', $this->payload($category))->assertCreated();
        $this->actingAs($user)->postJson('/api/v1/transactions', $this->payload($category))->assertCreated();

        $this->assertSame(2, Transaction::count());
        $this->assertSame(0, IdempotencyKey::count());
    }

    public function test_expired_keys_are_pruned(): void
    {
        $user = User::factory()->create();
        IdempotencyKey::create(['user_id' => $user->id, 'key' => 'eski', 'request_hash' => str_repeat('a', 64)])
            ->forceFill(['created_at' => now()->subHours(IdempotencyKey::TTL_HOURS + 1)])->saveQuietly();
        IdempotencyKey::create(['user_id' => $user->id, 'key' => 'yeni', 'request_hash' => str_repeat('b', 64)]);

        $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]])->assertSuccessful();

        $this->assertSame(['yeni'], IdempotencyKey::pluck('key')->all());
    }
}
