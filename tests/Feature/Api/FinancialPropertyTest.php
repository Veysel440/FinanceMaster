<?php

namespace Tests\Feature\Api;

use App\Domain\Card\InstallmentSchedule;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Goal;
use App\Models\GoalAutosaveRun;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;
use Tests\TestCase;

/**
 * Tohumlu, yeniden üretilebilir özellik testleri (ADR 0032).
 *
 * Her tohum iki kullanıcı için rastgele bir işlem dizisi üretir: ay çalıştırma,
 * geri alma, elle katkı ve transfer, bağlı ve bağsız kayıt silme, arşivleme,
 * geri açma, planı sürdürme ve araya hata sokulmuş geri alma. Her adımdan
 * sonra değişmezler denetlenir. Başarısız bir tohum, hata iletisindeki adım
 * günlüğüyle aynen yeniden üretilir:
 *
 *     FM_PROPERTY_SEEDS=42 php vendor/bin/phpunit --filter FinancialPropertyTest
 */
class FinancialPropertyTest extends TestCase
{
    use RefreshDatabase;

    private const STEPS = 60;

    private Randomizer $random;

    /** @var list<string> */
    private array $log = [];

    /** @var array<int, array{user: User, bank: Account, savings: Account}> */
    private array $people = [];

    /** @var array<int, int> Kullanıcı başına başlangıçtaki toplam bakiye (kuruş). */
    private array $openingTotal = [];

    /** @var array<int, int> Arşivlendiği andaki çalışma sayısı. */
    private array $runsWhenArchived = [];

    private CarbonImmutable $today;

    /** @return array<string, array{int}> */
    public static function seeds(): array
    {
        $seeds = getenv('FM_PROPERTY_SEEDS') ?: '1,7,42,2026,31337';

        return collect(explode(',', $seeds))->mapWithKeys(fn ($s) => ["tohum {$s}" => [(int) $s]])->all();
    }

    #[DataProvider('seeds')]
    public function test_random_operation_sequences_keep_every_financial_invariant(int $seed): void
    {
        $this->random = new Randomizer(new Mt19937($seed));
        $this->today = CarbonImmutable::parse('2026-03-01 06:00:00');
        $this->travelTo($this->today);

        foreach ([1, 2] as $n) {
            $user = User::factory()->create(['currency' => 'TRY']);
            $bank = Account::factory()->create(['user_id' => $user->id, 'opening_balance' => '20000']);
            $savings = Account::factory()->create(['user_id' => $user->id, 'type' => 'savings']);
            $this->people[$user->id] = compact('user', 'bank', 'savings');
            $this->openingTotal[$user->id] = 2_000_000;
            foreach (range(1, $n === 1 ? 2 : 1) as $g) {
                $goal = $this->as($user)->postJson('/api/v1/goals', [
                    'title' => "Hedef {$g}", 'target_amount' => '50000', 'end_date' => '2027-12-31',
                ])->assertCreated()->json('data.id');
                $this->plan($user, $goal);
            }
        }

        for ($step = 1; $step <= self::STEPS; $step++) {
            $op = $this->random->pickArrayKeys(array_flip([
                'runMonth', 'runMonth', 'reverse', 'reverse', 'contribute', 'transfer',
                'deleteTransfer', 'deleteContribution', 'archive', 'restore', 'resume', 'failedReverse', 'reverseOthers',
            ]), 1)[0];
            $this->log[] = "{$step}. {$op}";
            $this->{$op}();
            $this->assertInvariants();
        }
    }

    /**
     * Taksitler: rastgele tutar ve sayıda toplam her zaman alışveriş tutarı,
     * kalan borç da kalan taksitlerin toplamıdır (kuruş kaybı ya da fazlası yok).
     */
    #[DataProvider('seeds')]
    public function test_installment_amounts_always_add_up_exactly(int $seed): void
    {
        $random = new Randomizer(new Mt19937($seed));
        for ($i = 0; $i < 500; $i++) {
            $count = $random->getInt(InstallmentSchedule::MIN_COUNT, InstallmentSchedule::MAX_COUNT);
            $total = Money::ofMinor($random->getInt($count, 50_000_000), Currency::TRY);
            $schedule = new InstallmentSchedule($total, $count, CarbonImmutable::parse('2026-03-20'), null);

            $sum = 0;
            for ($k = $count; $k >= 1; $k--) {
                $sum += $schedule->amount($k)->minor;
                $this->assertSame($sum, $schedule->remainingFrom($k)->minor, "tohum {$seed}, {$total->minor}/{$count}, {$k}. taksitten kalan");
            }
            $this->assertSame($total->minor, $sum, "tohum {$seed}, {$total->minor}/{$count}");
            $this->assertLessThan($count, $schedule->amount(1)->minor - $schedule->amount($count)->minor);
        }
    }

