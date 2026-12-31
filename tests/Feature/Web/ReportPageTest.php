<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Insights\PeriodReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Raporlar: eşit süreli kıyas, kategori payları, dönem seçimi, yetki. */
class ReportPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $market;

    private Category $rent;

    private Category $salary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '0']);
        $this->market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
        $this->rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);
        $this->salary = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Maaş']);
    }

    private function add(Category $category, string $amount, string $date, string $type = 'expense', string $currency = 'TRY', ?User $owner = null): void
    {
        $owner ??= $this->user;
        Transaction::factory()->create([
            'user_id' => $owner->id, 'account_id' => $owner->is($this->user) && $currency === 'TRY' ? $this->bank->id : Account::factory()->create(['user_id' => $owner->id, 'currency' => $currency])->id,
            'category_id' => $category->id, 'type' => $type, 'amount' => $amount, 'date' => $date, 'currency' => $currency, 'description' => 'Kayıt',
        ]);
    }

    // --- Algoritma ---

    public function test_month_is_compared_with_the_same_days_of_last_month(): void
    {
        $w = PeriodReport::window('month', CarbonImmutable::parse('2026-12-10'));
        $this->assertSame(['2026-12-01', '2026-12-10', '2026-11-01', '2026-11-10'], [$w['start']->toDateString(), $w['end']->toDateString(), $w['prevStart']->toDateString(), $w['prevEnd']->toDateString()]);

        // 31 Mart'ta önceki dönem Şubat'ın sonunda durur.
        $march = PeriodReport::window('month', CarbonImmutable::parse('2027-03-31'));
        $this->assertSame('2027-02-28', $march['prevEnd']->toDateString());

        $week = PeriodReport::window('week', CarbonImmutable::parse('2026-12-10'));
        $this->assertSame(['2026-12-07', '2026-11-30', '2026-12-03'], [$week['start']->toDateString(), $week['prevStart']->toDateString(), $week['prevEnd']->toDateString()]);

        $custom = PeriodReport::window('custom', CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-11-10'), CarbonImmutable::parse('2026-11-19'));
        $this->assertSame(['2026-10-31', '2026-11-09'], [$custom['prevStart']->toDateString(), $custom['prevEnd']->toDateString()]);
    }

    public function test_totals_ignore_the_rest_of_last_month(): void
    {
        $this->add($this->market, '300', '2026-12-05');
        $this->add($this->salary, '1000', '2026-12-02', 'income');
        $this->add($this->market, '200', '2026-11-08');
        // Geçen ayın 11'inden sonrası kıyasa girmez.
        $this->add($this->market, '9999', '2026-11-20');
        $this->add($this->rent, '400', '2026-11-03');

        $w = PeriodReport::window('month', CarbonImmutable::parse('2026-12-10'));
        $r = PeriodReport::build($this->user->id, 'TRY', $w);

        $this->assertSame(['income' => 100000, 'expense' => 30000, 'net' => 70000, 'prevIncome' => 0, 'prevExpense' => 60000, 'prevNet' => -60000, 'savingRate' => 70], $r['totals']);
        $this->assertSame([['id' => $this->market->id, 'name' => 'Market', 'minor' => 30000, 'prev' => 20000, 'share' => 100, 'change' => 50]], $r['categories']);
        $this->assertSame('Market', $r['rising']['name']);
        $this->assertSame(10000, $r['rising']['delta']);
        // Bu dönem hiç olmayan kategori de "en çok azalan" olabilir.
        $this->assertSame('Kira', $r['falling']['name']);
        $this->assertSame(-40000, $r['falling']['delta']);
        $this->assertCount(12, $r['trend']);
        $this->assertSame(['income' => 100000, 'expense' => 30000], array_intersect_key(end($r['trend']), ['income' => 1, 'expense' => 1]));
    }

    public function test_shares_sum_to_exactly_one_hundred(): void
    {
        $this->assertSame([34, 33, 33], PeriodReport::shares([1, 1, 1]));
        $this->assertSame([67, 33], PeriodReport::shares([2, 1]));
        $this->assertSame(100, array_sum(PeriodReport::shares([997, 2, 1])));
        $this->assertSame([0, 0], PeriodReport::shares([0, 0]));
        $this->assertNull(PeriodReport::change(500, 0));
        $this->assertSame(-33, PeriodReport::change(200, 300));
    }

    // --- Sayfa ---

    public function test_percentages_follow_the_language(): void
    {
        $this->add($this->market, '300', '2026-12-05');
        $this->add($this->market, '200', '2026-11-08');
        $this->add($this->rent, '100', '2026-12-05');
        $this->add($this->rent, '200', '2026-11-08');

        $this->actingAs($this->user)->get('/reports')->assertOk()
            ->assertSee('%75')->assertSee('+%50')->assertSee('-%50')->assertDontSeeText('50%');

        $this->user->update(['locale' => 'en']);
        $this->actingAs($this->user->fresh())->get('/reports')->assertOk()
            ->assertSee('75%')->assertSee('+50%')->assertSee('-50%')->assertDontSeeText('%50')->assertDontSeeText('%75');
    }

    public function test_page_shows_period_and_categories(): void
    {
        $this->add($this->market, '300', '2026-12-05');
        $this->add($this->market, '200', '2026-11-08');

        $this->actingAs($this->user)->get('/reports')->assertOk()
            ->assertSee('Market')
            ->assertSee('₺300,00')
            ->assertSee('+%50')
            ->assertSee(__('web.reports.up', ['pct' => 50]))
            ->assertSee(__('web.reports.prevNet', ['amount' => '-₺200,00']))
            ->assertSee(__('web.reports.compare', ['from' => '1 Kas 2026', 'to' => '10 Kas 2026']));
    }

    public function test_bad_period_or_range_falls_back_to_this_month(): void
    {
        $month = __('web.reports.range', ['from' => '1 Ara 2026', 'to' => '10 Ara 2026']);
        foreach ([
            '?donem=decade',
            '?donem=ozel',
            '?donem=ozel&bas=2026-12-10&bit=2026-12-01',
            '?donem=ozel&bas=2024-01-01&bit=2026-01-01',
            '?donem=ozel&bas=2026-02-30&bit=2026-03-05',
            '?donem=ozel&bas=1990-01-01&bit=1990-02-01',
            '?donem=ozel&bas=2026-12-01&bit=2099-01-01',
        ] as $q) {
            $this->actingAs($this->user)->get('/reports'.$q)->assertOk()->assertSee($month, false);
        }
        $this->actingAs($this->user)->get('/reports?donem=ozel&bas=2026-10-01&bit=2026-10-31')->assertOk()
            ->assertSee(__('web.reports.range', ['from' => '1 Eki 2026', 'to' => '31 Eki 2026']), false);
        $this->actingAs($this->user)->get('/reports?birim=XYZ')->assertOk()->assertSee('<option value="TRY" selected>', false);
    }

    public function test_currency_filter_keeps_currencies_apart(): void
    {
        $this->add($this->market, '300', '2026-12-05');
        $this->add($this->rent, '77', '2026-12-05', 'expense', 'USD');

        $this->actingAs($this->user)->get('/reports')->assertOk()->assertDontSee('>Kira<', false)->assertSee(trans_choice('web.reports.otherCurrency', 1, ['count' => 1]));
        $this->actingAs($this->user)->get('/reports?birim=USD')->assertOk()->assertSee('>Kira<', false)->assertDontSee('>Market<', false);
    }

    public function test_someone_elses_data_is_invisible(): void
    {
        $other = User::factory()->create(['currency' => 'TRY']);
        $theirs = Category::factory()->create(['user_id' => $other->id, 'name' => 'Onların kategorisi']);
        $this->add($theirs, '500', '2026-12-05', 'expense', 'TRY', $other);

        $this->actingAs($this->user)->get('/reports')->assertOk()->assertDontSee('Onların kategorisi')->assertDontSee('₺500,00');
    }

    public function test_privacy_mode_hides_amounts_and_rates(): void
    {
        $this->add($this->market, '4321.98', '2026-12-05');
        $this->add($this->market, '1234.56', '2026-11-05');
        $this->add($this->salary, '9876.54', '2026-12-01', 'income');

        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/reports')->assertOk()->getContent();
        foreach (['4.321,98', '1.234,56', '9.876,54', '+%250', '%56', 'arttı', '₺-'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, $secret);
        }
    }

    public function test_user_text_is_escaped(): void
    {
        $evil = Category::factory()->create(['user_id' => $this->user->id, 'name' => '<script>alert(1)</script>']);
        $this->add($evil, '10', '2026-12-05');

        $this->assertStringNotContainsString('<script>alert(1)</script>', $this->actingAs($this->user)->get('/reports')->getContent());
    }

    public function test_query_count_does_not_grow_with_data(): void
    {
        $count = function (): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/reports?donem=yil')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->add($this->market, '10', '2026-12-05');
        $few = $count();
        foreach (range(1, 9) as $i) {
            $cat = Category::factory()->create(['user_id' => $this->user->id]);
            $this->add($cat, '10', '2026-0'.$i.'-05');
        }

        $this->assertSame($few, $count());
    }
}
