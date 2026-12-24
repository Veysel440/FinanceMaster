<?php

namespace App\Actions\Recurring;

use App\Actions\Transactions\CreateTransaction;
use App\Domain\Money\Currency;
use App\Domain\Money\IntegerMath;
use App\Domain\Money\Money;
use App\Exceptions\DomainConflict;
use App\Models\Account;
use App\Models\Project;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Services\AuditLogger;
use App\Services\Insights\SpendingAnomalies;
use App\Services\Planning\RecurringMatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Kuralın bir tekrarını kapatır (ADR 0054): bekleyen faturayı ya da henüz günü
 * gelmemiş sıradaki tekrarı. Kapanan tekrarı zamanlayıcı bir daha yazmaz.
 * Kural satırı kilitlenir; aynı tekrarı kapatan ikinci istek çakışma alır.
 */
class SettleOccurrence
{
    /** Değişken tutarlı kuralın tahmini, son bu kadar ödemenin ortalamasıdır. */
    public const ESTIMATE_FROM = 3;

    public function __construct(private CreateTransaction $create, private AuditLogger $audit) {}

    /** Bekleyen ya da sıradaki tekrarı gerçek tutarla işlem olarak yazar. */
    public function pay(int $userId, int $ruleId, string $dueOn, string $amount, string $date): Transaction
    {
        return DB::transaction(function () use ($userId, $ruleId, $dueOn, $amount, $date) {
            $rule = $this->claim($userId, $ruleId, $dueOn);
            if (! Account::whereKey($rule->account_id)->active()->exists()) {
                throw new DomainConflict('account_archived', __('errors.recurring.archived'));
            }
            $transaction = $this->create->handle($userId, [
                'account_id' => $rule->account_id,
                'category_id' => $rule->category_id,
                'type' => $rule->type,
                'amount' => $amount,
                'date' => $date,
                'description' => $rule->description,
                'recurring_rule_id' => $rule->id,
                'recurring_occurrence_on' => $dueOn,
                'project_id' => Project::idFor($rule->project, $date),
            ]);
            $this->learn([$rule->id]);

            return $transaction;
        }, attempts: 3); // Ekstre içe aktarma hesabı önce kilitler: kilitlenme yeniden denenir.
    }

    /**
     * Kullanıcının elle yazdığı gideri bekleyen tekrarın ödemesi yapar: yeni işlem
     * yazılmaz, eskisinin tutarı ve günü değişmez (ADR 0063).
     */
    public function link(int $userId, int $ruleId, string $dueOn, int $transactionId): Transaction
    {
        return DB::transaction(function () use ($userId, $ruleId, $dueOn, $transactionId) {
            $rule = $this->claim($userId, $ruleId, $dueOn);
            $due = CarbonImmutable::parse($dueOn);
            $transaction = Transaction::whereKey($transactionId)->where('user_id', $userId)->whereNull('recurring_rule_id')
                ->where('account_id', $rule->account_id)->where('type', $rule->type)->where('currency', $rule->currency)->whereIn('source', SpendingAnomalies::SOURCES)
                ->whereBetween('date', [$due->subDays(RecurringMatcher::DAYS)->toDateString(), $due->addDays(RecurringMatcher::DAYS)->toDateString()])
                ->tap(fn ($q) => Transaction::standing($q->getQuery()))
                ->lockForUpdate()->first() ?? throw new DomainConflict('payment_not_matching', __('errors.recurring.notMatching'));
            $before = $this->audit->snapshot($transaction);
            $transaction->forceFill([
                'recurring_rule_id' => $rule->id, 'recurring_occurrence_on' => $dueOn,
                'project_id' => $transaction->project_id ?? Project::idFor($rule->project, $transaction->date->toDateString()),
            ])->save();
            $this->audit->updated('transaction', $transaction, $before);
            $this->learn([$rule->id]);

            return $transaction;
        }, attempts: 3);
    }

    /** Bu dönem fatura gelmedi: bekleyen tekrar işlem yazılmadan kapanır. */
    public function skip(int $userId, int $ruleId, string $dueOn): void
    {
        DB::transaction(fn () => $this->claim($userId, $ruleId, $dueOn), attempts: 3);
    }

    /**
     * Tekrarı kapatır; işlemi çağıran yazar. Açık bir veritabanı işlemi içinde çağrılmalıdır.
     *
     * @throws DomainConflict Tekrar bu arada yazılmış, atlanmış ya da kural silinmişse.
     */
    public function claim(int $userId, int $ruleId, string $dueOn): RecurringRule
    {
        $rule = RecurringRule::whereKey($ruleId)->where('user_id', $userId)->lockForUpdate()->first();
        $waiting = $rule !== null && RecurringPending::where('recurring_rule_id', $rule->id)->where('due_on', $dueOn)->delete() > 0;
        if ($rule === null || (! $waiting && ($rule->isPaused() || $rule->next_run_on?->toDateString() !== $dueOn))) {
            throw new DomainConflict('occurrence_settled', __('errors.recurring.settled'));
        }
        if (! $waiting) {
            $rule->occurrence_count++;
            $rule->save(); // next_run_on yeniden hesaplanır.
        }

        return $rule;
    }

    /**
     * Değişken tutarlı kuralların tutarını son ödemelerin ortalamasına getirir;
     * takvim, tahmin ve hatırlatma bu tutarı "yaklaşık" kullanır.
     *
     * @param  list<int>  $ruleIds
     */
    public function learn(array $ruleIds): void
    {
        foreach (RecurringRule::whereIn('id', $ruleIds)->where('amount_varies', true)->orderBy('id')->get() as $rule) {
            $recent = $rule->transactions()->where('currency', $rule->currency)->latest('recurring_occurrence_on')->limit(self::ESTIMATE_FROM)->pluck('amount_minor');
            if ($recent->isNotEmpty()) {
                $rule->amount = Money::ofMinor(IntegerMath::mulDiv((int) $recent->sum(), 1, $recent->count()), Currency::from($rule->currency));
                $rule->save();
            }
        }
    }
}
