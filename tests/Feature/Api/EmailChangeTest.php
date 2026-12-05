<?php

namespace Tests\Feature\Api;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\EmailChangeRequestedNotification;
use App\Notifications\VerifyEmailChangeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EmailChangeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->user = User::factory()->create(['email' => 'eski@example.test', 'password' => 'sifre-12345', 'name' => 'Ayşe']);
    }

    private function requestChange(string $email = 'yeni@example.test', ?User $user = null): TestResponse
    {
        $user ??= $this->user;

        return $this->actingAs($user)->putJson('/api/v1/profile', [
            'name' => $user->name, 'email' => $email, 'current_password' => 'sifre-12345',
        ]);
    }

    /** Yeni adrese gönderilen bildirimdeki düz belirteç. */
    private function sentToken(string $email = 'yeni@example.test'): string
    {
        $token = null;
        Notification::assertSentOnDemand(VerifyEmailChangeNotification::class, function ($n, $channels, AnonymousNotifiable $notifiable) use ($email, &$token) {
            if (($notifiable->routes['mail'] ?? null) !== $email) {
                return false;
            }
            $token = $n->token;

            return true;
        });

        return (string) $token;
    }

    private function confirm(string $token): TestResponse
    {
        // Onay oturum gerektirmez: bağlantı başka bir cihazda açılabilir.
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/email-change/confirm', ['token' => $token]);
    }

    public function test_request_keeps_old_address_and_notifies_both_addresses(): void
    {
        $this->requestChange()->assertOk()->assertJsonPath('data.email_change_pending', true);

        $fresh = $this->user->fresh();
        $this->assertSame('eski@example.test', $fresh->email);
        $this->assertSame('yeni@example.test', $fresh->pending_email);

        $token = $this->sentToken();
        $this->assertSame(64, strlen($token));
        // Belirteç düz saklanmaz.
        $this->assertSame(hash('sha256', $token), $fresh->email_change_token);
        $this->assertStringContainsString(urlencode($token), (new VerifyEmailChangeNotification($token, 'x'))->url());

        Notification::assertSentTo($this->user, EmailChangeRequestedNotification::class, fn ($n) => $n->newEmail === 'yeni@example.test');
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->user->id, 'action' => 'user.email_change_requested']);
    }

    public function test_profile_shows_pending_email_but_never_the_token(): void
    {
        $this->requestChange();

        $response = $this->actingAs($this->user)->getJson('/api/v1/profile')->assertOk();
        $response->assertJsonPath('data.pending_email', 'yeni@example.test');
        $this->assertStringNotContainsString('email_change_token', $response->getContent());
        $this->assertStringNotContainsString((string) $this->user->fresh()->email_change_token, $response->getContent());
    }

    public function test_confirm_changes_address_revokes_tokens_and_notifies_old_address(): void
    {
        $this->user->createToken('telefon');
        $this->requestChange();
        $token = $this->sentToken();

        $this->confirm($token)->assertOk();

        $fresh = $this->user->fresh();
        $this->assertSame('yeni@example.test', $fresh->email);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertNull($fresh->pending_email);
        $this->assertNull($fresh->email_change_token);
        $this->assertSame(0, $fresh->tokens()->count());

        Notification::assertSentOnDemand(EmailChangedNotification::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'eski@example.test');
        $log = AuditLog::where('action', 'user.email_changed')->firstOrFail();
        $this->assertSame($this->user->id, $log->user_id);
        $this->assertSame(['email' => 'eski@example.test'], $log->before);
        $this->assertSame(['email' => 'yeni@example.test'], $log->after);
    }

    public function test_confirm_signs_out_browser_sessions_on_every_device(): void
    {
        // Canlıdaki gibi veritabanı oturumları: başka bir cihazdaki tarayıcı oturumu.
        config(['session.driver' => 'database']);
        $other = User::factory()->create();
        foreach ([[$this->user->id, 'laptop'], [$this->user->id, 'telefon'], [$other->id, 'baskasi']] as [$userId, $id]) {
            DB::table('sessions')->insert([
                'id' => str_pad($id, 40, 'x'), 'user_id' => $userId, 'ip_address' => '10.0.0.1',
                'user_agent' => 'test', 'payload' => base64_encode('a:0:{}'), 'last_activity' => now()->timestamp,
            ]);
        }
        $rememberBefore = $this->user->fresh()->getRememberToken();
        $this->requestChange();

        $this->confirm($this->sentToken())->assertOk();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->user->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $other->id)->count(), 'Başka kullanıcının oturumuna dokunulmaz.');
        $this->assertNotSame($rememberBefore, $this->user->fresh()->getRememberToken());
    }

    public function test_link_works_only_once(): void
    {
        $this->requestChange();
        $token = $this->sentToken();

        $this->confirm($token)->assertOk();
        $this->confirm($token)->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    public function test_expired_link_is_rejected_and_pending_change_is_cleared(): void
    {
        $this->requestChange();
        $token = $this->sentToken();

        $this->travel(61)->minutes();
        $this->confirm($token)->assertUnprocessable()->assertJsonValidationErrors('token');

        $fresh = $this->user->fresh();
        $this->assertSame('eski@example.test', $fresh->email);
        $this->assertNull($fresh->pending_email);
        $this->assertNull($fresh->email_change_token);
    }

    public function test_address_taken_meanwhile_is_rejected(): void
    {
        $this->requestChange();
        $token = $this->sentToken();
        User::factory()->create(['email' => 'yeni@example.test']);

        $this->confirm($token)->assertUnprocessable();

        $fresh = $this->user->fresh();
        $this->assertSame('eski@example.test', $fresh->email);
        $this->assertNull($fresh->pending_email);
    }

    public function test_new_request_invalidates_previous_link(): void
    {
        $this->requestChange('ilk@example.test');
        $first = $this->sentToken('ilk@example.test');
        $this->requestChange('ikinci@example.test');
        $second = $this->sentToken('ikinci@example.test');

        $this->confirm($first)->assertUnprocessable();
        $this->confirm($second)->assertOk();
        $this->assertSame('ikinci@example.test', $this->user->fresh()->email);
    }

    public function test_cancel_clears_pending_change_and_link(): void
    {
        $this->requestChange();
        $token = $this->sentToken();

        $this->actingAs($this->user)->deleteJson('/api/v1/profile/email-change')->assertOk();
        $this->assertNull($this->user->fresh()->pending_email);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.email_change_cancelled']);

        $this->confirm($token)->assertUnprocessable();
        $this->assertSame('eski@example.test', $this->user->fresh()->email);
    }

    public function test_cancel_requires_authentication(): void
    {
        $this->deleteJson('/api/v1/profile/email-change')->assertUnauthorized();
    }

    public function test_cannot_request_an_address_used_by_another_account(): void
    {
        User::factory()->create(['email' => 'dolu@example.test']);

        $this->requestChange('dolu@example.test')->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertNull($this->user->fresh()->pending_email);
        Notification::assertNothingSent();
    }

    public function test_wrong_password_sends_nothing(): void
    {
        $this->actingAs($this->user)->putJson('/api/v1/profile', [
            'name' => 'Ayşe', 'email' => 'yeni@example.test', 'current_password' => 'yanlis',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->assertNull($this->user->fresh()->pending_email);
        Notification::assertNothingSent();
    }

    public function test_malformed_or_unknown_tokens_are_rejected(): void
    {
        $this->requestChange();

        $this->confirm('kisa')->assertUnprocessable();
        $this->confirm(str_repeat('a', 64))->assertUnprocessable();
        $this->confirm(str_repeat('-', 64))->assertUnprocessable();
        $this->postJson('/api/v1/email-change/confirm', [])->assertUnprocessable();
        $this->assertSame('eski@example.test', $this->user->fresh()->email);
    }

    public function test_one_users_link_cannot_change_another_users_email(): void
    {
        $other = User::factory()->create(['email' => 'baska@example.test', 'password' => 'sifre-12345']);
        $this->requestChange('yeni@example.test');
        $token = $this->sentToken();

        $this->confirm($token)->assertOk();

        $this->assertSame('baska@example.test', $other->fresh()->email);
    }

    public function test_name_change_does_not_touch_email(): void
    {
        $this->actingAs($this->user)->putJson('/api/v1/profile', ['name' => 'Yeni Ad', 'email' => 'ESKI@example.test'])
            ->assertOk()->assertJsonPath('data.email_change_pending', false);

        $fresh = $this->user->fresh();
        $this->assertSame('Yeni Ad', $fresh->name);
        $this->assertSame('eski@example.test', $fresh->email);
        $this->assertNull($fresh->pending_email);
        Notification::assertNothingSent();
    }

    public function test_confirm_is_rate_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/email-change/confirm', ['token' => str_repeat('b', 64)])->assertUnprocessable();
        }
        $this->postJson('/api/v1/email-change/confirm', ['token' => str_repeat('b', 64)])->assertTooManyRequests();
    }
}