    // --- işlemler ---

    private function runMonth(): void
    {
        $this->today = $this->today->addMonthNoOverflow()->setDay(15);
        $this->travelTo($this->today);
        $this->artisan('finance:run-goal-autosaves')->assertSuccessful();
    }

    private function reverse(): void
    {
        $run = $this->pickRun();
        if ($run === null) {
            return;
        }
        $goal = Goal::findOrFail($run->goal_id);
        $before = $this->snapshot();
        $balances = $this->balances($goal->user_id);
        $response = $this->as($this->people[$goal->user_id]['user'])->postJson("/api/v1/goals/{$goal->id}/autosave/runs/{$run->id}/reverse");

        $expected = match (true) {
            $goal->archived_at !== null => 'goal_archived',
            $run->reversed_at !== null => 'autosave_already_reversed',
            $run->status !== 'saved' => 'autosave_not_reversible',
            default => null,
        };
        if ($expected !== null) {
            $response->assertStatus(409)->assertJsonPath('code', $expected);
            $this->assertSame($before, $this->snapshot(), $this->trace("Reddedilen geri alma ({$expected}) bir şey değiştirdi."));

            return;
        }

        $response->assertOk();
        // Net etki: hedef çalışma tutarı kadar azalır; transfer varsa iki hesap eski hâline döner.
        $this->assertSame(
            $goal->current_amount->minor - $run->amount_minor,
            Goal::findOrFail($goal->id)->current_amount->minor,
            $this->trace('Geri almanın hedefe etkisi'),
        );
        $after = $this->balances($goal->user_id);
        $moved = $run->transfer_id === null ? 0 : $run->amount_minor;
        $this->assertSame([$balances[0] + $moved, $balances[1] - $moved], $after, $this->trace('Geri almanın hesaplara etkisi'));
    }

    private function reverseOthers(): void
    {
        $run = $this->pickRun();
        if ($run === null) {
            return;
        }
        $owner = Goal::findOrFail($run->goal_id)->user_id;
        $stranger = collect($this->people)->first(fn ($p) => $p['user']->id !== $owner)['user'];
        $before = $this->snapshot();

        $this->as($stranger)->postJson("/api/v1/goals/{$run->goal_id}/autosave/runs/{$run->id}/reverse")->assertNotFound();
        $this->assertSame($before, $this->snapshot(), $this->trace('Başka kullanıcının geri alması bir şey değiştirdi.'));
    }

    private function failedReverse(): void
    {
        $run = $this->pickRun(onlyReversible: true);
        if ($run === null) {
            return;
        }
        $goal = Goal::findOrFail($run->goal_id);
        if ($goal->archived_at !== null) {
            return;
        }
        $failAt = $this->random->pickArrayKeys(array_flip(['goal_autosave_run', 'goal_contribution', 'goal', 'transfer']), 1)[0];
        $this->log[] = "   hata: {$failAt} denetim kaydında";
        $this->app->instance(AuditLogger::class, $this->failingAudit($failAt));
        $before = $this->snapshot();

        $status = $this->as($this->people[$goal->user_id]['user'])
            ->postJson("/api/v1/goals/{$goal->id}/autosave/runs/{$run->id}/reverse")->status();
        $this->app->forgetInstance(AuditLogger::class);

        if ($failAt === 'transfer' && $run->transfer_id === null) {
            $this->assertSame(200, $status, $this->trace('Transfersiz geri alma'));

            return;
        }
        $this->assertSame(500, $status, $this->trace('Sokulan hata'));
        $this->assertSame($before, $this->snapshot(), $this->trace("Başarısız geri alma yarım kayıt bıraktı ({$failAt})."));
    }

    private function contribute(): void
    {
        $goal = $this->pickGoal();
        if ($goal === null) {
            return;
        }
        $amount = $this->random->getInt(-800, 2500) ?: 1;
        $response = $this->as($this->people[$goal->user_id]['user'])->postJson("/api/v1/goals/{$goal->id}/contributions", [
            'amount' => number_format($amount, 2, '.', ''), 'date' => $this->today->toDateString(),
        ]);
        $this->log[] = "   {$goal->id} ← {$amount}: {$response->status()}";

        $expected = match (true) {
            $goal->archived_at !== null => 409,
            $goal->current_amount->minor + $amount * 100 < 0 => 422,
            default => 201,
        };
        $response->assertStatus($expected);
    }

