<?php

namespace App\Services\Goals;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Exceptions\DomainConflict;
use App\Models\Account;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalAutosaveRun;
use App\Services\AuditLogger;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Otomatik birikim planının kurulması, değiştirilmesi, durdurulması (ADR 0025). */
final class GoalAutosavePlans
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array{mode: string, amount?: string|int|float, percent?: string|int|float, day: int, from_account_id?: int|null, to_account_id?: int|null, paused?: bool}  $data
     */
    public function save(Goal $goal, array $data, ?CarbonImmutable $today = null): GoalAutosave
    {
        $today ??= BusinessDate::today();

        return DB::transaction(function () use ($goal, $data, $today) {
            $currency = Currency::from($goal->currency);
            $from = isset($data['from_account_id']) ? (int) $data['from_account_id'] : null;
            $to = isset($data['to_account_id']) ? (int) $data['to_account_id'] : null;
            $this->ensureAccounts($goal, $currency, $from, $to);

            // Kilit sırası çalıştırıcı ve arşivlemeyle aynı: plan → hedef.
            $plan = GoalAutosave::where('goal_id', $goal->id)->lockForUpdate()->first()
                ?? new GoalAutosave(['user_id' => $goal->user_id, 'goal_id' => $goal->id]);
            if (Goal::whereKey($goal->id)->lockForUpdate()->value('archived_at') !== null) {
                throw new DomainConflict('goal_archived', 'Hedef arşivde. Otomatik birikim için önce hedefi arşivden çıkar.');
            }
            $before = $plan->exists ? $this->audit->snapshot($plan) : null;
            $wasPaused = $plan->exists && $plan->paused_at !== null;
            $pause = (bool) ($data['paused'] ?? false);

            if (! $pause && $goal->remaining()->isZero()) {
                throw ValidationException::withMessages(['mode' => 'Bu hedefe zaten ulaşıldı; otomatik birikime gerek yok.']);
            }

            $fixed = $data['mode'] === GoalAutosave::FIXED;
            $plan->fill([
                'mode' => $data['mode'],
                'amount_minor' => $fixed ? Money::of($data['amount'] ?? 0, $currency)->minor : null,
                'percent_bp' => $fixed ? null : (int) bcmul((string) ($data['percent'] ?? 0), '100', 0),
                'day' => (int) $data['day'],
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

    /** Transfer hesapları kart olmamalı ve hedefle aynı para biriminde olmalı. */
    private function ensureAccounts(Goal $goal, Currency $currency, ?int $from, ?int $to): void
    {
        if ($from === null && $to === null) {
            return;
        }

        $accounts = Account::where('user_id', $goal->user_id)->whereIn('id', [$from, $to])->active()->get(['id', 'type', 'currency']);
        foreach (['from_account_id' => $from, 'to_account_id' => $to] as $field => $id) {
            $account = $accounts->firstWhere('id', $id);
            if ($account === null || $account->isCreditCard()) {
                throw ValidationException::withMessages([$field => 'Otomatik birikim için kredi kartı olmayan, aktif bir hesap seç.']);
            }
            if ($account->currency !== $currency->value) {
                throw ValidationException::withMessages([$field => "Hesabın para birimi hedefinkiyle ({$currency->value}) aynı olmalı."]);
            }
        }
    }
}
