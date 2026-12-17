<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Single entry-point for every event with financial meaning: transactions,
 * budget overruns, goal progress. Writes JSON to the 'financial' channel
 * (90-day retention) and stamps every record with the current request_id
 * so it can be cross-referenced with api.log and auth.log entries.
 */
class FinancialLogger
{
    private function context(array $extra): array
    {
        return array_merge([
            'request_id' => app()->bound('request_id') ? app('request_id') : null,
            'timestamp' => now()->toIso8601String(),
        ], $extra);
    }

    public function transactionCreated(
        int $userId,
        int $transactionId,
        string $type,
        string $amount,
        string $currency,
        int $categoryId
    ): void {
        Log::channel('financial')->info('TRANSACTION_CREATED', $this->context([
            'user_id' => $userId,
            'transaction_id' => $transactionId,
            'type' => $type,
            'amount' => $amount,
            'currency' => $currency,
            'category_id' => $categoryId,
        ]));
    }

    /** Ekstre içe aktarma: satır başına değil, içe aktarma başına tek satır. */
    public function transactionsImported(int $userId, int $accountId, int $count, string $currency): void
    {
        Log::channel('financial')->info('TRANSACTIONS_IMPORTED', $this->context([
            'user_id' => $userId,
            'account_id' => $accountId,
            'count' => $count,
            'currency' => $currency,
        ]));
    }

    public function transactionUpdated(int $userId, int $transactionId, array $changes): void
    {
        Log::channel('financial')->info('TRANSACTION_UPDATED', $this->context([
            'user_id' => $userId,
            'transaction_id' => $transactionId,
            'changes' => $changes,
        ]));
    }

    public function transactionRuleApplied(int $userId, int $ruleId, int $count): void
    {
        Log::channel('financial')->info('TRANSACTION_RULE_APPLIED', $this->context([
            'user_id' => $userId,
            'rule_id' => $ruleId,
            'count' => $count,
        ]));
    }

    public function transferCreated(int $userId, int $transferId, ?int $fromAccountId, ?int $toAccountId, string $amount, string $currency): void
    {
        Log::channel('financial')->info('TRANSFER_CREATED', $this->context([
            'user_id' => $userId,
            'transfer_id' => $transferId,
            'from_account_id' => $fromAccountId,
            'to_account_id' => $toAccountId,
            'amount' => $amount,
            'currency' => $currency,
        ]));
    }

    public function transferDeleted(int $userId, int $transferId): void
    {
        Log::channel('financial')->warning('TRANSFER_DELETED', $this->context([
            'user_id' => $userId,
            'transfer_id' => $transferId,
        ]));
    }

    public function transactionDeleted(int $userId, int $transactionId): void
    {
        Log::channel('financial')->warning('TRANSACTION_DELETED', $this->context([
            'user_id' => $userId,
            'transaction_id' => $transactionId,
        ]));
    }

    public function budgetExceeded(
        int $userId,
        int $budgetId,
        string $limit,
        string $spent,
        string $percentage
    ): void {
        Log::channel('financial')->warning('BUDGET_EXCEEDED', $this->context([
            'user_id' => $userId,
            'budget_id' => $budgetId,
            'limit' => $limit,
            'spent' => $spent,
            'percentage' => $percentage,
        ]));
    }
}
