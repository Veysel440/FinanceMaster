<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Sayısal hız sınırları (throttle:N,M) önek verilmezse aynı sayacı paylaşır:
 * Laravel anahtarı yalnızca IP'den (ziyaretçi) ya da kullanıcı kimliğinden
 * üretir, uca bakmaz. O zaman sık çağrılan bir uç (giriş sayfasındaki durum
 * sorguları) sıkı sınırlı bir ucun (demo açma) hakkını tüketir. Her sınırın
 * kendi sayacı olmalı; her uç kendi sınırını yine de uygulamalı.
 */
class RateLimitIsolationTest extends TestCase
{
    use RefreshDatabase;

    private const IP = '10.20.30.40';

    protected function setUp(): void
    {
        parent::setUp();
        config(['demo.enabled' => true, 'demo.max_active' => 50]);
    }

    private function asGuest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withServerVariables(['REMOTE_ADDR' => self::IP]);
    }

    public function test_status_lookups_do_not_consume_the_demo_start_limit(): void
    {
        // Giriş sayfasını birkaç kez açan ziyaretçi: her açılışta iki durum sorgusu.
        for ($i = 0; $i < 5; $i++) {
            $this->asGuest()->getJson('/api/v1/demo')->assertOk();
            $this->asGuest()->getJson('/api/v1/registration')->assertOk();
        }

        $this->asGuest()->postJson('/api/v1/demo')->assertCreated();
    }

    public function test_demo_start_still_has_its_own_limit(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->asGuest()->postJson('/api/v1/demo')->assertCreated();
        }

        $this->asGuest()->postJson('/api/v1/demo')->assertTooManyRequests();
        // Durum sorguları demo sınırından etkilenmez.
        $this->asGuest()->getJson('/api/v1/demo')->assertOk();
    }

    public function test_status_lookups_do_not_consume_the_register_limit(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->asGuest()->getJson('/api/v1/registration')->assertOk();
        }

        $this->asGuest()->postJson('/api/v1/register', [
            'name' => 'Yeni',
            'email' => 'yeni@example.test',
            'password' => 'uzun-ve-guvenli-bir-parola',
            'password_confirmation' => 'uzun-ve-guvenli-bir-parola',
        ])->assertCreated();
    }

    public function test_frequent_endpoints_do_not_consume_sensitive_user_limits(): void
    {
        $user = User::factory()->create(['password' => Hash::make('mevcut-parola-123')]);
        $this->actingAs($user);

        // İçe aktarma önizlemesi (30/dk) sık kullanılır; parola değişikliğinin
        // (6/dk) hakkını yememeli.
        for ($i = 0; $i < 8; $i++) {
            $this->postJson('/api/v1/imports/preview', [])->assertUnprocessable();
        }

        $this->putJson('/api/v1/profile/password', [
            'current_password' => 'yanlis-parola',
            'password' => 'yeni-guvenli-parola-1',
            'password_confirmation' => 'yeni-guvenli-parola-1',
        ])->assertUnprocessable();
    }

    public function test_every_numeric_throttle_has_its_own_prefix(): void
    {
        $unprefixed = [];
        $prefixes = [];
        foreach (app('router')->getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware) || ! preg_match('/^throttle:\d+(,\d+)?(,(.*))?$/', $middleware, $m)) {
                    continue;
                }
                $prefix = $m[3] ?? '';
                if ($prefix === '') {
                    $unprefixed[] = implode('|', $route->methods()).' '.$route->uri();
                } else {
                    $prefixes[$prefix][] = $route->uri();
                }
            }
        }

        $this->assertSame([], $unprefixed, 'Öneksiz sayısal hız sınırı: '.implode(', ', $unprefixed));
        // Bir önek yalnızca bilerek ortak sayaç paylaşan uçlarda tekrar eder:
        // iki adımlı doğrulamayı açma/onaylama/kapatma tek bir işlemin adımlarıdır.
        // Kayıt ve demo başlatma API'de ve web arayüzünde aynı işlemdir; ortak
        // sayaç, iki kapıyı sırayla kullanarak hakkı ikiye katlamayı önler.
        $sharedOnPurpose = ['two-factor-manage', 'register', 'demo-start'];
        foreach (array_diff_key($prefixes, array_flip($sharedOnPurpose)) as $prefix => $uris) {
            $this->assertCount(1, array_unique($uris), "'{$prefix}' öneki farklı uçlarda: ".implode(', ', array_unique($uris)));
        }
    }

    public function test_sensitive_user_endpoint_keeps_its_own_limit(): void
    {
        $user = User::factory()->create(['password' => Hash::make('mevcut-parola-123')]);
        $this->actingAs($user);
        $attempt = fn () => $this->putJson('/api/v1/profile/password', [
            'current_password' => 'yanlis-parola',
            'password' => 'yeni-guvenli-parola-1',
            'password_confirmation' => 'yeni-guvenli-parola-1',
        ]);

        for ($i = 0; $i < 6; $i++) {
            $attempt()->assertUnprocessable();
        }
        $attempt()->assertTooManyRequests();
    }
}
