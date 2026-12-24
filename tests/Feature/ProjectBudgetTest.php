<?php

namespace Tests\Feature;

use App\Actions\Recurring\SaveRecurringRule;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Project;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Projects\ProjectBudgets;
use App\Services\Projects\Projects;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Proje bütçesi: kalan, günlük pay, yaklaşan ödemeler ve bir kezlik uyarı (ADR 0068). */
class ProjectBudgetTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $food;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->now('2026-12-23');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'TRY']);
        $this->food = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Yemek']);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function now(string $day): void
    {
        $this->travelTo($day.' 10:00:00');
        CarbonImmutable::setTestNow($day.' 10:00:00');
    }

    /** @param  array<string, mixed>  $data */
    private function trip(array $data = []): Project
    {
        return Project::create(['user_id' => $this->user->id, 'name' => 'Tatil', 'kind' => Project::LIMITED, 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-28',
            'budget_minor' => 4000000, 'budget_currency' => 'TRY', ...$data]);
    }

    /** @param  array<string, mixed>  $data */
    private function car(array $data = []): Project
    {
        return $this->trip(['name' => 'Araba', 'kind' => Project::ONGOING, 'starts_on' => null, 'ends_on' => null, 'budget_minor' => 500000, ...$data]);
    }

    /** @param  array<string, mixed>  $data */
    private function spend(Project $project, string $amount, string $date = '2026-12-22', array $data = []): Transaction
    {
        return Transaction::create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $this->food->id, 'project_id' => $project->id,
            'type' => 'expense', 'amount' => $amount, 'date' => $date, ...$data]);
    }

    /** @param  array<string, mixed>  $data */
    private function recurring(Project $project, string $start, string $amount, array $data = []): void
    {
        app(SaveRecurringRule::class)->create($this->user->id, ['account_id' => $this->bank->id, 'category_id' => $this->food->id, 'project_id' => $project->id,
            'type' => 'expense', 'amount' => $amount, 'description' => 'Ödeme', 'frequency' => 'weekly', 'interval' => 1, 'start_date' => $start, ...$data]);
    }

    /** @return array<string, mixed>|null */
    private function budget(Project $project): ?array
    {
        return app(ProjectBudgets::class)->of($this->user->id, collect([$project->refresh()]), BusinessDate::today())[$project->id] ?? null;
    }

    private function scan(int $expected): void
    {
        $this->artisan('finance:check-project-budgets')->expectsOutput("{$expected} proje bütçesi uyarısı yazıldı.")->assertSuccessful();
    }

    // --- Hesap ---

    public function test_fixed_term_project_shares_what_is_left_over_the_remaining_days(): void
    {
        $trip = $this->trip();
        $this->spend($trip, '23000', '2026-12-01');
        $this->spend($trip, '1000', data: ['type' => 'income']);

        $this->assertSame(['currency' => 'TRY', 'monthly' => false, 'budget' => 4000000, 'spent' => 2200000, 'remaining' => 1800000, 'percent' => 55, 'upcoming' => 0, 'days' => 6, 'daily' => 300000], $this->budget($trip));
    }

    public function test_days_left_at_the_edges(): void
    {
        $days = fn (?string $starts, ?string $ends, string $kind = Project::LIMITED) => $this->budget($this->trip(['kind' => $kind, 'starts_on' => $starts, 'ends_on' => $ends]))['days'] ?? null;

        $this->assertSame(1, $days('2026-12-20', '2026-12-23'));
        $this->assertSame(3, $days('2027-01-05', '2027-01-07'), 'Başlamamış proje bütün günlerini sayar');
        $this->assertNull($days('2026-12-20', '2026-12-22'));
        $this->assertNull($days('2026-12-20', null));
        $this->assertSame(9, $days(null, null, Project::ONGOING));
        $this->assertSame(3, $days(null, '2026-12-25', Project::ONGOING));
        $this->assertNull($days('2027-01-05', null, Project::ONGOING), 'Bu ay başlamayan süren projenin günlük payı yoktur');
    }

    public function test_ongoing_project_counts_only_this_month(): void
    {
        $car = $this->car();
        $this->spend($car, '9000', '2026-11-30');
        $this->spend($car, '1400', '2026-12-01');
        $this->spend($car, '100', '2026-12-31');
        $this->spend($car, '700', '2027-01-01');

        $this->assertSame([true, 150000, 30, 9, 38888], array_values(array_intersect_key($this->budget($car), array_flip(['monthly', 'spent', 'percent', 'days', 'daily']))));
        $this->now('2027-01-01');
        $this->assertSame(70000, $this->budget($car)['spent']);
    }

    public function test_overspending_leaves_no_daily_share_and_refunds_never_go_below_zero_percent(): void
    {
        $trip = $this->trip();
        $this->spend($trip, '40000.01');
        $this->assertSame([-1, 100, 0], [$this->budget($trip)['remaining'], $this->budget($trip)['percent'], $this->budget($trip)['daily']]);

        $refunded = $this->trip();
        $this->spend($refunded, '500', data: ['type' => 'income']);
        $this->assertSame([-50000, 0], [$this->budget($refunded)['spent'], $this->budget($refunded)['percent']]);
    }

    public function test_other_currencies_are_left_out(): void
    {
        $trip = $this->trip();
        $dollar = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $this->spend($trip, '100');
        $this->spend($trip, '999', data: ['account_id' => $dollar->id]);

        $this->assertSame(10000, $this->budget($trip)['spent']);
        $this->get("/projects/{$trip->id}")->assertOk()->assertSee('Yalnızca TRY işlemler sayıldı');
    }

    public function test_upcoming_recurring_payments_are_set_aside(): void
    {
        $trip = $this->trip();
        $this->recurring($trip, '2026-12-26', '1000');
        $this->recurring($trip, '2026-12-22', '300', ['amount_varies' => true, 'frequency' => 'monthly']);
        $this->recurring($trip, '2026-12-27', '5000', ['type' => 'income']);
        $this->recurring($trip, '2026-12-29', '7000');
        $this->recurring($this->car(), '2026-12-27', '9000');

        // Bekleyen 300'lük fatura ve ayın 26'sı; gelir, bitişten sonrası ve başka proje girmez.
        $this->assertSame([130000, 0, 645000], [$this->budget($trip)['upcoming'], $this->budget($trip)['spent'], $this->budget($trip)['daily']]);
    }

    /** Takvimin 400 tekrar sınırı bütçeye taşınırsa eksik toplam günlük payı yüksek gösterir. */
    public function test_long_projects_set_aside_every_payment(): void
    {
        $house = $this->trip(['ends_on' => '2036-12-23', 'budget_minor' => 100000000]);
        $this->recurring($house, '2026-12-24', '100');

        $this->assertSame(522 * 10000, $this->budget($house)['upcoming']);
    }

    public function test_each_project_in_the_list_gets_only_its_own_payments_until_its_own_end(): void
    {
        [$trip, $car, $long] = [$this->trip(), $this->car(), $this->trip(['ends_on' => '2027-01-09'])];
        foreach ([$trip, $car, $long] as $i => $project) {
            $this->recurring($project, '2026-12-26', (string) (100 * ($i + 1)));
        }
        $all = app(ProjectBudgets::class)->of($this->user->id, Project::listOf($this->user->id), BusinessDate::today());

        $this->assertSame([10000, 20000, 90000], array_map(fn (Project $p) => $all[$p->id]['upcoming'], [$trip, $car, $long]));
    }

    public function test_projects_without_a_current_budget_have_no_status(): void
    {
        $this->assertNull($this->budget($this->trip(['budget_minor' => null, 'budget_currency' => null])));
        $this->assertNull($this->budget($this->car(['ends_on' => '2026-12-01'])));
        $this->assertNotNull($this->budget($this->trip(['ends_on' => '2026-12-21'])), 'Bitmiş süreli projenin sonucu görünür');
    }

    // --- Sayfa ve API ---

    public function test_form_saves_a_local_amount_and_pages_show_it(): void
    {
        $form = ['name' => 'Tatil', 'kind' => 'limited', 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-28', 'budget' => '40.000,50', 'budget_currency' => 'TRY'];
        $this->post('/projects', [...$form, '_once' => str_repeat('a', 40)])->assertSessionHasNoErrors();
        $trip = Project::sole();
        $this->assertSame([4000050, 'TRY'], [$trip->budget_minor, $trip->budget_currency]);
        $this->spend($trip, '22000.50');

        $this->get("/projects/{$trip->id}")->assertOk()->assertSee('6 gün var. Günde en çok ₺3.000,00 harcarsanız')->assertSee('₺18.000,00 kaldı');
        $this->get('/projects')->assertOk()->assertSee('₺18.000,00 kaldı');
        $this->get("/projects?duzenle={$trip->id}")->assertOk()->assertSee('value="40000,50"', false);
        $stranger = Project::create(['user_id' => User::factory()->create()->id, 'name' => 'Yabancı', 'kind' => Project::LIMITED]);
        $this->assertSame([$trip->id], array_keys(Projects::totals($this->user->id)));
        $this->assertSame([], Projects::totals($stranger->user_id));
        $this->assertStringNotContainsString('18.000', (string) $this->withCookie('privacy', 'on')->get("/projects/{$trip->id}")->assertOk()->getContent());

        $this->put("/projects/{$trip->id}", [...$form, 'budget' => ''])->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$trip->refresh()->budget_minor, $trip->budget_currency]);
        $this->put("/projects/{$trip->id}", [...$form, 'budget' => '0'])->assertSessionHasErrors('budget');
        $this->put("/projects/{$trip->id}", [...$form, 'budget_currency' => 'XXX'])->assertSessionHasErrors('budget_currency');
    }

    public function test_api_reads_and_writes_the_budget(): void
    {
        $id = $this->postJson('/api/v1/projects', ['name' => 'Tatil', 'kind' => 'limited', 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-28', 'budget' => '900.00'])
            ->assertCreated()->assertJsonPath('data.budget', ['amount' => '900.00', 'currency' => 'TRY'])->json('data.id');
        $this->spend(Project::findOrFail($id), '300');

        $this->getJson("/api/v1/projects/{$id}")->assertOk()->assertJsonPath('data.budget_status', ['period' => 'project', 'spent' => '300.00', 'remaining' => '600.00', 'percent' => 33, 'upcoming' => '0.00', 'days_left' => 6, 'daily_allowance' => '100.00']);
        $this->putJson("/api/v1/projects/{$id}", ['name' => 'Yeni'])->assertOk()->assertJsonPath('data.budget.amount', '900.00');
        $this->putJson("/api/v1/projects/{$id}", ['budget' => '10.005'])->assertUnprocessable();
        $this->putJson("/api/v1/projects/{$id}", ['budget' => null])->assertOk()->assertJsonPath('data.budget', null)->assertJsonPath('data.budget_status', null);
        $this->getJson('/api/v1/projects')->assertOk()->assertJsonPath('data.0.budget_status', null);
    }

    // --- Uyarı ---

    public function test_each_threshold_warns_once(): void
    {
        $trip = $this->trip();
        $this->spend($trip, '31999.99');
        $this->scan(0);
        $this->spend($trip, '0.01');
        $this->scan(1);
        $this->scan(0);
        $this->spend($trip, '8000');
        $this->scan(0);
        $this->spend($trip, '1000');
        $this->scan(1);
        $this->scan(0);

        $texts = $this->user->notifications()->get()->pluck('data')->sortBy('title')->values();
        $this->assertSame('“Tatil” projesinin bütçesi 1.000,00 TRY aşıldı: 40.000,00 TRY bütçeye karşı 41.000,00 TRY harcandı.', $texts[0]['body']);
        $this->assertSame('“Tatil” projesinin bütçesi %80 doldu. Kalan: 8.000,00 TRY.', $texts[1]['body']);
        $this->assertSame("/projects/{$trip->id}", $texts[0]['url']);
    }

    public function test_a_jump_over_both_thresholds_warns_once_and_a_new_budget_starts_over(): void
    {
        $trip = $this->trip();
        $this->spend($trip, '50000');
        $this->scan(1);
        $this->scan(0);

        $data = ['name' => 'Tatil', 'kind' => 'limited', 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-28', 'budget_minor' => 4000000, 'budget_currency' => 'TRY'];
        app(Projects::class)->update($trip, [...$data, 'name' => 'Yeni ad']);
        $this->scan(0);
        app(Projects::class)->update($trip, [...$data, 'budget_minor' => 6000000]);
        $this->scan(1);
        $this->assertStringContainsString('%83 doldu', $this->user->notifications()->get()->pluck('data.body')->implode(' '));
        // Uyarı sayacı kullanıcının değişikliği değildir; denetim kaydına girmez.
        $this->assertStringNotContainsString('budget_alert', AuditLog::where('subject_type', 'project')->get()->toJson());
    }

    public function test_ongoing_project_warns_again_next_month(): void
    {
        $car = $this->car();
        $this->spend($car, '6000');
        $this->scan(1);
        $this->now('2027-01-10');
        $this->scan(0);
        $this->spend($car, '4500', '2027-01-09');
        $this->scan(1);
        $this->scan(0);
        $this->assertStringContainsString('bu ayki bütçesi %90 doldu', $this->user->notifications()->get()->pluck('data.body')->implode(' '));
    }

    public function test_finished_demo_and_leaving_users_are_not_warned(): void
    {
        $this->spend($this->trip(['ends_on' => '2026-12-22']), '50000');
        $this->scan(0);
        $this->spend($this->trip(), '50000');
        $this->user->forceFill(['is_demo' => true])->save();
        $this->scan(0);
        $this->user->forceFill(['is_demo' => false, 'deletion_scheduled_at' => now()->addDay()])->save();
        $this->scan(0);
    }
}
