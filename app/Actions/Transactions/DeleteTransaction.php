<?php

namespace App\Actions\Transactions;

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

    public function handle(Transaction $transaction): void
    {
        DB::transaction(function () use ($transaction) {
            $before = $this->audit->snapshot($transaction);
            $shares = $this->splits->stored($transaction);
            if ($shares !== []) {
                $before['splits'] = $shares;
            }
            $transaction->delete();
            $this->audit->deleted('transaction', $transaction, $before);
        });

        $this->log->transactionDeleted($transaction->user_id, $transaction->id);
    }
}
