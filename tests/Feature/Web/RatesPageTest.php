<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Kurlar sayfası, genel bakış şeridi, giriş kapağı ve yenileme parçası (ADR 0034). */
class RatesPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        config(['market.enabled' => true]);
        $this->travelTo('2026-12-16 11:35:10');
        CarbonImmutable::setTestNow('2026-12-16 11:35:10');
        $this->user = User::factory()->create(['currency' => 'TRY']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $extra */
    private function rates(array $extra = []): void
    {
        foreach (['gold' => [60_743_800, 60_949_756, -154], 'usd' => [512_368, 513_161, 5], 'eur' => [547_738, 549_220, 0]] as $symbol => [$buy, $sell, $change]) {
            DB::table('market_rates')->insert([
                'symbol' => $symbol, 'buy' => $buy, 'sell' => $sell, 'change' => $change, 'source' => 'truncgil',
                'quoted_at' => '2026-12-16 11:35:03', 'fetched_at' => '2026-12-16 11:35:05', ...$extra,
            ]);
        }
    }

    public function test_page_shows_buy_sell_change_and_time_without_source_name(): void
    {
        $this->rates();
        $this->actingAs($this->user)->get('/rates')->assertOk()
            ->assertSeeInOrder(['Gram altın', '₺6.074,38', '₺6.094,98', '▼ %1,54', 'bugün %1,54 azaldı'])
            ->assertSeeInOrder(['Dolar', '₺51,24', '₺51,32', '▲ %0,05'])
            ->assertSeeInOrder(['Euro', '₺54,77', '₺54,92', 'bugün değişmedi'])
            ->assertSeeInOrder(['Son güncelleme:', '14:35'])
            ->assertDontSee('truncgil')->assertDontSee('Merkez Bankası')
            ->assertSee('yatırım tavsiyesi değildir')
            ->assertDontSee('güncellenemiyor');
    }

    public function test_guest_cannot_open_the_page_and_empty_state_is_clear(): void
    {
        $this->get('/rates')->assertRedirect('/login');
        $this->actingAs($this->user)->get('/rates')->assertOk()->assertSee('Fiyatlar henüz alınmadı');
    }

    public function test_dashboard_shows_strip_only_when_prices_exist(): void
    {
        $this->actingAs($this->user)->get('/')->assertOk()->assertDontSee('Altın ve döviz');
        $this->rates();
        $this->actingAs($this->user)->get('/')->assertOk()
            ->assertSeeInOrder(['Altın ve döviz', 'Gram altın', '₺6.094,98', 'Dolar', '₺51,32', 'Euro', '₺54,92', 'Satış fiyatı']);
    }

    public function test_login_page_shows_prices_only_when_they_exist(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('Gram altın');
        $this->rates();
        $this->get('/login')->assertOk()->assertSeeInOrder(['Gram altın', '₺6.094,98', 'Son güncelleme:', '14:35']);
        $this->get('/sifremi-unuttum')->assertOk()->assertDontSee('Gram altın');
    }

    public function test_disabled_module_hides_prices_everywhere(): void
    {
        $this->rates();
        config(['market.enabled' => false]);
        $this->get('/login')->assertOk()->assertDontSee('Gram altın');
        $this->get('/rates/parca/strip/tr')->assertOk()->assertDontSee('Gram altın');
        $this->actingAs($this->user)->get('/')->assertOk()->assertDontSee('Gram altın');
    }

    public function test_old_prices_are_marked_and_show_their_day(): void
    {
        $this->rates(['quoted_at' => '2026-12-15 12:30:00', 'fetched_at' => '2026-12-16 11:15:00', 'source' => 'tcmb', 'change' => null]);
        $this->actingAs($this->user)->get('/rates')->assertOk()
            ->assertSeeInOrder(['Merkez Bankası', '15 Ara 15:30', 'Fiyatlar şu an güncellenemiyor.'])
            ->assertSee('günlük değişim bilinmiyor');
    }

    public function test_privacy_mode_does_not_hide_public_prices(): void
    {
        $this->rates();
        $this->actingAs($this->user)->post('/gizlilik-modu');
        $this->actingAs($this->user)->get('/rates')->assertSee('₺51,32');
    }

    public function test_fragment_is_sessionless_and_localised(): void
    {
        $this->rates();
        $response = $this->get('/rates/parca/table/en')->assertOk()
            ->assertSeeInOrder(['Gold (gram)', '6,074.38', '6,094.98', '1.54%'])
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
            ->assertHeaderMissing('Set-Cookie');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies());
        $this->assertStringNotContainsString('<html', (string) $response->getContent());
        $this->assertStringNotContainsString('x-data', (string) $response->getContent());   // iç içe zamanlayıcı kurulmaz
    }

    public function test_fragment_accepts_only_known_variants_and_locales(): void
    {
        $this->get('/rates/parca/admin/tr')->assertNotFound();
        $this->get('/rates/parca/table/de')->assertNotFound();
        $this->get('/rates/parca/table/..%2F..%2F.env')->assertNotFound();
    }

    public function test_fragment_is_rate_limited(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->get('/rates/parca/strip/tr');
        }
        $this->get('/rates/parca/strip/tr')->assertTooManyRequests();
    }
}
