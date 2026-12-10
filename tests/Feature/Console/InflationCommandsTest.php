<?php

namespace Tests\Feature\Console;

use App\Domain\Inflation\CpiGroup;
use App\Models\Account;
use App\Models\Category;
use App\Models\User;
use App\Notifications\InflationNotification;
use App\Services\Inflation\CpiRates;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** TÜFE yükleme (CSV, EVDS) ve aylık enflasyon bildirimi (ADR 0028). */
class InflationCommandsTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 10:00:00');
        CarbonImmutable::setTestNow('2026-12-09 10:00:00');
        $this->file = tempnam(sys_get_temp_dir(), 'cpi');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function csv(string $content): string
    {
        file_put_contents($this->file, $content);

        return $this->file;
    }

    private function rate(string $group, string $period): ?float
    {
        $value = DB::table('cpi_rates')->where('group', $group)->where('period', $period.'-01')->value('monthly_change');

        return $value === null ? null : (float) $value;
    }

    public function test_csv_is_imported_with_comma_or_semicolon_and_turkish_decimals(): void
    {
        $this->artisan('finance:import-cpi', ['path' => $this->csv("\xEF\xBB\xBFperiod,group,monthly_change\n2026-10,general,2.55\n2026-10,food,\"1,87\"\n2026-11,food,1,5\n")])
            ->expectsOutputToContain('3 TÜFE oranı yüklendi')->assertSuccessful();
        $this->artisan('finance:import-cpi', ['path' => $this->csv("period;group;monthly_change\r\n2026-11;general;2,25\r\n2026-10;general;2.60\r\n")])
            ->assertSuccessful();

        $this->assertSame(2.6, $this->rate('general', '2026-10'));   // güncellendi
        $this->assertSame(2.25, $this->rate('general', '2026-11'));
        $this->assertSame(1.87, $this->rate('food', '2026-10'));
        $this->assertSame(1.5, $this->rate('food', '2026-11'));
        $this->assertSame('csv', DB::table('cpi_rates')->value('source'));
    }

    public function test_one_invalid_row_rejects_the_whole_file(): void
    {
        $rows = [
            'period,group,monthly_change',
            '2026-10,general,2.55',
            '2026-13,general,1',       // ay yok
            '2027-01,general,1',       // gelecek
            '1999-12,general,1',       // çok eski
            '2026-10,genel,1',         // bilinmeyen grup
            '2026-10,food,abc',        // sayı değil
            '2026-10,food,150',        // aralık dışı
            '2026-10,food',            // eksik sütun
        ];

        $this->artisan('finance:import-cpi', ['path' => $this->csv(implode("\n", $rows))])
            ->expectsOutputToContain('7 hatalı satır; hiçbir şey yazılmadı')->assertFailed();

        $this->assertDatabaseCount('cpi_rates', 0);
    }

    public function test_csv_header_and_file_are_checked(): void
    {
        $this->artisan('finance:import-cpi', ['path' => $this->csv("ay,grup,oran\n2026-10,general,1\n")])->assertFailed();
        $this->artisan('finance:import-cpi', ['path' => sys_get_temp_dir().'/olmayan-dosya.csv'])->assertFailed();
        $this->assertDatabaseCount('cpi_rates', 0);
    }

    public function test_every_cpi_group_has_a_verified_evds_series(): void
    {
        // Kodlar EVDS'nin bie_tukfiy2025 veri grubundan (2026-12'de doğrulandı).
        // 2003 bazının TP.FG.J* kodları artık veri döndürmüyor.
        $series = config('inflation.evds.series');
        $this->assertEqualsCanonicalizing(CpiGroup::values(), array_keys($series));

        $codes = [];
        foreach ($series as $group => $list) {
            $this->assertNotEmpty($list, $group);
            foreach ($list as $s) {
                $this->assertMatchesRegularExpression('/^TP\.TUKFIY2025\.(GENEL|\d\d)$/', $s['code'], $group);
                $this->assertSame('2005-01', $s['from']);
                $codes[] = $s['code'];
            }
        }
        $this->assertSame($codes, array_unique($codes), 'Bir kod iki gruba bağlanmamalı');
        $this->assertSame('TP.TUKFIY2025.GENEL', $series['general'][0]['code']);
        $this->assertSame('TP.TUKFIY2025.13', $series['personal_care'][0]['code']);
    }

    public function test_fetch_does_nothing_without_a_key(): void
    {
        config(['inflation.evds.key' => null]);
        Http::fake();

        $this->artisan('finance:fetch-cpi')->expectsOutputToContain('EVDS_API_KEY tanımlı değil')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_fetch_turns_index_levels_into_monthly_changes_without_mixing_base_years(): void
    {
        config([
            'inflation.evds.key' => 'gizli-anahtar',
            'inflation.evds.series' => [
                'general' => [
                    ['code' => 'TP.FG.J0', 'from' => '2004-01', 'to' => '2025-12'],
                    ['code' => 'TP.YENI.GENEL', 'from' => '2026-01', 'to' => null],
                ],
                'food' => [['code' => 'TP.FG.J01', 'from' => '2004-01', 'to' => '2025-12']],
            ],
        ]);
        Http::fake(['evds3.tcmb.gov.tr/*' => Http::response(['items' => [
            ['Tarih' => '2025-10', 'TP_FG_J0' => '3000', 'TP_FG_J01' => '4000', 'TP_YENI_GENEL' => null],
            // Yeni serinin 2025-11 değeri yalnızca 2025-12'nin önceki ayıdır; 2025-12 oranı eski seriden gelir.
            ['Tarih' => '2025-11', 'TP_FG_J0' => '3030', 'TP_FG_J01' => '4080', 'TP_YENI_GENEL' => '90'],
            ['Tarih' => '2025-12', 'TP_FG_J0' => '3060.3', 'TP_FG_J01' => '0', 'TP_YENI_GENEL' => '100'],
            ['Tarih' => '2026-1', 'TP_FG_J0' => null, 'TP_FG_J01' => null, 'TP_YENI_GENEL' => '104.5'],
            ['Tarih' => '2026-2', 'TP_FG_J0' => null, 'TP_YENI_GENEL' => '250'],   // %139: aralık dışı, atlanır
            ['Tarih' => 'bozuk', 'TP_YENI_GENEL' => '1'],
        ]])]);

        $this->artisan('finance:fetch-cpi')->expectsOutputToContain('4 TÜFE oranı güncellendi, 1 geçersiz değer atlandı')->assertSuccessful();

        $this->assertSame(1.0, $this->rate('general', '2025-11'));
        $this->assertSame(1.0, $this->rate('general', '2025-12'));
        $this->assertSame(4.5, $this->rate('general', '2026-01'));   // yeni seri kendi 2025-12 değerinden
        $this->assertSame(2.0, $this->rate('food', '2025-11'));
        $this->assertNull($this->rate('food', '2025-12'));             // sıfır endeks kullanılmaz
        $this->assertNull($this->rate('general', '2026-02'));
        $this->assertSame('evds', DB::table('cpi_rates')->value('source'));

        Http::assertSent(fn (Request $r) => $r->hasHeader('key', 'gizli-anahtar')
            && ! str_contains($r->url(), 'gizli-anahtar')
            && str_starts_with($r->url(), 'https://evds3.tcmb.gov.tr/igmevdsms-dis/series=TP.FG.J0-TP.YENI.GENEL-TP.FG.J01&')
            && str_contains($r->url(), 'startDate=01-10-2025&endDate=01-12-2026'));
    }

    public function test_fetch_fails_cleanly_on_errors_without_leaking_the_key(): void
    {
        config(['inflation.evds.key' => 'gizli-anahtar']);
        Http::fake(['*' => Http::response('<html>bakım</html>', 503)]);

        $this->artisan('finance:fetch-cpi')
            ->doesntExpectOutputToContain('gizli-anahtar')
            ->expectsOutputToContain('HTTP 503')
            ->assertFailed();

        config(['inflation.evds.url' => 'http://evds.example/']);
        $this->artisan('finance:fetch-cpi')->expectsOutputToContain('https')->assertFailed();
        $this->assertDatabaseCount('cpi_rates', 0);
    }

    /** 12 ay genel %2, gıda %3; kullanıcının yalnızca market harcaması var. */
    private function setUpNotification(array $userAttributes = []): User
    {
        $rows = [];
        foreach (range(0, 11) as $i) {
            $m = CarbonImmutable::parse('2025-12-01')->addMonths($i)->format('Y-m');
            $rows[] = ['group' => 'general', 'period' => $m, 'monthly_change' => 2];
            $rows[] = ['group' => 'food', 'period' => $m, 'monthly_change' => 3];
        }
        app(CpiRates::class)->store($rows, 'csv');

        $user = User::factory()->create(['currency' => 'TRY', ...$userAttributes]);
        $account = Account::factory()->create(['user_id' => $user->id]);
        $market = Category::factory()->create(['user_id' => $user->id, 'name' => 'Market']);
        foreach (['2026-09-05', '2026-10-05', '2026-11-05'] as $date) {
            DB::table('transactions')->insert([
                'user_id' => $user->id, 'account_id' => $account->id, 'category_id' => $market->id, 'type' => 'expense',
                'amount_minor' => 100000, 'currency' => 'TRY', 'date' => $date, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $user;
    }

    public function test_monthly_notification_is_sent_once_with_the_personal_rate(): void
    {
        $user = $this->setUpNotification();
        $other = $this->setUpNotification();
        User::factory()->create(['currency' => 'TRY']);   // verisi yok: bildirim almaz

        $this->artisan('finance:notify-inflation')->expectsOutputToContain('2 kullanıcıya')->assertSuccessful();
        $this->artisan('finance:notify-inflation')->expectsOutputToContain('0 kullanıcıya')->assertSuccessful();

        $this->assertSame(1, $user->notifications()->count());
        $this->assertSame(1, $other->notifications()->count());
        $this->assertDatabaseCount('notifications', 2);
        $n = $user->notifications()->first();
        $this->assertSame(InflationNotification::class, $n->type);
        $this->assertSame('Enflasyonun resmî orandan yüksek', $n->data['title']);
        $this->assertSame('Kasım verisiyle senin sepetinde yıllık enflasyon %42,6, resmî TÜFE %26,8. En çok etkileyen: Gıda ve alkolsüz içecekler.', $n->data['body']);
        $this->assertSame(['/inflation', '2026-11', 42.58, 26.82], [$n->data['url'], $n->data['period'], $n->data['personal'], $n->data['official']]);
        $this->assertDatabaseHas('inflation_notices', ['user_id' => $user->id, 'period' => '2026-11-01']);

        // Okunabilir bildirim API'si üzerinden de görünür, bağlantı uygulama içidir.
        $this->actingAs($user)->getJson('/api/v1/notifications')->assertJsonPath('data.0.url', '/inflation');
    }

    public function test_concurrent_claim_falls_back_to_one_notification_per_user(): void
    {
        $user = $this->setUpNotification();
        $other = $this->setUpNotification();
        // Eşzamanlı çalışma: hesap sorgusu biter bitmez başka bir süreç $user'ın
        // hakkını alıp bildirimini gönderiyor.
        $raced = false;
        DB::listen(function ($query) use ($user, &$raced) {
            if (! $raced && str_contains($query->sql, 'from `transactions` as `t`')) {
                $raced = true;
                DB::table('inflation_notices')->insert(['user_id' => $user->id, 'period' => '2026-11-01', 'created_at' => now()]);
            }
        });

        $this->artisan('finance:notify-inflation')->expectsOutputToContain('1 kullanıcıya')->assertSuccessful();

        $this->assertTrue($raced);
        $this->assertSame(0, $user->notifications()->count());   // hakkı diğer süreç aldı
        $this->assertSame(1, $other->notifications()->count());
        $this->assertDatabaseCount('inflation_notices', 2);
    }

    public function test_notification_respects_setting_demo_deletion_and_stale_data(): void
    {
        Notification::fake();
        $off = $this->setUpNotification(['inflation_notifications' => false]);
        $demo = $this->setUpNotification(['is_demo' => true]);
        $leaving = $this->setUpNotification(['deletion_scheduled_at' => now()->addDays(3)]);

        $this->artisan('finance:notify-inflation')->expectsOutputToContain('0 kullanıcıya')->assertSuccessful();

        // Veri eskiyse (son ay 2026-11, bugün 2027-03) kimseye gitmez.
        $fresh = $this->setUpNotification();
        $this->travelTo('2027-03-09 10:00:00');
        CarbonImmutable::setTestNow('2027-03-09 10:00:00');
        $this->artisan('finance:notify-inflation')->expectsOutputToContain('0 kullanıcıya')->assertSuccessful();

        Notification::assertNothingSent();
        $this->assertDatabaseCount('inflation_notices', 0);
        unset($off, $demo, $leaving, $fresh);
    }

    public function test_settings_toggle_inflation_notifications(): void
    {
        $user = User::factory()->create();
        $this->assertTrue($user->fresh()->inflation_notifications);

        $this->actingAs($user)->putJson('/api/v1/settings', ['currency' => 'TRY', 'locale' => 'tr', 'inflation_notifications' => false])->assertOk();

        $this->assertFalse($user->fresh()->inflation_notifications);
        $this->actingAs($user->fresh())->getJson('/api/v1/settings')->assertJsonPath('data.inflation_notifications', false);
    }

    public function test_csv_with_a_repeated_row_is_rejected_whole(): void
    {
        $this->artisan('finance:import-cpi', ['path' => $this->csv("period,group,monthly_change\n2026-10,general,2.5\n2026-11,general,2.0\n2026-10,general,9.9\n")])
            ->expectsOutputToContain('satır 4: 2026-10 general dosyada birden çok kez var')
            ->assertFailed();

        $this->assertSame(0, DB::table('cpi_rates')->count());
    }

    public function test_reimporting_the_same_csv_changes_nothing(): void
    {
        $file = $this->csv("period,group,monthly_change\n2026-10,general,2.5\n2026-11,general,2.0\n");
        $this->artisan('finance:import-cpi', ['path' => $file])->expectsOutputToContain('2 TÜFE oranı yüklendi.')->assertSuccessful();
        $this->artisan('finance:import-cpi', ['path' => $file])->expectsOutputToContain('0 TÜFE oranı yüklendi, 2 oran zaten aynıydı.')->assertSuccessful();
    }

    public function test_fetch_fails_loudly_when_a_group_returns_nothing_but_keeps_what_arrived(): void
    {
        // Seri kodu değişirse EVDS o kod için boş döner: veri sessizce eskimesin.
        config([
            'inflation.evds.key' => 'gizli-anahtar',
            'inflation.evds.series' => [
                'general' => [['code' => 'TP.TUKFIY2025.GENEL', 'from' => '2005-01', 'to' => null]],
                'food' => [['code' => 'TP.TUKFIY2025.01', 'from' => '2005-01', 'to' => null]],
                'housing' => [['code' => 'TP.ESKI.KOD', 'from' => '2005-01', 'to' => null]],
            ],
        ]);
        app(CpiRates::class)->store([['group' => 'housing', 'period' => '2026-09', 'monthly_change' => 3.0]], 'csv');
        Http::fake(['evds3.tcmb.gov.tr/*' => Http::sequence()
            ->push(['items' => [
                ['Tarih' => '2026-10', 'TP_TUKFIY2025_GENEL' => '100', 'TP_TUKFIY2025_01' => '200'],
                ['Tarih' => '2026-11', 'TP_TUKFIY2025_GENEL' => '102', 'TP_TUKFIY2025_01' => '203'],
            ]])
            ->push(['items' => []])]);

        $this->artisan('finance:fetch-cpi')
            ->expectsOutputToContain('2 TÜFE oranı güncellendi')
            ->expectsOutputToContain('EVDS şu gruplar için oran döndürmedi: housing')
            ->assertFailed();

        $this->assertSame(2.0, $this->rate('general', '2026-11'));
        $this->assertSame(1.5, $this->rate('food', '2026-11'));
        $this->assertSame(3.0, $this->rate('housing', '2026-09'));   // eski veri silinmez

        // Hiç veri gelmezse de hata; mevcut oranlar yerinde kalır.
        $this->artisan('finance:fetch-cpi')->expectsOutputToContain('general, food, housing')->assertFailed();
        $this->assertSame(3, DB::table('cpi_rates')->count());
    }

    public function test_repeated_fetch_of_the_same_months_keeps_the_rate_cache(): void
    {
        config([
            'inflation.evds.key' => 'gizli-anahtar',
            'inflation.evds.series' => ['general' => [['code' => 'TP.TUKFIY2025.GENEL', 'from' => '2005-01', 'to' => null]]],
        ]);
        Http::fake(['evds3.tcmb.gov.tr/*' => Http::response(['items' => [
            ['Tarih' => '2026-10', 'TP_TUKFIY2025_GENEL' => '100'],
            ['Tarih' => '2026-11', 'TP_TUKFIY2025_GENEL' => '101.5'],
        ]])]);
        $cpi = app(CpiRates::class);

        $this->artisan('finance:fetch-cpi')->expectsOutputToContain('1 TÜFE oranı güncellendi.')->assertSuccessful();
        $version = $cpi->version();
        $this->artisan('finance:fetch-cpi')->expectsOutputToContain('0 TÜFE oranı güncellendi, 1 oran değişmedi.')->assertSuccessful();
        $this->assertSame($version, $cpi->version());
    }
}
