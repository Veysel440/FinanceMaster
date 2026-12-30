<?php

namespace Tests\Feature\Api;

use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Hisse aramasının API'si (ADR 0077, 0081). Arama kuralları StockPageTest'tedir. */
class StockApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['stocks.enabled' => true]);
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    private function listed(string $code, string $name): void
    {
        Stock::create(['figi' => str_pad($code, 12, '0'), 'code' => $code, 'live_code' => $code, 'name' => $name, 'kind' => 'share', 'synced_at' => '2026-12-25 22:30:00']);
    }

    public function test_search_returns_code_and_name_only(): void
    {
        $this->listed('THYAO', 'TURK HAVA YOLLARI AO');
        $this->listed('SISE', 'TURK SISE VE CAM FABRIKALARI');

        $this->getJson('/api/v1/stocks')->assertOk()
            ->assertExactJson([
                'data' => [['code' => 'SISE', 'name' => 'TURK SISE VE CAM FABRIKALARI'], ['code' => 'THYAO', 'name' => 'TURK HAVA YOLLARI AO']],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 50, 'total' => 2, 'synced_at' => '2026-12-25T22:30:00+00:00', 'addable' => null],
            ]);
        $this->getJson('/api/v1/stocks?q='.urlencode('şişecam'))->assertOk()->assertJsonPath('data.0.code', 'SISE')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/stocks?q=yenih')->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.addable', 'YENIH');
    }

    public function test_long_list_is_paged(): void
    {
        foreach (range(100, 159) as $i) {
            $this->listed('ABC'.$i, 'SIRKET');
        }
        $this->getJson('/api/v1/stocks')->assertOk()->assertJsonCount(50, 'data')->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/v1/stocks?page=2')->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('data.0.code', 'ABC150');
        $this->getJson('/api/v1/stocks?page=0')->assertUnprocessable();
        $this->getJson('/api/v1/stocks?q[]=THYAO')->assertUnprocessable();
    }

    public function test_code_can_be_added_and_shares_the_daily_limit_with_the_web(): void
    {
        $this->postJson('/api/v1/stocks', ['code' => ' yenih '])->assertCreated()->assertJsonPath('message', 'YENIH eklendi.');
        $this->postJson('/api/v1/stocks', ['code' => 'YENIH'])->assertOk()->assertJsonPath('message', 'YENIH zaten listede.');
        $this->postJson('/api/v1/stocks', ['code' => '1A'])->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->actingAs($this->user, 'web');
        foreach (range(11, 19) as $i) {
            $this->post('/stocks', ['code' => 'YENI'.$i])->assertSessionHasNoErrors();
        }
        Sanctum::actingAs($this->user);
        $this->postJson('/api/v1/stocks', ['code' => 'YENI20'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertSame(10, Stock::count());
    }

    public function test_disabled_feature_is_not_found_and_the_profile_says_so(): void
    {
        $this->getJson('/api/v1/profile')->assertOk()->assertJsonPath('data.stocks_enabled', true);
        config(['stocks.enabled' => false]);
        $this->getJson('/api/v1/profile')->assertOk()->assertJsonPath('data.stocks_enabled', false);
        $this->getJson('/api/v1/stocks')->assertNotFound();
        $this->postJson('/api/v1/stocks', ['code' => 'YENIH'])->assertNotFound();
        $this->assertSame(0, Stock::count());
    }

    public function test_guest_is_refused(): void
    {
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/stocks')->assertUnauthorized();
        $this->postJson('/api/v1/stocks', ['code' => 'YENIH'])->assertUnauthorized();
    }
}
