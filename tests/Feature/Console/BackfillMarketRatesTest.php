<?php

namespace Tests\Feature\Console;

use App\Domain\Market\MarketSymbol;
use App\Domain\Market\Quote;
use App\Services\Market\MarketRates;
use App\Services\Market\RateHistory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Günlük kur geçmişi ve ay sonlarının TCMB arşivinden tamamlanması (ADR 0036). */
class BackfillMarketRatesTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> Bülteni olmayan günler (dmY). */
    private array $holidays = [];

    /** @var list<string> Bülteni okunamayan günler (dmY). */
    private array $broken = [];

    private int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();
        config(['market.enabled' => true, 'market.history_months' => 3]);
        $this->travelTo('2026-12-16 10:00:00');
        Http::preventStrayRequests();
        Http::fake(['www.tcmb.gov.tr/kurlar/*' => function (Request $request) {
            preg_match('#kurlar/(\d{6})/(\d\d)(\d\d)(\d{4})\.xml$#', $request->url(), $m);
            if ($m === [] || $m[1] !== $m[4].$m[3]) {
                return Http::response('', 400);
            }

            if (in_array($m[2].$m[3].$m[4], $this->broken, true)) {
                return Http::response('<html>bakım</html>');
            }

            return in_array($m[2].$m[3].$m[4], $this->holidays, true)
                ? Http::response('', 404)
                : Http::response($this->bulletin("{$m[2]}.{$m[3]}.{$m[4]}"), $this->status);
        }]);
    }

    private function bulletin(string $date): string
    {
        $row = fn (string $code, string $buy, string $sell) => "<Currency CurrencyCode=\"{$code}\"><Unit>1</Unit><ForexBuying>{$buy}</ForexBuying><ForexSelling>{$sell}</ForexSelling></Currency>";

        return '<Tarih_Date Tarih="'.$date.'" Date="x">'.$row('USD', '42.3547', '42.4310').$row('EUR', '49.1', '49.2').$row('GBP', '55', '99').'</Tarih_Date>';
    }

    /** @return array<string, int> */
    private function days(string $symbol): array
    {
        return DB::table('market_rate_days')->where('symbol', $symbol)->orderBy('day')->pluck('buy', 'day')->all();
    }

    public function test_month_ends_are_filled_once(): void
    {
        $this->artisan('finance:backfill-rates')->expectsOutputToContain('3 ay sonu kuru')->assertSuccessful();
        $this->assertSame(['2026-09-30' => 423547, '2026-10-31' => 423547, '2026-11-30' => 423547], $this->days('usd'));
        // Makası saçma olan kur yazılmaz.
        $this->assertSame([], $this->days('gbp'));
        Http::assertSentCount(3);

        $this->artisan('finance:backfill-rates')->expectsOutputToContain('0 ay sonu kuru')->assertSuccessful();
        Http::assertSentCount(3);
    }

    public function test_holidays_fall_back_to_the_previous_working_day(): void
    {
        $this->holidays = ['31102026', '30102026'];
        $this->artisan('finance:backfill-rates')->assertSuccessful();
        $this->assertSame(['2026-09-30', '2026-10-29', '2026-11-30'], array_keys($this->days('usd')));
    }

    public function test_source_failure_stops_quietly_and_is_retried_later(): void
    {
        $this->status = 503;
        $this->artisan('finance:backfill-rates')->expectsOutputToContain('HTTP 503')->assertSuccessful();
        Http::assertSentCount(1);
        $this->status = 200;
        $this->artisan('finance:backfill-rates')->expectsOutputToContain('3 ay sonu kuru')->assertSuccessful();
    }

    public function test_slow_source_is_finished_over_several_runs(): void
    {
        config(['market.history_seconds' => 0]);
        foreach ([1, 2, 3, 3] as $months) {
            $this->artisan('finance:backfill-rates')->assertSuccessful();
            $this->assertCount($months, $this->days('usd'));
        }
    }

    public function test_archive_that_is_always_missing_respects_the_time_limit(): void
    {
        config(['market.history_seconds' => 0]);
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('', 404)]);
        $this->artisan('finance:backfill-rates')->assertSuccessful();
        Http::assertSentCount(1);
    }

    public function test_one_unreadable_bulletin_does_not_block_older_months(): void
    {
        $this->broken = ['30112026'];
        $this->artisan('finance:backfill-rates')->expectsOutputToContain('2026-11-30')->assertSuccessful();
        $this->assertSame(['2026-09-30', '2026-10-31', '2026-11-29'], array_keys($this->days('usd')));
    }

    public function test_disabled_tracking_sends_nothing(): void
    {
        config(['market.enabled' => false]);
        $this->artisan('finance:backfill-rates')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_live_prices_keep_the_last_of_each_business_day(): void
    {
        $store = fn (int $buy, string $at) => app(MarketRates::class)->store([new Quote(MarketSymbol::Usd, $buy, $buy + 100, null, 'truncgil', CarbonImmutable::parse($at, 'UTC'))]);
        $store(500000, '2026-12-15 08:00:00');
        $store(501000, '2026-12-15 20:00:00');
        // İstanbul'da gece yarısını geçti: ertesi gün.
        $store(502000, '2026-12-15 21:30:00');
        // Reddedilen sıçrama geçmişe de girmez.
        $store(900000, '2026-12-16 08:00:00');
        $this->assertSame(['2026-12-15' => 501000, '2026-12-16' => 502000], $this->days('usd'));
    }

    public function test_converters_pick_the_right_day_for_every_date(): void
    {
        DB::table('market_rate_days')->insert(array_map(fn ($d, $b) => ['symbol' => 'usd', 'day' => $d, 'buy' => $b], ['2026-01-02', '2026-09-25', '2026-10-31', '2026-11-02'], [1, 2, 3, 4]));
        $dates = array_map(CarbonImmutable::parse(...), ['2026-09-30', '2026-10-31', '2026-11-01', '2026-11-30']);
        $r = app(RateHistory::class)->converters($dates, ['TRY', 'USD']);

        $this->assertSame([2, 3, 3, 4], array_map(fn ($c) => $c['converter']->convert(10_000, 'USD', 'TRY'), $r));
        $this->assertSame([true, true, true, false], array_column($r, 'exact'));
        $this->assertFalse($r[0]['converter']->knows('EUR'));
    }
}
