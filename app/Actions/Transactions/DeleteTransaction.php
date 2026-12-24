<?php

namespace App\Actions\Transactions;

use App\Exceptions\ReversalConflict;
use App\Models\Transaction;
use App\Services\AuditLogger;
use App\Services\FinancialLogger;
use Illuminate\Support\Facades\DB;

class DeleteTransaction
{
    public function __construct(
        private AuditLogger $audit,
        private FinancialLogger $log,
        private SyncTransactionSplits $splits,
    ) {}

    /** @throws ReversalConflict İşlemin ters kaydı varsa. */
    public function handle(Transaction $transaction, DeletionReason $reason = DeletionReason::Manual): void
    {
        DB::transaction(function () use ($transaction, $reason) {
            // Ters kayıt yazan da asıl satırı kilitler: arada yazılan iptal burada görülür.
            Transaction::whereKey($transaction->id)->lockForUpdate()->first();
            if ($transaction->reversals()->lockForUpdate()->exists()) {
                throw ReversalConflict::hasReversal();
            }
            $before = $this->audit->snapshot($transaction);
            $shares = $this->splits->stored($transaction);
            if ($shares !== []) {
                $before['splits'] = $shares;
            }
            $transaction->delete();
            $this->audit->deleted('transaction', $transaction, [...$before, 'deletion_reason' => $reason->value]);
        });

        $this->log->transactionDeleted($transaction->user_id, $transaction->id);
    }
}
