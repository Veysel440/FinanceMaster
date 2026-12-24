<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Category;
use App\Models\FinancialInsight;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Cards\CardOverview;
use App\Services\Demo\DemoData;
use App\Services\Health\FinancialHealth;
use App\Services\Insights\FinancialInsights;
use App\Services\Insights\MonthOverview;
use App\Services\Insights\SpendingProfile;
use App\Services\Insights\TodaySummary;
use App\Services\Planning\CashflowForecast;
use App\Services\Planning\EmergencyFund;
use App\Services\Planning\SpendingPlan;
use App\Support\BusinessDate;
use App\Support\SharedReads;
use App\View\InsightText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Genel bakışın üst bölümü ve gruplu menü (ADR 0065). */
class DashboardTodayTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-07-10 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '30000']);
    }

    private function rule(string $name, string $type, string $amount, string $start): void
    {
        RecurringRule::create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => Category::factory()->create(['user_id' => $this->user->id])->id,
            'type' => $type, 'amount' => $amount, 'description' => $name, 'frequency' => 'monthly', 'interval' => 1, 'start_date' => $start]);
    }

    private function spend(string $amount, string $date): void
    {
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => Category::factory()->create(['user_id' => $this->user->id])->id, 'type' => 'expense', 'amount' => $amount, 'date' => $date]);
    }

    public function test_today_section_comes_first_in_order_and_matches_the_detail_pages(): void
    {
        $this->rule('Maaş', 'income', '50000', '2026-07-20');
        $this->rule('Ev kirası', 'expense', '12000', '2026-07-15');
        foreach (['2026-04-05', '2026-05-05', '2026-06-05'] as $d) {
            $this->spend('900', $d);
        }
        $today = BusinessDate::today();
        $s = app(TodaySummary::class)->for($this->user, app(SpendingProfile::class)->months($this->user->id, 'TRY', $today->startOfMonth()->subMonths(EmergencyFund::HISTORY_MONTHS), $today));
        // Aynı servisler, aynı sonuç: ortak özet hesabı değiştirmez.
        $this->assertEquals(app(SpendingPlan::class)->for($this->user->id, 'TRY', $today), $s['plan']);
        $this->assertEquals(app(EmergencyFund::class)->for($this->user->id, 'TRY', $today), $s['fund']);
        $this->assertEquals(app(FinancialHealth::class)->for($this->user->id, 'TRY', $today), $s['health']);
        $this->assertSame([10, 'Ev kirası', '2026-07-15'], [$s['plan']['days'], $s['next']['title'], $s['next']['date']]);

        $this->actingAs($this->user)->get('/')->assertOk()->assertSeeInOrder(['id="bugun-baslik"', __('dashboard.today.usable'), '₺27.300,00', __('dashboard.today.days'), '10', __('dashboard.today.daily'),
            __('dashboard.today.next'), '₺12.000,00', '15 Temmuz · Ev kirası', __('common.nav.financialHealth'), __('common.nav.emergencyFund'), __('dashboard.today.insight'), __('dashboard.summary.income'), 'id="butceler"'], false);
    }

    public function test_top_insight_is_read_not_computed(): void
    {
        $this->spend('100', '2026-07-01');
        $this->actingAs($this->user)->get('/')->assertSee(__('dashboard.today.insightStale'));
        $this->assertSame(0, FinancialInsight::count());
        $this->rule('Kira', 'expense', '90000', '2026-07-15');
        app(FinancialInsights::class)->refresh($this->user);
        $this->assertGreaterThan(0, FinancialInsight::count());
        $title = InsightText::for([app(FinancialInsights::class)->query($this->user)->first()], false);
        $title = reset($title)['title'];
        $this->get('/')->assertSee($title)->assertDontSee(__('dashboard.today.insightNone'));
        // Bir gün eski gösterilir; haftalar önceki uyarı gösterilmez.
        foreach ([1 => true, 2 => false] as $days => $shown) {
            $this->user->forceFill(['insights_refreshed_on' => BusinessDate::today()->subDays($days)->toDateString()])->save();
            $page = $this->actingAs($this->user->fresh())->get('/');
            $shown ? $page->assertSee($title) : $page->assertDontSee($title)->assertSee(__('dashboard.today.insightStale'));
        }
    }

    public function test_missing_information_is_explained_instead_of_zero_cards(): void
    {
        $this->actingAs($this->user)->get('/')->assertOk()->assertDontSee('id="bugun-baslik"', false)->assertSee(__('onboarding.banner.title'));
        $this->spend('100', '2026-07-01');
        $this->get('/')->assertSee(__('dashboard.today.needs_period'))->assertSee(__('dashboard.today.fundMissing'))->assertSee(__('dashboard.today.healthMissing'));
        // Kaydı olan hesabın para birimi değişmez (ADR 0071).
        Transaction::query()->toBase()->delete();
        $this->bank->forceFill(['currency' => 'USD'])->save();
        $this->spend('100', '2026-07-01');
        $this->get('/')->assertOk()->assertSee(__('dashboard.today.no_account'));
    }

    public function test_privacy_mode_hides_every_figure_of_the_section(): void
    {
        $this->rule('Maaş', 'income', '50000', '2026-07-20');
        $this->rule('Kira', 'expense', '12345', '2026-07-15');
        foreach (['2026-04-05', '2026-05-05', '2026-06-05'] as $d) {
            $this->spend('900', $d);
        }
        app(FinancialInsights::class)->refresh($this->user);
        $html = $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/12\.345|27\.300|₺\s?\d/', $html);
    }

    public function test_query_count_is_independent_of_the_number_of_transactions(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user->fresh())->get('/')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->rule('Maaş', 'income', '50000', '2026-07-20');
        $this->spend('100', '2026-06-01');
        $few = $count();
        for ($i = 1; $i <= 25; $i++) {
            $this->spend('10', '2026-06-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT));
        }
        $this->assertSame($few, $count());
    }

    /** Ortak okuma yalnızca sorguyu azaltır: demo verisinde her hesap tek başına ne veriyorsa onu verir. */
    public function test_shared_reads_change_no_figure_and_keep_the_page_under_the_query_limit(): void
    {
        app(DemoData::class)->populate($this->user, 5);
        $id = $this->user->id;
        $today = BusinessDate::today();
        $from = $today->startOfMonth()->subMonths(EmergencyFund::HISTORY_MONTHS);
        $reads = [
            'tahmin 90' => fn () => app(CashflowForecast::class)->forecast($id, 90),
            'plan' => fn () => app(SpendingPlan::class)->for($id, 'TRY', $today),
            'plan usd' => fn () => app(SpendingPlan::class)->for($id, 'USD', $today),
            'fon' => fn () => app(EmergencyFund::class)->for($id, 'TRY', $today),
            'sağlık' => fn () => app(FinancialHealth::class)->for($id, 'TRY', $today),
            'ay' => fn () => app(MonthOverview::class)->for($id, 'TRY'),
            'kartlar' => fn () => app(CardOverview::class)->forUser($id, $today),
            'tahmin 30' => fn () => app(CashflowForecast::class)->forecast($id, 30, onlyRules: true),
        ];
        $plain = array_map(fn (\Closure $read) => json_encode($read()), $reads);
        foreach ([$reads, array_reverse($reads)] as $order) {
            foreach (SharedReads::block(fn () => array_map(fn (\Closure $read) => json_encode($read()), $order)) as $name => $json) {
                $this->assertSame($plain[$name], $json, $name);
            }
        }
        $months = app(SpendingProfile::class)->months($id, 'TRY', $from, $today);
        $this->assertEquals(app(MonthOverview::class)->for($id, 'TRY')['trend'], app(MonthOverview::class)->for($id, 'TRY', $months)['trend']);

        app(FinancialInsights::class)->refresh($this->user);
        $this->actingAs($this->user->fresh());
        DB::enableQueryLog();
        $this->get('/')->assertOk();
        // Bölünmüş işlem ve birden çok para birimi olan demo hesabında; sayfa yavaşlarsa önce buraya bakılır.
        $this->assertLessThanOrEqual(40, count(DB::getQueryLog()));
    }

    public function test_shared_reads_never_cross_users_or_outlive_the_block(): void
    {
        $other = User::factory()->create();
        $theirs = Account::factory()->create(['user_id' => $other->id]);
        SharedReads::block(function () use ($other, $theirs) {
            $this->assertSame([$this->bank->id], Account::activeOf($this->user->id)->modelKeys());
            $this->assertSame([$theirs->id], Account::activeOf($other->id)->modelKeys());
            // İç blok biterken dıştakinin değerleri kalır.
            SharedReads::block(fn () => Account::activeOf($this->user->id));
            $this->assertTrue(SharedReads::active());
        });
        $this->assertFalse(SharedReads::active());
        $new = Account::factory()->create(['user_id' => $this->user->id]);
        $this->assertSame([$this->bank->id, $new->id], Account::activeOf($this->user->id)->modelKeys());
    }

    public function test_shared_balances_equal_fresh_ones_and_are_released(): void
    {
        $archived = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '70', 'archived_at' => now()]);
        $this->spend('100', '2026-07-01');
        Transaction::query()->toBase()->where('account_id', $this->bank->id)->update(['account_id' => $archived->id]);
        $this->spend('250', '2026-07-02');
        $read = function (): array {
            $accounts = Account::where('user_id', $this->user->id)->orderBy('id')->get();
            app(AccountService::class)->attachBalances($accounts);

            return $accounts->map(fn (Account $a) => $a->balance?->minor)->all();
        };
        $this->assertSame([2975000, -3000], $read());
        // Arşivli hesap ortak okumada yoktur; sıfır sayılmaz, ayrıca hesaplanır.
        $this->assertSame([2975000, -3000], SharedReads::block($read));
        $this->spend('50', '2026-07-03');
        $this->assertSame([2970000, -3000], $read());
        try {
            SharedReads::block(fn () => throw new \RuntimeException('dur'));
        } catch (\RuntimeException) {
        }
        $this->spend('50', '2026-07-04');
        $this->assertSame([2965000, -3000], $read());
    }

    public function test_menu_groups_link_to_real_pages_and_open_the_active_group(): void
    {
        $html = $this->actingAs($this->user)->get('/goals')->assertOk()->getContent();
        preg_match('~<nav aria-label="'.__('common.nav.mainMenu').'".*?</nav>~s', $html, $nav);
        preg_match_all('~<details[^>]*>.*?</details>~s', $nav[0], $groups);
        $this->assertCount(8, $groups[0]);
        $open = array_values(array_filter($groups[0], fn (string $g) => preg_match('~^<details[^>]*\sopen~', $g) === 1));
        $this->assertCount(2, $open);
        $this->assertStringContainsString(__('common.nav.section.general'), $open[0]);
        $this->assertStringContainsString('aria-current="page"', $open[1]);
        preg_match_all('~href="([^"#]+)(?:#([^"]+))?"~', $nav[0], $links, PREG_SET_ORDER);
        $this->assertGreaterThan(28, count($links));
        foreach ($links as $link) {
            $page = $this->get($link[1])->assertOk();
            if (isset($link[2])) {
                $page->assertSee('id="'.$link[2].'"', false);
            }
        }
        foreach (['tr', 'en'] as $locale) {
            foreach (__('common.nav', [], $locale) as $key => $text) {
                $this->assertNotSame('', $text, $key);
            }
        }
    }
}
