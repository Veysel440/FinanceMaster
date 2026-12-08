<?php

namespace App\Actions\Transactions;

use App\Models\Transaction;
use App\Services\AuditLogger;
use App\Services\BudgetService;
use App\Services\FinancialLogger;
use Illuminate\Support\Facades\DB;

/**
 * Gelir/gider kaydı. İşlem, denetim kaydı ve bütçe uyarısı (outbox) tek
 * veritabanı işleminde yazılır; bildirim commit'ten sonra gider.
 */
class CreateTransaction
{
    use RecordsTransactionEffects;

    public function __construct(
        private BudgetService $budgets,
        private AuditLogger $audit,
        private FinancialLogger $log,
    ) {}

    /** @param  array{account_id?: int|null, category_id: int, type: string, amount: string|int|float, date: string, description?: string|null, source?: string, recurring_rule_id?: int|null, recurring_occurrence_on?: string|null}  $data */
    public function handle(int $userId, array $data): Transaction
    {
        $transaction = DB::transaction(function () use ($userId, $data) {
            $transaction = Transaction::create([...$data, 'user_id' => $userId]);

            $this->audit->created('transaction', $transaction);
            $this->deliverAlertsAfterCommit($this->budgets->recordCrossedThresholds($transaction));

            return $transaction;
        });

        $this->log->transactionCreated(
            $transaction->user_id,
            $transaction->id,
            $transaction->type,
            $transaction->amount->toDecimal(),
            $transaction->currency,
            $transaction->category_id,
        );

        return $transaction;
    }
}
