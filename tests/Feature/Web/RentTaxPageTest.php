<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\RentalHome;
use App\Models\RentTaxAnswer;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Rents\RentTaxReport;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Kira beyanı (ADR 0091): yıllık toplam, istisna soruları, kapsam dışı durumlar, yetki ve gizlilik. */
class RentTaxPageTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/rent-tax';

    private User $user;

    private Account $account;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->at('2027-01-10');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
        $this->category = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira geliri']);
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
    private function income(string $amount, string $date, array $overrides = []): Transaction
    {
        return Transaction::create(['user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $this->category->id,
            'type' => 'income', 'amount' => $amount, 'date' => $date, 'description' => 'Kira', ...$overrides]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function home(array $overrides = []): RentalHome
    {
        return RentalHome::create(['user_id' => $this->user->id, 'name' => 'Daire', 'category_id' => $this->category->id, 'share_part' => 1, 'share_whole' => 1, ...$overrides])->refresh();
    }

    private function rule(): RecurringRule
    {
        return RecurringRule::create(['user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $this->category->id,
            'type' => 'income', 'amount' => '30000.00', 'description' => 'Daire kirası', 'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2027-02-01']);
    }

    private function answer(bool $business = false, bool $overLimit = false, bool $other = false, int $year = 2026): void
    {
        RentTaxAnswer::updateOrCreate(['user_id' => $this->user->id, 'year' => $year], ['business' => $business, 'over_limit' => $overLimit, 'other_income' => $other]);
    }

    /** @return array<string, mixed> */
    private function report(int $year = 2026): array
    {
        return RentTaxReport::of($this->user->id, $year, BusinessDate::today());
    }

    private function open(string $query = ''): TestResponse
    {
        return $this->actingAs($this->user)->get(self::URL.$query)->assertOk();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return ['_once' => Str::random(40), 'name' => 'Daire', 'source' => 'category:'.$this->category->id, 'share_part' => '1', 'share_whole' => '1', 'year' => '2026', ...$overrides];
    }

    public function test_twelve_rents_become_an_estimate_after_the_questions(): void
    {
        $this->home();
        foreach (range(1, 12) as $month) {
            $this->income('30000.00', sprintf('2026-%02d-05', $month));
        }
        $this->open()->assertSeeText('360.000,00')->assertSeeText('12 kayıttan okundu')->assertSeeText('üç soruyu yanıtla')->assertDontSeeText('41.840,00');

        $this->put(self::URL.'/sorular', ['year' => '2026', 'business' => '0', 'over_limit' => '0', 'other_income' => '0'])->assertRedirect(self::URL.'?yil=2026');
        $this->open()->assertSeeText('58.000,00')->assertSeeText('45.300,00')->assertSeeText('256.700,00')->assertSeeText('41.840,00')->assertSeeText('20.920,00')
            ->assertSeeText('1.520,50')->assertSeeText('1–31 Mart 2027')->assertDontSeeText('Yıl bitmedi');

        // Yanıt değişince aynı satır güncellenir.
        $this->put(self::URL.'/sorular', ['year' => '2026', 'business' => '0', 'over_limit' => '1', 'other_income' => '0']);
        $this->assertDatabaseCount('rent_tax_answers', 1);
        $this->open()->assertSeeText('51.700,00')->assertSeeText('konut istisnası uygulanmadı');
    }

    public function test_only_this_years_received_rent_counts_and_no_record_counts_twice(): void
    {
        $rule = $this->rule();
        $byRule = $this->home(['name' => 'Kural', 'category_id' => null, 'recurring_rule_id' => $rule->id]);
        $byCategory = $this->home(['name' => 'Kategori']);
        $this->income('100.00', '2025-12-31');
        $this->income('200.00', '2026-01-01');
        $this->income('400.00', '2026-12-31', ['recurring_rule_id' => $rule->id, 'recurring_occurrence_on' => '2026-12-31']);
        $this->income('800.00', '2027-01-01');
        $this->income('1600.00', '2026-05-05', ['category_id' => Category::factory()->create(['user_id' => $this->user->id])->id]);
        $this->income('3200.00', '2026-05-05', ['type' => 'expense']);
        $this->income('6400.00', '2027-01-20'); // İleri tarihli kayıt henüz alınmamıştır.

        $mine = fn (int $year) => array_column(array_map(fn ($i) => [$i['home']->id, $i['mine']], $this->report($year)['homes']), 1, 0);
        $this->assertSame([$byCategory->id => 200_00, $byRule->id => 400_00], $mine(2026));
        $this->assertSame([$byCategory->id => 800_00, $byRule->id => 0], $mine(2027));
    }

    public function test_a_split_record_counts_only_its_rent_part(): void
    {
        $dues = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Aidat']);
        $this->home();
        $t = $this->income('10000.00', '2026-03-01');
        DB::table('transaction_splits')->insert(['user_id' => $this->user->id, 'transaction_id' => $t->id, 'category_id' => $dues->id, 'amount_minor' => 1500_00]);

        $this->assertSame([8500_00, 1], [$this->report()['gross'], $this->report()['homes'][0]['count']]);
    }

    public function test_the_share_and_the_typed_total_are_applied(): void
    {
        $home = $this->home(['share_part' => 1, 'share_whole' => 3]);
        $this->income('100000.00', '2026-03-01');
        $this->assertSame(33333_33, $this->report()['gross']);

        $this->actingAs($this->user)->put(self::URL."/evler/{$home->id}/toplam", ['year' => '2026', 'total' => '240.000,50'])->assertRedirect(self::URL.'?yil=2026');
        $this->assertSame(80000_17, $this->report()['gross']);
        $this->assertSame(0, $this->report(2027)['gross']);
        $this->open()->assertSeeText('Toplamı sen yazdın. Kayıtlardaki toplam')->assertSeeText('1/3');

        // Sıfır "kira yok" demektir; boş ise kayıtlara döner.
        $this->put(self::URL."/evler/{$home->id}/toplam", ['year' => '2026', 'total' => '0']);
        $this->assertSame([0, 'empty'], [$this->report()['gross'], $this->report()['status']]);
        $this->put(self::URL."/evler/{$home->id}/toplam", ['year' => '2026', 'total' => '']);
        $this->assertSame(33333_33, $this->report()['gross']);
        $this->assertDatabaseCount('rental_home_totals', 0);
    }

    public function test_the_exemption_is_used_once_and_its_edge_needs_no_return(): void
    {
        $other = Category::factory()->create(['user_id' => $this->user->id]);
        $this->home();
        $this->home(['name' => 'İkinci', 'category_id' => $other->id]);
        $this->answer();
        $this->income('29000.00', '2026-03-01');
        $this->income('29000.00', '2026-03-01', ['category_id' => $other->id]);
        $this->assertSame('none', $this->report()['status']);
        $this->open()->assertSeeText('beyanname gerekmiyor görünüyor');

        $this->income('0.01', '2026-03-02');
        $this->assertSame(['due', 58_000_00], [$this->report()['status'], $this->report()['estimate']['exemption']]);
    }

    public function test_no_tax_is_shown_when_other_income_would_change_it(): void
    {
        $this->home();
        $this->income('300000.00', '2026-03-01');
        $this->answer(business: true);
        $this->assertSame(['business', null], [$this->report()['status'], $this->report()['estimate']]);
        $this->open()->assertSeeText('Burada hesaplanmıyor')->assertSeeText('Mali müşavirine sor');
        $this->answer(other: true);
        $this->assertSame(['other', null], [$this->report()['status'], $this->report()['estimate']]);
        $this->open()->assertSeeText('beyan edilmesi gerekiyor');
    }

    public function test_rent_above_the_income_limit_loses_the_exemption_whatever_is_answered(): void
    {
        $this->home();
        $this->answer();
        $this->income('1500000.00', '2026-03-01');
        $this->assertTrue($this->report()['exempt']);
        $this->income('0.01', '2026-03-01');
        $this->assertSame([false, 0], [$this->report()['exempt'], $this->report()['estimate']['exemption']]);
    }

    public function test_foreign_currency_rent_is_named_but_not_added(): void
    {
        $this->home();
        $euro = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'EUR']);
        $this->income('900.00', '2026-03-01', ['account_id' => $euro->id]);
        $this->assertSame([0, true], [$this->report()['gross'], $this->report()['homes'][0]['foreign']]);
        $this->open()->assertSeeText('Dövizli kira kayıtları toplama girmedi');
    }

    public function test_the_filing_year_opens_until_the_end_of_march(): void
    {
        $this->home();
        $this->open()->assertSeeText('2026 kiraların')->assertDontSeeText('Yıl bitmedi');
        $this->open('?yil=2027')->assertSeeText('2027 kiraların')->assertSeeText('Yıl bitmedi');
        $this->open('?yil=2031')->assertSeeText('2026 kiraların');
        $this->open('?yil[]=2027')->assertSeeText('2026 kiraların');
        $this->at('2027-03-31');
        $this->open()->assertSeeText('2026 kiraların');
        $this->at('2027-04-01');
        $this->open()->assertSeeText('2027 kiraların');
        $this->at('2026-02-01');
        $this->assertSame([[2026], 2026], [RentTaxReport::years(BusinessDate::today()), RentTaxReport::defaultYear(BusinessDate::today())]);
    }

    public function test_the_next_stamp_duty_and_a_year_without_amounts_are_not_guessed(): void
    {
        $this->home();
        $this->income('300000.00', '2027-01-05');
        $this->answer(year: 2027);
        $this->open('?yil=2027')->assertSeeText('2028 tutarı henüz girilmedi')->assertSeeText('74.000,00');

        $this->at('2028-05-01');
        $this->income('300000.00', '2028-04-05');
        $this->assertSame(['unknown', null], [$this->report(2028)['status'], $this->report(2028)['estimate']]);
        $this->open()->assertSeeText('2028 yılının vergi tutarları uygulamaya henüz girilmedi')->assertDontSeeText('Üç soru');
    }

    public function test_a_home_is_added_edited_and_deleted_and_records_stay(): void
    {
        $rule = $this->rule();
        $this->income('100.00', '2026-03-01');
        $form = $this->form(['source' => 'rule:'.$rule->id, 'share_whole' => '2']);
        $this->actingAs($this->user)->post(self::URL.'/evler', $form)->assertRedirect(self::URL.'?yil=2026');
        $this->post(self::URL.'/evler', $form);
        $home = RentalHome::sole();
        $this->assertSame([$rule->id, null, 1, 2], [$home->recurring_rule_id, $home->category_id, $home->share_part, $home->share_whole]);

        $this->open('?duzenle='.$home->id)->assertSee('value="rule:'.$rule->id.'" selected', false);
        $this->put(self::URL.'/evler/'.$home->id, $this->form(['name' => 'Kadıköy dairesi']))->assertSessionHasNoErrors();
        $this->assertSame(['Kadıköy dairesi', null, $this->category->id], [$home->refresh()->name, $home->recurring_rule_id, $home->category_id]);
        $this->put(self::URL.'/evler/'.$home->id, $this->form(['source' => '']))->assertSessionHasNoErrors();
        $this->assertSame('', $home->refresh()->source());

        $this->delete(self::URL.'/evler/'.$home->id)->assertOk();
        $this->assertModelExists($home);
        $this->delete(self::URL.'/evler/'.$home->id, ['_confirmed' => '1'])->assertRedirect();
        $this->assertModelMissing($home);
        $this->assertDatabaseCount('transactions', 1);
    }

    public function test_a_home_survives_its_deleted_source(): void
    {
        $rule = $this->rule();
        $home = $this->home(['category_id' => null, 'recurring_rule_id' => $rule->id]);
        $rule->delete();
        $this->assertSame('', $home->refresh()->source());
        $this->open()->assertSeeText('Kira kaynağı seçilmedi');
    }

    public function test_invalid_input_is_rejected(): void
    {
        $home = $this->home();
        $stranger = Category::factory()->create(['user_id' => User::factory()->create()->id]);
        $expense = $this->rule();
        $expense->update(['type' => 'expense']);
        $this->actingAs($this->user);
        foreach (['category:'.$stranger->id, 'rule:'.$expense->id, 'rule:999999', 'x', 'category:0', ['x'], 'category:'.$this->category->id] as $source) {
            $this->post(self::URL.'/evler', $this->form(['source' => $source]))->assertSessionHasErrors('source');
        }
        $this->post(self::URL.'/evler', $this->form(['name' => '', 'share_part' => '3', 'share_whole' => '2']))->assertSessionHasErrors(['name', 'share_part']);
        $this->post(self::URL.'/evler', $this->form(['share_part' => '0', 'share_whole' => '0']))->assertSessionHasErrors(['share_part', 'share_whole']);
        $this->assertDatabaseCount('rental_homes', 1);
        // Kendi kaynağını değiştirmeden kaydedebilir.
        $this->put(self::URL.'/evler/'.$home->id, $this->form())->assertSessionHasNoErrors();

        $this->put(self::URL."/evler/{$home->id}/toplam", ['year' => '2026', 'total' => '-5'])->assertSessionHasErrorsIn('ev-'.$home->id, 'total');
        $this->put(self::URL."/evler/{$home->id}/toplam", ['year' => '2031', 'total' => '5'])->assertSessionHasErrorsIn('ev-'.$home->id, 'year');
        $this->put(self::URL.'/sorular', ['year' => '2026', 'business' => '', 'over_limit' => '0', 'other_income' => 'x'])->assertSessionHasErrors(['business', 'other_income']);
        $this->assertDatabaseCount('rent_tax_answers', 0);

        for ($i = 1; $i < RentalHome::MAX_PER_USER; $i++) {
            $this->home(['category_id' => null]);
        }
        $this->post(self::URL.'/evler', $this->form(['source' => '']))->assertSessionHasErrors('name');
    }

    public function test_another_users_home_is_not_found_and_guests_sign_in(): void
    {
        $home = $this->home();
        $this->income('300000.00', '2026-03-01');
        $this->actingAs(User::factory()->create());
        $this->get(self::URL.'?duzenle='.$home->id)->assertOk()->assertDontSee('value="Daire"', false)->assertDontSeeText('300.000');
        $this->put(self::URL.'/evler/'.$home->id, $this->form(['source' => '']))->assertNotFound();
        $this->put(self::URL."/evler/{$home->id}/toplam", ['year' => '2026', 'total' => '5'])->assertNotFound();
        $this->delete(self::URL.'/evler/'.$home->id, ['_confirmed' => '1'])->assertNotFound();
        $this->assertSame([$this->category->id, 0], [$home->refresh()->category_id, $home->totals()->count()]);

        auth()->logout();
        $this->get(self::URL)->assertRedirect('/login');
    }

    public function test_hidden_amounts_stay_hidden_and_cannot_be_cleared_by_accident(): void
    {
        $home = $this->home();
        $home->totals()->create(['year' => 2026, 'amount_minor' => 360_000_00]);
        $this->answer();
        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get(self::URL)->assertOk()->assertDontSee('360.000', false)->assertSeeText('önce tutarları göster');
        $html->assertDontSee('41.840', false)->assertDontSee('name="total"', false)->assertSeeText('58.000,00');
    }

    public function test_the_page_is_translated(): void
    {
        $this->home();
        $this->income('360000.00', '2026-03-01');
        $this->answer();
        $this->user->update(['locale' => 'en']);
        $this->open()->assertSeeText('Estimated income tax')->assertSeeText('Read from 1 record')->assertSeeText('2nd instalment, July 2027')->assertDontSeeText('rentTax.');
    }
}
