<?php

namespace Tests\Feature\Web;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Warranty;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Garanti ve iade takibi (ADR 0086): son günler, sıralama, işlem bağlantısı ve yetki. */
class WarrantyPageTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/warranties';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->at('2026-12-10');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function at(string $day): void
    {
        $this->travelTo($day.' 10:00:00');
        CarbonImmutable::setTestNow($day.' 10:00:00');
    }

    /** @param  array<string, mixed>  $overrides */
    private function warranty(array $overrides = []): Warranty
    {
        return Warranty::create(['user_id' => $this->user->id, 'name' => 'Kulaklık', 'online' => true, 'delivered_on' => '2026-12-01', 'warranty_months' => 24, ...$overrides]);
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return ['_once' => Str::random(40), 'name' => 'Kulaklık', 'online' => '1', 'delivered_on' => '2026-12-01', 'warranty_months' => '24', ...$overrides];
    }

    private function open(string $query = ''): TestResponse
    {
        return $this->actingAs($this->user)->get(self::URL.$query)->assertOk();
    }

    /** @return array<string, array{array<string, mixed>, string|null, string|null}> */
    public static function deadlines(): array
    {
        return [
            'internet, süre yazılmadı' => [[], '2026-12-15', '2028-12-01'],
            'internet, satıcı 30 gün veriyor' => [['return_days' => 30], '2026-12-31', '2028-12-01'],
            'internet, yasal süreden kısa olamaz' => [['return_days' => 7], '2026-12-15', '2028-12-01'],
            'internet, iadesi yok' => [['return_days' => 0], null, '2028-12-01'],
            'mağaza, süre bilinmiyor' => [['online' => false], null, '2028-12-01'],
            'mağaza, 7 gün' => [['online' => false, 'return_days' => 7], '2026-12-08', '2028-12-01'],
            'tamir süresi eklenir' => [['repair_days' => 20], '2026-12-15', '2028-12-21'],
            'garantisi yok' => [['warranty_months' => 0, 'repair_days' => 20], '2026-12-15', null],
            '29 şubat' => [['delivered_on' => '2024-02-29'], '2024-03-14', '2026-02-28'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('deadlines')]
    public function test_last_days_are_counted_from_the_delivery(array $data, ?string $return, ?string $warranty): void
    {
        $w = new Warranty(['online' => true, 'delivered_on' => '2026-12-01', 'warranty_months' => 24, ...$data]);
        $this->assertSame([$return, $warranty], [$w->returnUntil()?->toDateString(), $w->warrantyUntil()?->toDateString()]);
    }

    public function test_the_last_day_still_counts_and_the_next_day_does_not(): void
    {
        $this->warranty();
        $this->open()->assertSeeText('5 gün kaldı')->assertSeeText('15 Aralık 2026 gününe kadar')->assertSeeText('722 gün kaldı')
            ->assertSeeText('1 Haziran 2027 gününe kadar çıkan kusurda');

        $this->at('2026-12-15');
        $this->open()->assertSeeText('Bugün son gün');
        $this->at('2026-12-16');
        $this->open()->assertSeeText('15 Aralık 2026 günü bitti')->assertDontSeeText('Bugün son gün');
        $this->at('2028-12-02');
        $this->open()->assertSeeText('1 Aralık 2028 günü bitti')->assertDontSeeText('çıkan kusurda');
    }

    public function test_the_nearest_deadline_is_on_top_and_expired_products_are_at_the_bottom(): void
    {
        $this->warranty(['name' => 'Süresi dolan', 'delivered_on' => '2020-01-01']);
        $this->warranty(['name' => 'Yeni buzdolabı', 'online' => false, 'delivered_on' => '2026-12-05']);
        $this->warranty(['name' => 'Garantisi biten ütü', 'online' => false, 'delivered_on' => '2025-01-05']);
        $this->warranty(['name' => 'İadesi süren', 'delivered_on' => '2026-12-09']);

        $this->open()->assertSeeTextInOrder(['İadesi süren', 'Garantisi biten ütü', 'Yeni buzdolabı', 'Süresi dolan']);
    }

    public function test_a_product_is_added_from_an_expense(): void
    {
        $tx = Transaction::factory()->expense()->create(['user_id' => $this->user->id, 'description' => 'Elektrikli süpürge', 'date' => '2026-12-03']);
        $income = Transaction::factory()->income()->create(['user_id' => $this->user->id, 'description' => 'Maaş geliri']);
        $foreign = Transaction::factory()->expense()->create(['user_id' => User::factory(), 'description' => 'Gizli alışveriş']);

        $this->actingAs($this->user)->get("/transactions/{$tx->id}/duzenle")->assertOk()->assertSee(self::URL.'?islem='.$tx->id, false);
        $this->get("/transactions/{$income->id}/duzenle")->assertOk()->assertDontSeeText('Garantisini izle');
        $this->open('?islem='.$tx->id)->assertSee('value="Elektrikli süpürge"', false)->assertSee('value="2026-12-03"', false);
        $this->open('?islem='.$foreign->id)->assertDontSeeText('Gizli alışveriş');

        $this->post(self::URL, $this->form(['transaction_id' => $tx->id, 'delivered_on' => '2026-12-05']))->assertRedirect(self::URL);
        foreach ([$income->id, $foreign->id] as $id) {
            $this->post(self::URL, $this->form(['transaction_id' => $id]))->assertSessionHasErrors('transaction_id');
        }
        $this->assertSame([$tx->id, '2026-12-05'], [Warranty::sole()->transaction_id, Warranty::sole()->delivered_on->toDateString()]);
        $this->open()->assertSee("/transactions/{$tx->id}/duzenle", false);

        // İşlem silinince garanti kaydı kalır.
        $tx->delete();
        $this->assertNull(Warranty::sole()->transaction_id);
        $this->open()->assertSeeText('Kulaklık');
    }

    public function test_a_product_is_edited_closed_reopened_and_deleted(): void
    {
        $w = $this->warranty();
        $this->open('?duzenle='.$w->id)->assertSeeText('Ürünü düzelt')->assertSee('name="repair_days"', false);
        $this->put(self::URL.'/'.$w->id, $this->form(['name' => 'Kablosuz kulaklık', 'seller' => 'Teknoloji Mağazası', 'online' => '0', 'return_days' => '', 'repair_days' => '12']))->assertRedirect(self::URL);
        $this->open()->assertSeeText('Kablosuz kulaklık')->assertSeeText('Teknoloji Mağazası')->assertSeeText('12 gün tamir süresi eklendi')->assertSeeText('13 Aralık 2028')->assertSeeText('Süresi yazılmadı');

        $this->put(self::URL."/{$w->id}/kapat", ['closed' => '1'])->assertRedirect(self::URL);
        $this->assertSame('2026-12-10', $w->fresh()->closed_on->toDateString());
        $this->open()->assertSeeText('İzlenmeyenler (1)')->assertDontSeeText('13 Aralık 2028');
        $this->put(self::URL."/{$w->id}/kapat", ['closed' => '0']);
        $this->assertNull($w->fresh()->closed_on);

        // JavaScript çalışmadıysa silmeden önce onay sayfası gelir.
        $this->delete(self::URL.'/'.$w->id)->assertOk();
        $this->assertModelExists($w);
        $this->delete(self::URL.'/'.$w->id, ['_confirmed' => '1'])->assertRedirect(self::URL);
        $this->assertModelMissing($w);
    }

    public function test_sending_the_form_twice_adds_one_product(): void
    {
        $form = $this->form();
        $this->actingAs($this->user)->post(self::URL, $form)->assertRedirect(self::URL);
        $this->post(self::URL, $form);
        $this->assertDatabaseCount('warranties', 1);

        $this->followingRedirects()->from(self::URL)->post(self::URL, [...$form, '_once' => ''])->assertSeeText(__('web.forms.expired'));
        $this->assertDatabaseCount('warranties', 1);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->actingAs($this->user)->post(self::URL, ['_once' => Str::random(40)])->assertSessionHasErrors(['name', 'online', 'delivered_on', 'warranty_months']);
        $this->post(self::URL, $this->form(['name' => str_repeat('a', 81), 'delivered_on' => '2026-12-11', 'return_days' => '366', 'warranty_months' => '-1', 'repair_days' => '5']))
            ->assertSessionHasErrors(['name', 'delivered_on', 'return_days', 'warranty_months', 'repair_days']);
        $this->assertDatabaseCount('warranties', 0);
    }

    public function test_another_users_product_is_not_found_and_guests_sign_in(): void
    {
        $w = $this->warranty();
        $this->actingAs(User::factory()->create());
        $this->get(self::URL.'?duzenle='.$w->id)->assertOk()->assertDontSeeText('Kulaklık')->assertDontSee('value="Kulaklık"', false);
        $this->put(self::URL.'/'.$w->id, $this->form(['repair_days' => '0']))->assertNotFound();
        $this->put(self::URL."/{$w->id}/kapat", ['closed' => '1'])->assertNotFound();
        $this->delete(self::URL.'/'.$w->id, ['_confirmed' => '1'])->assertNotFound();
        $this->assertNull($w->fresh()->closed_on);

        auth()->logout();
        $this->get(self::URL)->assertRedirect('/login');
    }

    public function test_the_page_is_translated(): void
    {
        $this->warranty(['repair_days' => 1]);
        $this->user->update(['locale' => 'en']);

        $this->open()->assertSeeText('5 days left')->assertSeeText('until 15 December 2026')->assertSeeText('1 repair day added.')->assertDontSeeText('warranty.form')->assertDontSeeText('warranty.rules');
    }
}
