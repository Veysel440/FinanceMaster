<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordAndProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_change_requires_current_password(): void
    {
        $user = User::factory()->create(['password' => 'eski-sifre-123']);

        $this->actingAs($user)->putJson('/api/v1/profile/password', [
            'current_password' => 'yanlis',
            'password' => 'yeni-sifre-456',
            'password_confirmation' => 'yeni-sifre-456',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('eski-sifre-123', $user->fresh()->password));
    }

    public function test_password_change_succeeds_and_revokes_other_tokens(): void
    {
        $user = User::factory()->create(['password' => 'eski-sifre-123']);
        $user->createToken('telefon');
        $current = $user->createToken('bu-cihaz')->plainTextToken;

        $this->withToken($current)->putJson('/api/v1/profile/password', [
            'current_password' => 'eski-sifre-123',
            'password' => 'yeni-sifre-456',
            'password_confirmation' => 'yeni-sifre-456',
        ])->assertOk();

        $this->assertTrue(Hash::check('yeni-sifre-456', $user->fresh()->password));
        $this->assertSame(['bu-cihaz'], $user->tokens()->pluck('name')->all());
    }

    public function test_profile_update_ignores_password_field(): void
    {
        $user = User::factory()->create(['password' => 'eski-sifre-123']);

        $this->actingAs($user)->putJson('/api/v1/profile', [
            'name' => 'Yeni Ad',
            'email' => $user->email,
            'password' => 'ele-gecirildi',
            'password_confirmation' => 'ele-gecirildi',
        ])->assertOk();

        $fresh = $user->fresh();
        $this->assertSame('Yeni Ad', $fresh->name);
        $this->assertTrue(Hash::check('eski-sifre-123', $fresh->password));
    }

    public function test_email_change_requires_current_password(): void
    {
        $user = User::factory()->create(['password' => 'eski-sifre-123']);

        $this->actingAs($user)->putJson('/api/v1/profile', [
            'name' => $user->name, 'email' => 'yeni@example.test',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->actingAs($user)->putJson('/api/v1/profile', [
            'name' => $user->name, 'email' => 'yeni@example.test', 'current_password' => 'eski-sifre-123',
        ])->assertOk();

        // Adres hemen değişmez; doğrulama bağlantısını bekler (bkz. EmailChangeTest).
        $this->assertSame('yeni@example.test', $user->fresh()->pending_email);
        $this->assertNotSame('yeni@example.test', $user->fresh()->email);
    }

    public function test_password_is_hashed_once(): void
    {
        $user = User::factory()->create(['password' => 'duz-metin-sifre']);

        $this->assertNotSame('duz-metin-sifre', $user->password);
        $this->assertTrue(Hash::check('duz-metin-sifre', $user->password));
    }
}
