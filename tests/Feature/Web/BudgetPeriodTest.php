<?php

namespace Tests\Feature\Web;

use App\Actions\Budget\ChangeBudgetPeriod;
use App\Actions\Import\ImportTransactions;
use App\Actions\Rules\SaveTransactionRule;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Interface\BudgetRepositoryInterface;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\BudgetAlert;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Budget\BudgetCalendar;
use App\Services\Budget\PeriodTotals;
use App\Services\BudgetService;
use App\Services\Insights\MonthOverview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Maaş gününe göre bütçe dönemi (ADR 0039): toplamlar, uyarılar, ekran ve yetki. */
class BudgetPeriodTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $account;

    private Category $market;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
        $this->travelTo('2026-12-20 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->account = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
        $this->market = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Market']);
    }

    private function budget(string $amount = '1000', string $month = '2026-12'): Budget
    {
        return Budget::create(['user_id' => $this->user->id, 'category_id' => $this->market->id, 'amount' => $amount, 'month' => $month.'-01']);
    }

    private function tx(string $amount, string $date, string $type = 'expense', ?Category $category = null): Transaction
    {
        return Transaction::create([
            'user_id' => $this->user->id, 'account_id' => $this->account->id, 'category_id' => ($category ?? $this->market)->id,
            'type' => $type, 'amount' => $amount, 'date' => $date,
        ]);
    }

    private function rule(int $day, string $shift = 'none'): void
    {
        app(ChangeBudgetPeriod::class)->rule($this->user->id, $day, $shift);
        $this->user->refresh();
    }

    private function page(string $query = ''): TestResponse
    {
        return $this->actingAs($this->user)->get('/budgets'.$query)->assertOk();
    }

    public function test_spending_is_counted_from_payday_to_payday(): void
    {
        $december = $this->budget();
        $november = $this->budget('1000', '2026-11');
        $this->tx('10', '2026-12-14');
        $this->tx('20', '2026-12-15');
        $this->tx('40', '2027-01-14');
        $this->tx('80', '2027-01-15');
        $repository = app(BudgetRepositoryInterface::class);
        $spent = fn () => [
            $repository->getSpentMinor($this->user->id, $this->market->id, '2026-12-01', 'TRY'),
            $repository->getSpentMinorForBudgets($this->user->id, [$december, $november]),
        ];

        $this->assertSame([3000, [$december->id => 3000, $november->id => 0]], $spent());
        $this->rule(15);
        $this->assertSame([6000, [$december->id => 6000, $november->id => 1000]], $spent());
        // Bütçenin kendisi değişmez; ayar geri alınınca eski toplam döner.
        $this->rule(1);
        $this->assertSame([3000, [$december->id => 3000, $november->id => 0]], $spent());
    }

    /** Toplu toplam, her kuralda tek tek süzülen toplamla kuruşu kuruşuna aynıdır. */
    public function test_totals_match_a_naive_sum_for_every_rule(): void
    {
        mt_srand(5);
        for ($i = 0; $i < 120; $i++) {
            $this->tx((string) mt_rand(1, 500), now()->subDays(mt_rand(0, 150))->toDateString());
        }
        $budgets = collect(['2026-08', '2026-09', '2026-10', '2026-11', '2026-12'])->map(fn ($m) => $this->budget('1', $m));
        $all = Transaction::all();
        $service = app(BudgetService::class);

        foreach ([[1, 'before'], [10, 'after'], [15, 'before'], [25, 'none'], [31, 'before']] as [$day, $shift]) {
            $this->rule($day, $shift);
            $bulk = app(BudgetRepositoryInterface::class)->getSpentMinorForBudgets($this->user->id, $budgets);
            foreach ($budgets as $b) {
                $service->statusFor($b);
                $naive = $all->filter(fn ($t) => $t->date->toDateString() >= $b->period['start'] && $t->date->toDateString() <= $b->period['end'])
                    ->sum(fn ($t) => $t->amount->minor);
                $this->assertSame($naive, $bulk[$b->id], "{$day}/{$shift} {$b->month->format('Y-m')}");
            }
        }
    }

    public function test_alerts_follow_the_period(): void
    {
        $budget = $this->budget();
        $this->rule(15);
        $service = app(BudgetService::class);

        // 10 Aralık artık kasım dönemindedir; aralık bütçesi uyarmaz.
        $this->assertSame([], $service->recordCrossedThresholds($this->tx('2000', '2026-12-10')));
        $this->assertCount(1, $service->recordCrossedThresholds($this->tx('900', '2027-01-05')));
        $this->assertSame([80], $budget->alerts()->pluck('threshold')->all());
    }

    public function test_import_alerts_follow_the_period(): void
    {
        $budget = $this->budget();
        $this->rule(15);
        $row = fn (string $date, string $amount) => ['date' => $date, 'type' => 'expense', 'amount' => $amount, 'category_id' => $this->market->id];
        $import = app(ImportTransactions::class);

        $import->handle($this->user->id, $this->account->id, [$row('2026-12-14', '5000')]);
        $this->assertSame(0, $budget->alerts()->count());
        $import->handle($this->user->id, $this->account->id, [$row('2026-12-14', '10'), $row('2026-12-16', '1200')]);
        $this->assertSame([80, 100], $budget->alerts()->orderBy('threshold')->pluck('threshold')->all());
    }

    public function test_changing_the_rule_reopens_alerts_only_for_open_periods(): void
    {
        $old = $this->budget('1000', '2026-10');
        $now = $this->budget();
        foreach ([$old, $now] as $b) {
            BudgetAlert::create(['budget_id' => $b->id, 'threshold' => 80, 'status' => BudgetAlert::SKIPPED, 'spent_minor' => 1, 'limit_minor' => 1, 'currency' => 'TRY']);
        }

        $this->rule(15);

        $this->assertSame([1, 0], [$old->alerts()->count(), $now->alerts()->count()]);
    }

    public function test_page_shows_the_period_its_totals_and_days_left(): void
    {
        $this->budget();
        $this->tx('50000', '2026-12-15', 'income');
        $this->tx('310', '2026-12-20');
        $this->rule(15);

        $html = $this->page()->assertSee('Aralık 2026')->assertSee('15 Ara – 14 Oca')->assertSee('₺49.690,00')
            ->assertSee('Yeni döneme 26 gün')->assertSee('Önceki dönem')
            // 6 günde 310 TL → 31 günde 1.601,66.
            ->assertSee('Bu hızla dönem sonunda ₺1.601,66')->getContent();
        $this->assertStringContainsString('left: 19%', $html);
        $this->page('?ay=2026-11')->assertSee('15 Kas – 14 Ara')->assertDontSee('Yeni döneme');
        $this->page('?ay=2027-01')->assertSee('15 Oca – 14 Şub');
    }

    public function test_default_page_opens_the_period_of_today(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $this->rule(15);
        $this->page()->assertSee('Kasım 2026')->assertSee('15 Kas – 14 Ara');
        $this->rule(25);
        $this->page()->assertSee('Aralık 2026')->assertSee('25 Kas – 24 Ara');
    }

    public function test_calendar_user_sees_no_period_summary(): void
    {
        $this->page()->assertSee('1 Ara – 31 Ara')->assertDontSee('Dönem özeti')->assertDontSee('Dönemin ilk günü')->assertSee('Önceki ay');
    }

    public function test_rule_form_saves_and_is_audited(): void
    {
        $data = ['budget_start_day' => '15', 'budget_start_shift' => 'before'];
        $this->actingAs($this->user)->put('/budgets/donem', $data)
            ->assertRedirect('/budgets')->assertSessionHas('status', __('budgets.period.saved'));

        $fresh = $this->user->fresh();
        $this->assertSame([15, 'before'], [$fresh->budget_start_day, $fresh->budget_start_shift]);
        $log = AuditLog::latest('id')->firstOrFail();
        $this->assertSame(['budget.period', $this->user->id, 15], [$log->action, $log->user_id, $log->after['budget_start_day']]);

        $this->put('/budgets/donem', $data)->assertSessionHas('status', __('web.settings.unchanged'));
        $this->assertSame(1, AuditLog::where('action', 'budget.period')->count());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function badRules(): array
    {
        return [
            'gün 0' => [['budget_start_day' => '0', 'budget_start_shift' => 'none'], 'budget_start_day'],
            'gün 32' => [['budget_start_day' => '32', 'budget_start_shift' => 'none'], 'budget_start_day'],
            'gün metin' => [['budget_start_day' => '1 OR 1', 'budget_start_shift' => 'none'], 'budget_start_day'],
            'gün dizi' => [['budget_start_day' => ['1'], 'budget_start_shift' => 'none'], 'budget_start_day'],
            'kaydırma bilinmiyor' => [['budget_start_day' => '5', 'budget_start_shift' => 'x'], 'budget_start_shift'],
            'kaydırma dizi' => [['budget_start_day' => '5', 'budget_start_shift' => ['none']], 'budget_start_shift'],
            'eksik' => [[], 'budget_start_day'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('badRules')]
    public function test_bad_rule_is_refused(array $data, string $field): void
    {
        $this->actingAs($this->user)->from('/budgets')->put('/budgets/donem', $data)->assertRedirect('/budgets')->assertSessionHasErrors($field);
        $this->assertSame(1, $this->user->fresh()->budget_start_day);
        $this->page();
    }

    public function test_one_period_can_start_on_another_day(): void
    {
        $this->budget();
        $this->budget('1000', '2026-11');
        $this->tx('100', '2026-12-12');
        $this->rule(15);

        $this->actingAs($this->user)->put('/budgets/donem/2026-12', ['starts_on' => '2026-12-11'])
            ->assertRedirect('/budgets?ay=2026-12')->assertSessionHas('status');
        $this->page()->assertSee('11 Ara – 14 Oca')->assertSee('elle ayarlandı')->assertSee('Kurala dön (15 Ara)');
        $this->page('?ay=2026-11')->assertSee('15 Kas – 10 Ara')->assertSee('Dönem kapandı');
        $this->assertSame(10000, app(BudgetRepositoryInterface::class)->getSpentMinor($this->user->id, $this->market->id, '2026-12-01', 'TRY'));

        $this->put('/budgets/donem/2026-12', ['starts_on' => ''])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('budget_period_starts', 0);
        $this->page()->assertSee('15 Ara – 14 Oca')->assertDontSee('elle ayarlandı');
    }

    public function test_move_is_limited_and_needs_a_rule(): void
    {
        $this->actingAs($this->user)->put('/budgets/donem/2026-12', ['starts_on' => '2026-12-05'])->assertSessionHasErrors('starts_on');
        $this->rule(15);
        $this->actingAs($this->user);
        foreach (['2026-12-04', '2026-12-26', '2026-02-30', 'x', ['2026-12-12']] as $bad) {
            $this->put('/budgets/donem/2026-12', ['starts_on' => $bad])->assertSessionHasErrors('starts_on');
        }
        $this->put('/budgets/donem/2026-12', [])->assertSessionHasErrors('starts_on');
        $this->put('/budgets/donem/2026-13', ['starts_on' => '2026-12-12'])->assertMethodNotAllowed();
        $this->assertDatabaseCount('budget_period_starts', 0);
        foreach (['2026-12-05', '2026-12-25'] as $edge) {
            $this->put('/budgets/donem/2026-12', ['starts_on' => $edge])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('budget_period_starts', 1);
    }

    public function test_changing_the_rule_clears_moves_of_this_user_only(): void
    {
        $other = User::factory()->create(['budget_start_day' => 15]);
        $this->rule(15);
        foreach ([$this->user, $other] as $u) {
            app(ChangeBudgetPeriod::class)->move($u->id, '2026-12', '2026-12-11');
        }

        $this->rule(20);

        $this->assertSame([$other->id], DB::table('budget_period_starts')->pluck('user_id')->all());
    }

    public function test_another_users_rule_does_not_change_my_totals(): void
    {
        $other = User::factory()->create(['budget_start_day' => 15]);
        $mine = $this->budget();
        $this->tx('70', '2026-12-03');

        // Oturum başkasınınken (kuyruk, komut) de bütçe sahibinin kuralı geçerlidir.
        $this->actingAs($other);
        $this->assertSame([$mine->id => 7000], app(BudgetRepositoryInterface::class)->getSpentMinorForBudgets($this->user->id, [$mine]));
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->put('/budgets/donem', ['budget_start_day' => 5, 'budget_start_shift' => 'none'])->assertRedirect('/login');
        $this->put('/budgets/donem/2026-12', ['starts_on' => null])->assertRedirect('/login');
    }

    public function test_salary_day_is_suggested_from_income(): void
    {
        $salary = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Maaş']);
        $side = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'İade']);
        foreach (['2026-08-14', '2026-09-15', '2026-10-15', '2026-11-13', '2026-12-15'] as $date) {
            $this->tx('60000', $date, 'income', $salary);
        }
        foreach (['2026-09-03', '2026-10-08', '2026-12-01'] as $date) {
            $this->tx('40', $date, 'income', $side);
        }

        $this->page()->assertSee('5 gelir kaydına göre')->assertSee('Ayın 15. günü')->assertSee('Bunu kullan');
        $this->rule(15, 'before');
        $this->page()->assertDontSee('Bunu kullan');
    }

    public function test_no_suggestion_when_salary_is_on_the_first(): void
    {
        foreach (['2026-09-01', '2026-10-01', '2026-11-01', '2026-12-01'] as $date) {
            $this->tx('60000', $date, 'income');
        }
        $this->page()->assertDontSee('Bunu kullan');
    }

    public function test_dashboard_budgets_use_the_period(): void
    {
        $this->budget();
        $this->tx('100', '2026-12-10');
        $this->tx('250', '2026-12-16');
        $overview = fn () => app(MonthOverview::class)->for($this->user->id, 'TRY');

        $this->assertSame([null, 35000], [$overview()['budgetPeriod'], $overview()['budgets'][0]['spent']]);
        $this->rule(15);
        $this->assertSame([25000, 35000], [$overview()['budgets'][0]['spent'], $overview()['expense']]);
        $this->actingAs($this->user)->get('/')->assertOk()->assertSee('15 Ara – 14 Oca');
    }

    public function test_api_returns_the_period_and_accepts_the_rule(): void
    {
        $this->budget();
        $this->actingAs($this->user, 'sanctum');
        $this->getJson('/api/v1/budgets')->assertOk()->assertJsonPath('data.0.period', ['start' => '2026-12-01', 'end' => '2026-12-31']);

        $settings = ['currency' => 'TRY', 'locale' => 'tr'];
        $this->putJson('/api/v1/settings', $settings + ['budget_start_day' => 15])->assertOk();
        $this->getJson('/api/v1/budgets')->assertJsonPath('data.0.period', ['start' => '2026-12-15', 'end' => '2027-01-14']);
        $this->getJson('/api/v1/settings')->assertJsonPath('data.budget_start_day', 15)->assertJsonPath('data.budget_start_shift', 'none');
        $this->putJson('/api/v1/settings', $settings + ['budget_start_day' => 40])->assertUnprocessable();
    }

    public function test_privacy_mode_hides_period_totals(): void
    {
        $this->tx('54321', '2026-12-16', 'income');
        $this->rule(15);
        $this->actingAs($this->user)->withCookie('privacy', 'on')->get('/budgets')->assertOk()->assertSee('Dönem özeti')->assertDontSee('54.321');
    }

    public function test_query_count_does_not_grow(): void
    {
        $this->rule(15);
        $this->budget();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->page();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->page();
        $before = $count();
        foreach (range(1, 12) as $i) {
            $c = Category::factory()->create(['user_id' => $this->user->id]);
            Budget::create(['user_id' => $this->user->id, 'category_id' => $c->id, 'amount' => '10', 'month' => '2026-12-01']);
            $this->tx('5', '2026-12-16', 'expense', $c);
        }

        $this->assertSame($before, $count());
    }

    public function test_english_page(): void
    {
        $this->user->forceFill(['locale' => 'en'])->save();
        $this->rule(15);
        $this->page()->assertSee('Budget period')->assertSee('26 days until the next period');
    }

    /** Elle bozulmuş form gönderildikten sonra sayfa yeniden açılabilmeli. */
    public function test_page_opens_after_a_broken_move_request(): void
    {
        $this->rule(15);
        foreach (['x', ['2026-12-12'], '<script>alert(1)</script>'] as $bad) {
            $this->actingAs($this->user)->from('/budgets')->put('/budgets/donem/2026-12', ['starts_on' => $bad])->assertRedirect('/budgets');
            $this->page()->assertDontSee('<script>alert(1)</script>', false)->assertSee('15 Ara – 14 Oca');
        }
    }

    /** İstekteki yabancı alanlar yok sayılır; başka kullanıcı etkilenmez. */
    public function test_request_cannot_name_another_user(): void
    {
        $other = User::factory()->create();
        $this->actingAs($this->user)->put('/budgets/donem', [
            'budget_start_day' => '15', 'budget_start_shift' => 'none', 'user_id' => $other->id, 'id' => $other->id, 'is_demo' => 1,
        ])->assertSessionHasNoErrors();
        $this->put('/budgets/donem/2026-12', ['starts_on' => '2026-12-11', 'user_id' => $other->id])->assertSessionHasNoErrors();

        $this->assertSame([1, false], [$other->fresh()->budget_start_day, (bool) $this->user->fresh()->is_demo]);
        $this->assertSame([$this->user->id], DB::table('budget_period_starts')->pluck('user_id')->all());
    }

    /** Kural yalnızca kendi ekranından değişir: toplu atama ve Ayarlar formu ona dokunamaz. */
    public function test_rule_is_not_mass_assignable(): void
    {
        $this->user->update(['budget_start_day' => 9]);
        $this->assertSame(1, $this->user->fresh()->budget_start_day);

        $this->actingAs($this->user)->put('/settings', [
            'currency' => 'TRY', 'locale' => 'tr', 'payment_reminder_days' => 0,
            'spending_alerts' => '1', 'recurring_suggestions' => '1', 'inflation_notifications' => '1', 'budget_start_day' => 9, 'budget_start_shift' => 'after',
        ])->assertSessionHasNoErrors();
        $fresh = $this->user->fresh();
        $this->assertSame([1, 'none'], [$fresh->budget_start_day, $fresh->budget_start_shift]);
    }

    public function test_changes_are_rate_limited(): void
    {
        $this->actingAs($this->user);
        for ($i = 0; $i < 20; $i++) {
            $this->put('/budgets/donem', ['budget_start_day' => '15', 'budget_start_shift' => 'none'])->assertRedirect();
        }
        $this->put('/budgets/donem', ['budget_start_day' => '1', 'budget_start_shift' => 'none'])->assertTooManyRequests();
        for ($i = 0; $i < 20; $i++) {
            $this->put('/budgets/donem/2026-12', ['starts_on' => '2026-12-11'])->assertRedirect();
        }
        $this->put('/budgets/donem/2026-12', ['starts_on' => ''])->assertTooManyRequests();
        $this->assertSame(15, $this->user->fresh()->budget_start_day);
    }

    /** Oturumdaki kullanıcı başka sekmeden önce okunduysa da kilitli satırın kuralı geçerlidir. */
    public function test_move_uses_the_stored_rule_not_the_session_copy(): void
    {
        $this->actingAs($this->user);
        DB::table('users')->where('id', $this->user->id)->update(['budget_start_day' => 15]);
        $this->assertSame(1, $this->user->budget_start_day);

        // Eski kopyanın kuralı (takvim ayı) 1 Aralık'ı "değişiklik yok" sayardı.
        app(ChangeBudgetPeriod::class)->move($this->user->id, '2026-12', '2026-12-11');

        $this->assertSame('2026-12-11', substr((string) DB::table('budget_period_starts')->value('starts_on'), 0, 10));
        $this->assertSame(['2026-12' => '2026-12-15'], AuditLog::where('action', 'budget.period')->firstOrFail()->before);
    }

    public function test_same_request_sees_the_new_rule(): void
    {
        $this->actingAs($this->user->fresh());
        app(ChangeBudgetPeriod::class)->rule($this->user->id, 15, 'none');
        $this->assertSame('2026-12-15', app(BudgetCalendar::class)->for($this->user->id)->startOf('2026-12'));
    }

    /** Yeni kuralla yeniden açılan önceki ay da baştan haber verebilir. */
    public function test_rule_that_reopens_last_month_clears_its_alerts(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $november = $this->budget('1000', '2026-11');
        BudgetAlert::create(['budget_id' => $november->id, 'threshold' => 80, 'status' => BudgetAlert::SKIPPED, 'spent_minor' => 1, 'limit_minor' => 1, 'currency' => 'TRY']);

        $this->rule(15);   // 10 Aralık artık 15 Kas – 14 Ara dönemindedir.

        $this->assertSame(0, $november->alerts()->count());
    }

    /** Kaydırma yalnızca iki komşu dönemin toplamını değiştirir; öbür uyarılar kalır. */
    public function test_moving_a_start_reopens_alerts_of_the_two_touched_periods_only(): void
    {
        $this->rule(15);
        $alerts = [];
        foreach (['2026-10', '2026-11', '2026-12', '2027-01'] as $month) {
            $b = $this->budget('1000', $month);
            BudgetAlert::create(['budget_id' => $b->id, 'threshold' => 80, 'status' => BudgetAlert::SKIPPED, 'spent_minor' => 1, 'limit_minor' => 1, 'currency' => 'TRY']);
            $alerts[$month] = $b;
        }
        $left = fn () => array_map(fn (Budget $b) => $b->alerts()->count(), array_values($alerts));

        // Aynı güne "taşımak" hiçbir şeyi değiştirmez, geçmişe de yazılmaz.
        $logs = AuditLog::where('action', 'budget.period')->count();
        app(ChangeBudgetPeriod::class)->move($this->user->id, '2026-12', '2026-12-15');
        $this->assertSame([1, 1, 1, 1], $left());
        $this->assertSame($logs, AuditLog::where('action', 'budget.period')->count());

        app(ChangeBudgetPeriod::class)->move($this->user->id, '2026-12', '2026-12-11');
        $this->assertSame([1, 0, 0, 1], $left());
        $log = AuditLog::where('action', 'budget.period')->latest('id')->firstOrFail();
        $this->assertSame([$this->user->id, ['2026-12' => '2026-12-15'], ['2026-12' => '2026-12-11']], [$log->user_id, $log->before, $log->after]);
    }

    public function test_rule_and_move_leave_other_users_alerts_and_moves_alone(): void
    {
        $other = User::factory()->create(['budget_start_day' => 15]);
        $category = Category::factory()->create(['user_id' => $other->id]);
        $budget = Budget::create(['user_id' => $other->id, 'category_id' => $category->id, 'amount' => '10', 'month' => '2026-12-01']);
        BudgetAlert::create(['budget_id' => $budget->id, 'threshold' => 80, 'status' => BudgetAlert::SKIPPED, 'spent_minor' => 1, 'limit_minor' => 1, 'currency' => 'TRY']);
        $change = app(ChangeBudgetPeriod::class);
        $change->move($other->id, '2026-11', '2026-11-11');
        $this->assertSame(1, $budget->alerts()->count());

        $this->rule(15);
        $change->move($this->user->id, '2026-11', '2026-11-12');
        $change->move($this->user->id, '2026-12', '2026-12-12');
        // Kurala dönmek yalnızca o ayın kaydırmasını siler.
        $change->move($this->user->id, '2026-12', null);

        $this->assertSame(1, $budget->alerts()->count());
        $this->assertSame(['2026-11-11', '2026-11-12'], DB::table('budget_period_starts')->orderBy('starts_on')->pluck('starts_on')
            ->map(fn ($d) => substr((string) $d, 0, 10))->all());
    }

    /** Dönem özeti: yalnızca bu kullanıcı, ana para birimi ve dönemin günleri (iki uç dahil). */
    public function test_period_totals_count_the_right_rows(): void
    {
        $this->rule(15);
        foreach (['2026-12-14' => '1', '2026-12-15' => '20', '2027-01-14' => '300', '2027-01-15' => '4000'] as $date => $amount) {
            $this->tx($amount, $date, 'income');
        }
        $this->tx('50', '2026-12-20');
        $usd = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        Transaction::create(['user_id' => $this->user->id, 'account_id' => $usd->id, 'category_id' => $this->market->id, 'type' => 'income', 'currency' => 'USD', 'amount' => '70000', 'date' => '2026-12-20']);
        $other = User::factory()->create();
        $account = Account::factory()->create(['user_id' => $other->id, 'currency' => 'TRY']);
        Transaction::create(['user_id' => $other->id, 'account_id' => $account->id, 'category_id' => $this->market->id, 'type' => 'income', 'amount' => '800000', 'date' => '2026-12-20']);

        $totals = app(PeriodTotals::class)->for($this->user->id, 'TRY', app(BudgetCalendar::class)->for($this->user->id)->of('2026-12'));
        $this->assertSame(['income' => 32000, 'expense' => 5000, 'net' => 27000], $totals);
    }

    /** Farklı birimde iki bütçe: her biri yalnızca kendi birimini sayar, başka birim karışmaz. */
    public function test_bulk_totals_keep_currencies_apart(): void
    {
        $this->rule(15);
        $try = $this->budget();
        $usd = new Budget(['user_id' => $this->user->id, 'category_id' => Category::factory()->create(['user_id' => $this->user->id])->id, 'month' => '2026-12-01']);
        $usd->amount = Money::ofMinor(10000, Currency::USD);
        $usd->save();
        foreach (['TRY' => '10', 'USD' => '20', 'EUR' => '40'] as $currency => $amount) {
            $account = Account::factory()->create(['user_id' => $this->user->id, 'currency' => $currency]);
            foreach ([$try->category_id, $usd->category_id] as $category) {
                Transaction::create(['user_id' => $this->user->id, 'account_id' => $account->id, 'category_id' => $category, 'type' => 'expense', 'currency' => $currency, 'amount' => $amount, 'date' => '2026-12-16']);
            }
        }

        $this->assertSame([$try->id => 1000, $usd->id => 2000], app(BudgetRepositoryInterface::class)->getSpentMinorForBudgets($this->user->id, [$try, $usd]));
    }

    /** Toplu yazımda dönem kuralı bütçe başına yeniden okunmaz. */
    public function test_alert_check_reads_the_rule_once(): void
    {
        $this->rule(15);
        $spending = [];
        foreach (range(1, 6) as $i) {
            $c = Category::factory()->create(['user_id' => $this->user->id]);
            Budget::create(['user_id' => $this->user->id, 'category_id' => $c->id, 'amount' => '10', 'month' => '2026-12-01']);
            $spending[] = [$c->id, '2026-12-16'];
        }
        DB::enableQueryLog();
        app(BudgetService::class)->recordCrossedThresholdsFor($this->user->id, Currency::TRY, $spending);
        $log = DB::getQueryLog();
        $reads = array_filter($log, fn (array $q) => str_contains($q['query'], 'budget_period_starts'));
        DB::disableQueryLog();

        $this->assertCount(1, $reads);
        // Kilitler kimlik sırasıyla alınır; eşzamanlı iki toplu yazım birbirini kilitlemez.
        $this->assertNotEmpty(array_filter($log, fn (array $q) => str_contains($q['query'], 'from `budgets`') && str_ends_with($q['query'], 'order by `id` asc')));
    }

    public function test_settings_api_changes_rule_and_settings_together(): void
    {
        $this->rule(15);
        $this->actingAs($this->user, 'sanctum');
        $settings = ['currency' => 'USD', 'locale' => 'en'];
        // Yalnızca biri gönderilince öbürü korunur.
        $this->putJson('/api/v1/settings', $settings + ['budget_start_shift' => 'before'])->assertOk();
        $fresh = $this->user->fresh();
        $this->assertSame([15, 'before', 'USD', 'en'], [$fresh->budget_start_day, $fresh->budget_start_shift, $fresh->currency, $fresh->locale]);

        foreach ([['budget_start_day' => null], ['budget_start_day' => 0], ['budget_start_shift' => 'x'], ['budget_start_shift' => null], ['budget_start_day' => [1]]] as $bad) {
            $this->putJson('/api/v1/settings', ['currency' => 'TRY', 'locale' => 'tr'] + $bad)->assertUnprocessable();
        }
        $this->assertSame('USD', $this->user->fresh()->currency);
        $this->app['auth']->forgetGuards();
        $this->putJson('/api/v1/settings', $settings)->assertUnauthorized();
    }

    public function test_the_furthest_page_can_also_be_moved(): void
    {
        $this->rule(15);
        $this->page('?ay=2100-12');
        $this->put('/budgets/donem/2100-12', ['starts_on' => '2100-12-12'])->assertSessionHasNoErrors();
        $this->page('?ay=2100-12')->assertSee('12 Ara – 14 Oca');
    }

    /** @return list<string> Çalışan sorgular. */
    private function queries(callable $work): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    }

    /** Takvim ayı kullanan (varsayılan) bu modül için hiç sorgu ödemez. */
    public function test_calendar_rule_costs_no_query_for_the_signed_in_user(): void
    {
        $calendar = app(BudgetCalendar::class);
        $this->actingAs($this->user->fresh());
        $this->assertSame([], $this->queries(fn () => $calendar->for($this->user->id)));

        $this->rule(15);
        $this->actingAs($this->user->fresh());
        $this->assertCount(1, $this->queries(fn () => $calendar->for($this->user->id)));

        // Kural sütunu seçilmeden yüklenmiş kullanıcıda varsayılana düşülmez, veritabanına bakılır.
        $this->actingAs(User::query()->select('id')->findOrFail($this->user->id));
        $this->assertSame(15, $calendar->for($this->user->id)->day);
    }

    /** İki sekmeden gelen değişiklik sıraya girer: önce kullanıcı satırı kilitlenir. */
    public function test_changes_lock_the_user_row_first(): void
    {
        $change = app(ChangeBudgetPeriod::class);
        foreach ([fn () => $change->rule($this->user->id, 15, 'none'), fn () => $change->move($this->user->id, '2026-12', '2026-12-11')] as $work) {
            $first = $this->queries($work)[0];
            $this->assertStringContainsString('from `users`', $first);
            $this->assertStringEndsWith('for update', $first);
        }
    }

    /** Kaydırmasız kural da, takvim ayının tatil kaydırmalısı da önerilir. */
    public function test_rules_that_differ_from_the_calendar_in_one_part_are_suggested(): void
    {
        $fixed = Category::factory()->create(['user_id' => $this->user->id]);
        foreach (['2026-09-10', '2026-10-10', '2026-11-10', '2026-12-10'] as $date) {
            $this->tx('60000', $date, 'income', $fixed);
        }
        $this->page()->assertSee('Ayın 10. günü')->assertSee('Bunu kullan');

        // Ayın 1'i, hafta sonu önceki iş günü: 1 Kasım 2026 pazar → 30 Ekim.
        $first = Category::factory()->create(['user_id' => $this->user->id]);
        foreach (['2026-09-01', '2026-10-01', '2026-10-30', '2026-12-01'] as $date) {
            $this->tx('90000', $date, 'income', $first);
        }
        $this->page()->assertSee('value="before"', false)->assertSee('Bunu kullan');
    }

    /**
     * Tek bütçe ve toplu toplam aynı sonucu verir: gelir, başka birim, başka
     * kategori ve başka dönem sayılmaz; bölünen paylar yalnızca kendi
     * kategorisine, kendi birimine ve gidere işler.
     */
    public function test_single_and_bulk_totals_agree_on_mixed_records(): void
    {
        mt_srand(11);
        $this->rule(15, 'before');
        $categories = [$this->market, ...Category::factory()->count(2)->create(['user_id' => $this->user->id])];
        $accounts = [$this->account, Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD'])];
        $periods = app(BudgetCalendar::class)->for($this->user->id);
        $naive = [];
        for ($i = 0; $i < 150; $i++) {
            $account = $accounts[$i % 4 === 0 ? 1 : 0];
            $main = $categories[mt_rand(0, 2)];
            $type = $i % 5 === 0 ? 'income' : 'expense';
            $date = now()->subDays(mt_rand(0, 80))->toDateString();
            $total = mt_rand(300, 90000);
            $t = Transaction::create(['user_id' => $this->user->id, 'account_id' => $account->id, 'category_id' => $main->id, 'type' => $type, 'amount' => bcdiv((string) $total, '100', 2), 'date' => $date]);
            $share = 0;
            $to = $categories[mt_rand(0, 2)];
            if ($i % 3 === 0 && $to->id !== $main->id) {
                $share = mt_rand(1, intdiv($total, 2));
                DB::table('transaction_splits')->insert(['user_id' => $this->user->id, 'transaction_id' => $t->id, 'category_id' => $to->id, 'amount_minor' => $share]);
            }
            if ($type === 'expense') {
                foreach ([[$main->id, $total - $share], [$to->id, $share]] as [$id, $minor]) {
                    $key = "{$id}|{$account->currency}|{$periods->monthOf($date)}";
                    $naive[$key] = ($naive[$key] ?? 0) + $minor;
                }
            }
        }

        $repository = app(BudgetRepositoryInterface::class);
        foreach ([Currency::TRY, Currency::USD] as $currency) {
            $budgets = [];
            Budget::query()->delete();
            foreach ($categories as $c) {
                foreach (['2026-10', '2026-11', '2026-12'] as $month) {
                    $b = new Budget(['user_id' => $this->user->id, 'category_id' => $c->id, 'month' => $month.'-01']);
                    $b->amount = Money::ofMinor(100, $currency);
                    $b->save();
                    $budgets[] = $b;
                }
            }
            $bulk = $repository->getSpentMinorForBudgets($this->user->id, $budgets);
            foreach ($budgets as $b) {
                $expected = $naive["{$b->category_id}|{$currency->value}|{$b->month->format('Y-m')}"] ?? 0;
                $this->assertGreaterThan(0, $expected);
                $this->assertSame($expected, $bulk[$b->id]);
                $this->assertSame($expected, $repository->getSpentMinor($this->user->id, $b->category_id, $b->month, $currency->value));
            }
        }
    }

    /** Genel Bakış yalnızca kendi bütçelerini gösterir; takvim ayında da, dönemde de. */
    public function test_dashboard_never_shows_another_users_budget(): void
    {
        $other = User::factory()->create(['currency' => 'TRY']);
        Budget::create(['user_id' => $other->id, 'category_id' => $this->market->id, 'amount' => '777', 'month' => '2026-12-01']);
        $this->budget();
        foreach ([1, 15] as $day) {
            $this->rule($day);
            $this->assertSame([100000], array_column(app(MonthOverview::class)->for($this->user->id, 'TRY')['budgets'], 'limit'));
        }
    }

    /** İşlem kuralı kategori değiştirince de uyarı, giderin düştüğü dönemin bütçesine yazılır. */
    public function test_transaction_rule_alerts_follow_the_period(): void
    {
        $this->rule(15);
        $december = $this->budget();
        $november = $this->budget('1000', '2026-11');
        $from = Category::factory()->create(['user_id' => $this->user->id]);
        foreach (['2026-12-10' => '900', '2026-12-16' => '500'] as $date => $amount) {
            $this->tx($amount, $date, 'expense', $from)->forceFill(['description' => 'MIGROS'])->save();
        }
        $save = app(SaveTransactionRule::class);
        $rule = $save->create($this->user->id, ['name' => 'Migros', 'match_type' => 'contains', 'pattern' => 'migros', 'category_id' => $this->market->id]);

        $save->apply($rule, false);

        // 10 Aralık kasım dönemindedir: 900/1000. Aralıkta yalnızca 500 vardır.
        $this->assertSame([1, 0], [$november->alerts()->count(), $december->alerts()->count()]);
    }
}
