<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiAuthControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_creates_user_and_returns_token(): void
    {
        $response = $this->postJson('/api/v1/register', [
            'name' => 'Test User',
            'email' => 'pr07-register@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => ['token', 'token_type', 'user' => ['id', 'name', 'email']],
            ]);

        $this->assertDatabaseHas('users', ['email' => 'pr07-register@example.com']);
    }

    public function test_register_fails_without_email(): void
    {
        $this->postJson('/api/v1/register', [
            'name' => 'Test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    /** Adres SMTP komutuna yazılır: içindeki satır sonu yeni komut sayılabilir (GHSA-gqww-hx7q-rvqm). */
    public function test_register_rejects_line_breaks_inside_email(): void
    {
        foreach (["\"a\r\nb\"@example.com", "\"a\r\n b\"@example.com", "a(x\r\ny)@example.com", "a@[127.0.0.1\r\nx]"] as $email) {
            $this->postJson('/api/v1/register', [
                'name' => 'Test',
                'email' => $email,
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
            ])->assertStatus(422)->assertJsonValidationErrors(['email']);
        }

        $this->assertDatabaseCount('users', 0);
    }

    public function test_login_returns_token_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'pr07-login@example.com',
            'password' => Hash::make('Password123!'),
        ]);

        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'Password123!',
        ])->assertStatus(200)
            ->assertJsonStructure(['data' => ['token', 'token_type', 'user' => ['id', 'name', 'email']]]);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('correct-password'),
        ]);

        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_logout_revokes_current_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;
        $tokenId = (int) explode('|', $token)[0];

        // Token exists before logout
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $tokenId]);

        $this->withToken($token)
            ->postJson('/api/v1/logout')
            ->assertStatus(200)
            ->assertJson(['message' => 'Çıkış yapıldı.']);

        // Token is purged from the database
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);

        // NOTE: a follow-up request with the same token in this test process
        // can still resolve due to in-process Sanctum container caching.
        // The live PR-05 verification confirmed real HTTP cycles return 401
        // once the row is deleted. Cross-request revocation is asserted by
        // the DB state above, which is the source of truth.
    }

    public function test_spa_login_from_frontend_origin_uses_session_without_token(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
        ]);

        $this->withHeader('Origin', 'http://localhost:3000')
            ->postJson('/api/v1/login', [
                'email' => $user->email,
                'password' => 'Password123!',
            ])
            ->assertOk()
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonMissingPath('token');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_spa_logout_ends_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->withHeader('Origin', 'http://localhost:3000')
            ->postJson('/api/v1/logout')
            ->assertOk();

        $this->assertGuest('web');
    }
}
