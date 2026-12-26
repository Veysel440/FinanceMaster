<?php

namespace Tests\Feature\Console;

use App\Models\Account;
use App\Models\Stock;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** BIST hisse listesinin OpenFIGI'den yenilenmesi (ADR 0077). */
class SyncStocksTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, list<array{0: string, 1: string, 2?: string}>> Tür süzgeci => [figi, kod, ad] */
    private array $source;

    private int|string $status = 200;

    /** Kaynağın bildirdiği toplam gerçekte verdiğinden bu kadar fazladır. */
    private int $missing = 0;

    private const PAGE = 3;

    protected function setUp(): void
    {
        parent::setUp();
        config(['stocks.enabled' => true]);
        $this->at('2026-12-25 09:10:00');
        Sleep::fake();
        $this->source = [
            'Common Stock' => [['F1', 'THYAO', 'TURK HAVA YOLLARI AO'], ['F2', 'ASELS', 'ASELSAN'], ['F3', 'SISE', 'TURK SISE VE CAM'], ['F4', 'A1CAP', 'A1 CAPITAL']],
            'REIT' => [['F5', 'EKGYO', 'EMLAK KONUT']],
            'Closed-End Fund' => [['F6', 'ISYAT', 'IS YATIRIM ORTAKLIGI']],
        ];
        Http::preventStrayRequests();
        Http::fake(['api.openfigi.com/*' => function (Request $request) {
            if ($this->status === 'down') {
                throw new ConnectionException('cURL error 28 for '.$request->url());
            }
            $body = $request->data();
            $this->assertSame('TI', $body['exchCode']);
            $rows = $this->source[$body['securityType2'] ?? $body['securityType']];
            $from = (int) ($body['start'] ?? 0);

            return Http::response(array_filter([
                'data' => array_map(fn (array $r) => ['figi' => self::figi($r[0]), 'ticker' => $r[1], 'name' => $r[2] ?? $r[1]], array_slice($rows, $from, self::PAGE)),
                'total' => count($rows) + $this->missing,
                'next' => count($rows) > $from + self::PAGE ? (string) ($from + self::PAGE) : null,
            ], fn ($v) => $v !== null), (int) $this->status);
        }]);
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

    private static function figi(string $short): string
    {
        return str_pad($short, 12, '0', STR_PAD_LEFT);
    }

    private function sync(bool $force = false): void
    {
        $this->artisan('finance:sync-stocks', $force ? ['--force' => true] : [])->assertSuccessful();
    }

    private function nextWeek(): void
    {
        $this->at(now()->addDays(8)->toDateTimeString());
    }

    /** @return array<string, int> Etkin kod => satır */
    private function live(): array
    {
        return Stock::whereNotNull('live_code')->orderBy('live_code')->pluck('id', 'live_code')->all();
    }

    public function test_every_page_of_every_kind_is_stored_within_the_request_limit(): void
    {
        $this->artisan('finance:sync-stocks')->expectsOutputToContain('6 hisse; 6 yeni')->assertSuccessful();

        $this->assertSame(['A1CAP', 'ASELS', 'EKGYO', 'ISYAT', 'SISE', 'THYAO'], array_keys($this->live()));
        $stock = Stock::firstWhere('live_code', 'THYAO');
        $this->assertSame([self::figi('F1'), 'THYAO', 'TURK HAVA YOLLARI AO', 'share', '2026-12-25 09:10:00'],
            [$stock->figi, $stock->code, $stock->name, $stock->kind, $stock->synced_at->toDateTimeString()]);
        Http::assertSentCount(4);
        Sleep::assertSleptTimes(3);   // dakikada en çok 5 istek: her istekten önce 13 saniye
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.openfigi.com/v3/filter' && $r->hasHeader('User-Agent', 'KurTakip/1.0'));
    }

    public function test_list_is_fetched_weekly_and_not_when_disabled(): void
    {
        $this->sync();
        $this->at('2027-01-01 09:09:59');
        $this->artisan('finance:sync-stocks')->expectsOutputToContain('güncel')->assertSuccessful();
        Http::assertSentCount(4);

        $this->at('2027-01-01 09:10:00');
        $this->sync();
        Http::assertSentCount(8);

        config(['stocks.enabled' => false]);
        $this->artisan('finance:sync-stocks', ['--force' => true])->expectsOutputToContain('kapalı')->assertSuccessful();
        Http::assertSentCount(8);
    }

    public function test_scheduled_hourly_in_background_only_when_enabled(): void
    {
        $find = function (): array {
            $this->app->forgetInstance(Schedule::class);
            ScheduleFacade::clearResolvedInstances();
            require base_path('routes/console.php');

            return array_values(array_filter($this->app->make(Schedule::class)->events(), fn (Event $e) => str_contains((string) $e->command, 'sync-stocks')));
        };
        [$event] = $find();
        $this->assertSame(['10 * * * *', true], [$event->expression, $event->runInBackground]);

        config(['stocks.enabled' => false]);
        $this->assertSame([], $find());
    }

    public function test_code_change_keeps_the_same_row(): void
    {
        $this->sync();
        $id = $this->live()['SISE'];
        $this->nextWeek();
        $this->source['Common Stock'][2] = ['F3', 'CAMSE', 'YENI AD'];
        $this->sync();

        $this->assertSame($id, $this->live()['CAMSE']);
        $this->assertArrayNotHasKey('SISE', $this->live());
        $this->assertSame(['CAMSE', 'YENI AD'], [Stock::find($id)->code, Stock::find($id)->name]);
        $this->assertSame(6, Stock::count());
    }

    public function test_two_stocks_can_swap_codes(): void
    {
        $this->sync();
        $before = $this->live();
        $this->nextWeek();
        $this->source['Common Stock'][0][1] = 'ASELS';
        $this->source['Common Stock'][1][1] = 'THYAO';
        $this->sync();

        $this->assertSame([$before['ASELS'], $before['THYAO']], [$this->live()['THYAO'], $this->live()['ASELS']]);
    }

    public function test_delisted_stock_stays_but_leaves_the_list_and_can_return(): void
    {
        $this->sync();
        $id = $this->live()['A1CAP'];
        $this->nextWeek();
        // Kaynak borsadan çıkan hisseye geçici kod verir ya da onu hiç göndermez.
        $this->source['Common Stock'][3][1] = '2584780D';
        $this->source['REIT'] = [];
        $this->sync();
        $this->assertSame(['ASELS', 'ISYAT', 'SISE', 'THYAO'], array_keys($this->live()));
        $this->assertSame(['A1CAP', null], [Stock::find($id)->code, Stock::find($id)->live_code]);

        $this->nextWeek();
        $this->source['Common Stock'][3][1] = 'A1CAP';
        $this->sync();
        $this->assertSame($id, $this->live()['A1CAP']);
    }

    public function test_temporary_and_malformed_codes_are_not_listed(): void
    {
        array_push($this->source['Common Stock'], ['F7', '1449681D', 'KULE'], ['F8', 'thyao', 'KUCUK'], ['F9', "AB\u{15E}CD", 'TURKCE'], ['FA', 'UZUNKOD', 'UZUN']);
        $this->sync();

        $this->assertCount(6, $this->live());
        $this->assertSame(6, Stock::count());
    }

    public function test_same_code_twice_keeps_the_known_stock(): void
    {
        $this->sync();
        $id = $this->live()['THYAO'];
        $this->nextWeek();
        array_unshift($this->source['Common Stock'], ['F0', 'THYAO', 'KOPYA']);
        $this->sync();

        $this->assertSame([$id, 6], [$this->live()['THYAO'], Stock::count()]);
    }

    public function test_code_added_by_hand_is_matched_when_the_list_catches_up(): void
    {
        $this->sync();
        $mine = Stock::create(['live_code' => 'YENIH', 'code' => 'YENIH']);
        $this->nextWeek();
        $this->source['Common Stock'][] = ['F7', 'YENIH', 'YENI HALKA ARZ'];
        $this->sync();

        $this->assertSame($mine->id, $this->live()['YENIH']);
        $this->assertSame([self::figi('F7'), 'YENI HALKA ARZ'], [$mine->refresh()->figi, $mine->name]);
    }

    /** Eskiden elle eklenen kod başka hisseye geçince benzersiz dizin bütün listeyi durdururdu. */
    public function test_code_added_by_hand_never_blocks_the_list(): void
    {
        $this->sync();
        $known = Stock::create(['live_code' => 'YENIK', 'code' => 'YENIK']);
        $old = Stock::create(['live_code' => 'ESKIE', 'code' => 'ESKIE']);
        DB::table('stocks')->where('id', $old->id)->update(['created_at' => now()->subDays(61)]);
        $untouched = Stock::create(['live_code' => 'BEKLE', 'code' => 'BEKLE']);
        $asels = $this->live()['ASELS'];

        $this->nextWeek();
        $this->source['Common Stock'][1][1] = 'YENIK';                     // bilinen hisse bu koda geçti
        $this->source['Common Stock'][] = ['F7', 'ESKIE', 'BASKA SIRKET']; // 60 günden eski kod yeni şirketin
        $this->sync();

        $this->assertSame($asels, $this->live()['YENIK']);
        $this->assertNotSame($old->id, $this->live()['ESKIE']);
        $this->assertSame([null, null, 'BEKLE'], [$known->refresh()->live_code, $old->refresh()->live_code, $untouched->refresh()->live_code]);
        $this->assertSame(['YENIK', 'ESKIE'], [$known->code, $old->code]);
    }

    public function test_incomplete_or_failed_fetch_changes_nothing(): void
    {
        $this->sync();
        $before = DB::table('stocks')->orderBy('id')->get()->toArray();
        $this->nextWeek();
        $this->source['Common Stock'][0][1] = 'BASKA';

        $this->missing = 1;
        $this->artisan('finance:sync-stocks')->expectsOutputToContain('eksik geldi (share: 4/5)')->assertSuccessful();
        $this->missing = 0;
        $this->status = 429;
        $this->artisan('finance:sync-stocks')->expectsOutputToContain('HTTP 429')->assertSuccessful();
        $this->status = 'down';
        $this->artisan('finance:sync-stocks')->expectsOutputToContain('api.openfigi.com yanıt vermedi (ConnectionException)')
            ->doesntExpectOutputToContain('cURL error')->assertSuccessful();

        $this->assertEquals($before, DB::table('stocks')->orderBy('id')->get()->toArray());
    }

    public function test_unexpected_answer_is_refused(): void
    {
        foreach ([['data' => 'x', 'total' => 1], ['error' => 'Invalid'], ['data' => [['figi' => 'kisa', 'ticker' => 'THYAO', 'name' => 'X']], 'total' => 1]] as $answer) {
            Http::swap(new Factory);
            Http::fake(['api.openfigi.com/*' => Http::response($answer)]);
            $this->artisan('finance:sync-stocks')->expectsOutputToContain('beklenen biçimde değil')->assertFailed();
        }
        $this->assertSame(0, Stock::count());
    }

    public function test_shrunken_list_is_refused_unless_forced(): void
    {
        $this->source['REIT'] = array_map(fn (int $i) => ['R'.$i, 'REIT'.$i], range(0, 9));
        $this->sync();
        $this->nextWeek();
        $all = $this->source['REIT'];

        $this->source['REIT'] = array_slice($all, 0, 5);   // 5 kayıp: gerçek olabilir
        $this->source['Closed-End Fund'] = [];
        $this->sync();
        $this->assertCount(9, $this->live());

        $this->source['REIT'] = $all;
        $this->sync(force: true);
        $this->nextWeek();
        $this->source['REIT'] = [];                         // 10 kayıp: kaynak eksik
        $this->artisan('finance:sync-stocks')->expectsOutputToContain('reit türünde 10 hisseden 10 tanesi kayıp')->assertSuccessful();
        $this->assertCount(14, $this->live());

        $this->sync(force: true);
        $this->assertCount(4, $this->live());
    }

    public function test_long_outage_and_empty_list_fail_the_task(): void
    {
        $this->status = 503;
        $this->artisan('finance:sync-stocks')->assertFailed();   // liste hiç alınamadı

        $this->status = 200;
        $this->sync();
        $this->status = 503;
        $this->at('2027-01-15 09:00:00');
        $this->artisan('finance:sync-stocks')->assertSuccessful();
        $this->at('2027-01-15 09:10:00');                        // 21 gün
        $this->artisan('finance:sync-stocks')->expectsOutputToContain('uzun süredir')->assertFailed();
    }

    public function test_prune_removes_only_unused_codes_added_by_hand(): void
    {
        $this->sync();
        Stock::create(['live_code' => 'YANLS', 'code' => 'YANLS']);
        // Birinin kaydı ya da yalnızca yazılmış fiyatı, seviyesi, temettüsü kalan kod silinmez.
        $used = Stock::create(['live_code' => 'ELDEH', 'code' => 'ELDEH']);
        $priced = Stock::create(['live_code' => 'FIYAT', 'code' => 'FIYAT']);
        $paid = Stock::create(['live_code' => 'TEMET', 'code' => 'TEMET']);
        $planned = Stock::create(['live_code' => 'SEVIY', 'code' => 'SEVIY']);
        $userId = User::factory()->create()->id;
        Transaction::factory()->create(['user_id' => $userId, 'type' => 'income', 'account_id' => Account::factory()->create(['user_id' => $userId, 'currency' => 'TRY'])->id, 'stock_id' => $paid->id]);
        DB::table('stock_levels')->insert(['user_id' => $userId, 'stock_id' => $planned->id, 'set_on' => now()->toDateString(), 'support' => 10_000]);
        DB::table('stock_trades')->insert(['user_id' => $userId, 'stock_id' => $used->id, 'side' => 'buy', 'traded_on' => now()->toDateString(), 'quantity' => 10_000, 'price' => 10_000]);
        DB::table('stock_prices')->insert(['user_id' => $userId, 'stock_id' => $priced->id, 'day' => now()->toDateString(), 'price' => 10_000]);
        $this->at(now()->addDays(7)->toDateTimeString());
        Stock::create(['live_code' => 'YENIH', 'code' => 'YENIH']);
        $this->at(now()->addSecond()->toDateTimeString());
        $this->artisan('finance:prune')->expectsOutputToContain('elle eklenmiş hisse: 1 silindi')->assertSuccessful();

        $this->assertArrayNotHasKey('YANLS', $this->live());
        $this->assertCount(11, $this->live());
    }
}
