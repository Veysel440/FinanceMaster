<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetRollover;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Insights\MonthOverview;
use App\View\PercentText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Genel bakış: ay özeti, ısı haritası, bütçeler, 12 ay; tamamı kuruşla. */
class DashboardPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private Category $market;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-14 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'name' => 'Ayşe Yılmaz']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id]);
        $this->market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
    }

    /** @param array<string, mixed> $attributes */
    private function entry(array $attributes = []): Transaction
    {
        return Transaction::create([
            'user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => $this->market->id,
            'type' => 'expense', 'amount' => '10', 'date' => '2026-12-10', ...$attributes,
        ]);
    }

    /** @return array<string, mixed> */
    private function overview(): array
    {
        return app(MonthOverview::class)->for($this->user->id, 'TRY');
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_month_totals_are_exact_in_minor_units(): void
    {
        // 0,10 + 0,20 kayan noktada 0,30000000000000004 olur; kuruşla tam 30.
        $this->entry(['type' => 'income', 'amount' => '0.10']);
        $this->entry(['type' => 'income', 'amount' => '0.20']);
        $this->entry(['amount' => '0.05']);
        $this->entry(['amount' => '999', 'date' => '2026-11-30']); // geçen ay sayılmaz

        $o = $this->overview();

        $this->assertSame(30, $o['income']);
        $this->assertSame(5, $o['expense']);
        $this->assertSame(25, $o['net']);
        $this->assertSame(83, $o['savingRate'], '25/30 = %83,3 aşağı yuvarlanır');
    }

    public function test_other_currencies_are_shown_apart_not_added(): void
    {
        $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $this->entry(['amount' => '100']);
        $this->entry(['amount' => '40', 'account_id' => $usd->id]);

        $o = $this->overview();

        $this->assertSame(10000, $o['expense']);
        $this->assertSame(['USD' => ['income' => 0, 'expense' => 4000]], $o['others']);
        $this->actingAs($this->user)->get('/')->assertOk()->assertSee(__('web.dashboard.otherCurrency', ['currency' => 'USD']));
    }

    public function test_other_users_data_never_leaks(): void
    {
        $stranger = User::factory()->create(['currency' => 'TRY']);
        $theirs = Account::factory()->create(['user_id' => $stranger->id]);
        Transaction::create([
            'user_id' => $stranger->id, 'account_id' => $theirs->id, 'category_id' => $this->market->id,
            'type' => 'expense', 'amount' => '5000', 'date' => '2026-12-10', 'description' => 'Yabancı harcama',
        ]);

        $o = $this->overview();
        $this->assertSame(0, $o['expense']);
        $this->assertFalse($o['hasAny']);
        $this->actingAs($this->user)->get('/')->assertOk()
            ->assertDontSee('Yabancı harcama')->assertSee(__('onboarding.banner.title'));
    }

    public function test_month_net_is_kept_apart_from_the_money_in_accounts_and_from_future_entries(): void
    {
        // Geçen aydan 5.000 var; bu ay 1.000 girdi, 400 çıktı; ayın 20'sinde 3.000 çıkacak.
        $this->account->update(['opening_balance' => '0']);
        $this->entry(['type' => 'income', 'amount' => '5000', 'date' => '2026-11-03']);
        $this->entry(['type' => 'income', 'amount' => '1000']);
        $this->entry(['amount' => '400']);
        $this->entry(['amount' => '3000', 'date' => '2026-12-20']);

        $o = $this->overview();
        $this->assertSame([100000, 40000, 60000], [$o['income'], $o['expense'], $o['net']]);
        $this->assertSame(['TRY' => ['income' => 0, 'expense' => 300000]], $o['upcoming']);
        $this->assertSame(40000, $o['categories'][0]['minor']);
        $this->assertSame(40000, $o['trend'][11]['expense']);

        $page = $this->actingAs($this->user)->get('/')->assertOk()
            ->assertSeeInOrder(['₺600,00', 'ileri tarihli', '₺3.000,00', 'Bugünkü hesap bakiyesi', '₺5.600,00', '30 gün sonraki tahmin', '₺2.600,00']);
        // Aynı sayı nakit akışı sayfasında da çıkar.
        $this->actingAs($this->user)->get('/cashflow')->assertOk()->assertSee('₺2.600,00');
        $this->assertStringNotContainsString('elinde kalan', $page->getContent());
    }

    public function test_budget_consumed_by_a_carried_overspend_is_shown_negative(): void
    {
        (new BudgetRollover)->forceFill(['user_id' => $this->user->id, 'category_id' => $this->market->id, 'mode' => 'both', 'currency' => 'TRY', 'starts_month' => '2026-11-01'])->save();
        foreach (['2026-11-01', '2026-12-01'] as $month) {
            Budget::create(['user_id' => $this->user->id, 'category_id' => $this->market->id, 'amount' => '100', 'month' => $month]);
        }
        $this->entry(['amount' => '350', 'date' => '2026-11-15']);

        $this->assertSame(-15000, $this->overview()['budgets'][0]['limit']);
        $this->actingAs($this->user)->get('/')->assertOk()->assertSee('/ -₺150,00');
        $this->actingAs($this->user)->get('/budgets')->assertOk()->assertSee('-₺150,00');
    }

    public function test_heatmap_grid_starts_on_monday_and_scales_levels(): void
    {
        $this->entry(['amount' => '100', 'date' => '2026-12-01']);
        $this->entry(['amount' => '1', 'date' => '2026-12-02']);
        $this->entry(['amount' => '60', 'date' => '2026-12-03']);

        $days = $this->overview()['days'];

        // 1 Aralık 2026 salı: önünde bir boş hücre.
        $this->assertNull($days[0]);
        $this->assertSame(1 + 31, count($days));
        $this->assertSame([4, 1, 3, 0], array_map(fn ($d) => $d['level'], array_slice($days, 1, 4)));
        $this->assertFalse($days[14]['future']);
        $this->assertTrue($days[15]['future']);
    }

    public function test_categories_are_ranked_with_integer_shares(): void
    {
        $rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);
        $this->entry(['amount' => '200', 'category_id' => $rent->id]);
        $this->entry(['amount' => '100']);

        $categories = $this->overview()['categories'];

        $this->assertSame([['name' => 'Kira', 'minor' => 20000, 'share' => 66], ['name' => 'Market', 'minor' => 10000, 'share' => 33]], $categories);
    }

    public function test_budgets_use_the_same_month_rows_and_flag_overspending(): void
    {
        $rent = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Kira']);
        Budget::create(['user_id' => $this->user->id, 'category_id' => $this->market->id, 'amount' => '100', 'month' => '2026-12-01']);
        Budget::create(['user_id' => $this->user->id, 'category_id' => $rent->id, 'amount' => '1000', 'month' => '2026-12-01']);
        Budget::create(['user_id' => $this->user->id, 'category_id' => $rent->id, 'amount' => '1', 'month' => '2026-11-01']);
        $this->entry(['amount' => '150']);
        $this->entry(['amount' => '250', 'category_id' => $rent->id]);

        $budgets = $this->overview()['budgets'];

        $this->assertSame(['Market', 'Kira'], array_column($budgets, 'name'));
        $this->assertSame([150, 25], array_column($budgets, 'percent'));
        $this->assertSame([true, false], array_column($budgets, 'exceeded'));
        $this->actingAs($this->user)->get('/')->assertOk()
            ->assertSee(__('dashboard.story.exceeded', ['categories' => 'Market']))
            ->assertSee('aria-valuenow="100"', false);
    }

    public function test_trend_covers_twelve_months_with_gaps_filled(): void
    {
        $this->entry(['amount' => '5', 'date' => '2026-01-15']);
        $this->entry(['amount' => '7', 'type' => 'income', 'date' => '2026-12-01']);
        $this->entry(['amount' => '9', 'date' => '2025-12-31']); // 12 ayın dışında

        $trend = $this->overview()['trend'];

        $this->assertCount(12, $trend);
        $this->assertSame('2026-01', $trend[0]['month']->format('Y-m'));
        $this->assertSame(500, $trend[0]['expense']);
        $this->assertSame(0, $trend[5]['expense']);
        $this->assertSame(700, $trend[11]['income']);
    }

    public function test_story_names_the_user_and_the_top_category(): void
    {
        $this->entry(['type' => 'income', 'amount' => '1000']);
        $this->entry(['amount' => '250']);

        $this->actingAs($this->user)->get('/')->assertOk()
            ->assertSee('Ayşe, 1–14 Aralık geliri − gideri')
            ->assertSee('<strong class="font-semibold text-ink">Market</strong>', false)
            ->assertSee("Gelirinin %75'i şimdilik cebinde.");
    }

    public function test_privacy_mode_prints_no_amount_anywhere(): void
    {
        $this->entry(['type' => 'income', 'amount' => '4321.98']);
        $this->entry(['amount' => '1234.56']);

        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/')->assertOk()->getContent();

        foreach (['4.321,98', '1.234,56', '3.087,42', 'cebinde'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        $this->assertStringContainsString('₺•••', $html);
        $this->assertStringNotContainsString('data-chart', $html);
    }

    public function test_trend_chart_can_be_read_without_seeing_it(): void
    {
        $this->entry(['type' => 'income', 'amount' => '4321.98']);

        $this->actingAs($this->user)->get('/')->assertOk()
            ->assertSee('data-chart', false)
            ->assertSeeInOrder(['<ol class="sr-only">', 'Aralık 2026:', '₺4.321,98'], false);
    }

    public function test_user_text_is_escaped(): void
    {
        $evil = Category::factory()->create(['user_id' => $this->user->id, 'name' => '<img src=x onerror=alert(1)>']);
        $this->entry(['category_id' => $evil->id, 'description' => '<b>kalın</b>']);
        $this->user->update(['name' => '<script>x</script> Ali']);

        $html = $this->actingAs($this->user)->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('<b>kalın</b>', $html);
        $this->assertStringNotContainsString('<script>x</script>', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    public function test_query_count_does_not_grow_with_data(): void
    {
        $count = function (): int {
            $this->app['auth']->forgetGuards();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get('/')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        // Taban ölçümde de bir bütçe olsun: kategori ön yüklemesi bütçe varken bir kez çalışır.
        Budget::create(['user_id' => $this->user->id, 'category_id' => $this->market->id, 'amount' => '50', 'month' => '2026-12-01']);
        $this->entry();
        // İki kayıtlı ay: finansal sağlık taksitleri ancak o zaman bir kez okur.
        $this->entry(['date' => '2026-11-05']);
        $this->entry(['date' => '2026-10-05']);
        $few = $count();
        for ($i = 1; $i <= 10; $i++) {
            $category = Category::factory()->create(['user_id' => $this->user->id]);
            Budget::create(['user_id' => $this->user->id, 'category_id' => $category->id, 'amount' => '50', 'month' => '2026-12-01']);
            $this->entry(['category_id' => $category->id, 'date' => sprintf('2026-%02d-%02d', $i, $i)]);
        }

        $this->assertSame($few, $count());
    }

    public function test_turkish_percent_possessive_follows_the_spoken_number(): void
    {
        $cases = [0 => "%0'ı", 1 => "%1'i", 3 => "%3'ü", 6 => "%6'sı", 9 => "%9'u", 10 => "%10'u", 20 => "%20'si", 40 => "%40'ı", 60 => "%60'ı", 75 => "%75'i", 90 => "%90'ı", 100 => "%100'ü"];
        foreach ($cases as $n => $expected) {
            $this->assertSame($expected, PercentText::possessive($n, 'tr'), (string) $n);
        }
        $this->assertSame('75%', PercentText::possessive(75, 'en'));
    }
}
