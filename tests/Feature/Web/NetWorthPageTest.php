<?php

namespace Tests\Feature\Web;

use App\Http\Middleware\SubmitOnce;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\NetWorthItem;
use App\Models\User;
use App\Services\NetWorth\NetWorthItems;
use App\View\NetWorthChart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Net varlık sayfası: kalem ekleme ve değerleme, sınırlar, yetki, gizlilik. */
class NetWorthPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-16 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
    }

    private function send(string $method, string $url, array $data = []): TestResponse
    {
        return $this->actingAs($this->user)->call($method, $url, [SubmitOnce::FIELD => Str::random(40), ...$data]);
    }

    private function item(?User $user = null, string $kind = 'vehicle', string $day = '2026-10-01', int $minor = 5000000, string $currency = 'TRY', string $name = 'Araba'): NetWorthItem
    {
        return app(NetWorthItems::class)->create(($user ?? $this->user)->id, ['name' => $name, 'kind' => $kind, 'currency' => $currency], $day, $minor);
    }

    private function page(string $query = ''): TestResponse
    {
        return $this->actingAs($this->user)->get('/net-worth'.$query)->assertOk();
    }

    public function test_empty_page_offers_the_form(): void
    {
        $this->page()->assertSee('Henüz varlık yok.')->assertSee('Borç görünmüyor.')->assertSee('Varlık ya da borç ekle')
            ->assertSee('Geçmiş, kayıtların biriktikçe')->assertDontSee('Ne değişti?');
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/net-worth')->assertRedirect('/login');
    }

    public function test_item_is_created_with_a_local_amount(): void
    {
        $this->send('POST', '/net-worth', ['name' => 'Ev', 'kind' => 'home', 'currency' => 'TRY', 'amount' => '4.250.000,50', 'valued_on' => '2026-12-01'])
            ->assertRedirect('/net-worth');

        $item = NetWorthItem::with('values')->sole();
        $this->assertSame([$this->user->id, 'Ev', 425000050, '2026-12-01'], [$item->user_id, $item->name, $item->values->sole()->amount_minor, $item->values->sole()->valued_on->toDateString()]);
        $this->page()->assertSee('₺4.250.000,50')->assertSee('1 Ara 2026 değeri');
        $this->assertSame(['net_worth_item.created', 'net_worth_value.created'], AuditLog::where('user_id', $this->user->id)->orderBy('id')->pluck('action')->all());
    }

    public function test_net_is_assets_minus_debts_with_reasons(): void
    {
        Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '1000', 'created_at' => '2026-10-05 10:00:00']);
        $car = $this->item();
        $this->item(kind: 'loan', minor: 2000000, name: 'Kredi');
        app(NetWorthItems::class)->setValue($car, '2026-12-10', 5500000);

        $this->page()->assertSee('₺36.000,00')->assertSee('Bu ay ₺5.000,00 arttı.')
            ->assertSee('Değer güncellemeleri')->assertSee('+₺5.000,00')->assertDontSee('Kur farkı');
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string}> */
    public static function invalid(): iterable
    {
        yield 'ad boş' => [['name' => ''], 'name'];
        yield 'ad uzun' => [['name' => str_repeat('a', 81)], 'name'];
        yield 'ad dizi' => [['name' => ['x']], 'name'];
        yield 'tür' => [['kind' => 'gemi'], 'kind'];
        yield 'birim' => [['currency' => 'GBP'], 'currency'];
        yield 'eksi tutar' => [['amount' => '-5'], 'amount'];
        yield 'üç basamak' => [['amount' => '1,234'.'5'], 'amount'];
        yield 'çok büyük' => [['amount' => '1000000000'], 'amount'];
        yield 'tutar dizi' => [['amount' => ['1']], 'amount'];
        yield 'ileri tarih' => [['valued_on' => '2026-12-17'], 'valued_on'];
        yield 'çok eski' => [['valued_on' => '1999-12-31'], 'valued_on'];
        yield 'bozuk tarih' => [['valued_on' => '2026-02-30'], 'valued_on'];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('invalid')]
    public function test_invalid_input_is_rejected(array $data, string $field): void
    {
        $this->send('POST', '/net-worth', ['name' => 'Ev', 'kind' => 'home', 'currency' => 'TRY', 'amount' => '100', 'valued_on' => '2026-12-01', ...$data])
            ->assertSessionHasErrors($field);
        $this->assertSame(0, NetWorthItem::count());
    }

    public function test_same_day_value_is_replaced_and_zero_is_allowed(): void
    {
        $item = $this->item(kind: 'loan');
        $this->send('POST', "/net-worth/{$item->id}/deger", ['amount' => '400', 'valued_on' => '2026-12-10'])->assertRedirect("/net-worth/{$item->id}");
        $this->send('POST', "/net-worth/{$item->id}/deger", ['amount' => '0', 'valued_on' => '2026-12-10'])->assertSessionHasNoErrors();

        $this->assertSame([5000000, 0], $item->values()->pluck('amount_minor')->all());
        $this->actingAs($this->user)->get("/net-worth/{$item->id}")->assertOk()->assertSee('10 Aralık 2026')->assertSee('₺0,00');
        // Sıfıra inen borç listede kalır: değeri yeniden yazılabilir.
        $this->page()->assertSee("/net-worth/{$item->id}", false);
    }

    public function test_item_can_be_renamed_closed_and_reopened(): void
    {
        $item = $this->item();
        $this->send('PUT', "/net-worth/{$item->id}", ['name' => 'Eski araba', 'closed_on' => '2026-12-05'])->assertRedirect();
        $this->page()->assertSee('Kapananlar')->assertSee('5 Aralık 2026 tarihinde kapandı')->assertSee('Eklenen ve kapanan kalemler');

        $this->send('PUT', "/net-worth/{$item->id}", ['name' => 'Eski araba', 'closed_on' => ''])->assertRedirect();
        $this->assertNull($item->fresh()->closed_on);
        $this->send('PUT', "/net-worth/{$item->id}", ['name' => 'X', 'closed_on' => '2027-01-01'])->assertSessionHasErrorsIn('item', 'closed_on');
    }

    public function test_last_value_cannot_be_deleted_but_the_item_can(): void
    {
        $item = $this->item();
        app(NetWorthItems::class)->setValue($item, '2026-12-01', 1);
        [$first, $second] = $item->values()->pluck('id')->all();

        $this->send('DELETE', "/net-worth/{$item->id}/deger/{$second}")->assertSessionHasNoErrors();
        $this->send('DELETE', "/net-worth/{$item->id}/deger/{$first}")->assertSessionHasErrors('form');
        $this->assertSame(1, $item->values()->count());

        $this->send('DELETE', "/net-worth/{$item->id}", ['_confirmed' => '1'])->assertRedirect('/net-worth');
        $this->assertSame([0, 0], [NetWorthItem::count(), DB::table('net_worth_values')->count()]);
        $this->assertSame(1, AuditLog::where('action', 'net_worth_item.deleted')->where('user_id', $this->user->id)->count());
    }

    public function test_limits_are_enforced(): void
    {
        $item = $this->item();
        $rows = [];
        for ($i = 1; $i < NetWorthItem::MAX_VALUES; $i++) {
            $rows[] = ['net_worth_item_id' => $item->id, 'valued_on' => now()->subDays($i + 100)->toDateString(), 'amount_minor' => 1];
        }
        DB::table('net_worth_values')->insert($rows);
        $this->send('POST', "/net-worth/{$item->id}/deger", ['amount' => '1', 'valued_on' => '2026-12-16'])->assertSessionHasErrors('amount');
        // Var olan günü düzeltmek sınıra takılmaz.
        $this->send('POST', "/net-worth/{$item->id}/deger", ['amount' => '1', 'valued_on' => '2026-10-01'])->assertSessionHasNoErrors();

        DB::table('net_worth_items')->insert(array_fill(0, NetWorthItem::MAX_PER_USER - 1, ['user_id' => $this->user->id, 'name' => 'x', 'kind' => 'home', 'currency' => 'TRY']));
        $this->send('POST', '/net-worth', ['name' => 'Ev', 'kind' => 'home', 'currency' => 'TRY', 'amount' => '1', 'valued_on' => '2026-12-01'])->assertSessionHasErrors('name');
        $this->assertSame(NetWorthItem::MAX_PER_USER, NetWorthItem::count());
        $this->page();
    }

    public function test_other_users_items_do_not_exist(): void
    {
        $other = User::factory()->create();
        $item = $this->item($other);
        $value = $item->values()->value('id');
        $mine = $this->item(name: 'Benimki');

        $this->actingAs($this->user)->get("/net-worth/{$item->id}")->assertNotFound();
        $this->send('PUT', "/net-worth/{$item->id}", ['name' => 'Ele geçti'])->assertNotFound();
        $this->send('POST', "/net-worth/{$item->id}/deger", ['amount' => '1', 'valued_on' => '2026-12-01'])->assertNotFound();
        $this->send('DELETE', "/net-worth/{$item->id}/deger/{$value}")->assertNotFound();
        $this->send('DELETE', "/net-worth/{$item->id}")->assertNotFound();
        // Kendi kaleminin adresi üzerinden de başkasının değerine ulaşılamaz.
        $this->send('DELETE', "/net-worth/{$mine->id}/deger/{$value}")->assertNotFound();
        $this->assertSame(['Araba', 1], [$item->fresh()->name, $item->values()->count()]);
        $this->page()->assertDontSee('Araba');
    }

    public function test_names_are_escaped(): void
    {
        $item = $this->item(name: '<script>alert(1)</script>');
        $this->page()->assertDontSee('<script>alert(1)', false);
        $this->actingAs($this->user)->get("/net-worth/{$item->id}")->assertDontSee('<script>alert(1)', false);
    }

    public function test_privacy_mode_hides_amounts_and_the_chart(): void
    {
        $item = $this->item(minor: 7654321);
        $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/net-worth')->assertOk()
            ->assertDontSee('76.543')->assertDontSee('<polyline', false)->assertSee('•••');
        $this->actingAs($this->user)->withCookie('privacy', 'on')->get("/net-worth/{$item->id}")->assertDontSee('76.543');
    }

    public function test_foreign_item_shows_both_amounts_or_says_there_is_no_rate(): void
    {
        $this->item(kind: 'investment', minor: 100000, currency: 'USD', name: 'Fon');
        $this->page()->assertSee('USD kuru henüz alınamadı')->assertSee('kur yok');

        DB::table('market_rate_days')->insert([['symbol' => 'usd', 'day' => '2026-10-30', 'buy' => 400000], ['symbol' => 'usd', 'day' => '2026-12-15', 'buy' => 500000]]);
        $this->page()->assertSee('₺50.000,00')->assertSee('$1.000,00')->assertSee('Kur farkı')->assertDontSee('kur yok');
    }

    public function test_old_values_ask_for_an_update(): void
    {
        $this->item(day: '2026-09-16');
        $this->page()->assertDontSee('Değer üç aydan eski.');
        $this->item(day: '2026-09-15');
        $this->page()->assertSee('Değer üç aydan eski.');
    }

    public function test_bad_range_falls_back_to_twelve_months(): void
    {
        $this->item(day: '2020-01-01');
        foreach (['?ay=99' => 13, '?ay[]=1' => 13, '?ay=6' => 7, '?ay=24' => 25] as $query => $bars) {
            $this->assertSame($bars, substr_count((string) $this->page($query)->getContent(), 'fill-income/55'), $query);
        }
    }

    public function test_query_count_does_not_grow_with_items(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->page();

            return count(DB::getQueryLog());
        };
        Account::factory()->create(['user_id' => $this->user->id]);
        $this->item();
        $few = $count();
        for ($i = 0; $i < 10; $i++) {
            $this->item(name: 'K'.$i);
            Account::factory()->create(['user_id' => $this->user->id]);
        }
        $this->assertSame($few, $count());
    }

    public function test_english_page(): void
    {
        $this->user->update(['locale' => 'en']);
        $this->item();
        $this->page()->assertSee('What you own minus what you owe')->assertSee('Vehicle')->assertDontSee('networth.');
    }

    public function test_chart_keeps_every_shape_inside_the_frame(): void
    {
        foreach ([[[5, 0]], [[0, 0], [0, 0]], [[0, 900], [10, 5], [99999999999999, 99999999999999]]] as $data) {
            $chart = NetWorthChart::build(array_map(fn ($p) => ['assets' => $p[0], 'debts' => $p[1], 'net' => $p[0] - $p[1], 'empty' => false], $data));
            foreach ($chart['bars'] as $bar) {
                $this->assertGreaterThanOrEqual(0, $bar['assetsY']);
                $this->assertSame($chart['zeroY'], $bar['assetsY'] + $bar['assetsH']);
                $this->assertLessThanOrEqual(NetWorthChart::HEIGHT, $chart['zeroY'] + $bar['debtsH']);
                $this->assertLessThanOrEqual(NetWorthChart::WIDTH, $bar['x'] + $chart['barWidth']);
            }
            foreach (explode(' ', $chart['net']) as $point) {
                [, $y] = array_map('intval', explode(',', $point));
                $this->assertTrue($y >= 0 && $y <= NetWorthChart::HEIGHT);
            }
        }
    }
}
