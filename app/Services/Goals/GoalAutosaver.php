<?php

namespace App\Services\Goals;

use App\Actions\Goals\RecordGoalContribution;
use App\Actions\Transfers\CreateTransfer;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalAutosaveRun;
use App\Models\Transaction;
use App\Services\AccountService;
use App\Services\Planning\PaymentReminders;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Otomatik birikimin bir ayını çalıştırır (ADR 0025). Plan ve hedef satırı
 * kilitlenir; katkı, transfer, çalışma kaydı ve planın sonraki günü tek DB
 * işleminde yazılır. Aynı plan aynı gün iki kez çalıştırılsa da ikincisi
 * vadesi gelmemiş planı görür ve hiçbir şey yazmaz.
 */
final class GoalAutosaver
{
    public function __construct(
        private RecordGoalContribution $contributions,
        private CreateTransfer $transfers,
        private AccountService $accounts,
    ) {}

    /**
     * @param  (callable(GoalAutosave, Goal, GoalAutosaveRun): void)|null  $after  Aynı DB işleminde çalışır (bildirim gibi).
     * @return GoalAutosaveRun|null Vadesi gelmemiş, durdurulmuş, silinmiş ya da başkasının planında null.
     */
    public function run(int $planId, int $userId, CarbonImmutable $today, ?callable $after = null): ?GoalAutosaveRun
    {
        return DB::transaction(function () use ($planId, $userId, $today, $after) {
            $plan = GoalAutosave::whereKey($planId)->where('user_id', $userId)->lockForUpdate()->first();
            // Tarihler gün olarak karşılaştırılır: sütun UTC gece yarısı, bugün iş saat diliminde.
            if ($plan === null || $plan->paused_at !== null || $plan->next_run_on->toDateString() > $today->toDateString()) {
                return null;
            }

            // Hedefin işlenmiş son ayı, kilitle aynı sorguda ((hedef, ay) dizininden).
            $goal = Goal::whereKey($plan->goal_id)
                ->select('goals.*')
                ->selectSub(GoalAutosaveRun::selectRaw('MAX(period)')->whereColumn('goal_id', 'goals.id'), 'autosaved_until')
                ->lockForUpdate()->firstOrFail();
            $done = $goal->getAttribute('autosaved_until');
            $goal->offsetUnset('autosaved_until');

            // Arşivlenmiş hedef (arşivleme planı zaten durdurur; doğrudan yazılmış
            // ya da yarışta kalmış plan için): hiçbir şey yazılmaz, plan durur.
            if ($goal->isArchived()) {
                $plan->paused_at = now()->toImmutable();
                $plan->save();

                return null;
            }
            $period = $plan->next_run_on->format('Y-m');

            // Bir ay bir kez, hedef için: silinip yeniden kurulan ya da doğrudan yazılmış
            // planın ayı başka bir planla zaten işlenmişse hiçbir şey yazılmaz, plan ileri alınır.
            if ($done !== null && $period <= $done) {
                $plan->last_period = max((string) $plan->last_period, $done);
                $plan->next_run_on = GoalAutosave::nextRun($plan->day, $today, $plan->last_period);
                $plan->save();

                return null;
            }

            $currency = Currency::from($goal->currency);
            [$status, $amount, $accounts] = $this->decide($plan, $goal, $currency);

            $contributionId = $transferId = null;
            if ($status === GoalAutosave::SAVED) {
                $decimal = Money::ofMinor($amount, $currency)->toDecimal();
                if ($accounts !== null) {
                    // Hesaplar decide() içinde kilitlendi; transfer aynı kilitle yazılır.
                    $transferId = $this->transfers->createLockedInTransaction($plan->user_id, $accounts[0], $accounts[1], [
                        'amount' => $decimal,
                        'date' => $today->toDateString(),
                        // Başlık kullanıcı girdisi: kontrol/yön karakterleri atılır, kısaltılır.
                        'description' => 'Otomatik birikim: '.PaymentReminders::title($goal->title),
                    ])->id;
                }
                // Hedef bu işlemde zaten kilitli.
                $contributionId = $this->contributions->addToLocked($goal, [
                    'amount' => $decimal,
                    'date' => $today->toDateString(),
                    'note' => 'Otomatik birikim',
                ])->id;
            }

            $run = GoalAutosaveRun::create([
                'goal_id' => $goal->id,
                'goal_autosave_id' => $plan->id,
                'period' => $period,
                'status' => $status,
                'amount_minor' => $status === GoalAutosave::SAVED ? $amount : 0,
                'goal_contribution_id' => $contributionId,
                'transfer_id' => $transferId,
                'ran_on' => $today->toDateString(),
            ]);

            $plan->last_period = $period;
            $plan->last_status = $status;
            $plan->next_run_on = GoalAutosave::nextRun($plan->day, $today, $period);
            if (in_array($status, [GoalAutosave::COMPLETED, GoalAutosave::ACCOUNT_UNAVAILABLE], true)) {
                $plan->paused_at = now()->toImmutable();
            }
            $plan->save();

            if ($after !== null) {
                $after($plan, $goal, $run);
            }

            return $run;
        });
    }

