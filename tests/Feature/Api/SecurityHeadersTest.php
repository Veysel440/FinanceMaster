<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_api_responses_carry_security_headers(): void
    {
        $this->getJson('/api/v1/demo')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_error_responses_also_carry_them(): void
    {
        $this->getJson('/api/v1/profile')
            ->assertUnauthorized()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');

        $this->postJson('/api/v1/login', [])
            ->assertUnprocessable()
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_authenticated_responses_are_never_cached(): void
    {
        $response = $this->actingAs(User::factory()->create())->getJson('/api/v1/profile')->assertOk();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->getJson('https://localhost/api/v1/demo')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_cors_allows_only_configured_origins(): void
    {
        $preflight = fn (string $origin) => $this->call('OPTIONS', '/api/v1/profile', [], [], [], [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        $this->assertSame('http://localhost:3000', $preflight('http://localhost:3000')->headers->get('Access-Control-Allow-Origin'));
        $this->assertNull($preflight('https://kotu-site.example')->headers->get('Access-Control-Allow-Origin'));
    }
}