    private function transfer(): void
    {
        $p = $this->random->pickArrayKeys($this->people, 1)[0];
        [$from, $to] = $this->random->getInt(0, 1) ? ['bank', 'savings'] : ['savings', 'bank'];
        $this->as($this->people[$p]['user'])->postJson('/api/v1/transfers', [
            'from_account_id' => $this->people[$p][$from]->id, 'to_account_id' => $this->people[$p][$to]->id,
            'amount' => (string) $this->random->getInt(1, 900), 'date' => $this->today->toDateString(),
        ])->assertCreated();
    }

    private function deleteTransfer(): void
    {
        $row = DB::table('transfers')->inRandomOrder($this->random->getInt(1, PHP_INT_MAX))->first();
        if ($row === null) {
            return;
        }
        $linked = DB::table('goal_autosave_runs')->where('transfer_id', $row->id)->exists();
        $before = $this->snapshot();
        $response = $this->as($this->people[$row->user_id]['user'])->deleteJson("/api/v1/transfers/{$row->id}");

        if ($linked) {
            $response->assertStatus(409)->assertJsonPath('code', 'autosave_linked');
            $this->assertSame($before, $this->snapshot(), $this->trace('Bağlı transfer silindi.'));
        } else {
            $response->assertOk();
        }
    }

    private function deleteContribution(): void
    {
        $row = DB::table('goal_contributions')->inRandomOrder($this->random->getInt(1, PHP_INT_MAX))->first();
        if ($row === null) {
            return;
        }
        $goal = Goal::findOrFail($row->goal_id);
        $linked = DB::table('goal_autosave_runs')->where('goal_contribution_id', $row->id)->exists();
        $before = $this->snapshot();
        $response = $this->as($this->people[$goal->user_id]['user'])->deleteJson("/api/v1/goals/{$goal->id}/contributions/{$row->id}");

        $expected = match (true) {
            $goal->archived_at !== null => 'goal_archived',
            $linked => 'autosave_linked',
            default => null,
        };
        if ($expected !== null) {
            $response->assertStatus(409)->assertJsonPath('code', $expected);
            $this->assertSame($before, $this->snapshot(), $this->trace("Reddedilen katkı silme ({$expected}) bir şey değiştirdi."));
        } else {
            $this->assertContains($response->status(), [200, 422], $this->trace('Katkı silme'));
        }
    }

    private function archive(): void
    {
        $goal = $this->pickGoal();
        if ($goal === null) {
            return;
        }
        $result = $this->as($this->people[$goal->user_id]['user'])->deleteJson("/api/v1/goals/{$goal->id}")->assertOk()->json('result');
        $this->log[] = "   {$goal->id}: {$result}";
        if ($result === 'archived') {
            $this->runsWhenArchived[$goal->id] ??= DB::table('goal_autosave_runs')->where('goal_id', $goal->id)->count();
        }
    }

    private function restore(): void
    {
        $goal = Goal::whereNotNull('archived_at')->inRandomOrder($this->random->getInt(1, PHP_INT_MAX))->first();
        if ($goal === null) {
            return;
        }
        $this->as($this->people[$goal->user_id]['user'])->postJson("/api/v1/goals/{$goal->id}/restore")
            ->assertOk()->assertJsonPath('data.archived', false);
        unset($this->runsWhenArchived[$goal->id]);
    }

    private function resume(): void
    {
        $goal = $this->pickGoal();
        if ($goal === null) {
            return;
        }
        $response = $this->plan($this->people[$goal->user_id]['user'], $goal->id, expectOk: false);
        $response->assertStatus($goal->archived_at === null ? 200 : 409);
    }

    // --- değişmezler ---

