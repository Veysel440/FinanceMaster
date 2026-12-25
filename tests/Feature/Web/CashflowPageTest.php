<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\User;
use App\View\ChartScale;
use App\View\ForecastChart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Nakit akışı: güvenli harcama payı, grafik, süre ve birim seçimi, yetki. */
class CashflowPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $rent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'opening_balance' => '10000']);
        $this->rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);
    }

    private function rule(string $description, string $amount, string $start, ?Account $account = null): void
    {
        RecurringRule::create([
            'user_id' => $this->user->id, 'account_id' => ($account ?? $this->bank)->id, 'category_id' => $this->rent->id,
            'type' => 'expense', 'amount' => $amount, 'description' => $description,
            'frequency' => 'monthly', 'interval' => 1, 'start_date' => $start,
        ]);
    }

    /** @return list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}> */
    private function points(array $lows, int $offset = 0): array
    {
        return array_map(fn ($i, $low) => ['date' => '2026-12-'.str_pad((string) (10 + $i), 2, '0', STR_PAD_LEFT), 'expected_minor' => $low + $offset, 'low_minor' => $low, 'high_minor' => $low + 2 * $offset], array_keys($lows), $lows);
    }

    // --- Algoritma ---

    public function test_safe_to_spend_is_the_lowest_pessimistic_point(): void
    {
        $c = ForecastChart::build($this->points([10000, 7000, 8000, 4000, 6000], 500));
        $this->assertSame(4000, $c['safe']);
        $this->assertNull($c['firstNegative']);

        $neg = ForecastChart::build($this->points([3000, -100, -2000, 500], 1000));
        $this->assertSame(0, $neg['safe']);
        // Beklenen = low + 1000: 4000, 900, −1000 → ilk eksi 12 Aralık.
        $this->assertSame('2026-12-12', $neg['firstNegative']);
    }

    public function test_chart_coordinates_stay_in_the_viewbox_and_include_zero(): void
    {
        $c = ForecastChart::build($this->points([500000, 200000, -300000, 100000], 100000));

        foreach (explode(' ', $c['expected'].' '.$c['band']) as $pair) {
            [$x, $y] = array_map('intval', explode(',', $pair));
            $this->assertGreaterThanOrEqual(0, $x);
            $this->assertLessThanOrEqual(ChartScale::SIZE, $x);
            $this->assertGreaterThanOrEqual(0, $y);
            $this->assertLessThanOrEqual(ChartScale::SIZE, $y);
        }
        $this->assertGreaterThan(0, $c['scale']->y(0));
        $this->assertLessThan(ChartScale::SIZE, $c['scale']->y(0));
        $this->assertSame(['date' => '2026-12-10'], array_intersect_key($c['weekly'][0], ['date' => 1]));
        // Uç değerler: tek nokta ve büyük tutar taşmaz.
        [$x, $y] = array_map('intval', explode(',', ForecastChart::build($this->points([PHP_INT_MAX >> 12]))['expected']));
        $this->assertSame(0, $x);
        $this->assertTrue($y >= 0 && $y < ChartScale::SIZE);
    }

    // --- Sayfa ---

    public function test_page_shows_forecast_and_planned_items(): void
    {
        $this->rule('Ev kirası', '12500', '2026-12-20');

        $this->actingAs($this->user)->get('/cashflow')->assertOk()
            ->assertSee('₺10.000,00')
            ->assertSee('Ev kirası')
            ->assertSee(__('cashflow.warning.negative', ['date' => '20 Aralık', 'amount' => '-₺2.500,00']), false)
            ->assertSee(__('web.cashflow.safeZero'))
            ->assertSee('<polyline', false)
            // Değer kutusu o günün planlı kalemini de söyler (ADR 0079).
            ->assertSee('"title":"20 Aralık"')
            ->assertSee('"notes":[["Ev kirası","−₺12.500,00"]]');
    }

    public function test_range_and_currency_are_chosen_from_allowed_values(): void
    {
        Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD', 'opening_balance' => '777']);

        $html = $this->actingAs($this->user)->get('/cashflow?gun=60&birim=USD')->assertOk()->assertSee('$777,00')->getContent();
        $this->assertMatchesRegularExpression('/aria-current="page"\s+class="[^"]*">60 /u', $html);
        // Geçersiz değerler varsayılana (30 gün, kullanıcının birimi) düşer.
        $html = $this->actingAs($this->user)->get('/cashflow?gun=365&birim=XYZ')->assertOk()->assertSee('₺10.000,00')->getContent();
        $this->assertMatchesRegularExpression('/aria-current="page"\s+class="[^"]*">30 /u', $html);
    }

    public function test_no_accounts_shows_empty_state(): void
    {
        $this->bank->delete();
        $this->actingAs($this->user)->get('/cashflow')->assertOk()->assertSee(__('cashflow.empty.title'));
    }

    public function test_someone_elses_items_are_invisible(): void
    {
        $other = User::factory()->create();
        $theirAccount = Account::factory()->create(['user_id' => $other->id]);
        RecurringRule::create([
            'user_id' => $other->id, 'account_id' => $theirAccount->id, 'category_id' => $this->rent->id,
            'type' => 'expense', 'amount' => '5', 'description' => 'Onların kirası', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2026-12-20',
        ]);

        $this->actingAs($this->user)->get('/cashflow')->assertOk()->assertDontSee('Onların kirası');
    }

    public function test_privacy_mode_hides_amounts_and_chart(): void
    {
        $this->rule('Kira', '4321.98', '2026-12-20');

        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/cashflow')->assertOk()->getContent();
        foreach (['10.000,00', '4.321,98', '5.678,02', '<polyline'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    public function test_user_text_is_escaped(): void
    {
        $this->rule('<script>alert(1)</script>', '10', '2026-12-20');

        $this->assertStringNotContainsString('<script>alert(1)</script>', $this->actingAs($this->user)->get('/cashflow')->getContent());
    }

    public function test_query_count_does_not_grow_with_rules(): void
    {
        $count = function (): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/cashflow?gun=90')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->rule('Kural', '10', '2026-12-20');
        $few = $count();
        for ($i = 0; $i < 6; $i++) {
            $this->rule('Kural '.$i, '10', '2026-12-2'.$i);
        }

        $this->assertSame($few, $count());
    }
}
