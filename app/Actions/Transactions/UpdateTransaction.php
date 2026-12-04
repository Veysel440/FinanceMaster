<?php

namespace App\Actions\Transactions;

use App\Models\Transaction;
use App\Services\AuditLogger;
use App\Services\BudgetService;
use App\Services\FinancialLogger;
use Illuminate\Support\Facades\DB;

class UpdateTransaction
{
    use RecordsTransactionEffects;

    public function __construct(
        private BudgetService $budgets,
        private AuditLogger $audit,
        private FinancialLogger $log,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function handle(Transaction $transaction, array $data): Transaction
    {
        DB::transaction(function () use ($transaction, $data) {
            // Eşzamanlı iki düzenleme birbirinin değişikliğini sessizce ezmesin.
            Transaction::whereKey($transaction->id)->lockForUpdate()->first();

            $before = $this->audit->snapshot($transaction);
            $transaction->update($data);
            $this->audit->updated('transaction', $transaction, $before);

            $this->deliverAlertsAfterCommit($this->budgets->recordCrossedThresholds($transaction));
        });

        $this->log->transactionUpdated($transaction->user_id, $transaction->id, $data);

        return $transaction;
    }
}