    private function assertInvariants(): void
    {
        foreach ($this->people as $id => $p) {
            // Transfer, geri alma ve katkı hesapların toplamını değiştirmez.
            $this->assertSame($this->openingTotal[$id], array_sum($this->balances($id)), $this->trace("Kullanıcı {$id} toplam bakiyesi"));
        }

        foreach (Goal::all() as $goal) {
            $this->assertSame(
                (int) DB::table('goal_contributions')->where('goal_id', $goal->id)->sum('amount_minor'),
                $goal->current_amount->minor,
                $this->trace("Hedef {$goal->id} toplamı katkılarla uyuşmuyor"),
            );
            if (isset($this->runsWhenArchived[$goal->id])) {
                $this->assertSame(
                    $this->runsWhenArchived[$goal->id],
                    DB::table('goal_autosave_runs')->where('goal_id', $goal->id)->count(),
                    $this->trace("Arşivdeki hedef {$goal->id} için otomatik birikim çalıştı"),
                );
            }
        }

        $this->assertSame(0, DB::table('goal_autosave_runs')->select('goal_id', 'period')->groupBy('goal_id', 'period')
            ->havingRaw('COUNT(*) > 1')->count(), $this->trace('Aynı ay iki kez'));

        foreach (DB::table('goal_autosave_runs')->get() as $run) {
            $goal = DB::table('goals')->find($run->goal_id);
            $contribution = $run->goal_contribution_id ? DB::table('goal_contributions')->find($run->goal_contribution_id) : null;
            $transfer = $run->transfer_id ? DB::table('transfers')->find($run->transfer_id) : null;
            $label = "Çalışma {$run->id} ({$run->period}, {$run->status})";

            if ($run->status !== 'saved' || $run->reversed_at !== null) {
                $this->assertNull($contribution, $this->trace("{$label}: bağlı katkı kalmamalı"));
                $this->assertNull($transfer, $this->trace("{$label}: bağlı transfer kalmamalı"));

                continue;
            }
            // Para ayrılmış ve geri alınmamış: katkı her zaman, transfer planda hesap varsa var.
            $this->assertNotNull($contribution, $this->trace("{$label}: katkısı kayıp"));
            $this->assertSame([$run->goal_id, (int) $run->amount_minor], [$contribution->goal_id, (int) $contribution->amount_minor], $this->trace("{$label}: katkı"));
            $this->assertNotNull($transfer, $this->trace("{$label}: transferi kayıp"));
            $this->assertSame([$goal->user_id, (int) $run->amount_minor], [$transfer->user_id, (int) $transfer->amount_minor], $this->trace("{$label}: transfer başka kullanıcıya ya da tutara bağlı"));
        }
    }

    // --- yardımcılar ---

    private function as(User $user): static
    {
        return $this->actingAs($user);
    }

    private function plan(User $user, int $goal, bool $expectOk = true): TestResponse
    {
        $p = $this->people[$user->id];
        $response = $this->as($user)->putJson("/api/v1/goals/{$goal}/autosave", [
            'mode' => 'fixed', 'amount' => (string) ($this->random->getInt(1, 30) * 100), 'day' => 15,
            'from_account_id' => $p['bank']->id, 'to_account_id' => $p['savings']->id,
        ]);
        if ($expectOk) {
            $response->assertOk();
        }

        return $response;
    }

    private function pickGoal(): ?Goal
    {
        $ids = Goal::orderBy('id')->pluck('id')->all();

        return $ids === [] ? null : Goal::findOrFail($ids[$this->random->getInt(0, count($ids) - 1)]);
    }

    private function pickRun(bool $onlyReversible = false): ?GoalAutosaveRun
    {
        $query = GoalAutosaveRun::orderBy('id');
        if ($onlyReversible) {
            $query->where('status', 'saved')->whereNull('reversed_at');
        }
        $ids = $query->pluck('id')->all();

        return $ids === [] ? null : GoalAutosaveRun::findOrFail($ids[$this->random->getInt(0, count($ids) - 1)]);
    }

    /** @return array{0: int, 1: int} [banka, birikim] kuruş */
    private function balances(int $userId): array
    {
        $accounts = app(AccountService::class);

        return [
            $accounts->balanceOf($this->people[$userId]['bank']->refresh())->minor,
            $accounts->balanceOf($this->people[$userId]['savings']->refresh())->minor,
        ];
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        return [
            'goals' => DB::table('goals')->orderBy('id')->get(['id', 'current_amount_minor', 'archived_at'])->map(fn ($r) => (array) $r)->all(),
            'contributions' => DB::table('goal_contributions')->orderBy('id')->pluck('amount_minor', 'id')->all(),
            'transfers' => DB::table('transfers')->orderBy('id')->pluck('amount_minor', 'id')->all(),
            'runs' => DB::table('goal_autosave_runs')->orderBy('id')->get(['id', 'transfer_id', 'goal_contribution_id', 'reversed_at'])->map(fn ($r) => (array) $r)->all(),
            'audit' => AuditLog::count(),
        ];
    }

    private function failingAudit(string $type): AuditLogger
    {
        return new class($type) extends AuditLogger
        {
            public function __construct(private string $failOn) {}

            public function updated(string $type, Model $model, array $before, ?string $action = null, ?int $userId = null): ?AuditLog
            {
                $this->maybeFail($type);

                return parent::updated($type, $model, $before, $action, $userId);
            }

            public function deleted(string $type, Model $model, array $before, ?int $userId = null): AuditLog
            {
                $this->maybeFail($type);

                return parent::deleted($type, $model, $before, $userId);
            }

            private function maybeFail(string $type): void
            {
                if ($type === $this->failOn) {
                    throw new RuntimeException("yapay hata: {$type}");
                }
            }
        };
    }

    private function trace(string $message): string
    {
        return $message."\nAdımlar:\n".implode("\n", array_slice($this->log, -25));
    }
}
