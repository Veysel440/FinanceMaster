<?php

namespace App\Services\Goals;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Exceptions\DomainConflict;
use App\Models\Account;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalAutosaveRun;
use App\Notifications\GoalAutosaveNotification;
use App\Services\AuditLogger;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Otomatik birikim planının kurulması, değiştirilmesi, durdurulması (ADR 0025). */
final class GoalAutosavePlans
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array{mode: string, amount?: string|int|float, percent?: string|int|float, day: int, moves_money?: bool, from_account_id?: int|null, to_account_id?: int|null, paused?: bool}  $data
     */
    public function save(Goal $goal, array $data, ?CarbonImmutable $today = null): GoalAutosave
    {
        $today ??= BusinessDate::today();

        return DB::transaction(function () use ($goal, $data, $today) {
            $currency = Currency::from($goal->currency);

            // Kilit sırası çalıştırıcı, arşivleme ve hesap silmeyle aynı: plan → hedef → hesaplar.
            $plan = GoalAutosave::where('goal_id', $goal->id)->lockForUpdate()->first()
                ?? new GoalAutosave(['user_id' => $goal->user_id, 'goal_id' => $goal->id]);
            if (Goal::whereKey($goal->id)->lockForUpdate()->value('archived_at') !== null) {
                throw new DomainConflict('goal_archived', __('errors.goal.archivedAutosave'));
            }
            $before = $plan->exists ? $this->audit->snapshot($plan) : null;
            $wasPaused = $plan->exists && $plan->paused_at !== null;
            $pause = (bool) ($data['paused'] ?? false);
            [$moves, $from, $to] = $this->accounts($plan, $data, $pause);
            $this->ensureAccounts($goal, $currency, $from, $to);

            if (! $pause && $goal->remaining()->isZero()) {
                throw ValidationException::withMessages(['mode' => __('errors.goal.reached')]);
            }

            $fixed = $data['mode'] === GoalAutosave::FIXED;
            $plan->fill([
                'mode' => $data['mode'],
                'amount_minor' => $fixed ? Money::of($data['amount'] ?? 0, $currency)->minor : null,
                'percent_bp' => $fixed ? null : (int) bcmul((string) ($data['percent'] ?? 0), '100', 0),
                'day' => (int) $data['day'],
                'moves_money' => $moves,
                'from_account_id' => $from,
                'to_account_id' => $to,
            ]);

            if (! $plan->exists) {
                // Hedefin önceki (silinmiş) planının işlediği aylar yeni planda yeniden açılmaz.
                $plan->last_period = GoalAutosaveRun::where('goal_id', $goal->id)->max('period');
                // Günü bu ay geçmişse ilk birikim gelecek ay: kurulur kurulmaz para taşınmaz.
                $plan->next_run_on = GoalAutosave::nextRun($plan->day, $today, $plan->last_period, catchUp: false);
            } elseif ($plan->isDirty('day') || ($wasPaused && ! $pause)) {
                // Gün değişikliği ya da yeniden başlatma: işlenmemiş bu ay kaybolmaz
                // (günü geçtiyse bugün çalışır); işlenmiş ay ikinci kez açılmaz.
                $plan->next_run_on = GoalAutosave::nextRun($plan->day, $today, $plan->last_period);
            }
            $plan->paused_at = $pause ? ($plan->paused_at ?? now()->toImmutable()) : null;
            $plan->save();

            $before === null
                ? $this->audit->created('goal_autosave', $plan)
                : $this->audit->updated('goal_autosave', $plan, $before);

            return $plan;
        });
    }

    public function remove(Goal $goal): bool
    {
        return DB::transaction(function () use ($goal) {
            $plan = GoalAutosave::where('goal_id', $goal->id)->lockForUpdate()->first();
            if ($plan === null) {
                return false;
            }
            $before = $this->audit->snapshot($plan);
            $plan->delete();
            $this->audit->deleted('goal_autosave', $plan, $before);

            return true;
        });
    }

    /**
     * Silinecek hesabı kullanan planları durdurur ve sahibine bildirir. Hesap
     * bağı burada kopar; planın para taşıma niyeti kalır (ADR 0045).
     */
    public function accountRemoved(Account $account): void
    {
        foreach ($this->lockUsing($account) as $plan) {
            $before = $this->audit->snapshot($plan);
            foreach (['from_account_id', 'to_account_id'] as $field) {
                if ($plan->getAttribute($field) === $account->id) {
                    $plan->setAttribute($field, null);
                }
            }
            $wasRunning = $plan->paused_at === null;
            $plan->moves_money = true;
            $plan->last_status = GoalAutosave::ACCOUNT_UNAVAILABLE;
            $plan->paused_at ??= now()->toImmutable();
            $plan->save();
            $this->audit->updated('goal_autosave', $plan, $before);

            $goal = $plan->goal;
            if ($wasRunning && $goal !== null) {
                $plan->user?->notify(new GoalAutosaveNotification(GoalAutosave::ACCOUNT_UNAVAILABLE, $goal->id, $goal->title, '0', $goal->currency, false));
            }
        }
    }

    /** @return Collection<int, GoalAutosave> Hesabı kullanan planlar, kilitli. */
    public function lockUsing(Account $account): Collection
    {
        return GoalAutosave::where('user_id', $account->user_id)
            ->where(fn ($q) => $q->where('from_account_id', $account->id)->orWhere('to_account_id', $account->id))
            ->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * Hesapsız istek yalnız katkı planıdır. Hesabı silinmiş transfer planında
     * ise belirsizdir: kullanıcı `moves_money: false` demedikçe plan sessizce
     * dönüşmez; duraklatmada bağ olduğu gibi kalır, sürdürmede hesap istenir.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: bool, 1: int|null, 2: int|null} [para taşır mı, kaynak, birikim hesabı]
     */
    private function accounts(GoalAutosave $plan, array $data, bool $pause): array
    {
        $from = isset($data['from_account_id']) ? (int) $data['from_account_id'] : null;
        $to = isset($data['to_account_id']) ? (int) $data['to_account_id'] : null;
        $moves = $data['moves_money'] ?? ($from !== null || $plan->needsAccounts());
        if (! $moves) {
            return [false, null, null];
        }
        if ($from === null) {
            if (! $pause || ! $plan->needsAccounts()) {
                throw ValidationException::withMessages(['from_account_id' => __('goals.autosave.error.accounts')]);
            }

            return [true, $plan->from_account_id, $plan->to_account_id];
        }

        return [true, $from, $to];
    }

    /** Transfer hesapları kart olmamalı ve hedefle aynı para biriminde olmalı. */
    private function ensureAccounts(Goal $goal, Currency $currency, ?int $from, ?int $to): void
    {
        if ($from === null && $to === null) {
            return;
        }

        // Paylaşımlı kilit: hesap, plan kaydedilirken silinemez ve türü değişemez.
        $accounts = Account::where('user_id', $goal->user_id)->whereIn('id', [$from, $to])->active()->orderBy('id')->sharedLock()->get(['id', 'type', 'currency']);
        foreach (array_filter(['from_account_id' => $from, 'to_account_id' => $to]) as $field => $id) {
            $account = $accounts->firstWhere('id', $id);
            if ($account === null || $account->isCreditCard()) {
                throw ValidationException::withMessages([$field => __('errors.goal.autosaveAccount')]);
            }
            if ($account->currency !== $currency->value) {
                throw ValidationException::withMessages([$field => __('Hesabın para birimi hedefinkiyle (:currency) aynı olmalı.', ['currency' => $currency->value])]);
            }
        }
    }
}
