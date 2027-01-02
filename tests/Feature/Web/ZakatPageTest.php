<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\Loan;
use App\Models\NetWorthItem;
use App\Models\PersonalDebt;
use App\Models\User;
use App\Models\ZakatPayment;
use App\Models\ZakatSetting;
use App\Models\ZakatYear;
use App\Services\Zakat\ZakatStatement;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Zekât sayfası (ADR 0102): hesap, seçimler, kesinleşen yıl, verilenler, yetki. */
class ZakatPageTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/zakat';

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2027-01-10 10:00:00');
        CarbonImmutable::setTestNow('2027-01-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'name' => 'Banka', 'type' => 'bank', 'currency' => 'TRY', 'opening_balance' => '600000.00']);
        $this->gold();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** Gram altının alışı 7.000 TL: nisap 561.260 TL. */
    private function gold(): void
    {
        config(['market.enabled' => true]);
        DB::table('market_rates')->insert(['symbol' => 'gold', 'buy' => 7_000_0000, 'sell' => 7_100_0000, 'source' => 'truncgil', 'quoted_at' => now(), 'fetched_at' => now()]);
    }

    /** @return array<string, mixed> */
    private function now(): array
    {
        return app(ZakatStatement::class)->for($this->user->id, BusinessDate::today()->startOfDay());
    }

    /** @return array<string, array{int|null, bool}> */
    private function lines(): array
    {
        return array_map(fn ($l) => [$l->minor, $l->counted], array_column($this->now()['lines'], null, 'key'));
    }

    public function test_it_works_out_zakat_from_the_records(): void
    {
        PersonalDebt::create(['user_id' => $this->user->id, 'direction' => 'lent', 'person' => 'Elif', 'amount_minor' => 50_000_00, 'currency' => 'TRY', 'opened_on' => '2026-10-01']);
        PersonalDebt::create(['user_id' => $this->user->id, 'direction' => 'borrowed', 'person' => 'Mert', 'amount_minor' => 10_000_00, 'currency' => 'TRY', 'opened_on' => '2026-10-01']);

        $this->actingAs($this->user)->get(self::URL)->assertOk()->assertSeeText('₺640.000,00')->assertSeeText('₺561.260,00')->assertSeeText('₺16.000,00')
            ->assertSeeText('Nisaba ulaşıyorsun.')->assertDontSeeText('Elif')->assertDontSeeText('Mert');
        $this->withCookie('privacy', 'on')->get(self::URL)->assertDontSee('640.000')->assertDontSee('16.000');
    }

    public function test_only_the_loan_principal_of_the_coming_year_is_deducted(): void
    {
        // Faizsiz 24 taksit: kamerî yıl sonuna (30 Aralık 2027) kadar 12 taksit düşer.
        $loan = Loan::create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => Category::factory()->create(['user_id' => $this->user->id])->id, 'currency' => 'TRY', 'name' => 'Kredi', 'kind' => 'personal', 'principal_minor' => 240_000_00, 'plan_principal_minor' => 240_000_00, 'installment_minor' => 10_000_00, 'last_installment_minor' => 10_000_00, 'installment_count' => 24, 'paid_count' => 0, 'paid_earlier' => 0, 'opened_on' => '2026-12-20', 'first_due_on' => '2027-01-15']);
        $this->assertSame([120_000_00, true], $this->lines()['loan:'.$loan->id]);
        $this->assertSame([480_000_00, false, 0], [$this->now()['net'], $this->now()['due'], $this->now()['amount']]);
    }

    public function test_choices_are_kept_and_unknown_ones_ignored(): void
    {
        $item = NetWorthItem::create(['user_id' => $this->user->id, 'name' => 'Arsa', 'kind' => 'home', 'currency' => 'TRY']);
        DB::table('net_worth_values')->insert(['net_worth_item_id' => $item->id, 'valued_on' => '2027-01-01', 'amount_minor' => 900_000_00, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse($this->lines()['item:'.$item->id][1]);

        $this->actingAs($this->user)->put(self::URL.'/settings', ['started_on' => '2026-06-01', 'counted' => ['item:'.$item->id, 'account:999']])->assertRedirect(self::URL);
        $this->assertEquals(['account:'.$this->bank->id => false, 'item:'.$item->id => true], ZakatSetting::find($this->user->id)->choices);
        $this->assertSame(900_000_00, $this->now()['net']);

        // Varsayılana dönünce seçim saklanmaz.
        $this->put(self::URL.'/settings', ['started_on' => '', 'counted' => ['account:'.$this->bank->id]])->assertSessionHasNoErrors();
        $this->assertSame([[], null], [ZakatSetting::find($this->user->id)->choices, ZakatSetting::find($this->user->id)->started_on]);
        $this->put(self::URL.'/settings', ['started_on' => '2023-01-01'])->assertSessionHasErrors('started_on');
    }

    public function test_a_year_is_settled_once_when_its_day_comes(): void
    {
        $this->actingAs($this->user)->post(self::URL.'/years')->assertSessionHasErrors('record');
        ZakatSetting::create(['user_id' => $this->user->id, 'started_on' => '2026-02-01']);
        $this->get(self::URL)->assertSeeText('Zekât günün 21 Ocak 2027.')->assertDontSeeText('Bu yılın zekâtını kesinleştir');
        $this->post(self::URL.'/years')->assertSessionHasErrors('record');

        ZakatSetting::find($this->user->id)->update(['started_on' => '2026-01-10']);
        $this->get(self::URL)->assertSeeText('Bu yılın zekâtını kesinleştir');
        $this->post(self::URL.'/years')->assertSessionHasNoErrors();
        $this->post(self::URL.'/years')->assertSessionHasErrors('record');
        $year = ZakatYear::sole();
        $this->assertSame(['2026-12-30', '2027-01-10', 15_000_00, 561_260_00], [$year->due_on->toDateString(), $year->recorded_on->toDateString(), $year->amount_minor, $year->nisab_minor]);
        $this->get(self::URL)->assertSeeText('Kalan zekât: ₺15.000,00')->assertSeeText('Zekât günün 19 Aralık 2027.');
    }

    public function test_below_the_nisab_or_without_a_price_nothing_is_settled(): void
    {
        ZakatSetting::create(['user_id' => $this->user->id, 'started_on' => '2026-01-10', 'choices' => ['account:'.$this->bank->id => false]]);
        $this->actingAs($this->user)->get(self::URL)->assertSeeText('Nisabın altındasın');
        $this->post(self::URL.'/years')->assertSessionHasErrors('record');

        ZakatSetting::find($this->user->id)->update(['choices' => []]);
        DB::table('market_rates')->delete();
        $this->get(self::URL)->assertOk()->assertSeeText('nisap hesaplanamıyor');
        $this->post(self::URL.'/years')->assertSessionHasErrors('record');
        $this->assertDatabaseCount('zakat_years', 0);
    }

    public function test_only_zakat_lowers_what_is_left(): void
    {
        ZakatYear::create(['user_id' => $this->user->id, 'due_on' => '2026-12-30', 'recorded_on' => '2027-01-10', 'nisab_minor' => 1, 'assets_minor' => 600_000_00, 'debts_minor' => 0, 'amount_minor' => 15_000_00]);
        $pay = fn (string $kind, string $amount, array $more = []) => $this->actingAs($this->user)->post(self::URL.'/payments', ['_once' => Str::random(40), 'kind' => $kind, 'amount' => $amount, 'paid_on' => '2027-01-10', 'note' => '', ...$more]);
        $pay('sadaka', '1.000')->assertSessionHasNoErrors();
        $pay('zakat', '4.000,50')->assertSessionHasNoErrors();
        $this->get(self::URL)->assertSeeText('Kalan zekât: ₺10.999,50');
        $pay('zakat', '12.000')->assertSessionHasNoErrors();
        $this->get(self::URL)->assertSeeText('Önceden verdiğin zekât: ₺1.000,50');
        $this->assertSame('600000.00', $this->bank->refresh()->opening_balance->toDecimal());

        $pay('hac', '1')->assertSessionHasErrors('kind');
        $pay('zakat', '0')->assertSessionHasErrors('amount');
        $pay('zakat', '1', ['paid_on' => '2027-01-11'])->assertSessionHasErrors('paid_on');
    }

    public function test_records_of_others_are_not_found_and_deleting_asks_first(): void
    {
        $payment = ZakatPayment::create(['user_id' => $this->user->id, 'kind' => 'zakat', 'paid_on' => '2027-01-01', 'amount_minor' => 100]);
        $year = ZakatYear::create(['user_id' => $this->user->id, 'due_on' => '2026-12-30', 'recorded_on' => '2027-01-10', 'nisab_minor' => 1, 'assets_minor' => 1, 'debts_minor' => 0, 'amount_minor' => 1]);
        foreach (['/payments/'.$payment->id, '/years/'.$year->id] as $path) {
            $this->actingAs(User::factory()->create())->delete(self::URL.$path, ['_confirmed' => '1'])->assertNotFound();
            $this->actingAs($this->user)->delete(self::URL.$path)->assertOk();
        }
        $this->assertDatabaseCount('zakat_payments', 1);
        $this->delete(self::URL.'/payments/'.$payment->id, ['_confirmed' => '1'])->assertRedirect(self::URL);
        $this->delete(self::URL.'/years/'.$year->id, ['_confirmed' => '1'])->assertRedirect(self::URL);
        $this->assertSame([0, 0], [ZakatPayment::count(), ZakatYear::count()]);
    }
}
