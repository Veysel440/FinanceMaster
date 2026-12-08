<?php

namespace Tests\Feature\Api;

use App\Models\User;
use ArrayObject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** API günlüğüne kimlik bilgisi, tek kullanımlık kod ya da belirteç yazılmamalı. */
class ApiLoggingTest extends TestCase
{
    use RefreshDatabase;

    /** @var ArrayObject<int, array{0: string, 1: string, 2: string, 3: array<string, mixed>}> */
    private ArrayObject $records;

    protected function setUp(): void
    {
        parent::setUp();
        $this->records = new ArrayObject;
        $records = $this->records;

        Log::shouldReceive('channel')->andReturnUsing(fn (string $name) => new class($name, $records)
        {
            /** @param  ArrayObject<int, mixed>  $records */
            public function __construct(private string $name, private ArrayObject $records) {}

            /** @param  array<int, mixed>  $args */
            public function __call(string $method, array $args): void
            {
                $this->records[] = [$this->name, $method, $args[0] ?? '', $args[1] ?? []];
            }
        });
    }

    /** API_REQUEST kaydının JSON hâli. */
    private function apiLog(): string
    {
        $entries = array_filter($this->records->getArrayCopy(), fn ($r) => $r[0] === 'api' && $r[2] === 'API_REQUEST');
        $this->assertNotEmpty($entries, 'API_REQUEST kaydı yazılmadı.');

        return (string) json_encode(array_values($entries));
    }

    public function test_two_factor_challenge_body_is_redacted(): void
    {
        $this->postJson('/api/v1/two-factor-challenge', [
            'challenge' => 'gizli-belirtec-'.str_repeat('a', 40),
            'code' => '493817',
            'recovery_code' => 'abcde-fghij',
        ]);

        $log = $this->apiLog();
        $this->assertStringNotContainsString('gizli-belirtec', $log);
        $this->assertStringNotContainsString('493817', $log);
        $this->assertStringNotContainsString('abcde-fghij', $log);
        $this->assertStringContainsString('[REDACTED]', $log);
    }

    public function test_two_factor_management_bodies_are_redacted(): void
    {
        $user = User::factory()->create(['password' => 'gizli-sifre-123']);

        $this->actingAs($user)->postJson('/api/v1/profile/two-factor/confirm', ['code' => '271828']);
        $this->actingAs($user)->deleteJson('/api/v1/profile/two-factor', ['password' => 'gizli-sifre-123', 'code' => 'kurta-rmakd']);

        $log = $this->apiLog();
        $this->assertStringNotContainsString('271828', $log);
        $this->assertStringNotContainsString('kurta-rmakd', $log);
        $this->assertStringNotContainsString('gizli-sifre-123', $log);
    }

    public function test_password_reset_and_email_confirmation_bodies_are_redacted(): void
    {
        $this->postJson('/api/v1/reset-password', [
            'email' => 'ayse@example.test', 'token' => 'sifirlama-belirteci-xyz',
            'password' => 'yeni-sifre-456', 'password_confirmation' => 'yeni-sifre-456',
        ]);
        $this->postJson('/api/v1/forgot-password', ['email' => 'unutkan@example.test']);
        $this->postJson('/api/v1/email-change/confirm', ['token' => 'eposta-belirteci-xyz']);

        $log = $this->apiLog();
        foreach (['sifirlama-belirteci-xyz', 'yeni-sifre-456', 'unutkan@example.test', 'eposta-belirteci-xyz'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
    }

    public function test_sms_bodies_are_never_logged(): void
    {
        $user = User::factory()->create();
        $sms = '****1234 kartinizla GIZLIMAGAZA isyerinde 987,65 TL harcama yapilmistir.';

        $this->actingAs($user)->postJson('/api/v1/sms/preview', ['messages' => [$sms]])->assertOk();
        $this->actingAs($user)->withHeader('Idempotency-Key', 'gunluk-sms-1')
            ->postJson('/api/v1/sms/commit', ['items' => [['message' => $sms, 'action' => 'record']]]);

        $log = $this->apiLog();
        $this->assertStringNotContainsString('GIZLIMAGAZA', $log);
        $this->assertStringNotContainsString('987,65', $log);
        $this->assertStringContainsString('[REDACTED]', $log);
    }

    public function test_sensitive_field_names_are_redacted_on_any_route(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/categories', ['name' => 'Market', 'type' => 'expense', 'code' => '112233', 'secret' => 'gizli-deger']);

        $log = $this->apiLog();
        $this->assertStringNotContainsString('112233', $log);
        $this->assertStringNotContainsString('gizli-deger', $log);
        // Serbest metin (ad) gizlenir; alan adı ve kişisel olmayan tür değeri kalır.
        $this->assertStringNotContainsString('Market', $log);
        $this->assertStringContainsString('"name":"[REDACTED]"', $log);
        $this->assertStringContainsString('"type":"expense"', $log);
    }

    public function test_query_string_values_are_not_logged_but_page_size_is(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/v1/transactions?search=kira+ay%C5%9Fe&per_page=5&account_id=7')->assertOk();

        $log = $this->apiLog();
        $this->assertStringNotContainsString('kira', $log);
        $this->assertStringContainsString('"search":"[REDACTED]"', $log);
        $this->assertStringContainsString('"per_page":"5"', $log);
        $this->assertStringContainsString('"account_id":"7"', $log);
        $this->assertStringNotContainsString('?search', $log, 'Tam adres yazılmaz.');
    }

    public function test_free_text_in_an_allowed_field_is_still_redacted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/categories', ['name' => 'X', 'type' => 'ayse@example.test', 'notes' => ['a' => 'gizli-not']]);

        $log = $this->apiLog();
        $this->assertStringNotContainsString('ayse@example.test', $log);
        $this->assertStringNotContainsString('gizli-not', $log);
        $this->assertStringContainsString('"notes":{"a":"[REDACTED]"}', $log);
    }
}
