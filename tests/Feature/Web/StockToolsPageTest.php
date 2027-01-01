<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\EmergencyFundSetting;
use App\Models\Stock;
use App\Models\StockWatch;
use App\Models\User;
use App\Services\Demo\DemoData;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Takip listesi, hesaplayıcılar ve başlangıç sayfası (ADR 0097). */
class StockToolsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['stocks.enabled' => true]);
        $this->travelTo('2027-01-10 10:00:00');
        CarbonImmutable::setTestNow('2027-01-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function stock(string $code = 'THYAO', ?string $figi = 'BBG1'): Stock
    {
        return Stock::create(['figi' => $figi === null ? null : $figi.$code, 'code' => $code, 'live_code' => $code, 'name' => $figi === null ? null : 'SIRKET '.$code]);
    }

    private function hide(): void
    {
        $this->withCookie('privacy', 'on');
    }

    public function test_stock_is_watched_once_with_a_note(): void
    {
        $this->stock();
        $this->get('/stocks')->assertOk()->assertSee('Takip ettiğin hisse yok')->assertSee('Takip et');
        $this->post('/stocks/takip', ['code' => 'thyao'])->assertRedirect('/stocks#takip')->assertSessionHas('status', 'THYAO takip listene eklendi.');
        $this->post('/stocks/takip', ['code' => 'THYAO', 'note' => 'Bilançoyu bekle']);
        // Yeniden "Takip et" notu silmez.
        $this->post('/stocks/takip', ['code' => 'THYAO']);

        $this->assertSame(['Bilançoyu bekle'], StockWatch::pluck('note')->all());
        $this->get('/stocks')->assertOk()->assertSee('Bilançoyu bekle')->assertSee('Takipte')->assertDontSee('Takip ettiğin hisse yok');
        $this->post('/stocks/takip', ['code' => 'THYAO', 'note' => '']);
        $this->assertNull(StockWatch::sole()->note);
    }

    public function test_bad_code_long_note_and_full_list_are_refused(): void
    {
        $stock = $this->stock();
        $this->post('/stocks/takip', ['code' => 'YOKTUR'])->assertNotFound();
        $this->post('/stocks/takip', ['code' => '!'])->assertSessionHasErrors('code');
        $this->post('/stocks/takip', ['code' => 'THYAO', 'note' => str_repeat('a', 201)])->assertSessionHasErrors('note');
        $this->assertDatabaseCount('stock_watches', 0);

        foreach (range(1, StockWatch::MAX_PER_USER) as $i) {
            StockWatch::create(['user_id' => $this->user->id, 'stock_id' => $this->stock('A'.str_pad((string) $i, 4, '0', STR_PAD_LEFT))->id]);
        }
        $this->post('/stocks/takip', ['code' => 'THYAO'])->assertSessionHasErrors(['code' => 'Takip listesine en çok 100 hisse eklenebilir.']);
        $this->assertDatabaseMissing('stock_watches', ['stock_id' => $stock->id]);
    }

    public function test_removing_asks_first_and_others_cannot_touch_it(): void
    {
        $watch = StockWatch::create(['user_id' => $this->user->id, 'stock_id' => $this->stock()->id, 'note' => 'gizli not']);
        $url = '/stocks/takip/'.$watch->id;

        $this->actingAs(User::factory()->create());
        $this->delete($url, ['_confirmed' => 1])->assertNotFound();
        $this->get('/stocks')->assertOk()->assertDontSee('gizli not');

        $this->actingAs($this->user);
        $this->delete($url)->assertOk();
        $this->assertDatabaseCount('stock_watches', 1);
        $this->delete($url, ['_confirmed' => 1])->assertRedirect('/stocks')->assertSessionHas('status', 'THYAO takip listenden çıkarıldı.');
        $this->assertDatabaseCount('stock_watches', 0);
    }

    public function test_delisted_stock_stays_in_the_list_and_hand_added_code_survives_pruning(): void
    {
        $gone = $this->stock('ESKIH');
        $hand = $this->stock('YENIH', null);
        foreach ([$gone, $hand] as $stock) {
            StockWatch::create(['user_id' => $this->user->id, 'stock_id' => $stock->id]);
        }
        $gone->update(['live_code' => null]);
        $this->travel(30)->days();
        $this->artisan('finance:prune')->assertSuccessful();

        $this->get('/stocks')->assertOk()->assertSee('Artık listede yok')->assertSee('YENIH')->assertDontSee('BIST-ESKIH');
    }

    /** @return array<string, array{array<string, string>, list<string>}> */
    public static function calculations(): array
    {
        return [
            'kaldıraç' => [['kind' => 'kaldirac', 'own' => '50.000', 'credit' => '50.000', 'margin' => '35'], ['kendi paranın 2 katı', 'yaklaşık %23,1 düşüp', '-%40,0']],
            'zarar durdur' => [['kind' => 'zarar-durdur', 'entry' => '38', 'stop' => '33', 'goal' => '48', 'quantity' => '100'], ['-%13,2', 'kaybın 2 katı']],
            'oranlar' => [['kind' => 'oranlar', 'price' => '40,00', 'earnings' => '5', 'dividend' => '2'], ['Temettü verimi', '%5,0']],
            'bedelli' => [['kind' => 'bedelli-bedelsiz', 'lots' => '100', 'last' => '30', 'rights' => '50', 'rights_price' => '15'], ['bedelliyle alınan 50', 'Bedelliye katılmaz']],
        ];
    }

    /**
     * @param  array<string, string>  $input
     * @param  list<string>  $expected
     */
    #[DataProvider('calculations')]
    public function test_calculator_shows_its_result_and_saves_nothing(array $input, array $expected): void
    {
        $this->post('/stocks/hesapla', $input)->assertSessionHasNoErrors()->assertRedirect('/stocks/hesapla#'.$input['kind']);
        $page = $this->get('/stocks/hesapla')->assertOk();
        foreach ($expected as $text) {
            $page->assertSee($text);
        }

        $this->hide();
        $html = (string) $this->get('/stocks/hesapla')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/value="[\d.,]+"[^>]*inputmode="decimal"/', $html);
        $this->assertDoesNotMatchRegularExpression('/₺\s?\d/u', $html);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function badInputs(): array
    {
        return [
            'bilinmeyen tür' => [['kind' => 'x'], 'kind'],
            'dizi tür' => [['kind' => ['kaldirac']], 'kind'],
            'dizi alan' => [['kind' => 'kaldirac', 'own' => ['1'], 'credit' => '1'], 'own'],
            'sıfır' => [['kind' => 'kaldirac', 'own' => '0', 'credit' => '1'], 'own'],
            'metin' => [['kind' => 'kaldirac', 'own' => 'çok', 'credit' => '1'], 'own'],
            'öz kaynak 100' => [['kind' => 'kaldirac', 'own' => '1', 'credit' => '1', 'margin' => '100'], 'margin'],
            'zarar durdur yüksek' => [['kind' => 'zarar-durdur', 'entry' => '10', 'stop' => '10', 'quantity' => '1'], 'stop'],
            'hedef düşük' => [['kind' => 'zarar-durdur', 'entry' => '10', 'stop' => '9', 'goal' => '10', 'quantity' => '1'], 'goal'],
            'çok büyük' => [['kind' => 'zarar-durdur', 'entry' => '999999', 'stop' => '1', 'quantity' => '99999999'], 'quantity'],
            'oran yok' => [['kind' => 'oranlar', 'price' => '10'], 'earnings'],
            'bölünme yok' => [['kind' => 'bedelli-bedelsiz', 'lots' => '1', 'last' => '10'], 'bonus'],
            'bedelli fiyatı yok' => [['kind' => 'bedelli-bedelsiz', 'lots' => '1', 'last' => '10', 'rights' => '50'], 'rights_price'],
            'bedelli pahalı' => [['kind' => 'bedelli-bedelsiz', 'lots' => '1', 'last' => '10', 'rights' => '50', 'rights_price' => '10'], 'rights_price'],
        ];
    }

    /** @param  array<string, mixed>  $input */
    #[DataProvider('badInputs')]
    public function test_bad_input_is_refused(array $input, string $field): void
    {
        $this->post('/stocks/hesapla', $input)->assertSessionHasErrors($field);
        $this->get('/stocks/hesapla')->assertOk();
    }

    public function test_start_page_without_records_says_what_is_missing(): void
    {
        $this->get('/stocks/baslangic')->assertOk()
            ->assertSee('Acil durum fonun henüz kurulmamış.')->assertSee('TL kredi kartın kayıtlı değil.')->assertSee('TL hesabın kayıtlı değil.')
            ->assertSee('yatırım tavsiyesi değildir');
    }

    public function test_start_page_reads_own_records(): void
    {
        $account = fn (array $more) => Account::create(['user_id' => $this->user->id, 'currency' => 'TRY', ...$more]);
        $account(['name' => 'Banka', 'type' => 'bank', 'opening_balance' => '12345']);
        $card = $account(['name' => 'Kart', 'type' => 'credit_card', 'opening_balance' => '0', 'credit_limit' => '100000', 'statement_day' => 1, 'payment_due_days' => 10]);
        $this->get('/stocks/baslangic')->assertOk()->assertSee('önceki dönemlerden kalan borç görünmüyor')->assertSee('₺12.345,00');

        // Açılış borcu: son ekstreden önceki dönemden kalmıştır.
        $card->update(['opening_balance' => '-5000']);
        $this->get('/stocks/baslangic')->assertOk()->assertSee('₺5.000,00 borç görünüyor')->assertSee('%3,08')->assertSee('Borçtan çıkış planı');

        $this->hide();
        $this->get('/stocks/baslangic')->assertOk()->assertDontSee('5.000,00')->assertDontSee('12.345,00');
    }

    public function test_fund_months_are_shown_and_hidden_in_privacy_mode(): void
    {
        EmergencyFundSetting::create(['user_id' => $this->user->id, 'currency' => 'TRY', 'target_months' => 6, 'expense_minor' => 10_000_00, 'extra_minor' => 25_000_00]);
        $this->get('/stocks/baslangic')->assertOk()->assertSee('2 ay 15 gün yetiyor. Hedefin 6 ay.');
        $this->hide();
        $this->get('/stocks/baslangic')->assertOk()->assertDontSee('2 ay')->assertSee('••• ay');
    }

    public function test_start_page_works_with_full_records_in_english(): void
    {
        app(DemoData::class)->populate($this->user, 7);
        $this->user->update(['locale' => 'en']);
        $this->get('/stocks/baslangic')->assertOk()->assertSee('Before you start investing')->assertDontSee('stocks.start.')->assertDontSee(':debt');
        $this->get('/stocks/hesapla')->assertOk()->assertSee('Leverage')->assertDontSee('stocks.calc.');
    }

    public function test_disabled_feature_closes_every_page(): void
    {
        $watch = StockWatch::create(['user_id' => $this->user->id, 'stock_id' => $this->stock()->id]);
        config(['stocks.enabled' => false]);
        $this->get('/stocks/baslangic')->assertNotFound();
        $this->get('/stocks/hesapla')->assertNotFound();
        $this->post('/stocks/hesapla', ['kind' => 'oranlar'])->assertNotFound();
        $this->post('/stocks/takip', ['code' => 'THYAO'])->assertNotFound();
        $this->delete('/stocks/takip/'.$watch->id, ['_confirmed' => 1])->assertNotFound();
    }
}
