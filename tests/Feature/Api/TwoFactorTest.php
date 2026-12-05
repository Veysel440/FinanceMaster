<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Notifications\AccountSecurityNotification;
use App\Services\Auth\Totp;
use App\Services\Auth\TwoFactorChallenge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'gizli-sifre-123';

    private User $user;

    private Totp $totp;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->totp = app(Totp::class);
        $this->user = User::factory()->create(['email' => 'ayse@example.test', 'password' => self::PASSWORD]);
    }

    private function currentCode(string $secret): string
    {
        return $this->totp->codeAt($secret, $this->totp->step());
    }

    /** Kurulumu API üzerinden tamamlar. @return array{secret: string, codes: list<string>} */
    private function enable(): array
    {
        $secret = $this->actingAs($this->user)
            ->postJson('/api/v1/profile/two-factor', ['password' => self::PASSWORD])
            ->assertOk()->json('data.secret');

        $codes = $this->actingAs($this->user)
            ->postJson('/api/v1/profile/two-factor/confirm', ['code' => $this->currentCode($secret)])
            ->assertOk()->json('data.recovery_codes');

        $this->app['auth']->forgetGuards();
        // Kurulumda kullanılan kod tüketildi; girişte bir sonraki adımın kodu kullanılır.
        $this->travel(30)->seconds();

        return ['secret' => $secret, 'codes' => $codes];
    }

    private function login(string $password = self::PASSWORD): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/login', ['email' => 'ayse@example.test', 'password' => $password]);
    }

    /** @param  array<string, string>  $payload */
    private function challenge(string $challenge, array $payload): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/two-factor-challenge', ['challenge' => $challenge] + $payload);
    }

    public function test_setup_requires_current_password(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/profile/two-factor', ['password' => 'yanlis'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertNull($this->user->fresh()->two_factor_secret);
    }

    public function test_setup_returns_secret_and_otpauth_url_but_is_not_active_until_confirmed(): void
    {
        $data = $this->actingAs($this->user)->postJson('/api/v1/profile/two-factor', ['password' => self::PASSWORD])
            ->assertOk()->json('data');

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $data['secret']);
        $this->assertStringStartsWith('otpauth://totp/', $data['otpauth_url']);
        $this->assertStringContainsString('secret='.$data['secret'], $data['otpauth_url']);

        $this->actingAs($this->user)->getJson('/api/v1/profile')->assertJsonPath('data.two_factor_enabled', false);
        $this->login()->assertOk()->assertJsonMissingPath('data.two_factor');
    }

    public function test_confirm_rejects_wrong_code(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/profile/two-factor', ['password' => self::PASSWORD]);

        $this->actingAs($this->user)->postJson('/api/v1/profile/two-factor/confirm', ['code' => '000000'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertFalse($this->user->fresh()->hasTwoFactorEnabled());
    }

    public function test_confirm_without_setup_is_rejected(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/profile/two-factor/confirm', ['code' => '123456'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_enabling_returns_recovery_codes_once_and_stores_only_encrypted_hashes(): void
    {
        ['secret' => $secret, 'codes' => $codes] = $this->enable();

        $this->assertCount(8, $codes);
        $this->assertCount(8, array_unique($codes));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[a-z0-9]{5}-[a-z0-9]{5}$/', $code);
        }

        $raw = DB::table('users')->where('id', $this->user->id)->first();
        $this->assertStringNotContainsString($secret, (string) $raw->two_factor_secret);
        foreach ($codes as $code) {
            $this->assertStringNotContainsString($code, (string) $raw->two_factor_recovery_codes);
            $this->assertNotContains($code, $this->user->fresh()->two_factor_recovery_codes);
        }

        Notification::assertSentTo($this->user, AccountSecurityNotification::class,
            fn (AccountSecurityNotification $n) => $n->event === AccountSecurityNotification::TWO_FACTOR_ENABLED);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->user->id, 'action' => 'user.two_factor_enabled']);
    }

    public function test_profile_shows_status_but_never_the_secret(): void
    {
        ['secret' => $secret, 'codes' => $codes] = $this->enable();

        $response = $this->actingAs($this->user)->getJson('/api/v1/profile')->assertJsonPath('data.two_factor_enabled', true);
        $body = $response->getContent();
        $this->assertStringNotContainsString($secret, (string) $body);
        $this->assertStringNotContainsString('two_factor_secret', (string) $body);
        $this->assertStringNotContainsString($codes[0], (string) $body);
    }

    public function test_setup_again_while_enabled_is_rejected(): void
    {
        $this->enable();

        $this->actingAs($this->user)->postJson('/api/v1/profile/two-factor', ['password' => self::PASSWORD])
            ->assertUnprocessable()->assertJsonValidationErrors('two_factor');
        $this->assertTrue($this->user->fresh()->hasTwoFactorEnabled());
    }

    public function test_login_with_two_factor_returns_challenge_and_no_session_or_token(): void
    {
        $this->enable();

        $response = $this->login()->assertOk()
            ->assertJsonPath('data.two_factor', true)
            ->assertJsonPath('data.expires_in', TwoFactorChallenge::TTL_SECONDS);

        $this->assertSame(64, strlen($response->json('data.challenge')));
        $this->assertArrayNotHasKey('token', $response->json('data'));
        $this->assertArrayNotHasKey('user', $response->json('data'));
        $this->assertSame(0, $this->user->tokens()->count());
        $this->assertGuest('web');
    }

    public function test_wrong_password_never_reaches_the_second_step(): void
    {
        $this->enable();

        $this->login('yanlis-sifre')->assertUnprocessable()->assertJsonMissingPath('data.challenge');
    }

    public function test_correct_code_completes_login(): void
    {
        ['secret' => $secret] = $this->enable();
        $challenge = $this->login()->json('data.challenge');

        $this->challenge($challenge, ['code' => $this->currentCode($secret)])
            ->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'ayse@example.test');
        $this->assertSame(1, $this->user->tokens()->count());
    }

    public function test_same_code_cannot_be_used_twice(): void
    {
        ['secret' => $secret] = $this->enable();
        $code = $this->currentCode($secret);

        $this->challenge($this->login()->json('data.challenge'), ['code' => $code])->assertOk();
        $this->challenge($this->login()->json('data.challenge'), ['code' => $code])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_challenge_is_single_use(): void
    {
        ['secret' => $secret] = $this->enable();
        $challenge = $this->login()->json('data.challenge');

        $this->challenge($challenge, ['code' => $this->currentCode($secret)])->assertOk();
        $this->travel(30)->seconds();
        $this->challenge($challenge, ['code' => $this->currentCode($secret)])
            ->assertUnprocessable()->assertJsonValidationErrors('challenge');
    }

    public function test_challenge_expires(): void
    {
        ['secret' => $secret] = $this->enable();
        $challenge = $this->login()->json('data.challenge');

        $this->travel(TwoFactorChallenge::TTL_SECONDS + 1)->seconds();

        $this->challenge($challenge, ['code' => $this->currentCode($secret)])
            ->assertUnprocessable()->assertJsonValidationErrors('challenge');
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_challenge_is_destroyed_after_too_many_wrong_codes(): void
    {
        ['secret' => $secret] = $this->enable();
        $challenge = $this->login()->json('data.challenge');
        $wrong = $this->currentCode($secret) === '000000' ? '111111' : '000000';

        foreach (range(1, TwoFactorChallenge::MAX_ATTEMPTS - 1) as $i) {
            $this->challenge($challenge, ['code' => $wrong])->assertJsonValidationErrors('code');
        }
        $this->challenge($challenge, ['code' => $wrong])->assertJsonValidationErrors('challenge');

        // Belirteç silindi: doğru kod bile artık işe yaramaz.
        $this->challenge($challenge, ['code' => $this->currentCode($secret)])->assertJsonValidationErrors('challenge');
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_unknown_challenge_is_rejected(): void
    {
        $this->challenge(str_repeat('x', 64), ['code' => '123456'])
            ->assertUnprocessable()->assertJsonValidationErrors('challenge');
    }

    public function test_challenge_requires_a_code(): void
    {
        $this->challenge(str_repeat('x', 64), [])->assertJsonValidationErrors(['code', 'recovery_code']);
    }

    public function test_recovery_code_logs_in_once_and_warns_user(): void
    {
        ['codes' => $codes] = $this->enable();

        $this->challenge($this->login()->json('data.challenge'), ['recovery_code' => $codes[3]])->assertOk();

        $this->assertCount(7, $this->user->fresh()->two_factor_recovery_codes);
        Notification::assertSentTo($this->user, AccountSecurityNotification::class,
            fn (AccountSecurityNotification $n) => $n->event === AccountSecurityNotification::RECOVERY_CODE_USED);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->user->id, 'action' => 'user.recovery_code_used']);

        $this->challenge($this->login()->json('data.challenge'), ['recovery_code' => $codes[3]])
            ->assertJsonValidationErrors('code');
    }

    public function test_recovery_code_ignores_case_spaces_and_dash(): void
    {
        ['codes' => $codes] = $this->enable();
        $typed = ' '.strtoupper(str_replace('-', ' ', $codes[0])).' ';

        $this->challenge($this->login()->json('data.challenge'), ['recovery_code' => $typed])->assertOk();
    }

    public function test_disable_requires_password_and_valid_code(): void
    {
        ['secret' => $secret] = $this->enable();

        $this->actingAs($this->user)->deleteJson('/api/v1/profile/two-factor', ['password' => 'yanlis', 'code' => $this->currentCode($secret)])
            ->assertJsonValidationErrors('password');
        $this->actingAs($this->user)->deleteJson('/api/v1/profile/two-factor', ['password' => self::PASSWORD, 'code' => '000000'])
            ->assertJsonValidationErrors('code');
        $this->assertTrue($this->user->fresh()->hasTwoFactorEnabled());

        $this->actingAs($this->user)->deleteJson('/api/v1/profile/two-factor', ['password' => self::PASSWORD, 'code' => $this->currentCode($secret)])
            ->assertOk();

        $fresh = $this->user->fresh();
        $this->assertFalse($fresh->hasTwoFactorEnabled());
        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->two_factor_recovery_codes);
        $this->login()->assertOk()->assertJsonMissingPath('data.two_factor');

        Notification::assertSentTo($this->user, AccountSecurityNotification::class,
            fn (AccountSecurityNotification $n) => $n->event === AccountSecurityNotification::TWO_FACTOR_DISABLED);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->user->id, 'action' => 'user.two_factor_disabled']);
    }

    public function test_disable_accepts_a_recovery_code(): void
    {
        ['codes' => $codes] = $this->enable();

        $this->actingAs($this->user)->deleteJson('/api/v1/profile/two-factor', ['password' => self::PASSWORD, 'code' => $codes[0]])
            ->assertOk();
        $this->assertFalse($this->user->fresh()->hasTwoFactorEnabled());
    }

    public function test_regenerating_recovery_codes_invalidates_old_ones(): void
    {
        ['codes' => $old] = $this->enable();

        $this->actingAs($this->user)->postJson('/api/v1/profile/two-factor/recovery-codes', ['password' => 'yanlis'])
            ->assertJsonValidationErrors('password');
        $new = $this->actingAs($this->user)->postJson('/api/v1/profile/two-factor/recovery-codes', ['password' => self::PASSWORD])
            ->assertOk()->json('data.recovery_codes');

        $this->assertCount(8, $new);
        $this->assertEmpty(array_intersect($old, $new));

        $this->challenge($this->login()->json('data.challenge'), ['recovery_code' => $old[0]])->assertJsonValidationErrors('code');
        $this->challenge($this->login()->json('data.challenge'), ['recovery_code' => $new[0]])->assertOk();
    }

    public function test_regenerating_codes_requires_two_factor_enabled(): void
    {
        $this->actingAs($this->user)->postJson('/api/v1/profile/two-factor/recovery-codes', ['password' => self::PASSWORD])
            ->assertJsonValidationErrors('two_factor');
    }

    public function test_two_factor_fields_cannot_be_mass_assigned(): void
    {
        $this->actingAs($this->user)->putJson('/api/v1/profile', [
            'name' => 'Ayşe', 'email' => 'ayse@example.test',
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now()->toDateTimeString(),
        ])->assertOk();

        $fresh = $this->user->fresh();
        $this->assertNull($fresh->two_factor_secret);
        $this->assertFalse($fresh->hasTwoFactorEnabled());
    }

    public function test_demo_account_cannot_manage_two_factor(): void
    {
        $demo = User::factory()->create(['password' => self::PASSWORD]);
        $demo->forceFill(['is_demo' => true])->save();

        $this->actingAs($demo)->postJson('/api/v1/profile/two-factor', ['password' => self::PASSWORD])
            ->assertForbidden()->assertJsonPath('code', 'demo_restricted');
        $this->actingAs($demo)->postJson('/api/v1/profile/two-factor/confirm', ['code' => '123456'])->assertForbidden();
        $this->actingAs($demo)->deleteJson('/api/v1/profile/two-factor', ['password' => self::PASSWORD, 'code' => '1'])->assertForbidden();
        $this->actingAs($demo)->postJson('/api/v1/profile/two-factor/recovery-codes', ['password' => self::PASSWORD])->assertForbidden();
    }

    public function test_management_endpoints_require_authentication(): void
    {
        $this->postJson('/api/v1/profile/two-factor', ['password' => self::PASSWORD])->assertUnauthorized();
        $this->postJson('/api/v1/profile/two-factor/confirm', ['code' => '123456'])->assertUnauthorized();
        $this->deleteJson('/api/v1/profile/two-factor')->assertUnauthorized();
        $this->postJson('/api/v1/profile/two-factor/recovery-codes')->assertUnauthorized();
    }

    public function test_challenge_endpoint_is_rate_limited_per_ip(): void
    {
        foreach (range(1, 10) as $i) {
            $this->challenge(str_repeat((string) ($i % 10), 64), ['code' => '123456'])->assertUnprocessable();
        }

        $this->challenge(str_repeat('z', 64), ['code' => '123456'])->assertTooManyRequests();
    }

    public function test_login_is_limited_per_account_and_per_ip(): void
    {
        foreach (range(1, 5) as $i) {
            $this->login('yanlis-'.$i)->assertUnprocessable();
        }
        $this->login()->assertTooManyRequests();

        // Aynı IP'den başka bir hesaba giriş hâlâ mümkün.
        $other = User::factory()->create(['email' => 'mehmet@example.test', 'password' => 'mehmet-sifre-1']);
        $this->postJson('/api/v1/login', ['email' => $other->email, 'password' => 'mehmet-sifre-1'])->assertOk();
    }

    public function test_spa_login_with_two_factor_opens_session_only_after_second_step(): void
    {
        ['secret' => $secret] = $this->enable();
        $spa = ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/login'];

        $challenge = $this->withHeaders($spa)->postJson('/api/v1/login', ['email' => 'ayse@example.test', 'password' => self::PASSWORD])
            ->assertOk()->json('data.challenge');
        $this->assertGuest('web');

        $this->app['auth']->forgetGuards();
        $this->withHeaders($spa)->postJson('/api/v1/two-factor-challenge', ['challenge' => $challenge, 'code' => $this->currentCode($secret)])
            ->assertOk()->assertJsonPath('data.email', 'ayse@example.test')->assertJsonMissingPath('data.token');
        $this->assertAuthenticatedAs($this->user->fresh(), 'web');
    }
}
