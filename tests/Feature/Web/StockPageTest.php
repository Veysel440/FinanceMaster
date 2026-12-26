<?php

namespace Tests\Feature\Web;

use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Hisse arama sayfası, elle kod ekleme ve kavramlar (ADR 0077, 0081). */
class StockPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['stocks.enabled' => true]);
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function seedList(): void
    {
        foreach ([
            'SISE' => 'TURK SISE VE CAM FABRIKALARI', 'THYAO' => 'TURK HAVA YOLLARI AO', 'ISCTR' => 'TURKIYE IS BANKASI-C',
            'YKBNK' => 'YAPI VE KREDI BANKASI AS', 'KCHOL' => 'KOC HOLDING AS', 'KOCMT' => 'KOC METALURJI AS', 'TRALT' => 'TURK ALTIN ISLETMELERI AS',
            'BAGFS' => 'BAGFAS BANDIRMA GUBRE', 'CMBTN' => 'CIMBETON HAZIRBETON',
        ] as $code => $name) {
            Stock::create(['figi' => str_pad($code, 12, '0'), 'code' => $code, 'live_code' => $code, 'name' => $name, 'kind' => 'share', 'synced_at' => '2026-12-25 22:30:00']);
        }
    }

    /** @return list<string> Sayfada görünen kodlar, sırasıyla */
    private function codes(string $query): array
    {
        $html = $this->get('/stocks?'.http_build_query(['q' => $query]))->assertOk()->getContent();
        preg_match_all('~tradingview\.com/symbols/BIST-([A-Z0-9]+)/~', $html, $m);

        return $m[1];
    }

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function searches(): array
    {
        return [
            'tam kod' => ['THYAO', ['THYAO']],
            'küçük harf, kod başı' => ['thy', ['THYAO']],
            'Türkçe harf' => ['iş bankası', ['ISCTR']],
            'kelimeler ayrı' => ['yapı kredi', ['YKBNK']],
            'halk arasındaki ad' => ['Şişecam', ['SISE']],
            'eski kod' => ['KOZAL', ['TRALT']],
            'önce kod, sonra ad' => ['koç', ['KOCMT', 'KCHOL']],
            'kelime içinde' => ['beton', ['CMBTN']],
            'iki harf kelime içinde aranmaz' => ['et', []],
            'yok' => ['trendyol', []],
            'yalnızca simge' => ['%_\'"<', []],
            'emoji' => ['🚀', []],
        ];
    }

    /** @param  list<string>  $expected */
    #[DataProvider('searches')]
    public function test_search_finds_by_code_and_name(string $query, array $expected): void
    {
        $this->seedList();
        $this->assertSame($expected, $this->codes($query));
    }

    public function test_page_lists_every_stock_with_a_chart_link_and_no_trading(): void
    {
        $this->seedList();
        $this->get('/stocks')->assertOk()
            ->assertSee('9 hisse')->assertSee('TURK HAVA YOLLARI AO')
            ->assertSee('href="https://tr.tradingview.com/symbols/BIST-THYAO/"', false)->assertSee('target="_blank" rel="noopener noreferrer"', false)
            ->assertSee('Liste 26 Aralık 2026 tarihinde OpenFIGI’den alındı.')   // İstanbul saatiyle
            ->assertSee('Grafiği aç')->assertSee('Burada hisse alınıp satılmaz')
            ->assertSee('href="'.url('/stocks').'"', false)->assertSee('href="'.url('/stocks/kavramlar').'"', false);
        // Yalnızca izleme: hissenin kayıt sayfası yoktur.
        $this->get('/stocks/'.Stock::firstOrFail()->id)->assertNotFound();

        $this->user->update(['locale' => 'en']);
        $this->get('/stocks?q=thyao')->assertOk()->assertSee('1 stock')->assertDontSee('1 stocks')
            ->assertSee('https://www.tradingview.com/symbols/BIST-THYAO/', false);
    }

    public function test_long_list_is_paged_and_keeps_the_search(): void
    {
        foreach (range(100, 159) as $i) {
            Stock::create(['figi' => 'BBG000000'.$i, 'code' => 'ABC'.$i, 'live_code' => 'ABC'.$i, 'name' => 'SIRKET', 'kind' => 'share', 'synced_at' => now()]);
        }
        $this->assertCount(50, $this->codes('sirket'));
        $this->get('/stocks?q=sirket&page=2')->assertOk()->assertSee('ABC159')->assertDontSee('ABC149')->assertSee('q=sirket&amp;page=1', false);
        $this->get('/stocks?page=9999')->assertOk();
    }

    public function test_empty_list_says_so(): void
    {
        $this->get('/stocks')->assertOk()->assertSee('Hisse listesi henüz alınmadı');
    }

    public function test_terms_are_explained_in_both_languages(): void
    {
        $this->get('/stocks/kavramlar')->assertOk()->assertSee('Direnç')->assertSee('Açığa satış')->assertSee('F/K')->assertSee('PD/DD')->assertSee('tavsiyesi değildir');
        $this->user->update(['locale' => 'en']);
        $this->get('/stocks/kavramlar')->assertOk()->assertSee('Resistance')->assertSee('Short selling');
        $this->assertSame(count(__('stocks.terms.items', locale: 'tr')), count(__('stocks.terms.items', locale: 'en')));
    }

    public function test_disabled_feature_has_no_page_and_no_menu(): void
    {
        config(['stocks.enabled' => false]);
        $this->get('/stocks')->assertNotFound();
        $this->get('/stocks/kavramlar')->assertNotFound();
        $this->post('/stocks', ['code' => 'YENIH'])->assertNotFound();
        $this->get('/rates')->assertOk()->assertDontSee(url('/stocks'));
        $this->assertSame(0, Stock::count());
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->app['auth']->forgetGuards();
        $this->get('/stocks')->assertRedirect('/login');
        $this->post('/stocks', ['code' => 'YENIH'])->assertRedirect('/login');
    }

    public function test_missing_code_can_be_added_once(): void
    {
        $this->seedList();
        $this->get('/stocks?q=yenih')->assertOk()->assertSee('YENIH kodunu ekle');
        $this->post('/stocks', ['code' => ' yenih '])->assertRedirect('/stocks?q=YENIH')->assertSessionHas('status', 'YENIH eklendi.');
        $this->post('/stocks', ['code' => 'YENIH'])->assertSessionHas('status', 'YENIH zaten listede.');
        $this->assertSame(1, Stock::whereNull('figi')->count());

        // Yalnızca kodunu tam yazan görür; genel listeyi kirletmez.
        $this->assertSame(['YENIH'], $this->codes('YENIH'));
        $this->assertSame([], $this->codes('YENI'));
        $this->assertNotContains('YENIH', $this->codes(''));
        $this->get('/stocks?q=YENIH')->assertSee('Adı henüz listede yok')->assertDontSee('kodunu ekle');
    }

    public function test_adding_is_not_offered_for_a_listed_or_impossible_code(): void
    {
        $this->seedList();
        foreach (['THYAO', 'türk hava', 'abc', '', '12345', 'UZUNKOD'] as $query) {
            $this->get('/stocks?'.http_build_query(['q' => $query]))->assertOk()->assertDontSee('kodunu ekle');
        }
    }

    /** @return array<string, array{0: mixed}> */
    public static function badCodes(): array
    {
        return ['boş' => [''], 'kısa' => ['ABC'], 'uzun' => ['ABCDEFG'], 'rakamla başlar' => ['1ABCD'], 'boşluklu' => ['AB CD'], 'dizi' => [['THYAO']]];
    }

    #[DataProvider('badCodes')]
    public function test_bad_code_is_refused(mixed $code): void
    {
        $this->from('/stocks')->post('/stocks', ['code' => $code])->assertRedirect('/stocks')
            ->assertSessionHasErrors(['code' => 'Hisse kodu harfle başlar, 4-6 harf ya da rakamdır.']);
        $this->get('/stocks')->assertOk()->assertSee('Hisse kodu harfle başlar');
        $this->assertSame(0, Stock::count());
    }

    public function test_daily_limit_is_per_user_and_existing_codes_do_not_count(): void
    {
        $this->seedList();
        $this->post('/stocks', ['code' => 'THYAO']);
        foreach (range(10, 19) as $i) {
            $this->post('/stocks', ['code' => 'YENI'.$i])->assertSessionHas('status');
        }
        $this->post('/stocks', ['code' => 'YENI20'])->assertSessionHasErrors('code');
        $this->assertSame(10, Stock::whereNull('figi')->count());

        $this->actingAs(User::factory()->create())->post('/stocks', ['code' => 'YENI20'])->assertSessionHasNoErrors();
        $this->travel(25)->hours();
        $this->actingAs($this->user)->post('/stocks', ['code' => 'YENI21'])->assertSessionHasNoErrors();
        $this->assertSame(12, Stock::whereNull('figi')->count());
    }

    public function test_array_in_the_search_box_is_ignored(): void
    {
        $this->seedList();
        $this->get('/stocks?q[]=THYAO')->assertOk()->assertSee('9 hisse');
    }
}
