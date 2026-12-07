<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Demo\DemoPool;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Hazır demo havuzu: ziyaretçi beklemesin diye hesaplar önceden hazırlanır.
 * Testler havuzun kimseye iki kez hesap vermediğini, eski ya da kapalı moddaki
 * hesapları dağıtmadığını, kapasite sınırını aşmadığını ve gerçek hesaplara
 * dokunmadığını doğrular.
 */
class DemoPoolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['demo.enabled' => true, 'demo.ttl_hours' => 24, 'demo.max_active' => 200, 'demo.pool_size' => 2]);
    }

    private function pool(): DemoPool
    {
        return app(DemoPool::class);
    }

    /** @return Collection<int, User> */
    private function poolUsers()
    {
        return User::where('is_demo', true)->whereNull('demo_claimed_at')->get();
    }

    private function startDemo(string $ip, array $body = []): User
    {
        $this->app['auth']->forgetGuards();
        $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/v1/demo', $body)
            ->assertCreated();

        return User::findOrFail($response->json('data.user.id'));
    }

    public function test_fill_prepares_accounts_up_to_pool_size_without_overfilling(): void
    {
        $this->artisan('finance:demo-pool')->expectsOutputToContain('2 demo hesabı hazırlandı')->assertSuccessful();
        $this->artisan('finance:demo-pool')->expectsOutputToContain('0 demo hesabı hazırlandı')->assertSuccessful();

        $pool = $this->poolUsers();
        $this->assertCount(2, $pool);
        foreach ($pool as $user) {
            $this->assertTrue($user->is_demo);
            $this->assertStringEndsWith('@'.DemoPool::EMAIL_DOMAIN, $user->email);
            $this->assertSame(5, Account::where('user_id', $user->id)->count());
            $this->assertGreaterThan(50, Transaction::where('user_id', $user->id)->count());
        }
    }

    public function test_visitor_gets_a_prepared_account_instead_of_waiting(): void
    {
        $this->pool()->fill();
        $prepared = $this->poolUsers()->pluck('id')->all();

        $user = $this->startDemo('10.1.0.1');

        $this->assertContains($user->id, $prepared);
        $this->assertNotNull($user->demo_claimed_at);
        $this->assertCount(1, $this->poolUsers());
        // Havuz yeni hesap açmadı: toplam demo hesabı hâlâ havuz kadar.
        $this->assertSame(2, User::where('is_demo', true)->count());

        $log = AuditLog::where('user_id', $user->id)->where('action', 'user.demo_started')->sole();
        $this->assertSame('10.1.0.1', $log->ip);
    }

    public function test_claimed_account_takes_the_visitor_language(): void
    {
        $this->pool()->fill();

        $user = $this->startDemo('10.1.0.2', ['locale' => 'en']);

        $this->assertSame('en', $user->locale);
        $this->assertSame('Demo User', $user->name);
    }

    public function test_each_visitor_gets_a_different_account(): void
    {
        $this->pool()->fill();

        $first = $this->startDemo('10.1.0.3');
        $second = $this->startDemo('10.1.0.4');

        $this->assertNotSame($first->id, $second->id);
        $this->assertCount(0, $this->poolUsers());
    }

    public function test_empty_pool_falls_back_to_creating_an_account(): void
    {
        $this->assertCount(0, $this->poolUsers());

        $user = $this->startDemo('10.1.0.5');

        $this->assertNotNull($user->demo_claimed_at);
        $this->assertGreaterThan(50, Transaction::where('user_id', $user->id)->count());
        $this->assertCount(0, $this->poolUsers());
    }

    public function test_accounts_prepared_on_an_earlier_day_are_not_handed_out_and_get_removed(): void
    {
        $this->pool()->fill();
        $stale = $this->poolUsers();
        foreach ($stale as $user) {
            $user->forceFill(['created_at' => now()->subDay()->startOfDay()])->save();
        }

        $user = $this->startDemo('10.1.0.6');
        $this->assertNotContains($user->id, $stale->pluck('id')->all(), 'Tarihleri eskimiş hesap verilmemeli.');

        $this->artisan('finance:demo-pool')
            ->expectsOutputToContain('2 demo hesabı hazırlandı, 2 eski havuz hesabı silindi')
            ->assertSuccessful();
        foreach ($stale as $old) {
            $this->assertNull(User::find($old->id));
            $this->assertSame(0, Transaction::where('user_id', $old->id)->count());
        }
        $this->assertNotNull(User::find($user->id), 'Ziyaretçideki hesap silinmez.');
    }

    public function test_pool_accounts_do_not_count_toward_capacity(): void
    {
        config(['demo.max_active' => 1, 'demo.pool_size' => 3]);
        $this->pool()->fill();

        $this->startDemo('10.1.0.7');

        // Kapasite yalnızca ziyaretçiye verilmiş hesapları sayar.
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.8'])->postJson('/api/v1/demo')->assertStatus(503);
        $this->assertCount(2, $this->poolUsers());
    }

    public function test_lifetime_counts_from_hand_out_not_from_preparation(): void
    {
        $this->pool()->fill();
        $user = $this->startDemo('10.1.0.9');
        // Hesap 23 saat önce hazırlanmış olsa da ziyaretçi onu az önce aldı.
        $user->forceFill(['created_at' => now()->subHours(23)])->save();
        $this->travel(2)->hours();

        $this->artisan('finance:prune-demo-users')->assertSuccessful();

        $this->assertNotNull(User::find($user->id));
    }

    public function test_disabled_demo_empties_the_pool_and_prepares_nothing(): void
    {
        $this->pool()->fill();
        $real = User::factory()->create();
        config(['demo.enabled' => false]);

        $this->artisan('finance:demo-pool')
            ->expectsOutputToContain('0 demo hesabı hazırlandı, 2 eski havuz hesabı silindi')
            ->assertSuccessful();

        $this->assertSame(0, User::where('is_demo', true)->count());
        $this->assertNotNull(User::find($real->id), 'Gerçek hesaplar asla silinmez.');
        $this->postJson('/api/v1/demo')->assertNotFound();
    }

    public function test_pool_accounts_cannot_be_used_to_sign_in(): void
    {
        $this->pool()->fill();
        $user = $this->poolUsers()->first();

        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'demo'])->assertUnprocessable();
        $this->postJson('/api/v1/forgot-password', ['email' => $user->email]);
        $this->assertNull($user->fresh()->demo_claimed_at);
    }
}
