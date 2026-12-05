<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** v1 yanıt sözleşmesi: başarıda { data, meta? }, hatada { message, code, errors?, request_id }. */
class ResponseEnvelopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_lives_under_v1(): void
    {
        $this->getJson('/api/transactions')->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->getJson('/api/v1/transactions')->assertUnauthorized();
    }

    public function test_unauthenticated_error_envelope(): void
    {
        $this->getJson('/api/v1/transactions')
            ->assertUnauthorized()
            ->assertExactJsonStructure(['message', 'code', 'request_id'])
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_api_returns_401_json_even_without_accept_header(): void
    {
        // Accept başlığı göndermeyen istemci (curl, izleme aracı) için de 401;
        // önceden var olmayan "login" rotasına yönlendirilmeye çalışılıp 500 dönüyordu.
        $this->get('/api/v1/profile')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_validation_error_envelope(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/transactions', [])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'code', 'errors' => ['amount'], 'request_id'])
            ->assertJsonPath('code', 'validation_failed');
    }

    public function test_not_found_error_envelope_hides_internals(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/transactions/999999')
            ->assertNotFound()
            ->assertJsonPath('code', 'not_found')
            ->assertJsonMissingPath('exception');
    }

    public function test_paginated_success_envelope(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        Transaction::factory()->count(3)->create(['user_id' => $user->id, 'category_id' => $category->id]);

        $this->actingAs($user)->getJson('/api/v1/transactions')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'amount', 'type']], 'meta' => ['current_page', 'last_page', 'per_page', 'total']])
            ->assertJsonMissingPath('success');
    }

    public function test_conflict_has_specific_code(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id]);
        Transaction::factory()->create(['user_id' => $user->id, 'category_id' => $category->id]);

        $this->actingAs($user)->deleteJson("/api/v1/categories/{$category->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'category_in_use');
    }
}
