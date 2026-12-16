<?php

namespace Tests\Feature\Console;

use App\Domain\Market\DecimalText;
use App\Domain\Market\MarketSymbol;
use App\Services\Market\MarketRates;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Altın, dolar ve euro: kaynaktan alma, denetleme, yedek kaynak (ADR 0034). */
class FetchMarketRatesTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, mixed> Ana kaynağın yanıtı; testler değiştirir. */
    private array $source;

    private int|string $sourceStatus = 200;

    private int $tcmbStatus = 200;

    private string $tcmbDate = '15.12.2026';

    protected function setUp(): void
    {
        parent::setUp();
        config(['market.enabled' => true]);
        $this->at('2026-12-16 11:35:10');
        $this->source = $this->payload('2026-12-16 14:35:03');
        Http::preventStrayRequests();
        Http::fake([
            'finans.truncgil.com/*' => function (Request $request) {
                if ($this->sourceStatus === 'down') {
                    throw new ConnectionException('cURL error 28 for '.$request->url());
                }

                return Http::response($this->source, (int) $this->sourceStatus, $this->sourceStatus === 302 ? ['Location' => 'https://baska.example.test/'] : []);
            },
            'www.tcmb.gov.tr/*' => fn () => Http::response($this->bulletin(), $this->tcmbStatus),
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(string $utc): void
    {
        $this->travelTo($utc);
        CarbonImmutable::setTestNow($utc);
    }

    /** @return array<string, mixed> */
    private function payload(string $time, float $gold = 6094.9756, float $usd = 51.3144): array
    {
        return [
            'meta' => ['status' => 'success', 'updated_at' => $time],
            'data' => [
                'GRA' => ['buying' => $gold - 20, 'selling' => $gold, 'change' => -1.54],
                'USD' => ['buying' => $usd - 0.08, 'selling' => $usd, 'change' => 0.05],
                'EUR' => ['buying' => 54.7738, 'selling' => 54.922, 'change' => 0],
            ],
        ];
    }

    private function bulletin(): string
    {
        $row = fn (string $code, string $buy, string $sell) => "<Currency CrossOrder=\"0\" Kod=\"{$code}\" CurrencyCode=\"{$code}\">\n<Unit>1</Unit><Isim>X</Isim>"
            ."<ForexBuying>{$buy}</ForexBuying><ForexSelling>{$sell}</ForexSelling><BanknoteBuying>1</BanknoteBuying></Currency>";

        return '<?xml version="1.0"?><Tarih_Date Tarih="'.$this->tcmbDate.'" Date="x" Bulten_No="1">'
            .$row('USD', '51.1632', '51.2554').$row('AUD', '32.9', '33.1').$row('EUR', '54.9301', '55.0290').'</Tarih_Date>';
    }

    /** @return array<string, array{0: int, 1: string}> */
    private function stored(): array
    {
        return DB::table('market_rates')->get()->mapWithKeys(fn ($r) => [$r->symbol => [(int) $r->sell, $r->source]])->all();
    }

    public function test_prices_are_stored_as_exact_integers_with_source_time(): void
    {
        $this->source['data']['GRA'] = ['buying' => 6064.6602, 'selling' => 6086.3271, 'change' => -1.54];
        $this->artisan('finance:fetch-rates')->expectsOutputToContain('3 fiyat alındı')->assertSuccessful();

        $gold = DB::table('market_rates')->where('symbol', 'gold')->first();
        $this->assertSame([60_646_602, 60_863_271, -154], [(int) $gold->buy, (int) $gold->sell, (int) $gold->change]);
        $this->assertSame('2026-12-16 11:35:03', (string) $gold->quoted_at);   // İstanbul saati UTC'ye çevrildi
        $this->assertSame([513_144, 'truncgil'], $this->stored()['usd']);
        $this->assertSame(0, (int) DB::table('market_rates')->where('symbol', 'eur')->value('change'));
        $this->assertSame(['gold', 'usd', 'eur'], array_column(app(MarketRates::class)->latest(), 'symbol'));
        Http::assertSentCount(1);   // yedek kaynağa gidilmedi
    }

    public function test_repeated_fetch_updates_the_same_three_rows(): void
    {
        $this->artisan('finance:fetch-rates')->assertSuccessful();
        $this->at('2026-12-16 11:37:10');
        $this->source = $this->payload('2026-12-16 14:37:02', usd: 51.4);
        $this->artisan('finance:fetch-rates')->assertSuccessful();

        $this->assertSame(3, DB::table('market_rates')->count());
        $this->assertSame(514_000, $this->stored()['usd'][0]);
    }

    public function test_one_request_to_the_known_address_and_errors_hide_details(): void
    {
        $this->artisan('finance:fetch-rates')->assertSuccessful();
        Http::assertSent(fn (Request $r) => $r->url() === 'https://finans.truncgil.com/api/v1/rates' && $r->hasHeader('User-Agent', 'KurTakip/1.0'));

        $this->sourceStatus = 'down';
        $this->artisan('finance:fetch-rates')
            ->expectsOutputToContain('finans.truncgil.com yanıt vermedi (ConnectionException)')
            ->doesntExpectOutputToContain('cURL error');
    }

    public function test_short_outage_keeps_prices_and_long_outage_fails(): void
    {
        $this->artisan('finance:fetch-rates')->assertSuccessful();
        $before = $this->stored();
        $this->sourceStatus = 'down';

        $this->at('2026-12-16 11:55:00');
        $this->artisan('finance:fetch-rates')->assertSuccessful();
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'tcmb'));

        $this->at('2026-12-16 12:40:00');
        $this->artisan('finance:fetch-rates')->expectsOutputToContain('uzun süredir alınamıyor')->assertFailed();
        $this->assertSame($before, array_intersect_key($this->stored(), $before));   // dünkü bülten eldeki fiyattan eski: yazılmaz
    }

    public function test_tcmb_newer_bulletin_replaces_currencies_but_not_gold(): void
    {
        $this->artisan('finance:fetch-rates')->assertSuccessful();
        $this->sourceStatus = 503;
        $this->tcmbDate = '16.12.2026';
        $this->at('2026-12-16 13:00:00');
        $this->artisan('finance:fetch-rates')->assertFailed();   // altın hâlâ yok: uyarı gerekir

        $this->assertSame([512_554, 'tcmb'], $this->stored()['usd']);
        $this->assertSame([550_290, 'tcmb'], $this->stored()['eur']);
        $this->assertSame('truncgil', $this->stored()['gold'][1]);
        $this->assertNull(DB::table('market_rates')->where('symbol', 'usd')->value('change'));
        $this->assertSame('2026-12-16 12:30:00', (string) DB::table('market_rates')->where('symbol', 'usd')->value('quoted_at'));

        // Ana kaynak dönünce yeniden o kullanılır.
        $this->sourceStatus = 200;
        $this->source = $this->payload('2026-12-16 16:01:00');
        $this->at('2026-12-16 13:01:05');
        $this->artisan('finance:fetch-rates')->assertSuccessful();
        $this->assertSame('truncgil', $this->stored()['usd'][1]);
    }

    public function test_first_install_with_main_source_down_gets_currencies_and_asks_tcmb_once(): void
    {
        $this->sourceStatus = 410;
        $this->artisan('finance:fetch-rates')->expectsOutputToContain('HTTP 410')->assertFailed();
        $this->assertSame(['aud', 'eur', 'usd'], array_keys(collect($this->stored())->sortKeys()->all()));

        $this->tcmbStatus = 500;
        DB::table('market_rates')->delete();
        $this->artisan('finance:fetch-rates')->assertFailed();
        $this->artisan('finance:fetch-rates')->assertFailed();
        $this->assertCount(1, Http::recorded(fn (Request $r) => str_contains($r->url(), 'tcmb')));
    }

    public function test_absurd_jump_is_rejected_for_a_day_then_accepted(): void
    {
        $this->artisan('finance:fetch-rates')->assertSuccessful();
        Log::spy();
        $this->source = $this->payload('2026-12-16 14:36:00', gold: 609.49, usd: 51.5);
        $this->at('2026-12-16 11:36:10');
        $this->artisan('finance:fetch-rates')->expectsOutputToContain('reddedilen: gold')->assertSuccessful();
        $this->assertSame(60_949_756, $this->stored()['gold'][0]);
        $this->assertSame(515_000, $this->stored()['usd'][0]);   // ötekiler yazıldı
        Log::shouldHaveReceived('warning')->with('MARKET_RATE_REJECTED', ['source' => 'Trunçgil', 'symbols' => ['gold']])->once();

        $this->source = $this->payload('2026-12-17 15:00:00', gold: 4000.0, usd: 51.5);
        $this->at('2026-12-17 12:00:10');
        $this->artisan('finance:fetch-rates')->assertSuccessful();
        $this->assertSame(40_000_000, $this->stored()['gold'][0]);
    }

    public function test_unit_error_is_never_accepted_however_long_it_lasts(): void
    {
        $this->artisan('finance:fetch-rates')->assertSuccessful();
        foreach (['2026-12-18', '2026-12-30'] as $day) {
            $this->at($day.' 12:00:10');
            $this->source = $this->payload($day.' 15:00:00', usd: 51_314.4);
            $this->artisan('finance:fetch-rates')->expectsOutputToContain('reddedilen: usd');
        }
        $this->assertLessThan(600_000, $this->stored()['usd'][0]);
    }

    public function test_all_listed_symbols_are_read_and_unlisted_ones_ignored(): void
    {
        foreach (MarketSymbol::cases() as $symbol) {
            $this->source['data'][$symbol->sourceKey()] = ['buying' => 10, 'selling' => 10.1, 'change' => 0.1];
        }
        $this->source['data']['AZN'] = ['buying' => 30117, 'selling' => 30117, 'change' => 0];
        $this->artisan('finance:fetch-rates')->expectsOutputToContain('16 fiyat alındı')->assertSuccessful();
        $this->assertSame(16, DB::table('market_rates')->count());
        $this->assertCount(16, app(MarketRates::class)->latest());
        $this->assertCount(16, array_unique(array_map(fn (MarketSymbol $s) => $s->sourceKey(), MarketSymbol::cases())));
    }

    public function test_item_dropped_by_the_source_leaves_the_list_but_full_outage_keeps_it(): void
    {
        $this->source['data']['GBP'] = ['buying' => 65.1, 'selling' => 65.4, 'change' => 0];
        $this->artisan('finance:fetch-rates')->assertSuccessful();
        $this->at('2026-12-16 13:00:00');
        $symbols = fn () => array_column(app(MarketRates::class)->latest(), 'symbol');
        $this->assertContains('gbp', $symbols());   // kaynak susunca hepsi durur

        $this->source = $this->payload('2026-12-16 15:59:30');
        $this->artisan('finance:fetch-rates')->assertSuccessful();
        $this->assertSame(['gold', 'usd', 'eur'], $symbols());
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function badRows(): array
    {
        return [
            'sıfır' => [['buying' => 0, 'selling' => 0, 'change' => 0]],
            'eksi' => [['buying' => -5, 'selling' => 51, 'change' => 0]],
            'satış alıştan düşük' => [['buying' => 52, 'selling' => 51, 'change' => 0]],
            'makas çok açık' => [['buying' => 44, 'selling' => 51, 'change' => 0]],
            'metin' => [['buying' => '<b>51</b>', 'selling' => '51', 'change' => 0]],
            'eksik alan' => [['selling' => 51]],
            'dizi' => [['buying' => [51], 'selling' => [52]]],
            'değişim saçma' => [['buying' => 51, 'selling' => 52, 'change' => 5000]],
        ];
    }

    /** @param  array<string, mixed>  $row */
    #[DataProvider('badRows')]
    public function test_bad_values_are_never_stored(array $row): void
    {
        $this->tcmbStatus = 500;
        $this->source['data']['USD'] = $row;
        $this->artisan('finance:fetch-rates')->assertFailed();
        $this->assertArrayNotHasKey('usd', $this->stored());
        $this->assertArrayHasKey('gold', $this->stored());
    }

    /** @return array<string, array{0: mixed}> */
    public static function badBodies(): array
    {
        return [
            'boş' => [[]],
            'tarih yok' => [['data' => ['USD' => ['buying' => 51, 'selling' => 52]]]],
            'tarih bozuk' => [['meta' => ['updated_at' => 'dün'], 'data' => []]],
            'meta metin' => [['meta' => 'x', 'data' => 'y']],
            'gelecek tarih' => [['meta' => ['updated_at' => '2027-12-16 14:35:00'], 'data' => ['GRA' => ['buying' => 6000, 'selling' => 6010, 'change' => 0]]]],
        ];
    }

    #[DataProvider('badBodies')]
    public function test_unexpected_body_is_survived(mixed $body): void
    {
        $this->tcmbStatus = 500;
        $this->source = $body;
        $this->artisan('finance:fetch-rates')->assertFailed();
        $this->assertSame([], $this->stored());
    }

    public function test_redirect_and_oversized_body_are_refused(): void
    {
        $this->tcmbStatus = 500;
        $this->sourceStatus = 302;
        $this->artisan('finance:fetch-rates')->expectsOutputToContain('HTTP 302')->assertFailed();

        $this->sourceStatus = 200;
        $this->source['dolgu'] = str_repeat('x', 300_000);
        $this->artisan('finance:fetch-rates')->expectsOutputToContain('çok büyük')->assertFailed();
        $this->assertSame([], $this->stored());
    }

    public function test_scheduled_run_waits_for_the_source_and_wait_is_bounded(): void
    {
        Sleep::fake();
        $this->artisan('finance:fetch-rates')->assertSuccessful();
        Sleep::assertNeverSlept();
        $this->artisan('finance:fetch-rates', ['--wait' => 5])->assertSuccessful();
        $this->artisan('finance:fetch-rates', ['--wait' => 9999])->assertSuccessful();
        $this->artisan('finance:fetch-rates', ['--wait' => 'x'])->assertSuccessful();
        Sleep::assertSequence([Sleep::for(5)->seconds(), Sleep::for(30)->seconds()]);

        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'finance:fetch-rates'));
        $this->assertNotNull($event);
        $this->assertSame('* * * * *', $event->expression);
        $this->assertStringContainsString('--wait=5', (string) $event->command);
    }

    public function test_disabled_module_sends_nothing(): void
    {
        config(['market.enabled' => false]);
        $this->artisan('finance:fetch-rates')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_decimal_text_is_scaled_without_float_error(): void
    {
        $this->assertSame(513_161, DecimalText::toScaled(51.3161, 4));
        $this->assertSame(513_162, DecimalText::toScaled('51.31615', 4));
        $this->assertSame(10_049, DecimalText::toScaled('1.00494', 4));
        $this->assertSame(-5, DecimalText::toScaled(-0.05, 2));
        $this->assertSame(600, DecimalText::toScaled(6, 2));
        foreach (['', '1e5', '1,5', ' ', '12345678901', "1\n2", null, true, [1], NAN, INF, 1e30] as $bad) {
            $this->assertNull(DecimalText::toScaled($bad, 4));
        }
    }
}
