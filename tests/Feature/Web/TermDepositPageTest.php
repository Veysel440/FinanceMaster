<?php

namespace Tests\Feature\Web;

use App\Models\TermDeposit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Vadeli hesaplar (ADR 0095): net getiri, yenileme, kapatma, güvence sınırı, yetki. */
class TermDepositPageTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/term-deposits';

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

    /** @return array<string, mixed> 32 günlük hesap; on gün sonra doluyor. */
    private function form(array $overrides = []): array
    {
        return ['_once' => Str::random(40), 'bank' => 'Örnek Banka', 'currency' => 'TRY', 'principal' => '100.000', 'rate' => '42,5', 'tax_rate' => '', 'opened_on' => '2026-12-19', 'matures_on' => '2027-01-20', ...$overrides];
    }

    /** @param  array<string, mixed>  $overrides */
    private function deposit(array $overrides = []): TermDeposit
    {
        $this->actingAs($this->user)->post(self::URL, $this->form($overrides))->assertSessionHasNoErrors()->assertRedirect(self::URL);

        return TermDeposit::latest('id')->firstOrFail();
    }

    public function test_the_page_shows_what_is_left_after_tax(): void
    {
        $this->actingAs($this->user)->get(self::URL)->assertOk()->assertSeeText('Bir vadeli hesap ekle')->assertSeeText('₺1.600.000,00');
        $deposit = $this->deposit();
        $this->assertSame([10_000_000, 4250, null], [$deposit->principal_minor, $deposit->rate, $deposit->tax_rate]);

        $this->get(self::URL)->assertOk()->assertSeeText('Yıllık %42,50 · 32 gün')->assertSeeText('10 gün kaldı')->assertSeeText('20 Ocak 2027')
            ->assertSeeText('₺3.073,97')->assertSeeText('brüt ₺3.726,03, %17,50 vergi ₺652,06')->assertSeeText('₺103.073,97')
            ->assertSeeText('Erken boz')->assertDontSee('yenile=')->assertDontSeeText('aşıyor');
        $this->withCookie('privacy', 'on')->get(self::URL)->assertDontSee('3.073,97')->assertDontSee('103.073');
    }

    public function test_a_written_tax_rate_replaces_the_legal_one(): void
    {
        $deposit = $this->deposit(['tax_rate' => '%10']);
        $this->assertSame(1000, $deposit->taxRate());
        $this->get(self::URL.'?duzenle='.$deposit->id)->assertOk()->assertSee('value="10,00"', false)->assertSee('value="100000,00"', false);

        $this->put(self::URL.'/'.$deposit->id, $this->form(['matures_on' => '2027-07-01']))->assertSessionHasNoErrors();
        $this->assertSame([null, 1500], [$deposit->refresh()->tax_rate, $deposit->taxRate()]);
    }

    public function test_renewing_closes_the_old_deposit_and_opens_the_new_one_once(): void
    {
        $deposit = $this->deposit(['opened_on' => '2026-12-04', 'matures_on' => '2027-01-05']);
        $url = self::URL."/{$deposit->id}/yenile";
        $this->get(self::URL)->assertSeeText('Vadesi doldu')->assertSee('yenile='.$deposit->id)->assertDontSeeText('Erken boz');
        $this->get(self::URL.'?yenile='.$deposit->id)->assertOk()->assertSee('value="103073,97"', false)->assertSee('value="2027-01-05"', false)->assertSee('value="2027-02-06"', false);

        // Elle yazılan kesinti yenilemeye taşınır.
        $deposit->update(['tax_rate' => 1234]);
        $this->get(self::URL.'?yenile='.$deposit->id)->assertSee('value="12,34"', false);
        $deposit->update(['tax_rate' => null]);

        $form = $this->form(['received' => '103.073,90', 'principal' => '103.000', 'rate' => '40', 'opened_on' => '2027-01-05', 'matures_on' => '2027-02-06', 'currency' => 'USD']);
        $this->post($url, [...$form, 'opened_on' => '2027-01-04'])->assertSessionHasErrors('opened_on');
        $this->post($url, [...$form, 'received' => ''])->assertSessionHasErrors('received');
        $this->assertSame(1, TermDeposit::count());

        $this->post($url, $form)->assertSessionHasNoErrors()->assertRedirect(self::URL);
        $this->post($url, $form)->assertRedirect(self::URL);
        $this->assertSame(2, TermDeposit::count());
        $this->assertSame(['2027-01-05', 10_307_390], [$deposit->refresh()->closed_on?->toDateString(), $deposit->received_minor]);
        $next = TermDeposit::latest('id')->firstOrFail();
        $this->assertSame(['TRY', 10_300_000, 4000, null], [$next->currency, $next->principal_minor, $next->rate, $next->closed_on]);
        $this->get(self::URL)->assertSeeText('Kapananlar (1)')->assertSeeText('5 Ocak 2027 günü kapandı, ₺103.073,90 aldın')->assertSeeText('getiri ₺3.073,90');
        // Kapanan hesap yeniden yenilenemez.
        $this->post($url, [...$form, '_once' => Str::random(40)])->assertNotFound();
        $this->assertSame(2, TermDeposit::count());
    }

    public function test_breaking_early_keeps_the_amount_the_bank_paid_and_can_be_undone(): void
    {
        $deposit = $this->deposit();
        $url = self::URL."/{$deposit->id}";
        $this->get(self::URL.'?yenile='.$deposit->id)->assertOk()->assertDontSeeText('Hesabı yenile');
        $this->get(self::URL.'?kapat='.$deposit->id)->assertOk()->assertSeeText('faizi banka belirler')->assertDontSee('value="103073,97"', false);

        foreach ([['closed_on' => '2027-01-11'], ['closed_on' => '2026-12-18'], ['received' => '0'], ['received' => '']] as $wrong) {
            $this->put($url.'/kapat', ['closed_on' => '2027-01-10', 'received' => '100.050', ...$wrong])->assertSessionHasErrors(array_key_first($wrong));
        }
        $this->put($url.'/kapat', ['closed_on' => '2027-01-10', 'received' => '100.050'])->assertSessionHasNoErrors();
        $this->get(self::URL)->assertSeeText('getiri ₺50,00')->assertSeeText('Bir vadeli hesap ekle');
        $this->put($url, $this->form())->assertNotFound();

        $this->put($url.'/ac')->assertRedirect(self::URL);
        $this->assertSame([null, null], [$deposit->refresh()->closed_on, $deposit->received_minor]);
    }

    public function test_the_guarantee_limit_counts_one_bank_however_it_is_written(): void
    {
        $this->deposit(['bank' => 'İş Bankası', 'principal' => '900.000']);
        $this->deposit(['bank' => 'iş  BANKASI', 'principal' => '690.000']);
        $this->deposit(['bank' => 'Başka Banka', 'principal' => '1.000.000']);
        $this->deposit(['bank' => 'İş Bankası', 'principal' => '900.000', 'currency' => 'USD']);
        // Anapara sınırın altında, faiziyle üstünde.
        $this->get(self::URL)->assertSeeText('₺1.638.876,17 olacak; 2027 güvence sınırını ₺38.876,17 aşıyor')->assertSeeText('$900.000,00');
        $this->assertCount(1, TermDeposit::overGuarantee(TermDeposit::listOf($this->user->id)['open'], 160_000_000));
    }

    /** @param  array<string, mixed>  $overrides */
    #[DataProvider('invalid')]
    public function test_invalid_input_is_refused(array $overrides, string $field): void
    {
        $this->actingAs($this->user)->from(self::URL)->post(self::URL, $this->form($overrides))->assertRedirect(self::URL)->assertSessionHasErrors($field);
        $this->assertDatabaseCount('term_deposits', 0);
        $this->get(self::URL)->assertOk();
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalid(): array
    {
        return [
            'bankasız' => [['bank' => ''], 'bank'],
            'dizi' => [['principal' => ['1']], 'principal'],
            'sıfır' => [['principal' => '0'], 'principal'],
            'birim' => [['currency' => 'GBP'], 'currency'],
            'üç ondalık' => [['rate' => '42,555'], 'rate'],
            'yüksek faiz' => [['rate' => '201'], 'rate'],
            'vergi' => [['tax_rate' => '51'], 'tax_rate'],
            'yarın açılan' => [['opened_on' => '2027-01-11'], 'opened_on'],
            'aynı gün dolan' => [['matures_on' => '2026-12-19'], 'matures_on'],
            'çok uzun' => [['matures_on' => '2036-12-20'], 'matures_on'],
            'oranı bilinmeyen gün' => [['opened_on' => '2025-07-08'], 'tax_rate'],
        ];
    }

    public function test_deposits_of_others_do_not_exist(): void
    {
        $deposit = $this->deposit(['opened_on' => '2026-12-04', 'matures_on' => '2027-01-05']);
        $this->actingAs(User::factory()->create(['locale' => 'tr']));
        $url = self::URL.'/'.$deposit->id;
        $this->get(self::URL.'?duzenle='.$deposit->id)->assertOk()->assertDontSeeText('Örnek Banka');
        $this->put($url, $this->form())->assertNotFound();
        $this->post($url.'/yenile', $this->form(['received' => '1', 'opened_on' => '2027-01-05', 'currency' => 'TRY']))->assertSessionHasErrors('currency');
        $this->put($url.'/kapat', ['closed_on' => '2027-01-10', 'received' => '1'])->assertNotFound();
        $this->put($url.'/ac')->assertNotFound();
        $this->delete($url, ['_confirmed' => '1'])->assertNotFound();
        $this->assertNull($deposit->refresh()->closed_on);
        $this->assertDatabaseCount('term_deposits', 1);
    }

    public function test_deleting_asks_first(): void
    {
        $deposit = $this->deposit();
        $this->delete(self::URL.'/'.$deposit->id)->assertOk();
        $this->assertDatabaseCount('term_deposits', 1);
        $this->delete(self::URL.'/'.$deposit->id, ['_confirmed' => '1'])->assertRedirect(self::URL);
        $this->assertDatabaseCount('term_deposits', 0);
    }

    public function test_the_page_works_in_english(): void
    {
        $this->user->forceFill(['locale' => 'en'])->save();
        $this->deposit(['principal' => '1,000.50', 'rate' => '4.25', 'currency' => 'USD']);
        $this->get(self::URL)->assertOk()->assertSeeText('4.25% a year · 32 days')->assertSeeText('$1,000.50')->assertSeeText('25.00% tax');
    }
}
