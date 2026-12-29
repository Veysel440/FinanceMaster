<?php

namespace Tests\Feature\Api;

use App\Actions\Demo\StartDemoSession;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Services\Cards\CardOverview;
use App\Services\Demo\DemoData;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Demo modu: her ziyaretçiye örnek verili, geçici ve yalıtılmış bir hesap.
 * Testler özellikle kötüye kullanım yollarını dener: mod kapalıyken erişim,
 * toplu hesap açma, başka ziyaretçinin verisine erişim, e-posta gönderme,
 * dosya yükleme ve gerçek hesapların yanlışlıkla silinmesi.
 */
class DemoModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['demo.enabled' => true, 'demo.ttl_hours' => 24, 'demo.max_active' => 200]);
    }

    /** Demo başlatır ve Bearer token ile istek atmaya hazır kullanıcıyı döner. */
    private function startDemo(string $ip = '10.0.0.1'): array
    {
        $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/demo')->assertCreated();
        $token = $response->json('data.token');
        $this->assertIsString($token);

        return [User::findOrFail($response->json('data.user.id')), $token];
    }

    private function asToken(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    // --- Açma / kapama ---

    public function test_demo_is_disabled_by_default(): void
    {
        config(['demo.enabled' => false]);

        $this->getJson('/api/v1/demo')->assertOk()->assertJsonPath('data.enabled', false);
        $this->postJson('/api/v1/demo')->assertNotFound();
        $this->assertSame(0, User::count());
    }

    public function test_status_reports_enabled_and_lifetime(): void
    {
        $this->getJson('/api/v1/demo')
            ->assertOk()
            ->assertExactJson(['data' => ['enabled' => true, 'ttl_hours' => 24]]);
    }

    // --- Hesap ve veri ---

    public function test_visitor_gets_a_fresh_account_with_sample_data(): void
    {
        [$user, $token] = $this->startDemo();

        $this->assertTrue($user->is_demo);
        $this->assertStringEndsWith('@'.StartDemoSession::EMAIL_DOMAIN, $user->email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(6, Account::where('user_id', $user->id)->count());
        $this->assertGreaterThan(50, Transaction::where('user_id', $user->id)->count());
        $this->assertGreaterThan(0, Transfer::where('user_id', $user->id)->count());
        $this->assertSame(3, Goal::where('user_id', $user->id)->count());
        $this->assertGreaterThan(0, Budget::where('user_id', $user->id)->count());
        $this->assertSame(1, AuditLog::where('user_id', $user->id)->where('action', 'user.demo_started')->count());

        $this->asToken($token)->getJson('/api/v1/profile')
            ->assertOk()
            ->assertJsonPath('data.is_demo', true)
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.email_change_token');
        $this->asToken($token)->getJson('/api/v1/transactions')->assertOk();
    }

    public function test_spa_request_gets_a_session_and_no_token(): void
    {
        $response = $this->withHeaders(['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/login'])
            ->postJson('/api/v1/demo')
            ->assertCreated()
            ->assertJsonMissingPath('data.token');

        $this->assertTrue($response->json('data.is_demo'));
        $this->assertAuthenticatedAs(User::findOrFail($response->json('data.id')), 'web');
    }

    public function test_demo_password_is_random_and_unknown(): void
    {
        [$first] = $this->startDemo('10.0.0.1');
        [$second] = $this->startDemo('10.0.0.2');

        // Parola hiçbir yerde dönmez; iki hesabın parolası da farklı ve tahmin edilemez.
        $this->assertNotSame($first->password, $second->password);
        $this->assertFalse(Hash::check('', $first->password));
        $this->postJson('/api/v1/login', ['email' => $first->email, 'password' => 'demo'])->assertUnprocessable();
    }

    public function test_visitors_are_isolated_from_each_other(): void
    {
        [$alice, $aliceToken] = $this->startDemo('10.0.0.1');
        [$bob] = $this->startDemo('10.0.0.2');

        $this->assertNotSame($alice->id, $bob->id);
        $bobTransaction = Transaction::where('user_id', $bob->id)->firstOrFail();
        $bobAccount = Account::where('user_id', $bob->id)->firstOrFail();

        $this->asToken($aliceToken)->getJson("/api/v1/transactions/{$bobTransaction->id}")->assertNotFound();
        $this->asToken($aliceToken)->deleteJson("/api/v1/transactions/{$bobTransaction->id}")->assertNotFound();
        $this->asToken($aliceToken)->getJson("/api/v1/accounts/{$bobAccount->id}")->assertNotFound();
        $ids = collect($this->asToken($aliceToken)->getJson('/api/v1/transactions?per_page=100')->json('data'))->pluck('id');
        $this->assertNotContains($bobTransaction->id, $ids);
    }

    public function test_demo_flag_cannot_be_set_through_registration(): void
    {
        $this->postJson('/api/v1/register', [
            'name' => 'Saldırgan', 'email' => 'a@example.com',
            'password' => 'Guclu-Parola-2026', 'password_confirmation' => 'Guclu-Parola-2026',
            'is_demo' => true,
        ])->assertCreated();

        $this->assertFalse(User::where('email', 'a@example.com')->firstOrFail()->is_demo);
    }

    public function test_demo_flag_cannot_be_removed_through_settings(): void
    {
        [$user, $token] = $this->startDemo();

        $this->asToken($token)->putJson('/api/v1/settings', ['currency' => 'USD', 'locale' => 'en', 'is_demo' => false])->assertOk();

        $this->assertTrue($user->fresh()->is_demo);
    }

    // --- Kötüye kullanım sınırları ---

    public function test_demo_creation_is_rate_limited_per_ip(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->startDemo('10.0.0.9');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->postJson('/api/v1/demo')->assertTooManyRequests();
        // Başka bir IP etkilenmez.
        $this->startDemo('10.0.0.10');
    }

    public function test_capacity_limit_stops_mass_account_creation(): void
    {
        config(['demo.max_active' => 2]);
        $this->startDemo('10.0.0.1');
        $this->startDemo('10.0.0.2');

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.3'])->postJson('/api/v1/demo')->assertStatus(503);
        $this->assertSame(2, User::where('is_demo', true)->count());
    }

    public function test_expired_demo_accounts_do_not_count_toward_capacity(): void
    {
        config(['demo.max_active' => 1]);
        [$old] = $this->startDemo('10.0.0.1');
        $old->forceFill(['created_at' => now()->subHours(25), 'demo_claimed_at' => now()->subHours(25)])->save();

        $this->startDemo('10.0.0.2');
    }

    public function test_demo_account_cannot_change_email_password_or_photo(): void
    {
        Storage::fake('public');
        Notification::fake();
        [$user, $token] = $this->startDemo();

        $calls = [
            fn () => $this->asToken($token)->putJson('/api/v1/profile', ['name' => 'X', 'email' => 'kurban@example.com', 'current_password' => 'x']),
            fn () => $this->asToken($token)->putJson('/api/v1/profile/password', ['current_password' => 'x', 'password' => 'Yeni-Parola-2026', 'password_confirmation' => 'Yeni-Parola-2026']),
            fn () => $this->asToken($token)->post('/api/v1/profile/photo', ['photo' => UploadedFile::fake()->create('a.jpg', 10, 'image/jpeg')], ['Accept' => 'application/json']),
            fn () => $this->asToken($token)->deleteJson('/api/v1/profile/photo'),
            fn () => $this->asToken($token)->deleteJson('/api/v1/profile/email-change'),
        ];
        foreach ($calls as $call) {
            $call()->assertForbidden()->assertJsonPath('code', 'demo_restricted');
        }

        $fresh = $user->fresh();
        $this->assertSame($user->email, $fresh->email);
        $this->assertNull($fresh->pending_email);
        $this->assertSame($user->password, $fresh->password);
        $this->assertNull($fresh->profile_photo);
        Notification::assertNothingSent();
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_restrictions_do_not_affect_regular_users(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/v1/profile', ['name' => 'Yeni Ad', 'email' => $user->email])
            ->assertOk();
        $this->assertSame('Yeni Ad', $user->fresh()->name);
    }

    public function test_demo_account_never_receives_email(): void
    {
        Event::fake([MessageSending::class]);
        [$user] = $this->startDemo();

        $user->notify(new EmailChangedNotification('yeni@example.com', $user->name));
        Event::assertNotDispatched(MessageSending::class);

        // Kontrol: aynı bildirim gerçek kullanıcıya gider.
        User::factory()->create()->notify(new EmailChangedNotification('yeni@example.com', 'Ad'));
        Event::assertDispatched(MessageSending::class);
    }

    public function test_monthly_summary_skips_demo_accounts(): void
    {
        $this->startDemo();
        User::factory()->create(['created_at' => now()->subMonths(2)]);

        $this->artisan('finance:send-monthly-summaries')
            ->expectsOutputToContain('1 kullanıcının')
            ->assertSuccessful();
    }

    // --- Temizlik ---

    public function test_logout_deletes_the_demo_account_and_its_data(): void
    {
        [$user, $token] = $this->startDemo();

        $this->asToken($token)->postJson('/api/v1/logout')->assertOk();

        $this->assertNull(User::find($user->id));
        $this->assertSame(0, Transaction::where('user_id', $user->id)->count());
        $this->assertSame(0, AuditLog::where('user_id', $user->id)->count());
        $this->asToken($token)->getJson('/api/v1/profile')->assertUnauthorized();
    }

    public function test_regular_user_logout_deletes_nothing(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('t')->plainTextToken;

        $this->asToken($token)->postJson('/api/v1/logout')->assertOk();

        $this->assertNotNull(User::find($user->id));
    }

    public function test_prune_removes_only_expired_demo_accounts(): void
    {
        [$expired] = $this->startDemo('10.0.0.1');
        [$fresh] = $this->startDemo('10.0.0.2');
        $expired->forceFill(['created_at' => now()->subHours(25), 'demo_claimed_at' => now()->subHours(25)])->save();
        $oldRealUser = User::factory()->create(['created_at' => now()->subYears(2)]);
        $sharedCategory = Category::where('is_default', true)->firstOrFail();

        $this->artisan('finance:prune-demo-users')->expectsOutputToContain('1 demo hesabı ve 0 eski havuz hesabı silindi')->assertSuccessful();

        $this->assertNull(User::find($expired->id));
        foreach ([Account::class, Transaction::class, Transfer::class, Budget::class, Goal::class, GoalContribution::class, AuditLog::class] as $model) {
            $this->assertSame(0, $model::where('user_id', $expired->id)->count(), $model);
        }
        $this->assertSame(0, Category::where('user_id', $expired->id)->count());
        $this->assertSame(0, $expired->notifications()->count());

        $this->assertNotNull(User::find($fresh->id));
        $this->assertGreaterThan(0, Transaction::where('user_id', $fresh->id)->count());
        $this->assertNotNull(User::find($oldRealUser->id), 'Gerçek hesaplar asla silinmez.');
        $this->assertNotNull($sharedCategory->fresh(), 'Ortak varsayılan kategoriler silinmez.');
    }

    /** Ödeme ekstreye bağlı değilken kart artıya geçiyor, "Borç ₺0,00" görünüyordu. */
    #[DataProvider('demoDays')]
    public function test_demo_cards_owe_what_was_spent_after_the_last_paid_statement(string $day, bool $paid): void
    {
        $this->travelTo($day.' 10:00:00');
        CarbonImmutable::setTestNow($day.' 10:00:00');
        $user = User::factory()->create(['currency' => 'TRY']);
        app(DemoData::class)->populate($user);

        $cards = array_column(app(CardOverview::class)->forUser($user->id)['cards'], null, 'name');

        foreach ($cards as $name => $card) {
            $unpaid = $card['last_statement']['remaining_minor'];
            $this->assertSame(0, $card['credit_minor'], "{$name} artıda olmamalı.");
            $this->assertSame(0, $card['overdue_minor'], "{$name} gecikmiş görünmemeli.");
            $this->assertSame($card['current_period']['spent_minor'] + $unpaid, $card['debt_minor'], $name);
        }
        $main = $cards['Kredi kartı'];
        $this->assertGreaterThan(0, $main['last_statement']['amount_minor']);
        $this->assertGreaterThan(0, $main['debt_minor']);
        $this->assertSame($paid, $main['last_statement']['remaining_minor'] === 0);
    }

    /** @return array<string, array{string, bool}> */
    public static function demoDays(): array
    {
        return [
            'ödeme sonrası' => ['2026-12-29', true], 'kesim ile ödeme arası' => ['2026-12-18', false],
            'ödeme günü' => ['2026-12-22', true], 'ay başı ve kısa ay' => ['2027-03-01', true],
        ];
    }

    public function test_demo_seeder_still_builds_the_fixed_demo_account(): void
    {
        $this->seed(DemoSeeder::class);
        $user = User::where('email', DemoSeeder::EMAIL)->firstOrFail();

        $this->assertFalse($user->is_demo, 'Sabit demo hesabı geçici değildir, temizlenmez.');
        $this->assertSame(6, Account::where('user_id', $user->id)->count());

        // İkinci çalıştırma veriyi çoğaltmaz.
        $count = Transaction::where('user_id', $user->id)->count();
        $this->seed(DemoSeeder::class);
        $this->assertSame($count, Transaction::where('user_id', $user->id)->count());
    }
}
