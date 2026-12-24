<?php

namespace App\Actions\Transactions;

use App\Domain\Money\Money;
use App\Exceptions\DomainConflict;
use App\Exceptions\ReversalConflict;
use App\Models\Transaction;
use App\Services\AuditLogger;
use App\Services\FinancialLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Harcamayı silmeden geri alır: ona bağlı, eksi tutarlı bir gider yazar
 * (ADR 0071). Asıl işlem ve onu kapsayan mutabakat değişmez; bakiye ve
 * harcama toplamları iptal gününde düşer.
 *
 * Tutar en çok henüz geri alınmamış tutar kadardır. Asıl işlem kilitliyken
 * denetlenir: aynı anda gelen iki iptalin toplamı işlemi aşamaz.
 */
final class ReverseTransaction
{
    public function __construct(
        private AuditLogger $audit,
        private FinancialLogger $log,
        private SyncReversals $sync,
    ) {}

    /** @throws DomainConflict */
    public function handle(Transaction $original, Money $amount, CarbonImmutable $on, ReversalReason $reason): Transaction
    {
        $reversal = DB::transaction(function () use ($original, $amount, $on, $reason) {
            $locked = Transaction::whereKey($original->id)->lockForUpdate()->firstOrFail();
            if (($managed = $locked->managedBy()) !== null) {
                throw $managed;
            }
            if ($locked->isReversal() || $locked->type !== 'expense') {
                throw ReversalConflict::notReversible();
            }
            if ($on->toDateString() < $locked->date->toDateString()) {
                throw ReversalConflict::beforeOriginal();
            }
            // Kilitli okuma: bekleyen ikinci istek, birincinin yazdığı ters kaydı görür.
            $reversed = (int) $locked->reversals()->lockForUpdate()->get(['amount_minor'])->sum('amount_minor');
            $remaining = $locked->amount->plus(Money::ofMinor($reversed, $locked->amount->currency));
            if (! $amount->isPositive() || $amount->compare($remaining) > 0) {
                throw ReversalConflict::exceedsRemaining();
            }

            $reversal = Transaction::create([
                'user_id' => $locked->user_id,
                'account_id' => $locked->account_id,
                'reverses_transaction_id' => $locked->id,
                'type' => 'expense',
                'amount' => $amount->negate(),
                'date' => $on->toDateString(),
                'source' => $reason->source(),
                ...$locked->only(SyncReversals::FIELDS),
            ]);
            $this->audit->created('transaction', $reversal);
            $this->audit->record('transaction.reversed', 'transaction', $locked, [], [
                'reversal_id' => $reversal->id, 'amount_minor' => $reversal->amount->minor, 'reason' => $reason->value,
            ]);
            $this->sync->handle([$locked->id]);

            return $reversal;
        });

        $this->log->transactionCreated($reversal->user_id, $reversal->id, $reversal->type, $reversal->currency, $reversal->category_id);

        return $reversal;
    }
}
