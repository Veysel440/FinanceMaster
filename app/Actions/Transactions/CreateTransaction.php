<?php

namespace App\Actions\Transactions;

use App\Models\Transaction;
use App\Services\AuditLogger;
use App\Services\BudgetService;
use App\Services\FinancialLogger;
use Illuminate\Support\Arr;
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
        private SyncTransactionSplits $splits,
    ) {}

    /** @param  array{account_id?: int|null, category_id: int, type: string, amount: string|int|float, date: string, description?: string|null, source?: string, recurring_rule_id?: int|null, recurring_occurrence_on?: string|null, loan_id?: int|null, term_deposit_id?: int|null, zakat_payment_id?: int|null, project_id?: int|null, splits?: list<array{category_id: int|string, amount: string|int|float}>|null}  $data */
    public function handle(int $userId, array $data): Transaction
    {
        $transaction = DB::transaction(function () use ($userId, $data) {
            $transaction = Transaction::create([...Arr::except($data, 'splits'), 'user_id' => $userId]);

            $this->audit->created('transaction', $transaction);
            if (! empty($data['splits'])) {
                $this->splits->handle($transaction, $data['splits']);
            }
            $this->deliverAlertsAfterCommit($this->budgets->recordCrossedThresholds($transaction, array_map(intval(...), array_column($data['splits'] ?? [], 'category_id'))));

            return $transaction;
        });

        $this->log->transactionCreated(
            $transaction->user_id,
            $transaction->id,
            $transaction->type,
            $transaction->currency,
            $transaction->category_id,
        );

        return $transaction;
    }
}
