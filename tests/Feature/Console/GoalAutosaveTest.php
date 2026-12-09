<?php

namespace Tests\Feature\Console;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Jobs\RunGoalAutosave;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalAutosaveRun;
use App\Models\GoalContribution;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use App\Services\Goals\GoalAutosaver;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GoalAutosaveTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Account $bank;

    private Account $savings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-14 10:00:00');
        $this->user = User::factory()->create(['currency' => 'TRY']);
        $this->bank = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '10000']);
        $this->savings = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'savings']);
    }

    /** @param  array<string, mixed>  $overrides */
    private function goal(array $overrides = []): int
    {
        return $this->actingAs($this->user)->postJson('/api/v1/goals', [
            'title' => 'Tatil', 'target_amount' => '12000', 'end_date' => '2026-12-31', ...$overrides,
        ])->assertCreated()->json('data.id');
    }

    /** @param  array<string, mixed>  $data */
    private function plan(int $goalId, array $data): TestResponse
    {
        return $this->actingAs($this->user)->putJson("/api/v1/goals/{$goalId}/autosave", $data);
    }

    /** @return array<string, mixed> */
    private function fixed(string $amount = '1500', int $day = 15, bool $transfer = true): array
    {
        return ['mode' => 'fixed', 'amount' => $amount, 'day' => $day]
            + ($transfer ? ['from_account_id' => $this->bank->id, 'to_account_id' => $this->savings->id] : []);
    }

    private function runOn(string $date): void
    {
        $this->travelTo($date.' 06:00:00');
        $this->artisan('finance:run-goal-autosaves')->assertSuccessful();
    }

    /** @return list<string> */
    private function saved(int $goalId): array
    {
        return GoalContribution::where('goal_id', $goalId)->orderBy('id')->get()->map(fn ($c) => $c->amount->toDecimal())->all();
    }

    /** @return list<string> */
    private function notices(): array
    {
        // Bildirim kimliği UUID'dir; kimliğe göre sıralanmaz.
        return DB::table('notifications')->orderBy('created_at')->pluck('data')->map(fn ($d) => json_decode($d, true)['body'])->all();
    }

    public function test_fixed_plan_saves_on_its_day_and_moves_money_once_a_month(): void
    {
        $goal = $this->goal();
        $this->plan($goal, $this->fixed())->assertOk()
            ->assertJsonPath('data.autosave.mode', 'fixed')
            ->assertJsonPath('data.autosave.amount', '1500.00')
            ->assertJsonPath('data.autosave.next_run_on', '2026-03-15');

        $this->runOn('2026-03-14');
        $this->assertSame([], $this->saved($goal));

        $this->runOn('2026-03-15');
        $this->runOn('2026-03-15');
        $this->runOn('2026-03-16');
        $this->assertSame(['1500.00'], $this->saved($goal));
        $transfer = Transfer::sole();
        $this->assertSame([$this->bank->id, $this->savings->id, '1500.00', '2026-03-15'],
            [$transfer->from_account_id, $transfer->to_account_id, $transfer->amount->toDecimal(), $transfer->date->format('Y-m-d')]);
        $this->assertSame('1500.00', Goal::find($goal)->current_amount->toDecimal());
        $this->assertSame(['“Tatil” hedefine 1.500,00 TRY ayrıldı ve birikim hesabına aktarıldı.'], $this->notices());

        $this->actingAs($this->user)->getJson("/api/v1/goals/{$goal}")
            ->assertJsonPath('data.autosave.next_run_on', '2026-04-15')
            ->assertJsonPath('data.autosave.last_period', '2026-03')
            ->assertJsonPath('data.autosave.last_status', 'saved');

        $this->runOn('2026-04-15');
        $this->assertSame(['1500.00', '1500.00'], $this->saved($goal));
    }

    public function test_percent_plan_uses_last_months_income_without_card_refunds(): void
    {
        $card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card']);
        $usd = Account::factory()->currency('USD')->create(['user_id' => $this->user->id]);
        $category = Category::factory()->create(['user_id' => $this->user->id]);
        $income = fn (Account $a, string $amount, string $date) => Transaction::factory()->create([
            'user_id' => $this->user->id, 'account_id' => $a->id, 'category_id' => $category->id,
            'type' => 'income', 'amount' => $amount, 'date' => $date,
        ]);
        $income($this->bank, '20000', '2026-03-01');   // çalışma ayından önceki ay: sayılır
        $income($this->bank, '1000', '2026-03-31');
        $income($card, '900', '2026-03-10');           // kart iadesi: gelir değil
        $income($usd, '500', '2026-03-10');            // başka para birimi
        $income($this->bank, '7000', '2026-02-28');    // daha önceki ay
        $income($this->bank, '3000', '2026-04-01');    // çalışma ayının kendisi
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $category->id,
            'type' => 'expense', 'amount' => '4000', 'date' => '2026-03-15']);   // gider gelir sayılmaz

        $goal = $this->goal();
        $this->plan($goal, ['mode' => 'percent', 'percent' => '12.5', 'day' => 5])->assertOk()
            ->assertJsonPath('data.autosave.percent', '12.50')
            ->assertJsonPath('data.autosave.amount', null)
            ->assertJsonPath('data.autosave.next_run_on', '2026-04-05');

        $this->runOn('2026-04-05');

        $this->assertSame(['2625.00'], $this->saved($goal));   // 21.000 × %12,5
        $this->assertSame(0, Transfer::count());
        $this->assertSame(['“Tatil” hedefine 2.625,00 TRY ayrıldı.'], $this->notices());
    }

    public function test_month_without_income_writes_nothing_and_sends_no_notice(): void
    {
        $goal = $this->goal();
        $this->plan($goal, ['mode' => 'percent', 'percent' => '10', 'day' => 15])->assertOk();

        $this->runOn('2026-03-15');

        $this->assertSame([], $this->saved($goal));
        $this->assertSame([], $this->notices());
        $this->assertSame('nothing', GoalAutosaveRun::sole()->status);
        $this->assertSame('2026-04-15', GoalAutosave::sole()->next_run_on->toDateString());
    }

    public function test_amount_is_capped_at_what_is_left_and_the_plan_stops_at_the_target(): void
    {
        $goal = $this->goal(['target_amount' => '2000']);
        $this->plan($goal, $this->fixed())->assertOk();

        $this->runOn('2026-03-15');
        $this->runOn('2026-04-15');
        $this->runOn('2026-05-15');
        $this->runOn('2026-06-15');

        $this->assertSame(['1500.00', '500.00'], $this->saved($goal));
        $this->assertSame('500.00', Transfer::latest('id')->first()->amount->toDecimal());
        $plan = GoalAutosave::sole();
        $this->assertNotNull($plan->paused_at);
        $this->assertSame('completed', $plan->last_status);
        $this->assertSame(3, GoalAutosaveRun::count());
        $this->assertContains('“Tatil” hedefine ulaşıldı; otomatik birikim durduruldu.', $this->notices());
        $this->assertCount(3, $this->notices());

        // Ulaşılmış hedefe yeniden plan açılamaz.
        $this->plan($goal, $this->fixed())->assertUnprocessable()->assertJsonValidationErrors('mode');
    }

    public function test_short_balance_skips_the_month_and_tries_again_next_month(): void
    {
        $goal = $this->goal(['target_amount' => '20000']);
        $this->plan($goal, $this->fixed('15000'))->assertOk();

        $this->runOn('2026-03-15');

        $this->assertSame([], $this->saved($goal));
        $this->assertSame(0, Transfer::count());
        $plan = GoalAutosave::sole();
        $this->assertNull($plan->paused_at);
        $this->assertSame(['insufficient', '2026-04-15'], [$plan->last_status, $plan->next_run_on->toDateString()]);
        $this->assertStringContainsString('bakiyesi yetmedi', $this->notices()[0]);

        // Bakiye gelecek tarihli işlemle değil, bugüne kadarkiyle ölçülür.
        $category = Category::factory()->create(['user_id' => $this->user->id]);
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $category->id,
            'type' => 'income', 'amount' => '5000', 'date' => '2026-04-20']);
        $this->runOn('2026-04-15');
        $this->assertSame([], $this->saved($goal));

        Transaction::query()->update(['date' => '2026-04-14']);
        $this->runOn('2026-05-15');
        $this->assertSame(['15000.00'], $this->saved($goal));
    }

    public function test_unusable_account_pauses_the_plan_without_writing(): void
    {
        $goal = $this->goal();
        $this->plan($goal, $this->fixed())->assertOk();
        $this->savings->update(['archived_at' => now()]);

        $this->runOn('2026-03-15');

        $this->assertSame([], $this->saved($goal));
        $this->assertSame(0, Transfer::count());
        $plan = GoalAutosave::sole();
        $this->assertSame('account_unavailable', $plan->last_status);
        $this->assertNotNull($plan->paused_at);
        $this->assertStringContainsString('durduruldu', $this->notices()[0]);

        // Silinen hesap da (yabancı anahtar boşalır) planı durdurur.
        $this->savings->update(['archived_at' => null]);
        $this->plan($goal, $this->fixed())->assertOk();
        DB::table('goal_autosaves')->update(['to_account_id' => null]);
        $this->runOn('2026-04-15');
        $this->assertSame([], $this->saved($goal));
        $this->assertSame('account_unavailable', GoalAutosave::sole()->last_status);
    }

    public function test_missed_days_are_caught_up_once_and_a_month_is_never_saved_twice(): void
    {
        $goal = $this->goal();
        $this->plan($goal, $this->fixed('1000', 10))->assertOk()->assertJsonPath('data.autosave.next_run_on', '2026-04-10');

        // Zamanlayıcı 10–11 Nisan'da çalışmadı.
        $this->runOn('2026-04-12');
        $this->runOn('2026-04-13');
        $this->assertSame(['1000.00'], $this->saved($goal));

        // Nisan ayrıldı: günü 25'e almak Nisan'ı ikinci kez çalıştırmaz.
        $this->plan($goal, $this->fixed('1000', 25))->assertOk()->assertJsonPath('data.autosave.next_run_on', '2026-05-25');
        // Durdurup yeniden başlatmak da.
        $this->plan($goal, $this->fixed('1000', 25) + ['paused' => true])->assertOk()->assertJsonPath('data.autosave.paused', true);
        $this->runOn('2026-05-25');
        $this->assertSame(['1000.00'], $this->saved($goal));
        $this->plan($goal, $this->fixed('1000', 25))->assertOk()
            ->assertJsonPath('data.autosave.paused', false)
            ->assertJsonPath('data.autosave.next_run_on', '2026-05-25');

        // Gün değişmeden tutar değişikliği sırayı bozmaz.
        $this->plan($goal, $this->fixed('1200', 25))->assertOk()->assertJsonPath('data.autosave.next_run_on', '2026-05-25');
        $this->runOn('2026-05-26');
        $this->runOn('2026-05-27');
        $this->assertSame(['1000.00', '1200.00'], $this->saved($goal));
        $this->assertSame(['2026-04', '2026-05'], GoalAutosaveRun::orderBy('period')->pluck('period')->all());
        $this->assertSame('2026-06-25', GoalAutosave::sole()->next_run_on->toDateString());
    }

    public function test_changing_the_day_or_resuming_never_loses_an_unsaved_month(): void
    {
        $goal = $this->goal(['target_amount' => '100000']);
        $this->plan($goal, $this->fixed('1000', 20))->assertOk()->assertJsonPath('data.autosave.next_run_on', '2026-03-20');

        // 16 Mart: gün 10'a çekildi. Mart işlenmedi; gelecek aya kaymaz, bugün vadelidir.
        $this->travelTo('2026-03-16 12:00:00');
        $this->plan($goal, $this->fixed('1000', 10))->assertOk()->assertJsonPath('data.autosave.next_run_on', '2026-03-16');
        $this->runOn('2026-03-17');
        $this->assertSame(['1000.00'], $this->saved($goal));
        $this->assertSame('2026-03', GoalAutosaveRun::sole()->period);
        $this->assertSame('2026-04-10', GoalAutosave::sole()->next_run_on->toDateString());

        // Nisan'da gününden önce durdurulup sonra sürdürülen plan Nisan'ı kaybetmez.
        $this->travelTo('2026-04-02 12:00:00');
        $this->plan($goal, $this->fixed('1000', 10) + ['paused' => true])->assertOk();
        $this->runOn('2026-04-10');
        $this->travelTo('2026-04-30 18:00:00');
        $this->plan($goal, $this->fixed('1000', 10))->assertOk()->assertJsonPath('data.autosave.next_run_on', '2026-04-30');

        // Ayın son günü: ertesi sabah (1 Mayıs) Nisan ayrılır, Mayıs'ın günü yerinde kalır.
        $this->runOn('2026-05-01');
        $this->assertSame(['2026-03', '2026-04'], GoalAutosaveRun::orderBy('period')->pluck('period')->all());
        $this->assertSame('2026-05-10', GoalAutosave::sole()->next_run_on->toDateString());

        // İşlenmiş ay, gün değişse de yeniden açılmaz; yeni plan da kurulur kurulmaz para taşımaz.
        $this->runOn('2026-05-10');
        $this->travelTo('2026-05-12 12:00:00');
        $this->plan($goal, $this->fixed('1000', 5))->assertOk()->assertJsonPath('data.autosave.next_run_on', '2026-06-05');
        $other = $this->goal(['title' => 'Araba']);
        $this->plan($other, $this->fixed('100', 5))->assertOk()->assertJsonPath('data.autosave.next_run_on', '2026-06-05');
        $this->plan($other, $this->fixed('100', 12))->assertOk()->assertJsonPath('data.autosave.next_run_on', '2026-05-12');
        $this->assertSame(['1000.00', '1000.00', '1000.00'], $this->saved($goal));
    }

    public function test_deleting_and_recreating_the_plan_never_saves_a_month_twice(): void
    {
        $goal = $this->goal();
        $this->plan($goal, $this->fixed('1000', 15))->assertOk();
        $this->runOn('2026-03-15');
        $this->assertSame(['1000.00'], $this->saved($goal));

        // Plan silinir, geçmiş kalır; ertesi gün daha geç bir günle yeniden kurulur.
        $this->travelTo('2026-03-16 12:00:00');
        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$goal}/autosave")->assertOk();
        $this->assertNull(GoalAutosaveRun::sole()->goal_autosave_id);
        $this->plan($goal, $this->fixed('1000', 20))->assertOk()->assertJsonPath('data.autosave.next_run_on', '2026-04-20');
        $this->runOn('2026-03-20');
        $this->assertSame(['1000.00'], $this->saved($goal));

        // Doğrulamayı atlayan (doğrudan yazılmış) plan da Mart'ı yeniden ayıramaz: çalıştırıcı ileri alır.
        GoalAutosave::query()->delete();
        $plan = GoalAutosave::create(['user_id' => $this->user->id, 'goal_id' => $goal, 'mode' => 'fixed', 'amount_minor' => 100000, 'day' => 20,
            'next_run_on' => '2026-03-20']);
        $this->assertNull(app(GoalAutosaver::class)->run($plan->id, $this->user->id, CarbonImmutable::parse('2026-03-20')));
        $this->assertSame(['1000.00'], $this->saved($goal));
        $this->assertSame(['2026-03', '2026-04-20'], [$plan->fresh()->last_period, $plan->fresh()->next_run_on->toDateString()]);

        // Nisan normal işler.
        $this->runOn('2026-04-20');
        $this->assertSame(['1000.00', '1000.00'], $this->saved($goal));
        $this->assertSame(2, GoalAutosaveRun::where('goal_id', $goal)->count());
    }

    public function test_running_the_same_plan_twice_saves_once(): void
    {
        $goal = $this->goal();
        $this->plan($goal, $this->fixed())->assertOk();
        $this->travelTo('2026-03-15 06:00:00');
        $planId = GoalAutosave::sole()->id;

        $other = User::factory()->create();
        $this->assertNull(app(GoalAutosaver::class)->run($planId, $other->id, CarbonImmutable::parse('2026-03-15')));
        $first = app(GoalAutosaver::class)->run($planId, $this->user->id, CarbonImmutable::parse('2026-03-15'));
        $second = app(GoalAutosaver::class)->run($planId, $this->user->id, CarbonImmutable::parse('2026-03-15'));

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertSame(['1500.00'], $this->saved($goal));

        // Defter de aynı hedefin aynı ayını, plansız bile, ikinci kez kabul etmez.
        $this->expectException(UniqueConstraintViolationException::class);
        GoalAutosaveRun::create(['goal_id' => $goal, 'goal_autosave_id' => null, 'period' => '2026-03', 'status' => 'saved', 'ran_on' => '2026-03-15']);
    }

    public function test_command_queues_only_due_active_plans_of_real_users(): void
    {
        $goal = $this->goal();
        $this->plan($goal, $this->fixed())->assertOk();                         // 15 Mart: vadeli
        $later = $this->goal(['title' => 'Araba']);
        $this->plan($later, $this->fixed('100', 20))->assertOk();               // 20 Mart: değil
        $paused = $this->goal(['title' => 'Ev']);
        $this->plan($paused, $this->fixed() + ['paused' => true])->assertOk();
        $demo = User::factory()->create(['is_demo' => true]);
        $demoGoal = Goal::factory()->create(['user_id' => $demo->id, 'target_amount' => '1000']);
        GoalAutosave::create(['user_id' => $demo->id, 'goal_id' => $demoGoal->id, 'mode' => 'fixed', 'amount_minor' => 100, 'day' => 15, 'next_run_on' => '2026-03-15']);

        Queue::fake();
        $this->runOn('2026-03-15');

        $pushed = [];
        Queue::assertPushed(RunGoalAutosave::class, function (RunGoalAutosave $job) use (&$pushed) {
            $pushed[] = [$job->planId, $job->userId, $job->today];

            return true;
        });
        $this->assertSame([[GoalAutosave::where('goal_id', $goal)->value('id'), $this->user->id, '2026-03-15']], $pushed);
    }

    public function test_tampered_plans_are_stopped_by_the_runner_itself(): void
    {
        // Doğrulamayı atlayan (doğrudan veritabanına yazılmış) planlar: hesap kart, başka para birimi,
        // başkasının hesabı; durdurulmuş plan. Çalıştırıcı hiçbirinde para taşımaz.
        $card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card']);
        $usd = Account::factory()->currency('USD')->create(['user_id' => $this->user->id]);
        $foreign = Account::factory()->create(['user_id' => User::factory()->create()->id, 'opening_balance' => '10000']);
        $this->travelTo('2026-03-15 06:00:00');
        foreach ([$card, $usd, $foreign] as $i => $bad) {
            $goal = $this->goal(['title' => 'Hedef '.$i]);
            $plan = GoalAutosave::create(['user_id' => $this->user->id, 'goal_id' => $goal, 'mode' => 'fixed', 'amount_minor' => 1000, 'day' => 15,
                'next_run_on' => '2026-03-15', 'from_account_id' => $bad->id, 'to_account_id' => $this->savings->id]);
            $run = app(GoalAutosaver::class)->run($plan->id, $this->user->id, CarbonImmutable::parse('2026-03-15'));
            $this->assertSame('account_unavailable', $run?->status, 'hesap '.$i);
        }
        $goal = $this->goal(['title' => 'Duran']);
        $plan = GoalAutosave::create(['user_id' => $this->user->id, 'goal_id' => $goal, 'mode' => 'fixed', 'amount_minor' => 1000, 'day' => 15,
            'next_run_on' => '2026-03-15', 'paused_at' => now()]);
        $this->assertNull(app(GoalAutosaver::class)->run($plan->id, $this->user->id, CarbonImmutable::parse('2026-03-15')));

        $this->assertSame(0, Transfer::count());
        $this->assertSame(0, GoalContribution::count());
    }

    public function test_balance_check_counts_every_movement_up_to_today(): void
    {
        $category = Category::factory()->create(['user_id' => $this->user->id]);
        $other = Account::factory()->create(['user_id' => $this->user->id, 'opening_balance' => '500']);
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $category->id, 'type' => 'expense', 'amount' => '1000', 'date' => '2026-03-01']);
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $category->id, 'type' => 'income', 'amount' => '200', 'date' => '2026-03-02']);
        Transaction::factory()->create(['user_id' => $this->user->id, 'account_id' => $this->bank->id, 'category_id' => $category->id, 'type' => 'expense', 'amount' => '9000', 'date' => '2026-04-01']);
        foreach ([[$this->bank, $other, '3000', '2026-03-03'], [$other, $this->bank, '300', '2026-03-04'], [$this->bank, $other, '50', '2026-05-01']] as [$from, $to, $amount, $date]) {
            Transfer::create(['user_id' => $this->user->id, 'from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => Money::of($amount, Currency::TRY), 'date' => $date]);
        }

        $service = app(AccountService::class);
        $accounts = Account::whereKey([$this->bank->id, $other->id])->get();
        $service->attachBalances($accounts);
        foreach ($accounts as $account) {
            // 10.000 − 1.000 + 200 − 3.000 + 300 = 6.500; diğeri 500 + 3.000 − 300 = 3.200.
            $this->assertSame($account->balance->toDecimal(), $service->balanceOf($account)->toDecimal());
        }
        $this->assertSame('6500.00', $service->balanceOf($this->bank)->toDecimal());
    }

    public function test_plan_is_validated_against_the_goal_and_the_users_own_accounts(): void
    {
        $goal = $this->goal();
        $other = User::factory()->create();
        $foreign = Account::factory()->create(['user_id' => $other->id]);
        $card = Account::factory()->create(['user_id' => $this->user->id, 'type' => 'credit_card']);
        $usd = Account::factory()->currency('USD')->create(['user_id' => $this->user->id]);
        $archived = Account::factory()->archived()->create(['user_id' => $this->user->id]);

        $cases = [
            'to_account_id' => ['mode' => 'fixed', 'amount' => '10', 'day' => 1, 'from_account_id' => $this->bank->id],
            'from_account_id' => ['mode' => 'fixed', 'amount' => '10', 'day' => 1, 'from_account_id' => $foreign->id, 'to_account_id' => $this->savings->id],
            'amount' => ['mode' => 'fixed', 'amount' => '0', 'day' => 1],
            'percent' => ['mode' => 'percent', 'percent' => '100.01', 'day' => 1],
            'day' => ['mode' => 'fixed', 'amount' => '10', 'day' => 29],
            'mode' => ['mode' => 'weekly', 'amount' => '10', 'day' => 1],
        ];
        foreach ($cases as $field => $data) {
            $this->plan($goal, $data)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->plan($goal, ['mode' => 'fixed', 'amount' => '10', 'day' => 1, 'from_account_id' => $this->bank->id, 'to_account_id' => $this->bank->id])
            ->assertUnprocessable()->assertJsonValidationErrors('to_account_id');
        $this->plan($goal, ['mode' => 'fixed', 'amount' => '10', 'day' => 1, 'from_account_id' => $archived->id, 'to_account_id' => $this->savings->id])
            ->assertUnprocessable()->assertJsonValidationErrors('from_account_id');
        $this->plan($goal, ['mode' => 'fixed', 'amount' => '10', 'day' => 1, 'from_account_id' => $card->id, 'to_account_id' => $this->savings->id])
            ->assertUnprocessable()->assertJsonValidationErrors('from_account_id');
        $this->plan($goal, ['mode' => 'fixed', 'amount' => '10', 'day' => 1, 'from_account_id' => $this->bank->id, 'to_account_id' => $usd->id])
            ->assertUnprocessable()->assertJsonValidationErrors('to_account_id');
        $this->assertSame(0, GoalAutosave::count());

        // Başkasının hedefi görünmez.
        $foreignGoal = Goal::factory()->create(['user_id' => $other->id]);
        $this->plan($foreignGoal->id, $this->fixed())->assertNotFound();
        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$foreignGoal->id}/autosave")->assertNotFound();
    }

    public function test_demo_leaving_and_paused_plans_are_not_run(): void
    {
        $goal = $this->goal();
        $this->plan($goal, $this->fixed() + ['paused' => true])->assertOk();
        $plans = [];
        foreach ([['is_demo' => true], ['deletion_scheduled_at' => now()->addDays(7)]] as $attributes) {
            $owner = User::factory()->create($attributes);
            $ownerGoal = Goal::factory()->create(['user_id' => $owner->id, 'target_amount' => '1000']);
            $plans[] = GoalAutosave::create(['user_id' => $owner->id, 'goal_id' => $ownerGoal->id, 'mode' => 'fixed', 'amount_minor' => 10000, 'day' => 15, 'next_run_on' => '2026-03-15']);
        }

        $this->runOn('2026-03-15');
        // İş kuyruğa alındıktan sonra hesap silinmeye alınsa da çalışmaz.
        $late = User::factory()->create();
        $lateGoal = Goal::factory()->create(['user_id' => $late->id, 'target_amount' => '1000']);
        $latePlan = GoalAutosave::create(['user_id' => $late->id, 'goal_id' => $lateGoal->id, 'mode' => 'fixed', 'amount_minor' => 10000, 'day' => 15, 'next_run_on' => '2026-03-15']);
        $late->forceFill(['deletion_scheduled_at' => now()->addDays(7)])->save();
        (new RunGoalAutosave($latePlan->id, $late->id, '2026-03-15'))->handle(app(GoalAutosaver::class));

        $this->assertSame(0, GoalContribution::count());
        $this->assertSame(0, GoalAutosaveRun::count());
    }

    public function test_removing_the_plan_keeps_history_and_everything_is_audited_and_scheduled(): void
    {
        $goal = $this->goal();
        $this->plan($goal, $this->fixed())->assertOk();
        $this->plan($goal, $this->fixed('2000'))->assertOk();
        $this->runOn('2026-03-15');

        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$goal}/autosave")->assertOk()->assertJsonPath('data.autosave', null);
        $this->actingAs($this->user)->deleteJson("/api/v1/goals/{$goal}/autosave")->assertNotFound();

        $this->assertSame(['2000.00'], $this->saved($goal));
        $this->assertSame(1, Transfer::count());
        $this->assertSame(['created', 'updated', 'deleted'],
            AuditLog::where('subject_type', 'goal_autosave')->orderBy('id')->pluck('action')->map(fn ($a) => explode('.', $a)[1] ?? $a)->all());

        $events = collect(app(Schedule::class)->events())->filter(fn ($e) => str_ends_with((string) $e->command, ' finance:run-goal-autosaves'));
        $this->assertCount(1, $events);
        $this->assertSame('0 6 * * *', $events->first()->expression);
    }
}