    /**
     * Durum, ayrılacak tutar (alt birim) ve transfer için kilitli [kaynak, hedef] hesaplar.
     *
     * @return array{0: string, 1: int, 2: array{0: Account, 1: Account}|null}
     */
    private function decide(GoalAutosave $plan, Goal $goal, Currency $currency): array
    {
        $remaining = $goal->remaining()->minor;
        if ($remaining <= 0) {
            return [GoalAutosave::COMPLETED, 0, null];
        }

        $accounts = null;
        if ($plan->movesMoney()) {
            $accounts = $this->lockAccounts($plan, $currency);
            if ($accounts === null) {
                return [GoalAutosave::ACCOUNT_UNAVAILABLE, 0, null];
            }
        }

        $amount = min($remaining, $plan->mode === GoalAutosave::PERCENT
            ? $this->percentOfIncome($plan, $currency)
            : (int) $plan->amount_minor);
        if ($amount <= 0) {
            return [GoalAutosave::NOTHING, 0, null];
        }

        if ($accounts !== null && $this->accounts->balanceOf($accounts[0])->minor < $amount) {
            return [GoalAutosave::INSUFFICIENT, $amount, null];
        }

        return [GoalAutosave::SAVED, $amount, $accounts];
    }

    /**
     * İki hesabı kimlik sırasıyla kilitler (CreateTransfer ile aynı sıra).
     * Kullanıcının, aktif, kart olmayan ve hedefle aynı para birimindeki iki
     * ayrı hesabı değilse null.
     *
     * @return array{0: Account, 1: Account}|null [kaynak, hedef]
     */
    private function lockAccounts(GoalAutosave $plan, Currency $currency): ?array
    {
        if ($plan->from_account_id === null || $plan->to_account_id === null || $plan->from_account_id === $plan->to_account_id) {
            return null;
        }

        $accounts = Account::where('user_id', $plan->user_id)
            ->whereIn('id', [$plan->from_account_id, $plan->to_account_id])
            ->orderBy('id')->lockForUpdate()->get();
        $usable = $accounts->filter(fn (Account $a) => ! $a->isArchived() && ! $a->isCreditCard() && $a->currency === $currency->value);

        return $usable->count() === 2
            ? [$usable->firstWhere('id', $plan->from_account_id), $usable->firstWhere('id', $plan->to_account_id)]
            : null;
    }

    /** Yüzdeli planın sıradaki çalışmada ayıracağı tutar. */
    public function percentOfIncome(GoalAutosave $plan, Currency $currency): int
    {
        return intdiv($this->incomeBefore($plan, $currency) * (int) $plan->percent_bp, 10000);
    }

    /** Çalışma ayından önceki takvim ayının geliri (kart hesapları hariç: iade gelir değildir). */
    private function incomeBefore(GoalAutosave $plan, Currency $currency): int
    {
        $month = $plan->next_run_on->subMonthNoOverflow();

        return (int) Transaction::where('user_id', $plan->user_id)
            ->where('type', 'income')
            ->where('currency', $currency->value)
            ->whereBetween('date', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])
            ->whereIn('account_id', Account::where('user_id', $plan->user_id)->where('type', '!=', Account::CREDIT_CARD)->select('id'))
            ->sum('amount_minor');
    }
}
