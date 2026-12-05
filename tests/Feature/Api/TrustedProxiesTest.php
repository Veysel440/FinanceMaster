<?php

namespace Tests\Feature\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/_test/client', fn (Request $request) => response()->json([
            'ip' => $request->ip(),
            'secure' => $request->isSecure(),
        ]));
    }

    private function viaProxy(string $remoteAddr): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $remoteAddr])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https'])
            ->getJson('/_test/client');
    }

    public function test_forwarded_headers_are_ignored_by_default(): void
    {
        config(['trustedproxy.proxies' => null]);

        $this->viaProxy('10.0.0.5')->assertJson(['ip' => '10.0.0.5', 'secure' => false]);
    }

    public function test_configured_proxy_reveals_the_real_client(): void
    {
        config(['trustedproxy.proxies' => '10.0.0.0/8, 172.16.0.0/12']);

        $this->viaProxy('10.0.0.5')->assertJson(['ip' => '203.0.113.9', 'secure' => true]);
    }

    public function test_headers_from_an_untrusted_address_cannot_spoof_the_ip(): void
    {
        config(['trustedproxy.proxies' => '10.0.0.0/8']);

        // Hız sınırını atlatmak için sahte X-Forwarded-For gönderen istemci.
        $this->viaProxy('198.51.100.7')->assertJson(['ip' => '198.51.100.7', 'secure' => false]);
    }
}
