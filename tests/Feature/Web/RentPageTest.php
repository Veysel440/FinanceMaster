<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\RecurringRule;
use App\Models\Rent;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Inflation\CpiRates;
use App\Services\Planning\CashflowForecast;
use App\Services\Rents\Rents;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Tests\Unit\Rent\RentCapTest;

/** Kira artışı (ADR 0085): yenileme günü, oran kaynağı, deneme, yetki ve gizlilik. */
class RentPageTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/rent';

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

    private function loadRates(): void
    {
        $rows = [];
        foreach (RentCapTest::monthly() as $month => $change) {
            $rows[] = ['group' => 'general', 'period' => $month, 'monthly_change' => $change];
        }
        app(CpiRates::class)->store($rows, 'csv');
    }

    /** @param  array<string, mixed>  $overrides */
    private function rule(array $overrides = [], ?User $owner = null, string $currency = 'TRY'): RecurringRule
    {
        $owner ??= $this->user;

        return RecurringRule::create([
            'user_id' => $owner->id, 'account_id' => Account::factory()->create(['user_id' => $owner->id, 'currency' => $currency])->id,
            'category_id' => Category::factory()->create(['user_id' => $owner->id])->id,
            'type' => 'expense', 'amount' => '18500.00', 'description' => 'Ev kirası',
            'frequency' => 'monthly', 'interval' => 1, 'start_date' => '2027-01-01', ...$overrides,
        ]);
    }

    private function rent(string $startedOn, ?RecurringRule $rule = null): Rent
    {
        return Rent::create(['user_id' => $this->user->id, 'recurring_rule_id' => ($rule ?? $this->rule())->id, 'started_on' => $startedOn]);
    }

    /** @return array<string, mixed> */
    private function item(): array
    {
        return app(Rents::class)->of($this->user->id, [], CarbonImmutable::today())[0];
    }

    private function open(): TestResponse
    {
        return $this->actingAs($this->user)->get(self::URL)->assertOk();
    }

    public function test_the_december_renewal_uses_the_november_rate(): void
    {
        $this->loadRates();
        $this->rent('2024-12-15');

        $this->open()->assertSeeText('15 Aralık 2026 yenilemesinde en yüksek kira')->assertSeeText('₺24.259,05')->assertSeeText('%31,13')
            ->assertSeeText('Oran, Kasım 2026 TÜFE verisindendir.')->assertSeeText('Kiracısın')
            ->assertDontSeeText('yılı dolduruyor')->assertDontSee('name="rate"', false);
    }

    public function test_the_january_rate_is_an_estimate_until_the_december_data_arrives(): void
    {
        $this->loadRates();
        $this->rent('2025-01-01');

        $this->open()->assertSeeText('1 Ocak 2027')->assertSeeText('Aralık 2026 verisiyle belli olacak')->assertSeeText('Kasım 2026');
        $this->assertSame('estimate', $this->item()['rate_kind']);

        // Yenileme günü geçti, oran birkaç gün sonra açıklandı: sayfa hâlâ aynı yenilemeyi gösterir.
        $this->at('2027-01-05');
        app(CpiRates::class)->store([['group' => 'general', 'period' => '2026-12', 'monthly_change' => 1.0]], 'csv');
        $item = $this->item();
        $this->assertSame(['official', '2026-12', '2027-01-01', true], [$item['rate_kind'], $item['rate_month'], $item['renews_on']->toDateString(), $item['renewed']]);
        $this->open()->assertSeeText('Sonraki yenileme: 1 Ocak 2028.');
    }

    /** Kural yenilemeden sonra artırıldıysa tavan eski kiradan hesaplanır ve ödenen tutar denetlenir. */
    public function test_after_the_renewal_the_old_rent_is_read_from_the_last_payment(): void
    {
        $this->loadRates();
        $rule = $this->rule(['amount' => '26000.00']);
        foreach (['2026-11-01' => '18500', '2026-12-01' => '26000'] as $day => $amount) {
            Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $rule->account_id, 'category_id' => $rule->category_id, 'type' => 'expense', 'amount' => $amount, 'date' => $day, 'recurring_rule_id' => $rule->id, 'recurring_occurrence_on' => $day]);
        }
        $this->rent('2023-11-20', $rule);

        $item = $this->item();
        $this->assertSame([18_500_00, '2026-11-20', '2026-10', 3123], [$item['current'], $item['renews_on']->toDateString(), $item['rate_month'], $item['rate']]);
        // 18.500 × 1,3123 = 24.277,55; 26.000 bunu 1.722,45 aşar.
        $this->open()->assertSeeText('₺24.277,55')->assertSeeText('Tavanı ayda ₺1.722,45 aşıyor')->assertSeeText('Yenilemeden önceki kira');
    }

    public function test_trying_a_rent_compares_it_with_the_cap_and_saves_nothing(): void
    {
        $this->loadRates();
        $rule = $this->rule();
        $rent = $this->rent('2024-12-15', $rule);
        $other = $this->rent('2024-12-15', $this->rule(['description' => 'Dükkân kirası']));

        $this->actingAs($this->user)->post(self::URL."/{$rent->id}/dene", ['asked' => '28.000', 'rent' => ''])->assertRedirect(route('rent.index').'#kira-'.$rent->id);
        // Boş bırakılan alan dolu dönmez: sonraki deneme eski tutara takılmaz.
        $page = $this->open()->assertDontSee('value="18500,00"', false)->assertSeeText('Tavanı ayda ₺3.740,95 aşıyor')->assertSeeText('%51,35')->assertSeeText('₺114.000,00');
        $this->assertSame(1, substr_count($page->getContent(), 'Yeni kira ₺'), 'deneme yalnızca kendi kirasında görünür');

        $this->post(self::URL."/{$rent->id}/dene", ['asked' => '24.259,05', 'rent' => '18.500']);
        $this->open()->assertSeeText('Tavanı aşmıyor.');
        $this->post(self::URL."/{$rent->id}/dene", ['asked' => '24.259,06', 'rent' => '18.500']);
        $this->open()->assertSeeText('Tavanı ayda ₺0,01 aşıyor');

        $this->assertSame(18_500_00, $rule->fresh()->amount->minor);
        $this->from(self::URL)->post(self::URL."/{$other->id}/dene", ['asked' => '-5', 'rent' => 'on bin', 'rate' => '900'])->assertSessionHasErrorsIn('kira-'.$other->id, ['asked', 'rent', 'rate']);
    }

    public function test_the_approved_rent_moves_to_the_recurring_payment_and_the_cash_flow(): void
    {
        $this->loadRates();
        $rule = $this->rule();
        $rent = $this->rent('2024-12-15', $rule);
        $url = self::URL."/{$rent->id}/tutar";
        $this->open()->assertDontSee($url, false);
        $this->post(self::URL."/{$rent->id}/dene", ['asked' => '24.000']);
        $this->open()->assertSee($url, false)->assertSee('value="24000.00"', false)->assertSeeText('1 Ocak 2027 günkü ödemeden başlar.');

        $this->put($url, ['amount' => '24000.00'])->assertRedirect(route('rent.index').'#kira-'.$rent->id)->assertSessionHasNoErrors();
        $rent->refresh();
        $this->assertSame([24_000_00, '2027-01-01'], [$rule->fresh()->amount->minor, $rule->fresh()->next_run_on->toDateString()]);
        $this->assertSame(['2026-12-15', 18_500_00], [$rent->raised_for->toDateString(), $rent->raised_from_minor]);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->user->id, 'action' => 'recurring_rule.updated']);
        $this->assertContains(24_000_00, array_column(app(CashflowForecast::class)->forecast($this->user->id, 30)[0]['items'], 'amount_minor'));

        // Tavan hâlâ eski kiradandır; düğme gider.
        $this->open()->assertSeeText('₺24.259,05')->assertSeeText('Tavanı aşmıyor.')->assertSeeText('Düzenli ödemen bu tutarda.')->assertSeeText('Yenilemeden önceki kira ₺18.500,00')->assertDontSee($url, false);

        // Aynı yenilemede düzeltilebilir: önceki kira değişmez.
        $this->put($url, ['amount' => '23500'])->assertSessionHasNoErrors();
        $this->assertSame([23_500_00, 18_500_00], [$rule->fresh()->amount->minor, $rent->fresh()->raised_from_minor]);

        // Sıradaki yenilemede şimdiki kira esas alınır.
        $this->at('2027-10-01');
        $item = $this->item();
        $this->assertSame(['2027-12-15', 23_500_00, null], [$item['renews_on']->toDateString(), $item['current'], $item['asked']]);
    }

    public function test_the_rent_cannot_change_while_a_payment_of_the_old_period_waits(): void
    {
        $this->loadRates();
        $rule = $this->rule(['start_date' => '2026-12-14']);
        $rent = $this->rent('2024-12-15', $rule);
        $url = self::URL."/{$rent->id}/tutar";
        $this->actingAs($this->user)->post(self::URL."/{$rent->id}/dene", ['asked' => '24.000']);

        $this->open()->assertSeeText('14 Aralık 2026 günkü ödeme eski kiradan yapılacak.')->assertDontSee($url, false);
        $this->followingRedirects()->put($url, ['amount' => '24000'])->assertSeeText('Düzenli ödemen bu arada değişti.');
        $this->assertSame(18_500_00, $rule->fresh()->amount->minor);
        $this->assertNull($rent->fresh()->raised_for);

        // Eski dönemin ödemesi yazılınca açılır.
        $this->at('2026-12-14');
        $this->artisan('finance:generate-recurring')->assertSuccessful();
        $this->open()->assertSee($url, false);
        $this->put($url, ['amount' => '24000']);
        $this->assertSame([[18_500_00], 24_000_00], [Transaction::pluck('amount_minor')->all(), $rule->fresh()->amount->minor]);
    }

    public function test_only_a_valid_amount_and_a_fixed_lira_payment_can_be_approved(): void
    {
        $rule = $this->rule();
        $rent = $this->rent('2024-12-15', $rule);
        $this->actingAs($this->user);
        foreach (['', '0', '-5', '24.000,00', '1.234'] as $amount) {
            $this->put(self::URL."/{$rent->id}/tutar", ['amount' => $amount])->assertSessionHasErrorsIn('kira-'.$rent->id, ['amount']);
        }
        foreach ([['amount_varies' => true], ['amount_varies' => false, 'end_date' => '2026-12-31'], ['end_date' => null, 'account_id' => Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD'])->id]] as $change) {
            $rule->update($change);
            $this->put(self::URL."/{$rent->id}/tutar", ['amount' => '24000'])->assertSessionHasErrorsIn('kira-'.$rent->id, ['amount']);
        }
        $this->assertSame(18_500_00, $rule->fresh()->amount->minor);
        $this->assertNull($rent->fresh()->raised_for);
    }

    public function test_the_rate_can_be_typed_until_official_data_is_loaded(): void
    {
        $rent = $this->rent('2024-12-15');
        $this->open()->assertSeeText('Enflasyon verisi yüklü değil')->assertSee('name="rate"', false);

        $this->actingAs($this->user)->post(self::URL."/{$rent->id}/dene", ['rate' => '20,5']);
        $this->open()->assertSeeText('₺22.292,50')->assertSeeText('Oranı sen yazdın');

        $this->loadRates();
        $this->open()->assertSeeText('₺24.259,05')->assertDontSeeText('Oranı sen yazdın');
    }

    public function test_the_court_note_appears_from_the_fifth_year_and_the_notice_day_passes(): void
    {
        $this->loadRates();
        $rent = $this->rent('2022-02-01');
        $this->open()->assertSeeText('5 yılı dolduruyor')->assertSeeText('en geç 2 Ocak 2027');

        $rent->update(['started_on' => '2023-02-01']);
        $this->at('2027-01-03');
        $this->open()->assertDontSeeText('yılı dolduruyor')->assertDontSeeText('en geç');
    }

    public function test_a_lease_that_started_on_leap_day_renews_at_the_end_of_february(): void
    {
        $this->rent('2024-02-29');
        $this->assertSame('2027-02-28', $this->item()['renews_on']->toDateString());
        $this->at('2028-01-10');
        $this->assertSame('2028-02-29', $this->item()['renews_on']->toDateString());
    }

    public function test_adding_and_removing_a_rent_leaves_the_recurring_payment_alone(): void
    {
        $this->rule(['description' => 'İnternet']);
        $rule = $this->rule(['type' => 'income', 'description' => 'Dükkân kirası']);
        $this->open()->assertSeeTextInOrder(['Dükkân kirası', 'İnternet']);

        $this->post(self::URL, ['recurring_rule_id' => $rule->id, 'started_on' => '2026-06-01'])->assertRedirect(route('rent.index'));
        $this->post(self::URL, ['recurring_rule_id' => $rule->id, 'started_on' => '2025-06-01'])->assertSessionHasErrors('recurring_rule_id');
        $this->assertDatabaseCount('rents', 1);
        $this->open()->assertSeeText('Ev sahibisin')->assertSeeText('1 Haziran 2027');

        $this->delete(self::URL.'/'.Rent::sole()->id)->assertRedirect(route('rent.index'));
        $this->assertDatabaseCount('rents', 0);
        $this->assertModelExists($rule);

        $this->rent('2025-01-01', $rule);
        $rule->delete();
        $this->assertDatabaseCount('rents', 0);
    }

    public function test_only_fixed_monthly_lira_payments_can_be_picked(): void
    {
        $rejected = [
            $this->rule(currency: 'USD'), $this->rule(['frequency' => 'yearly']), $this->rule(['interval' => 2]), $this->rule(['amount_varies' => true]),
            $this->rule(owner: User::factory()->create()),
        ];
        $this->open()->assertSeeText('Seçilebilecek düzenli ödeme yok');
        foreach ($rejected as $rule) {
            $this->post(self::URL, ['recurring_rule_id' => $rule->id, 'started_on' => '2025-01-01'])->assertSessionHasErrors('recurring_rule_id');
        }
        $this->post(self::URL, ['recurring_rule_id' => $this->rule()->id, 'started_on' => '2026-12-11'])->assertSessionHasErrors('started_on');
        $this->assertDatabaseCount('rents', 0);
    }

    public function test_a_payment_moved_to_a_foreign_account_shows_no_cap(): void
    {
        $this->loadRates();
        $rent = $this->rent('2024-12-15');
        $rent->rule->update(['account_id' => Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD'])->id]);

        $this->open()->assertSeeText('Bu ödeme artık TL değil')->assertDontSeeText('en yüksek kira');
    }

    public function test_another_users_rent_is_not_found_and_guests_sign_in(): void
    {
        $rent = $this->rent('2024-12-15');
        $this->actingAs(User::factory()->create());
        $this->get(self::URL)->assertOk()->assertDontSeeText('Ev kirası');
        $this->post(self::URL."/{$rent->id}/dene", ['asked' => '1'])->assertNotFound();
        $this->put(self::URL."/{$rent->id}/tutar", ['amount' => '1'])->assertNotFound();
        $this->delete(self::URL.'/'.$rent->id)->assertNotFound();
        $this->assertModelExists($rent);

        auth()->logout();
        $this->get(self::URL)->assertRedirect('/login');
    }

    public function test_privacy_mode_hides_the_amounts_but_not_the_rate(): void
    {
        $this->loadRates();
        $rent = $this->rent('2024-12-15');
        $this->actingAs($this->user)->post(self::URL."/{$rent->id}/dene", ['asked' => '28.000']);

        $html = $this->withCookie('privacy', 'on')->get(self::URL)->assertOk()->assertSeeText('%31,13')->getContent();
        foreach (['18.500', '18500', '24.259', '28.000', '28000', '3.740', '114.000'] as $amount) {
            $this->assertStringNotContainsString($amount, $html);
        }
        $this->assertStringNotContainsString("/{$rent->id}/tutar", $html);
        $this->assertStringContainsString('önce tutarları göster', $html);
    }

    public function test_the_page_is_translated(): void
    {
        $this->loadRates();
        $rent = $this->rent('2024-12-15');
        $this->user->update(['locale' => 'en']);
        $this->actingAs($this->user)->post(self::URL."/{$rent->id}/dene", ['asked' => '24.000']);

        $this->open()->assertSeeText('Switch my recurring payment to this amount')->assertSeeText('Highest rent at the 15 December 2026 renewal')->assertSeeText('31.13%')->assertDontSeeText('rent.');
    }
}
