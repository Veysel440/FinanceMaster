<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;
use Throwable;

/** Günlük dosyaları hesapla birlikte silinmez: kullanıcının verisi oraya hiç yazılmaz. */
class LogPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = storage_path('logs/test-gizlilik-'.getmypid().'.log');
        @unlink($this->path);
        $single = ['driver' => 'single', 'path' => $this->path, 'level' => 'debug'];
        config(['logging.default' => 'single', 'logging.channels.single' => $single, 'logging.channels.error_log' => $single, 'logging.channels.financial' => $single]);
        foreach (['single', 'error_log', 'financial'] as $channel) {
            Log::forgetChannel($channel);
        }
    }

    protected function tearDown(): void
    {
        foreach (['single', 'error_log', 'financial'] as $channel) {
            Log::forgetChannel($channel);
        }
        @unlink($this->path);
        parent::tearDown();
    }

    public function test_database_error_is_logged_without_the_users_values(): void
    {
        $user = User::factory()->create(['email' => 'gizli@example.test']);
        try {
            DB::table('users')->insert(['name' => 'Gizli Ad', 'email' => $user->email, 'password' => 'x']);
            $this->fail('Yinelenen kayıt hatası bekleniyordu.');
        } catch (Throwable $e) {
            app(ExceptionHandler::class)->report($e);
            // Sarılmış hata da aynı: asıl ileti zincirin içindedir.
            app(ExceptionHandler::class)->report(new RuntimeException($e->getMessage(), 0, $e));
        }

        $log = (string) file_get_contents($this->path);
        $this->assertStringContainsString('SQLSTATE 23000 1062', $log);
        $this->assertStringContainsString('insert into `users`', $log);
        $this->assertStringNotContainsString('gizli@example.test', $log);
        $this->assertStringNotContainsString('Gizli Ad', $log);
    }

    public function test_exception_log_has_the_path_but_not_the_query_string(): void
    {
        $this->app->instance('request', Request::create('https://finans.example.test/sifre-sifirla?token=GIZLI-BELIRTEC&email=a@b.test'));

        app(ExceptionHandler::class)->report(new RuntimeException('bozuldu'));

        $log = (string) file_get_contents($this->path);
        $this->assertStringContainsString('bozuldu', $log);
        $this->assertStringContainsString('sifre-sifirla', $log);
        $this->assertStringNotContainsString('GIZLI-BELIRTEC', $log);
        $this->assertStringNotContainsString('a@b.test', $log);
    }

    public function test_stack_traces_do_not_carry_arguments(): void
    {
        $this->assertSame('1', ini_get('zend.exception_ignore_args'));
    }

    public function test_financial_log_has_no_amounts_or_descriptions(): void
    {
        $user = User::factory()->create(['currency' => 'TRY']);
        [$from, $to] = array_map(fn (string $name) => Account::create(['user_id' => $user->id, 'name' => $name, 'type' => 'bank', 'currency' => 'TRY', 'opening_balance' => '100000']), ['Banka', 'Birikim']);
        $category = Category::create(['user_id' => $user->id, 'name' => 'Sağlık']);
        $this->actingAs($user);
        $body = ['account_id' => $from->id, 'category_id' => $category->id, 'type' => 'expense', 'amount' => '4321.98', 'date' => '2026-01-05', 'description' => 'Özel muayenehane'];
        $id = $this->postJson('/api/v1/transactions', $body, ['Idempotency-Key' => 'log-1'])->assertCreated()->json('data.id');
        $this->putJson('/api/v1/transactions/'.$id, [...$body, 'amount' => '5432.10'])->assertOk();
        $this->postJson('/api/v1/transfers', ['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => '7654.32', 'date' => '2026-01-06', 'description' => 'Kira payı'], ['Idempotency-Key' => 'log-2'])->assertCreated();

        $log = (string) file_get_contents($this->path);
        foreach (['TRANSACTION_CREATED', 'TRANSACTION_UPDATED', 'TRANSFER_CREATED'] as $event) {
            $this->assertStringContainsString($event, $log);
        }
        foreach (['4321', '5432', '7654', 'muayenehane', 'Kira'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
    }
}
