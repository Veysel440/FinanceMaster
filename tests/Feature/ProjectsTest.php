<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Project;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Projects\ProjectReport;
use App\Services\Projects\Projects;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Projeler (ADR 0066): hesap kuralları, sayfalar, API ve yetki. */
class ProjectsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Category $fuel;

    private Category $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-23 10:00:00');
        CarbonImmutable::setTestNow('2026-12-23 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY', 'locale' => 'tr']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id]);
        $this->fuel = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Yakıt']);
        $this->service = Category::factory()->create(['user_id' => $this->user->id, 'name' => 'Servis']);
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function project(string $kind = Project::ONGOING, ?string $starts = null, ?string $ends = null, ?User $user = null): Project
    {
        return Project::create(['user_id' => ($user ?? $this->user)->id, 'name' => 'Araba', 'kind' => $kind, 'starts_on' => $starts, 'ends_on' => $ends]);
    }

    /** @param  array<string, mixed>  $data */
    private function spend(?Project $project, string $amount, string $date, array $data = []): int
    {
        return $this->postJson('/api/v1/transactions', [
            'account_id' => $this->bank->id, 'category_id' => $this->fuel->id, 'type' => 'expense',
            'amount' => $amount, 'date' => $date, 'project_id' => $project?->id, ...$data,
        ])->assertCreated()->assertJsonPath('data.project_id', $project?->id)->json('data.id');
    }

    public function test_cost_is_spending_minus_refunds_and_splits_stay_in_their_category(): void
    {
        $car = $this->project();
        $this->spend($car, '1000', '2026-11-05', ['splits' => [['category_id' => $this->service->id, 'amount' => '300']]]);
        $this->spend($car, '200', '2026-12-10', ['type' => 'income']);
        $this->spend(null, '999', '2026-12-10');

        $r = ProjectReport::of($car)['TRY'];

        $this->assertSame([100000, 20000, 80000, 2], [$r['spent'], $r['refunded'], $r['net'], $r['count']]);
        $this->assertSame([['Yakıt', 50000], ['Servis', 30000]], array_map(fn ($c) => [$c['name'], $c['minor']], $r['categories']));
        $this->assertSame($r['net'], array_sum(array_column($r['categories'], 'minor')));
        $this->assertSame(['spent' => 100000, 'refunded' => 20000, 'count' => 2], Projects::totals($this->user->id)[$car->id]['TRY']);
    }

    public function test_split_only_category_keeps_its_name_and_a_moved_share_leaves_no_empty_row(): void
    {
        $car = $this->project();
        $this->spend($car, '100', '2026-12-01', ['splits' => [['category_id' => $this->service->id, 'amount' => '99.99']]]);

        $this->assertSame([['Servis', 9999], ['Yakıt', 1]], array_map(fn ($c) => [$c['name'], $c['minor']], ProjectReport::of($car)['TRY']['categories']));
    }

    public function test_currencies_are_never_added_together(): void
    {
        $dollar = Account::factory()->create(['user_id' => $this->user->id, 'currency' => 'USD']);
        $car = $this->project();
        $this->spend($car, '100', '2026-12-01');
        $this->spend($car, '10', '2026-12-01', ['account_id' => $dollar->id]);

        $r = ProjectReport::of($car);

        $this->assertSame(['TRY' => 10000, 'USD' => 1000], array_map(fn ($c) => $c['net'], $r));
        $this->assertSame([10000, 1000], [$r['TRY']['categories'][0]['minor'], $r['USD']['categories'][0]['minor']]);
    }

    public function test_monthly_average_skips_the_running_month_and_counts_empty_months(): void
    {
        $car = $this->project();
        $this->spend($car, '300', '2026-09-15');
        $this->spend($car, '600', '2026-11-15');
        $this->spend($car, '5000', '2026-12-02');

        $r = ProjectReport::of($car)['TRY'];

        $this->assertSame(['2026-09', '2026-10', '2026-11', '2026-12'], array_column($r['months'], 'month'));
        $this->assertSame([30000, 0, 60000, 500000], array_column($r['months'], 'minor'));
        $this->assertSame([3, 30000], [$r['averaged'], $r['monthly']], '900 TL / 3 bitmiş ay');
        $this->assertNull($r['daily']);
    }

    public function test_window_holds_twelve_months_and_a_new_project_has_no_average(): void
    {
        $old = $this->project();
        $this->spend($old, '120', '2024-01-10');
        $r = ProjectReport::of($old)['TRY'];
        $this->assertSame(['2026-01', '2026-12', 12, 12, 0], [$r['months'][0]['month'], $r['months'][11]['month'], count($r['months']), $r['averaged'], $r['monthly']]);

        $new = $this->project();
        $this->spend($new, '50', '2026-12-20');
        $this->assertSame([0, null], [ProjectReport::of($new)['TRY']['averaged'], ProjectReport::of($new)['TRY']['monthly']]);

        // Gelecek tarihli kayıt toplama girer, bitmiş ay sayılmaz.
        $future = $this->project();
        $this->spend($future, '50', '2027-02-01');
        $r = ProjectReport::of($future)['TRY'];
        $this->assertSame([5000, [], null], [$r['net'], $r['months'], $r['monthly']]);
    }

    public function test_finished_ongoing_project_is_averaged_up_to_its_end(): void
    {
        $sold = $this->project(starts: '2026-07-01', ends: '2026-10-31');
        $this->spend($sold, '400', '2026-08-15');

        $r = ProjectReport::of($sold)['TRY'];

        $this->assertSame(['2026-07', '2026-10'], [$r['months'][0]['month'], $r['months'][3]['month']]);
        $this->assertSame([4, 10000], [$r['averaged'], $r['monthly']]);
        $this->assertTrue($sold->isFinished());
        $this->assertFalse($this->project(ends: '2026-12-23')->isFinished(), 'Son gün bitmiş sayılmaz');
    }

    public function test_daily_average_uses_elapsed_days_only(): void
    {
        $cases = [
            'sürüyor' => ['2026-12-20', '2026-12-29', 4, 30000],
            'bitti' => ['2026-12-01', '2026-12-10', 10, 12000],
            'başlamadı' => ['2026-12-28', '2027-01-03', null, null],
            'başlangıçsız' => [null, null, null, null],
        ];
        foreach ($cases as $label => [$starts, $ends, $days, $daily]) {
            $trip = $this->project(Project::LIMITED, $starts, $ends);
            $this->spend($trip, '1200', '2026-12-01');
            $r = ProjectReport::of($trip)['TRY'];
            $this->assertSame([$days, $daily, [], null], [$r['days'], $r['daily'], $r['months'], $r['monthly']], $label);
        }
    }

    public function test_deleting_a_project_keeps_its_transactions(): void
    {
        $car = $this->project();
        $id = $this->spend($car, '100', '2026-12-01');

        $this->delete("/projects/{$car->id}", ['_confirmed' => '1'])->assertRedirect('/projects');

        $tx = Transaction::findOrFail($id);
        $this->assertSame([null, 10000], [$tx->project_id, $tx->amount->minor]);
        $log = AuditLog::where('action', 'project.deleted')->firstOrFail();
        $this->assertSame('Araba', $log->before['name']);
    }

    public function test_pages_create_edit_and_link_through_the_form(): void
    {
        $this->get('/transactions/yeni')->assertOk()->assertDontSee('name="project_id"', false);
        $this->get('/projects')->assertOk()->assertSee('Henüz proje yok');

        $this->post('/projects', ['name' => 'Tatil', 'kind' => 'limited', 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-19', '_once' => str_repeat('a', 40)])
            ->assertSessionHasErrors('ends_on');
        $this->post('/projects', ['name' => '<b>Tatil</b>', 'kind' => 'limited', 'starts_on' => '2026-12-20', 'ends_on' => '', '_once' => str_repeat('b', 40)])
            ->assertSessionHasNoErrors();
        $trip = Project::firstOrFail();
        $this->get("/projects/{$trip->id}")->assertOk()->assertSee('<b>Tatil</b>')->assertDontSee('<b>Tatil</b>', false);

        $this->get("/transactions/yeni?proje={$trip->id}")->assertOk()->assertSee('<option value="'.$trip->id.'" selected', false);
        $form = ['account_id' => $this->bank->id, 'category_id' => $this->fuel->id, 'type' => 'expense', 'amount' => '1.250,50', 'date' => '2026-12-21', 'project_id' => $trip->id];
        $this->post('/transactions', [...$form, 'another' => '1', '_once' => str_repeat('c', 40)])->assertRedirectContains('proje='.$trip->id);
        $tx = Transaction::firstOrFail();
        $this->get("/projects/{$trip->id}")->assertOk()->assertSee('1.250,50');
        $this->get('/projects')->assertOk()->assertSee('1.250,50')->assertSee('1 işlem');

        // Boş seçim bağı kaldırır.
        $this->put("/transactions/{$tx->id}", [...$form, 'project_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($tx->fresh()->project_id);

        $this->put("/projects/{$trip->id}", ['name' => 'Bodrum', 'kind' => 'limited', 'starts_on' => '', 'ends_on' => ''])->assertRedirect("/projects/{$trip->id}");
        $this->assertSame(['Bodrum', null], [$trip->fresh()->name, $trip->fresh()->starts_on]);
    }

    public function test_ledger_can_be_filtered_by_project(): void
    {
        $car = $this->project();
        $this->spend($car, '10', '2026-12-01', ['description' => 'Benzin']);
        $this->spend(null, '20', '2026-12-01', ['description' => 'Ekmek']);

        $this->get("/transactions?proje={$car->id}")->assertOk()->assertSee('Benzin')->assertDontSee('Ekmek')->assertSee('name="proje"', false);
        $this->getJson("/api/v1/transactions?project_id={$car->id}")->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_project_link_survives_an_update_that_does_not_send_it(): void
    {
        $car = $this->project();
        $id = $this->spend($car, '10', '2026-12-01');
        $body = ['category_id' => $this->fuel->id, 'type' => 'expense', 'amount' => '11', 'date' => '2026-12-01'];

        $this->putJson("/api/v1/transactions/{$id}", $body)->assertOk()->assertJsonPath('data.project_id', $car->id);
        $this->putJson("/api/v1/transactions/{$id}", [...$body, 'project_id' => null])->assertOk()->assertJsonPath('data.project_id', null);
    }

    public function test_foreign_projects_are_invisible_and_cannot_be_linked(): void
    {
        $foreign = $this->project(user: User::factory()->create());
        $body = ['account_id' => $this->bank->id, 'category_id' => $this->fuel->id, 'type' => 'expense', 'amount' => '10', 'date' => '2026-12-01', 'project_id' => $foreign->id];

        $this->postJson('/api/v1/transactions', $body)->assertUnprocessable()->assertJsonValidationErrors('project_id');
        $this->putJson('/api/v1/transactions/'.$this->spend(null, '10', '2026-12-01'), $body)->assertUnprocessable()->assertJsonValidationErrors('project_id');
        foreach (['getJson', 'putJson', 'deleteJson'] as $method) {
            $this->{$method}("/api/v1/projects/{$foreign->id}", $method === 'putJson' ? ['name' => 'x', 'kind' => 'ongoing'] : [])->assertNotFound()->assertJsonPath('code', 'not_found');
        }
        $this->get("/projects/{$foreign->id}")->assertNotFound();
        $this->put("/projects/{$foreign->id}", ['name' => 'x', 'kind' => 'ongoing'])->assertNotFound();
        $this->delete("/projects/{$foreign->id}", ['_confirmed' => '1'])->assertNotFound();
        $this->getJson('/api/v1/projects')->assertOk()->assertExactJson(['data' => []]);
        $this->assertSame('Araba', $foreign->fresh()->name);
    }

    public function test_api_contract(): void
    {
        $id = $this->postJson('/api/v1/projects', ['name' => 'Araba', 'kind' => 'ongoing', 'starts_on' => '2026-11-01'])->assertCreated()
            ->assertJsonPath('data', ['id' => Project::firstOrFail()->id, 'name' => 'Araba', 'kind' => 'ongoing', 'status' => 'open', 'starts_on' => '2026-11-01', 'ends_on' => null, 'budget' => null, 'budget_status' => null, 'totals' => []])
            ->json('data.id');
        $this->postJson('/api/v1/projects', ['name' => ['x'], 'kind' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'kind']);
        $this->spend(Project::findOrFail($id), '90.50', '2026-11-10');

        $total = ['currency' => 'TRY', 'spent' => '90.50', 'refunded' => '0.00', 'net' => '90.50', 'transactions' => 1];
        $this->getJson('/api/v1/projects')->assertOk()->assertJsonPath('data.0.totals', [$total]);
        $this->getJson("/api/v1/projects/{$id}")->assertOk()->assertJsonPath('data.totals', [$total])->assertJsonPath('meta.report', [[
            'currency' => 'TRY',
            'categories' => [['category_id' => $this->fuel->id, 'category' => 'Yakıt', 'amount' => '90.50']],
            'days' => null, 'daily_average' => null,
            'months' => [['month' => '2026-11', 'amount' => '90.50'], ['month' => '2026-12', 'amount' => '0.00']],
            'averaged_months' => 1, 'monthly_average' => '90.50',
        ]]);

        // Gönderilmeyen alan değişmez; saklı başlangıçtan önceki bitiş reddedilir.
        $this->putJson("/api/v1/projects/{$id}", ['ends_on' => '2026-10-01'])->assertUnprocessable()->assertJsonValidationErrors('ends_on');
        $this->putJson("/api/v1/projects/{$id}", ['name' => 'Eski araba'])->assertOk()->assertJsonPath('data.starts_on', '2026-11-01')->assertJsonPath('data.kind', 'ongoing');
        $this->deleteJson("/api/v1/projects/{$id}")->assertOk();
        $this->assertSame([0, 1], [Project::count(), Transaction::count()]);
    }

    public function test_project_count_is_limited(): void
    {
        Project::insert(array_fill(0, Project::MAX_PER_USER, ['user_id' => $this->user->id, 'name' => 'x', 'kind' => 'ongoing']));

        $this->postJson('/api/v1/projects', ['name' => 'Fazla', 'kind' => 'ongoing'])->assertUnprocessable()->assertJsonValidationErrors('form');
        $this->assertSame(Project::MAX_PER_USER, Project::count());
    }

    public function test_list_reads_do_not_grow_with_projects(): void
    {
        $count = function (): int {
            $queries = 0;
            DB::listen(function () use (&$queries) {
                $queries++;
            });
            $this->get('/projects')->assertOk();

            return $queries;
        };
        $this->spend($this->project(), '1', '2026-12-01');
        $one = $count();
        foreach (range(1, 5) as $i) {
            $this->spend($this->project(), '1', '2026-12-01');
        }
        $this->assertSame($one, $count());
    }
}
