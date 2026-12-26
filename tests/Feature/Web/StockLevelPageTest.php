<?php

namespace Tests\Feature\Web;

use App\Http\Middleware\SubmitOnce;
use App\Models\Stock;
use App\Models\StockLevel;
use App\Models\User;
use App\Services\Stocks\StockTrades;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Seviyeler, risk ve kaldıraç hesabı, kavramlar sayfası (ADR 0080). */
class StockLevelPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Stock $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['stocks.enabled' => true]);
        $this->travelTo('2026-12-17 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->stock = Stock::create(['code' => 'THYAO', 'live_code' => 'THYAO', 'name' => 'TURK HAVA YOLLARI AO']);
    }

    private function send(string $method, string $url, array $data = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->user)->from($this->path())->call($method, $url, [SubmitOnce::FIELD => Str::random(40), ...$data]);
    }

    private function path(string $more = ''): string
    {
        return "/stocks/{$this->stock->id}{$more}";
    }

    /** 100 lot, 50 TL. */
    private function bought(?User $as = null): void
    {
        $this->send('POST', $this->path('/kayit'), ['side' => 'buy', 'traded_on' => '2026-12-10', 'quantity' => '100', 'price' => '50'], $as)->assertSessionHasNoErrors();
    }

    private function levels(array $levels, ?User $as = null): TestResponse
    {
        return $this->send('PUT', $this->path('/seviyeler'), $levels, $as);
    }

    private function price(string $price, string $day = '2026-12-17'): TestResponse
    {
        return $this->send('PUT', '/stocks/fiyatlar', ['day' => $day, 'prices' => [$this->stock->id => $price]])->assertSessionHasNoErrors();
    }

    public function test_levels_are_written_shown_changed_and_removed(): void
    {
        $this->bought();
        $this->get($this->path())->assertOk()->assertSee('Seviyeler')->assertDontSee('Seviyelerin');
        $this->levels(['target' => '60', 'resistance' => '55,50', 'support' => '45', 'stop_loss' => '40'])->assertSessionHasNoErrors()->assertRedirect($this->path());
        // Uzaklık son fiyata göredir; 100 lot 40'tan satılırsa 1.000 TL zarar.
        $this->get($this->path())->assertOk()->assertSeeText('Seviyeler kaydedildi.')->assertSee('₺55,50')->assertSee('+%20')->assertSee('+%11')->assertSee('-%20')
            ->assertSeeText('₺1.000,00 zarar')->assertSeeText('₺1.000,00 kâr')->assertSee('17 Aralık 2026');
        $this->get($this->path('?islem=seviye'))->assertOk()->assertSee('value="55,5"', false);

        $this->travelTo('2026-12-18 10:00:00');
        $this->levels(['target' => '', 'resistance' => '', 'support' => '44', 'stop_loss' => ''])->assertSessionHasNoErrors();
        $this->assertSame(1, StockLevel::count());
        $row = StockLevel::firstOrFail();
        $this->assertSame([null, null, 440_000, null, '2026-12-18'], [$row->target, $row->resistance, $row->support, $row->stop_loss, $row->set_on->toDateString()]);

        $this->levels([])->assertSessionHas('status', 'Seviyeler silindi.');
        $this->assertSame(0, StockLevel::count());
    }

    public function test_a_new_price_past_a_level_is_reported(): void
    {
        $this->bought();
        $this->levels(['target' => '60', 'resistance' => '55', 'support' => '45', 'stop_loss' => '41']);
        $this->price('54')->assertSessionHas('status', 'Fiyat kaydedildi.');
        $this->price('56')->assertSessionHas('status', 'Fiyat kaydedildi. THYAO direnç seviyesinin üstünde.');
        $this->get('/portfolio')->assertOk()->assertSee('direncin üstünde');
        $this->price('60')->assertSessionHas('status', 'Fiyat kaydedildi. THYAO hedef fiyatına ulaştı.');
        $this->get('/portfolio')->assertOk()->assertSee('hedefte')->assertDontSee('direncin üstünde');
        $this->price('41')->assertSessionHas('status', 'Fiyat kaydedildi. THYAO zarar durdur seviyesinde ya da altında.');
        $this->get($this->path())->assertOk()->assertSee('altında');
        // Eski bir günün fiyatı uyarıyı değiştirmez: ölçü hep son fiyattır.
        $this->price('54', '2026-12-16')->assertSessionHas('status', 'Fiyat kaydedildi. THYAO zarar durdur seviyesinde ya da altında.');
    }

    public function test_a_later_split_converts_the_levels(): void
    {
        $this->bought();
        $this->levels(['target' => '60', 'support' => '45']);
        $this->travelTo('2026-12-20 10:00:00');
        app(StockTrades::class)->saveEvent($this->user->id, $this->stock, null, ['split_on' => '2026-12-19', 'merge_ratio' => null, 'bonus_ratio' => 10_000_000]);
        $this->get($this->path())->assertOk()->assertSee('₺30,00')->assertSee('₺22,50')->assertSee('Sonradan olan bölünmeye göre çevrildi.');
        $this->get('/portfolio')->assertOk()->assertDontSee('desteğin altında');
        $this->assertSame(600_000, StockLevel::value('target'));
        // Yeniden yazılınca bugünün fiyatına göredir.
        $this->levels(['target' => '30', 'support' => '22,5']);
        $this->get($this->path())->assertSee('₺30,00')->assertDontSee('Sonradan olan bölünmeye göre çevrildi.');
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function badLevels(): array
    {
        return [
            'harf' => [['support' => 'x'], 'support'], 'sıfır' => [['target' => '0'], 'target'], 'eksi' => [['stop_loss' => '-5'], 'stop_loss'], 'dizi' => [['support' => ['5']], 'support'],
            'direnç destekten düşük' => [['resistance' => '40', 'support' => '45'], 'resistance'], 'eşit' => [['resistance' => '45', 'support' => '45'], 'resistance'],
            'hedef zarar durdurdan düşük' => [['target' => '40', 'stop_loss' => '41'], 'target'], 'büyük' => [['target' => '1000000'], 'target'],
        ];
    }

    #[DataProvider('badLevels')]
    public function test_bad_levels_are_refused(array $levels, string $field): void
    {
        $this->bought();
        $this->levels($levels)->assertSessionHasErrors($field);
        $this->assertSame(0, StockLevel::count());
    }

    public function test_levels_are_personal_and_need_a_record(): void
    {
        $this->levels(['support' => '45'])->assertSessionHasErrors('form');
        $this->bought();
        $this->levels(['support' => '45'])->assertSessionHasNoErrors();

        $other = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->levels(['support' => '10'], $other)->assertSessionHasErrors('form');
        $this->bought($other);
        $this->actingAs($other)->get($this->path())->assertOk()->assertDontSee('Seviyelerin')->assertDontSee('₺45,00');
        $this->levels([], $other)->assertSessionHasNoErrors();
        $this->assertSame([450_000], StockLevel::pluck('support')->all());

        $this->user->delete();
        $this->assertSame(0, StockLevel::count());
    }

    /** Kayıtlar silinse de seviye satırı kalabilir; sayfa açılmaya devam eder. */
    public function test_page_opens_when_levels_outlive_the_records(): void
    {
        $this->bought();
        $this->levels(['support' => '45']);
        $this->send('DELETE', '/stocks/kayit/'.DB::table('stock_trades')->value('id'))->assertSessionHasNoErrors();
        $this->get($this->path())->assertOk()->assertDontSee('Seviyelerin');
        $this->get('/portfolio')->assertOk();
    }

    public function test_risk_calculation_is_shown_and_not_stored(): void
    {
        $this->actingAs($this->user)->get('/stocks/hesap')->assertOk()->assertSee('Risk ve kaldıraç hesabı')->assertDontSee('Ödeyeceğin tutar');
        $risk = ['kind' => 'risk', 'entry' => '38', 'stop' => '33', 'goal' => '46', 'quantity' => '100'];
        $this->send('POST', '/stocks/hesap', $risk)->assertSessionHasNoErrors()->assertRedirect(url('/stocks/hesap').'#risk');
        $this->get('/stocks/hesap')->assertOk()->assertSee('₺3.800,00')->assertSee('₺500,00')->assertSee('₺800,00')->assertSee('1,6 katı')->assertSee('value="38"', false);

        // Öteki hesap ilkini silmez.
        $this->send('POST', '/stocks/hesap', ['kind' => 'kaldirac', 'own' => '10.000', 'credit' => '10.000'])->assertRedirect(url('/stocks/hesap').'#kaldirac');
        $this->get('/stocks/hesap')->assertOk()->assertSee('₺20.000,00')->assertSee('-%40')->assertSee('₺6.000,00')->assertSee('₺3.800,00')->assertDontSee('borcun kalması');
        $this->send('POST', '/stocks/hesap', ['kind' => 'kaldirac', 'own' => '10.000', 'credit' => '30.000']);
        $this->get('/stocks/hesap')->assertOk()->assertSee('-₺2.000,00')->assertSee('borcun kalması');

        // Bir formun hatası ötekinin yazılmış sayılarını silmez.
        $this->send('POST', '/stocks/hesap', ['kind' => 'kaldirac', 'own' => 'x', 'credit' => '5'])->assertSessionHasErrors('own');
        $this->get('/stocks/hesap')->assertOk()->assertSee('value="38"', false)->assertSee('value="x"', false);

        $html = (string) $this->withCookie('privacy', 'on')->get('/stocks/hesap')->assertOk()->assertSee('-%120')->getContent();
        $this->assertDoesNotMatchRegularExpression('/3\.800|40\.000|10000|value="(?:38|33|46|100)"/', $html);
        $this->assertSame(0, StockLevel::count());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function badCalculations(): array
    {
        $risk = ['kind' => 'risk', 'entry' => '38', 'stop' => '33', 'goal' => '', 'quantity' => '100'];

        return [
            'tür yok' => [[], 'kind'], 'bilinmeyen tür' => [['kind' => 'x'], 'kind'], 'dizi tür' => [['kind' => ['risk']], 'kind'],
            'zarar durdur yüksek' => [['stop' => '38'] + $risk, 'stop'], 'hedef düşük' => [['goal' => '38'] + $risk, 'goal'], 'lot yok' => [['quantity' => ''] + $risk, 'quantity'],
            'tutar büyük' => [['entry' => '999999', 'quantity' => '99999999'] + $risk, 'quantity'], 'dizi fiyat' => [['entry' => ['1']] + $risk, 'entry'],
            'para yok' => [['kind' => 'kaldirac', 'own' => '0', 'credit' => '100'], 'own'], 'kredi yok' => [['kind' => 'kaldirac', 'own' => '100', 'credit' => ''], 'credit'],
        ];
    }

    #[DataProvider('badCalculations')]
    public function test_bad_calculations_are_refused(array $input, string $field): void
    {
        $this->send('POST', '/stocks/hesap', $input)->assertSessionHasErrors($field)->assertSessionMissing('stock_risk');
    }

    public function test_terms_are_explained_in_both_languages(): void
    {
        $this->actingAs($this->user)->get('/stocks/kavramlar')->assertOk()->assertSee('Direnç')->assertSee('Açığa satış')->assertSee('F/K')->assertSee('PD/DD')->assertSee('tavsiyesi değildir');
        $this->user->forceFill(['locale' => 'en'])->save();
        $this->get('/stocks/kavramlar')->assertOk()->assertSee('Resistance')->assertSee('Short selling');
        $this->assertSame(count(__('stocks.terms.items', locale: 'tr')), count(__('stocks.terms.items', locale: 'en')));
    }

    public function test_everything_is_closed_while_the_feature_is_off(): void
    {
        $this->bought();
        $this->levels(['support' => '45']);
        config(['stocks.enabled' => false]);
        $this->get('/stocks/hesap')->assertNotFound();
        $this->get('/stocks/kavramlar')->assertNotFound();
        $this->send('POST', '/stocks/hesap', ['kind' => 'kaldirac', 'own' => '1', 'credit' => '1'])->assertNotFound();
        $this->levels(['support' => '1'])->assertNotFound();
        // Yazılmış seviye görünür kalır, düzenleme bağlantısı kalkar.
        $this->get($this->path())->assertOk()->assertSee('Seviyelerin')->assertDontSee('islem=seviye');
    }
}
