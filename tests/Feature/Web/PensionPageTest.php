<?php

namespace Tests\Feature\Web;

use App\Models\PensionContract;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Bireysel emeklilik sayfası (ADR 0102): hak ediş, vergi, emeklilik, doğrulama, yetki. */
class PensionPageTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/pension';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-01-10 10:00:00');
        CarbonImmutable::setTestNow('2027-01-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, mixed> Altı yılını doldurmuş sözleşme. */
    private function form(array $overrides = []): array
    {
        return ['_once' => Str::random(40), 'company' => 'Örnek Emeklilik', 'started_on' => '2020-06-15', 'retires_on' => '', 'monthly' => '2.000', 'paid' => '100.000', 'savings' => '150.000,00', 'state_paid' => '20.000', 'state_value' => '30.000', 'valued_on' => '2027-01-08', ...$overrides];
    }

    /** @param  array<string, mixed>  $overrides */
    private function contract(array $overrides = []): PensionContract
    {
        $this->actingAs($this->user)->post(self::URL, $this->form($overrides))->assertSessionHasNoErrors()->assertRedirect(self::URL);

        return PensionContract::latest('id')->firstOrFail();
    }

    public function test_the_page_shows_the_earned_share_and_what_is_left_after_tax(): void
    {
        $this->actingAs($this->user)->get(self::URL)->assertOk()->assertSeeText('Bir emeklilik sözleşmesi ekle')->assertSeeText('₺515.592,00');
        $this->contract();

        $this->get(self::URL)->assertOk()->assertSeeText('₺180.000,00')->assertSeeText('₺10.500,00 (%35)')->assertSeeText('15 Haziran 2030 günü %60 olur')
            ->assertSeeText('₺152.475,00')->assertSeeText('getiriden %15 stopaj: ₺8.025,00')->assertSeeText('₺19.500,00 kadarını bırakırsın')
            ->assertSeeText('Aynı tutarlarla emekli olsan ₺177.000,00 alırdın')->assertSeeText('₺4.800,00')->assertDontSeeText('en çok ₺515.592,00 katkı payına');
        $this->withCookie('privacy', 'on')->get(self::URL)->assertDontSee('152.475')->assertDontSee('177.000');
    }

    public function test_a_contract_past_its_retirement_day_keeps_everything(): void
    {
        $contract = $this->contract(['retires_on' => '2027-01-11']);
        $this->get(self::URL)->assertSeeText('11 Ocak 2027 günü emekliliğe hak kazanırsın')->assertSeeText('₺152.475,00');

        $this->put(self::URL.'/'.$contract->id, $this->form(['retires_on' => '2027-01-10', 'monthly' => '']))->assertSessionHasNoErrors();
        $this->assertNull($contract->refresh()->monthly_minor);
        $this->get(self::URL)->assertSeeText('₺30.000,00 (%100)')->assertSeeText('Emekli olursan eline geçer')->assertSeeText('getiriden %5 stopaj: ₺3.000,00')->assertDontSeeText('bırakırsın');
        $this->get(self::URL.'?duzenle='.$contract->id)->assertOk()->assertSee('value="150000,00"', false)->assertSee('value="2027-01-10"', false);
    }

    public function test_the_yearly_limit_covers_all_contracts_together(): void
    {
        $this->contract(['monthly' => '30.000']);
        $this->contract(['monthly' => '20.000']);
        // 600.000 − 515.592 = 84.408; devlet katkısı sınırda 103.118,40.
        $this->get(self::URL)->assertSeeText('₺84.408,00 fazlası oluyor')->assertSeeText('₺103.118,40');
    }

    /** @param  array<string, mixed>  $overrides */
    #[DataProvider('invalid')]
    public function test_wrong_input_is_rejected(array $overrides, string $field): void
    {
        $this->actingAs($this->user)->post(self::URL, $this->form($overrides))->assertSessionHasErrors($field);
        $this->assertDatabaseCount('pension_contracts', 0);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalid(): array
    {
        return [
            'şirket yok' => [['company' => ''], 'company'],
            'şirket dizi' => [['company' => ['a']], 'company'],
            'gelecekte başlangıç' => [['started_on' => '2027-01-11'], 'started_on'],
            'sistemden önce' => [['started_on' => '2002-12-31'], 'started_on'],
            'eksi tutar' => [['paid' => '-1'], 'paid'],
            'eksik tutar' => [['state_value' => ''], 'state_value'],
            'tutar dizi' => [['savings' => ['1']], 'savings'],
            'başlangıçtan önceki değer' => [['valued_on' => '2020-06-14'], 'valued_on'],
            'bozuk emeklilik günü' => [['retires_on' => '2030-02-30'], 'retires_on'],
        ];
    }

    public function test_the_record_count_is_limited(): void
    {
        $contract = $this->contract();
        foreach (range(2, PensionContract::MAX_PER_USER) as $i) {
            $contract->replicate()->save();
        }
        $this->post(self::URL, $this->form())->assertSessionHasErrors('company');
        $this->put(self::URL.'/'.$contract->id, $this->form())->assertSessionHasNoErrors();
    }

    public function test_a_contract_is_private_and_can_be_deleted(): void
    {
        $contract = $this->contract();
        $this->actingAs(User::factory()->create());
        $this->get(self::URL)->assertDontSeeText('Örnek Emeklilik');
        $this->put(self::URL.'/'.$contract->id, $this->form())->assertNotFound();
        $this->delete(self::URL.'/'.$contract->id, ['_confirmed' => '1'])->assertNotFound();
        $this->assertDatabaseCount('pension_contracts', 1);

        $this->actingAs($this->user)->delete(self::URL.'/'.$contract->id, ['_confirmed' => '1']);
        $this->assertDatabaseCount('pension_contracts', 0);
    }
}
