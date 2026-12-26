<?php

namespace App\Actions\Transactions;

use App\Domain\Money\Money;
use App\Exceptions\DomainConflict;
use App\Exceptions\ReversalConflict;
use App\Models\Transaction;
use App\Services\AuditLogger;
use App\Services\FinancialLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Harcamayı silmeden geri alır: ona bağlı, eksi tutarlı bir gider yazar
 * (ADR 0071). Asıl işlem ve onu kapsayan mutabakat değişmez; bakiye ve
 * harcama toplamları iptal gününde düşer.
 *
 * Tutar en çok henüz geri alınmamış tutar kadardır. Asıl işlem kilitliyken
 * denetlenir: aynı anda gelen iki iptalin toplamı işlemi aşamaz.
 *
 * İade zaten gelir olarak kayıtlıysa yeni kayıt yazılmaz, o gelir ters kayda
 * çevrilir (fromIncome): para iki kez girmez, bakiye ve SMS izi aynı kalır.
 */
final class ReverseTransaction
{
    /** Bir harcamaya en çok bu kadar ters kayıt bağlanır: harcama değişince hepsi yeniden yazılır (SyncReversals). */
    public const MAX = 50;

    public function __construct(
        private AuditLogger $audit,
        private FinancialLogger $log,
        private SyncReversals $sync,
    ) {}

    /** @throws DomainConflict */
    public function handle(Transaction $original, Money $amount, CarbonImmutable $on, ReversalReason $reason): Transaction
    {
        $reversal = DB::transaction(function () use ($original, $amount, $on, $reason) {
            $locked = $this->lock($original);
            $this->ensureReversible($locked, $amount, $on);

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
            $this->finish($locked, $reversal, $reason);

            return $reversal;
        });

        $this->log->transactionCreated($reversal->user_id, $reversal->id, $reversal->type, $reversal->currency, $reversal->category_id);

        return $reversal;
    }

    /**
     * Doğrulanmış iade isteği (RefundTransactionRequest).
     *
     * @param  array{income_transaction_id?: int|string|null, amount?: string|int|float|null, date?: string|null}  $data
     *
     * @throws DomainConflict
     */
    public function refund(Transaction $original, array $data): Transaction
    {
        return isset($data['income_transaction_id'])
            ? $this->fromIncome($original, Transaction::where('user_id', $original->user_id)->findOrFail((int) $data['income_transaction_id']))
            : $this->handle($original, Money::of($data['amount'], $original->amount->currency), CarbonImmutable::parse((string) $data['date']), ReversalReason::Refund);
    }

    /**
     * Gelir olarak kaydedilmiş iadeyi harcamaya bağlar; tutar ve tarih gelirinkidir.
     *
     * @throws DomainConflict
     */
    public function fromIncome(Transaction $original, Transaction $income): Transaction
    {
        return DB::transaction(function () use ($original, $income) {
            $locked = $this->lock($original);
            $income = $this->lock($income);
            if ($income->type !== 'income' || $income->user_id !== $locked->user_id || $income->account_id !== $locked->account_id
                || $income->recurring_rule_id !== null || $income->managedBy() !== null) {
                throw ReversalConflict::notARefund();
            }
            $this->ensureReversible($locked, $income->amount, CarbonImmutable::parse($income->date));

            $before = $this->audit->snapshot($income);
            $income->fill([
                'type' => 'expense',
                'amount' => $income->amount->negate(),
                'reverses_transaction_id' => $locked->id,
                ...$locked->only(SyncReversals::FIELDS),
            ])->save();
            $this->audit->updated('transaction', $income, $before);
            $this->finish($locked, $income, ReversalReason::Refund);

            return $income;
        }, attempts: 3); // İki satır kilitlenir: kilitlenme yeniden denenir.
    }

    /**
     * Harcamanın iadesi olabilecek gelirler: aynı hesap, harcamadan sonra, kalan
     * tutarı aşmayan. Tutarı kalana eşit olan önce, sonra yeniden eskiye.
     *
     * @return Collection<int, Transaction>
     */
    public static function incomesFor(Transaction $original, int $limit = 20): Collection
    {
        $remaining = $original->amount->minor - $original->reversedMinor();

        return Transaction::where('user_id', $original->user_id)->where('account_id', $original->account_id)->where('type', 'income')
            ->where('date', '>=', $original->date->toDateString())->where('amount_minor', '<=', $remaining)->whereNull('recurring_rule_id')
            ->orderByRaw('amount_minor = ? DESC', [$remaining])->orderByDesc('date')->orderByDesc('id')->limit($limit)->get();
    }

    private function lock(Transaction $transaction): Transaction
    {
        return Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
    }

    /** @throws DomainConflict */
    private function ensureReversible(Transaction $locked, Money $amount, CarbonImmutable $on): void
    {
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
        $reversals = $locked->reversals()->lockForUpdate()->get(['amount_minor']);
        $remaining = $locked->amount->plus(Money::ofMinor((int) $reversals->sum('amount_minor'), $locked->amount->currency));
        if (! $amount->isPositive() || $amount->compare($remaining) > 0) {
            throw ReversalConflict::exceedsRemaining();
        }
        if ($reversals->count() >= self::MAX) {
            throw ReversalConflict::tooMany(self::MAX);
        }
    }

    private function finish(Transaction $original, Transaction $reversal, ReversalReason $reason): void
    {
        $this->audit->record('transaction.reversed', 'transaction', $original, [], [
            'reversal_id' => $reversal->id, 'amount_minor' => $reversal->amount->minor, 'reason' => $reason->value,
        ]);
        $this->sync->handle([$original->id]);
    }
}
