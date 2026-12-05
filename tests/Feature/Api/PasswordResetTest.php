<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountSecurityNotification;
use App\Notifications\ResetPasswordNotification;
use App\Services\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->user = User::factory()->create(['email' => 'ayse@example.test', 'password' => 'eski-sifre-123', 'name' => 'Ayşe']);
    }

    private function forgot(string $email = 'ayse@example.test', string $ip = '10.0.0.1'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/v1/forgot-password', ['email' => $email]);
    }

    private function sentToken(): string
    {
        $token = null;
        Notification::assertSentTo($this->user, ResetPasswordNotification::class, function (ResetPasswordNotification $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        return (string) $token;
    }

    /** @param  array<string, mixed>  $overrides */
    private function reset(string $token, array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/reset-password', array_merge([
            'email' => 'ayse@example.test',
            'token' => $token,
            'password' => 'yeni-sifre-456',
            'password_confirmation' => 'yeni-sifre-456',
        ], $overrides));
    }

    public function test_forgot_sends_link_to_frontend_page(): void
    {
        $this->forgot()->assertOk();

        Notification::assertSentTo($this->user, ResetPasswordNotification::class, function (ResetPasswordNotification $n) {
            $url = $n->url($this->user->email);

            return str_starts_with($url, rtrim((string) config('app.frontend_url'), '/').'/sifre-yenile?')
                && str_contains($url, 'token='.rawurlencode($n->token))
                && str_contains($url, 'email=ayse%40example.test')
                && strlen($n->token) >= 40;
        });
    }

    public function test_response_does_not_reveal_whether_account_exists(): void
    {
        $known = $this->forgot('ayse@example.test')->assertOk()->json();
        $unknown = $this->forgot('kimse@example.test', '10.0.0.2')->assertOk()->json();

        $this->assertSame($known, $unknown);
        Notification::assertSentTimes(ResetPasswordNotification::class, 1);
    }

    public function test_token_is_stored_only_as_hash(): void
    {
        $this->forgot();
        $token = $this->sentToken();

        $row = DB::table('password_reset_tokens')->where('email', 'ayse@example.test')->first();
        $this->assertNotNull($row);
        $this->assertNotSame($token, $row->token);
        $this->assertTrue(Hash::check($token, $row->token));
    }

    public function test_second_request_within_a_minute_does_not_send_another_email(): void
    {
        $this->forgot()->assertOk();
        $this->forgot()->assertOk();

        Notification::assertSentTimes(ResetPasswordNotification::class, 1);
    }

    public function test_demo_account_never_gets_a_link(): void
    {
        $demo = User::factory()->create(['email' => 'demo-x@demo.financemaster.invalid']);
        $demo->forceFill(['is_demo' => true])->save();

        $this->forgot('demo-x@demo.financemaster.invalid')->assertOk();

        Notification::assertNothingSentTo($demo);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'demo-x@demo.financemaster.invalid']);
    }

    public function test_demo_account_password_cannot_be_reset_even_with_a_token(): void
    {
        $demo = User::factory()->create(['email' => 'demo-y@demo.financemaster.invalid', 'password' => 'demo-parola-1']);
        $demo->forceFill(['is_demo' => true])->save();
        $token = Password::broker()->createToken($demo);

        $this->reset($token, ['email' => 'demo-y@demo.financemaster.invalid'])->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertTrue(Hash::check('demo-parola-1', $demo->fresh()->password));
    }

    public function test_reset_changes_password_and_old_one_stops_working(): void
    {
        $this->forgot();
        $this->reset($this->sentToken())->assertOk();

        $this->assertTrue(Hash::check('yeni-sifre-456', $this->user->fresh()->password));
        $this->postJson('/api/v1/login', ['email' => 'ayse@example.test', 'password' => 'eski-sifre-123'])->assertUnprocessable();
        $this->postJson('/api/v1/login', ['email' => 'ayse@example.test', 'password' => 'yeni-sifre-456'])->assertOk();
    }

    public function test_reset_does_not_log_the_user_in(): void
    {
        $this->forgot();
        $response = $this->reset($this->sentToken())->assertOk();

        $this->assertArrayNotHasKey('data', $response->json());
        $this->assertGuest('web');
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_reset_signs_out_every_device(): void
    {
        config(['session.driver' => 'database']);
        $this->user->createToken('telefon');
        DB::table('sessions')->insert([
            'id' => 'oturum-1', 'user_id' => $this->user->id, 'ip_address' => '10.0.0.9',
            'user_agent' => 'test', 'payload' => '', 'last_activity' => time(),
        ]);
        $this->user->forceFill(['remember_token' => 'eski-hatirla'])->save();

        $this->forgot();
        $this->reset($this->sentToken())->assertOk();

        $this->assertSame(0, $this->user->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['user_id' => $this->user->id]);
        $this->assertNotSame('eski-hatirla', $this->user->fresh()->remember_token);
    }

    public function test_token_is_single_use(): void
    {
        $this->forgot();
        $token = $this->sentToken();

        $this->reset($token)->assertOk();
        $this->reset($token, ['password' => 'baska-sifre-789', 'password_confirmation' => 'baska-sifre-789'])
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertTrue(Hash::check('yeni-sifre-456', $this->user->fresh()->password));
    }

    public function test_expired_token_is_rejected(): void
    {
        $this->forgot();
        $token = $this->sentToken();

        $this->travel(61)->minutes();

        $this->reset($token)->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertTrue(Hash::check('eski-sifre-123', $this->user->fresh()->password));
    }

    public function test_wrong_token_and_unknown_email_get_the_same_answer(): void
    {
        $this->forgot();

        $wrong = $this->reset(str_repeat('a', 64))->assertUnprocessable()->json('errors');
        $unknown = $this->reset(str_repeat('a', 64), ['email' => 'kimse@example.test'])->assertUnprocessable()->json('errors');

        $this->assertSame($wrong, $unknown);
    }

    public function test_token_of_one_account_cannot_reset_another(): void
    {
        $other = User::factory()->create(['email' => 'mehmet@example.test', 'password' => 'mehmet-sifre-1']);
        $this->forgot();

        $this->reset($this->sentToken(), ['email' => 'mehmet@example.test'])->assertUnprocessable();
        $this->assertTrue(Hash::check('mehmet-sifre-1', $other->fresh()->password));
    }

    public function test_new_password_must_be_confirmed_and_long_enough(): void
    {
        $this->forgot();
        $token = $this->sentToken();

        $this->reset($token, ['password_confirmation' => 'farkli-sifre'])->assertJsonValidationErrors('password');
        $this->reset($token, ['password' => 'kisa', 'password_confirmation' => 'kisa'])->assertJsonValidationErrors('password');
        $this->assertTrue(Hash::check('eski-sifre-123', $this->user->fresh()->password));
    }

    public function test_reset_is_audited_and_user_is_notified_without_secrets(): void
    {
        $this->forgot();
        $token = $this->sentToken();
        $this->reset($token)->assertOk();

        $log = AuditLog::where('action', 'user.password_reset')->sole();
        $this->assertSame($this->user->id, $log->user_id);
        $raw = json_encode($log->getAttributes());
        $this->assertStringNotContainsString($token, (string) $raw);
        $this->assertStringNotContainsString('yeni-sifre-456', (string) $raw);

        Notification::assertSentTo($this->user, AccountSecurityNotification::class,
            fn (AccountSecurityNotification $n) => $n->event === AccountSecurityNotification::PASSWORD_RESET);
    }

    public function test_reset_keeps_two_factor_enabled(): void
    {
        $totp = app(Totp::class);
        $this->user->forceFill([
            'two_factor_secret' => $totp->generateSecret(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => [],
        ])->save();

        $this->forgot();
        $this->reset($this->sentToken())->assertOk();

        // E-postayı ele geçiren kişi şifreyi değiştirse bile ikinci adım istenir.
        $this->postJson('/api/v1/login', ['email' => 'ayse@example.test', 'password' => 'yeni-sifre-456'])
            ->assertOk()->assertJsonPath('data.two_factor', true);
    }

    public function test_forgot_is_limited_per_address_across_ips(): void
    {
        foreach (range(1, 5) as $i) {
            $this->forgot('ayse@example.test', "10.0.1.{$i}")->assertOk();
        }

        $this->forgot('ayse@example.test', '10.0.1.99')->assertTooManyRequests();
        $this->forgot('baska@example.test', '10.0.1.99')->assertOk();
    }

    public function test_forgot_is_limited_per_ip(): void
    {
        foreach (range(1, 5) as $i) {
            $this->forgot("kisi{$i}@example.test", '10.0.2.1')->assertOk();
        }

        $this->forgot('kisi6@example.test', '10.0.2.1')->assertTooManyRequests();
    }

    public function test_malformed_input_is_rejected_cleanly(): void
    {
        $this->postJson('/api/v1/forgot-password', ['email' => ['a@b.c']])->assertUnprocessable();
        $this->postJson('/api/v1/forgot-password', ['email' => 'adres-degil'])->assertUnprocessable();
        $this->postJson('/api/v1/reset-password', ['email' => ['x'], 'token' => ['y'], 'password' => 'x'])->assertUnprocessable();
    }

    public function test_profile_password_change_is_audited_and_notified(): void
    {
        $this->actingAs($this->user)->putJson('/api/v1/profile/password', [
            'current_password' => 'eski-sifre-123',
            'password' => 'yeni-sifre-456',
            'password_confirmation' => 'yeni-sifre-456',
        ])->assertOk();

        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->user->id, 'action' => 'user.password_changed']);
        Notification::assertSentTo($this->user, AccountSecurityNotification::class,
            fn (AccountSecurityNotification $n) => $n->event === AccountSecurityNotification::PASSWORD_CHANGED);
    }
}
