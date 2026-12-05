<?php

namespace Tests\Feature\Api;

use App\Actions\Users\DeleteAccount;
use App\Models\User;
use App\Notifications\AccountDeletedNotification;
use App\Notifications\AccountDeletionScheduledNotification;
use App\Notifications\AccountSecurityNotification;
use App\Services\AuditLogger;
use App\Services\Auth\Totp;
use App\Services\Demo\DemoData;
use App\Services\Users\AccountEraser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'gizli-sifre-123';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['accounts.deletion_grace_days' => 7]);
        $this->user = User::factory()->create(['email' => 'ayse@example.test', 'password' => self::PASSWORD, 'name' => 'Ayşe']);
    }

    /** @param  array<string, string>  $extra */
    private function requestDeletion(array $extra = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->user)
            ->postJson('/api/v1/profile/deletion', $extra + ['password' => self::PASSWORD]);
    }

    private function runScheduler(): void
    {
        $this->artisan('finance:delete-scheduled-accounts')->assertSuccessful();
    }

    public function test_requires_current_password(): void
    {
        $this->postJson('/api/v1/profile/deletion', ['password' => self::PASSWORD])->assertUnauthorized();
        $this->requestDeletion(['password' => 'yanlis'])->assertJsonValidationErrors('password');

        $this->assertNull($this->user->fresh()->deletion_scheduled_at);
    }

    public function test_request_schedules_deletion_after_grace_period(): void
    {
        $response = $this->requestDeletion()->assertAccepted()->assertJsonPath('data.deleted', false);

        $scheduled = $this->user->fresh()->deletion_scheduled_at;
        $this->assertNotNull($scheduled);
        $this->assertTrue($scheduled->between(now()->addDays(7)->subMinute(), now()->addDays(7)));
        $this->assertSame($scheduled->toIso8601String(), $response->json('data.deletion_scheduled_for'));

        $this->actingAs($this->user)->getJson('/api/v1/profile')
            ->assertJsonPath('data.deletion_scheduled_for', $scheduled->toIso8601String());
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->user->id, 'action' => 'user.deletion_scheduled']);
        Notification::assertSentTo($this->user, AccountDeletionScheduledNotification::class,
            fn (AccountDeletionScheduledNotification $n) => $n->scheduledFor->equalTo($scheduled));
    }

    public function test_repeated_request_does_not_extend_or_resend(): void
    {
        $first = $this->requestDeletion()->json('data.deletion_scheduled_for');
        $this->travel(2)->days();
        $second = $this->requestDeletion()->assertAccepted()->json('data.deletion_scheduled_for');

        $this->assertSame($first, $second);
        Notification::assertSentToTimes($this->user, AccountDeletionScheduledNotification::class, 1);
    }

    public function test_account_keeps_working_during_grace_period(): void
    {
        $this->requestDeletion();
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/login', ['email' => 'ayse@example.test', 'password' => self::PASSWORD])->assertOk();
        $this->actingAs($this->user)->postJson('/api/v1/profile/export', ['password' => self::PASSWORD])->assertOk();
    }

    public function test_cancel_keeps_the_account(): void
    {
        $this->requestDeletion();

        $this->actingAs($this->user)->deleteJson('/api/v1/profile/deletion')->assertOk()->assertJsonPath('data.cancelled', true);
        $this->assertNull($this->user->fresh()->deletion_scheduled_at);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->user->id, 'action' => 'user.deletion_cancelled']);
        Notification::assertSentTo($this->user, AccountSecurityNotification::class,
            fn (AccountSecurityNotification $n) => $n->event === AccountSecurityNotification::DELETION_CANCELLED);

        $this->travel(8)->days();
        $this->runScheduler();
        $this->assertModelExists($this->user);
    }

    public function test_cancel_without_pending_request_is_harmless(): void
    {
        $this->actingAs($this->user)->deleteJson('/api/v1/profile/deletion')->assertOk()->assertJsonPath('data.cancelled', false);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.deletion_cancelled']);
    }

    public function test_scheduler_deletes_only_after_grace_period(): void
    {
        app(DemoData::class)->populate($this->user, 3);
        $this->requestDeletion();

        $this->travel(6)->days();
        $this->runScheduler();
        $this->assertModelExists($this->user);

        $this->travel(1)->days();
        $this->travel(1)->minutes();
        $this->runScheduler();

        $this->assertModelMissing($this->user);
        $this->assertSame(0, DB::table('transactions')->where('user_id', $this->user->id)->count());
        $this->assertSame(0, DB::table('audit_logs')->where('user_id', $this->user->id)->count());
        Notification::assertSentOnDemand(AccountDeletedNotification::class,
            fn ($n, $channels, AnonymousNotifiable $to) => ($to->routes['mail'] ?? null) === 'ayse@example.test' && $n->name === 'Ayşe');
    }

    public function test_scheduler_leaves_other_accounts_alone(): void
    {
        $other = User::factory()->create();
        $otherPending = User::factory()->create(['password' => self::PASSWORD]);
        $this->requestDeletion();
        $this->travel(3)->days();
        $this->requestDeletion(user: $otherPending);

        $this->travel(5)->days();
        $this->runScheduler();

        $this->assertModelMissing($this->user);
        $this->assertModelExists($other);
        $this->assertModelExists($otherPending);
    }

    public function test_scheduler_skips_demo_accounts(): void
    {
        $demo = User::factory()->create();
        $demo->forceFill(['is_demo' => true, 'deletion_scheduled_at' => now()->subDay()])->save();

        $this->runScheduler();

        $this->assertModelExists($demo);
    }

    public function test_one_failing_account_does_not_stop_the_others(): void
    {
        $bad = User::factory()->create();
        $good = User::factory()->create();
        foreach ([$bad, $good] as $u) {
            $u->forceFill(['deletion_scheduled_at' => now()->subMinute()])->save();
        }

        $real = new DeleteAccount(app(AccountEraser::class), app(AuditLogger::class));
        $this->mock(DeleteAccount::class, function ($mock) use ($bad, $real) {
            $mock->shouldReceive('eraseIfDue')->andReturnUsing(
                fn (User $u) => $u->id === $bad->id ? throw new RuntimeException('veritabanı hatası') : $real->eraseIfDue($u),
            );
        });

        $this->artisan('finance:delete-scheduled-accounts')->assertFailed();

        $this->assertModelExists($bad);
        $this->assertModelMissing($good);
    }

    public function test_two_factor_users_must_also_give_a_code(): void
    {
        $totp = app(Totp::class);
        $secret = $totp->generateSecret();
        $this->user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => []])->save();

        $this->requestDeletion()->assertJsonValidationErrors('code');
        $this->requestDeletion(['code' => '000000'])->assertJsonValidationErrors('code');
        $this->assertNull($this->user->fresh()->deletion_scheduled_at);

        $this->requestDeletion(['code' => $totp->codeAt($secret, $totp->step())])->assertAccepted();
    }

    public function test_zero_grace_period_deletes_immediately_and_ends_the_session(): void
    {
        config(['accounts.deletion_grace_days' => 0]);
        $token = $this->user->createToken('telefon')->plainTextToken;
        app(DemoData::class)->populate($this->user, 4);

        $this->requestDeletion()->assertOk()->assertJsonPath('data.deleted', true);

        $this->assertModelMissing($this->user);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $this->user->id)->count());
        Notification::assertSentOnDemand(AccountDeletedNotification::class);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/profile')->assertUnauthorized();
    }

    public function test_spa_session_is_closed_after_immediate_deletion(): void
    {
        config(['accounts.deletion_grace_days' => 0]);
        $spa = ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/profile'];

        $this->withHeaders($spa)->postJson('/api/v1/login', ['email' => 'ayse@example.test', 'password' => self::PASSWORD])->assertOk();
        $this->assertAuthenticated('web');

        $this->withHeaders($spa)->postJson('/api/v1/profile/deletion', ['password' => self::PASSWORD])->assertOk();

        $this->assertGuest('web');
        $this->assertModelMissing($this->user);
    }

    public function test_email_can_be_registered_again_after_deletion(): void
    {
        config(['accounts.deletion_grace_days' => 0]);
        $this->requestDeletion()->assertOk();
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/v1/register', [
            'name' => 'Yeni Ayşe', 'email' => 'ayse@example.test',
            'password' => 'yepyeni-sifre-1', 'password_confirmation' => 'yepyeni-sifre-1',
        ])->assertCreated();
    }

    public function test_demo_account_cannot_request_or_cancel_deletion(): void
    {
        $demo = User::factory()->create(['password' => self::PASSWORD]);
        $demo->forceFill(['is_demo' => true])->save();

        $this->requestDeletion(user: $demo)->assertForbidden();
        $this->actingAs($demo)->deleteJson('/api/v1/profile/deletion')->assertForbidden();
    }

    public function test_deletion_scheduled_at_cannot_be_mass_assigned(): void
    {
        $this->actingAs($this->user)->putJson('/api/v1/profile', [
            'name' => 'Ayşe', 'email' => 'ayse@example.test', 'deletion_scheduled_at' => now()->subDay()->toDateTimeString(),
        ])->assertOk();

        $this->assertNull($this->user->fresh()->deletion_scheduled_at);
    }

    /**
     * Kuyrukta bekleyen bir bildirimin alıcısı bu arada silinirse Laravel
     * alıcıları koleksiyon olarak geri yükler (findMany) ve silineni atlar:
     * e-posta gitmez, iş hata vermez, failed_jobs'a kişisel veri düşmez.
     * Çerçeve bu davranışı değiştirirse bu test haber verir.
     */
    public function test_queued_notifications_of_a_deleted_account_are_dropped_not_failed(): void
    {
        config(['queue.default' => 'database']);
        Notification::swap(new ChannelManager($this->app));
        $this->user->notify(new AccountSecurityNotification(AccountSecurityNotification::PASSWORD_CHANGED));
        $this->assertSame(1, DB::table('jobs')->count());

        app(AccountEraser::class)->erase($this->user);
        $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true]);

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());
    }
}
