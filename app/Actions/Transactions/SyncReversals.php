<?php

namespace App\Actions\Transactions;

use App\Domain\Money\MoneyAllocator;
use App\Models\Transaction;
use App\Services\AuditLogger;

/**
 * Ters kayıtların kategorisi, projesi, açıklaması ve bölme payları asıl
 * işleminkini izler (ADR 0071): kategorisi değişen harcamanın iptali eski
 * kategoride eksi olarak kalmaz. Asıl işlemi değiştiren yol, aynı veritabanı
 * işlemi içinde çağırır.
 */
final class SyncReversals
{
    /** Asıl işlemden gelen alanlar. */
    public const FIELDS = ['category_id', 'expense_class', 'project_id', 'description'];

    public function __construct(
        private AuditLogger $audit,
        private SyncTransactionSplits $splits,
    ) {}

    /** @param  list<int>  $originalIds */
    public function handle(array $originalIds): void
    {
        if ($originalIds === []) {
            return;
        }
        $reversals = Transaction::whereIn('reverses_transaction_id', $originalIds)->orderBy('id')->lockForUpdate()->get()->groupBy('reverses_transaction_id');
        if ($reversals->isEmpty()) {
            return;
        }
        foreach (Transaction::whereIn('id', $reversals->keys())->get() as $original) {
            // Kategori → henüz geri alınmamış pay; ana kategori başta.
            $shares = $this->splits->stored($original);
            $left = [$original->category_id => $original->amount->minor - array_sum($shares)] + $shares;
            foreach ($reversals[$original->id] as $reversal) {
                $before = $this->audit->snapshot($reversal);
                $reversal->fill($original->only(self::FIELDS));
                if ($reversal->isDirty()) {
                    $reversal->save();
                    $this->audit->updated('transaction', $reversal, $before);
                }

                // Kalan paylar oranında dağıtılır: tutarın tamamı geri alınınca her pay kuruşuna kapanır.
                $parts = array_combine(array_keys($left), MoneyAllocator::split($reversal->amount->minor, array_values($left)));
                foreach ($parts as $categoryId => $minor) {
                    $left[$categoryId] += $minor;
                }
                unset($parts[$original->category_id]);
                $this->splits->write($reversal, array_filter($parts));
            }
        }
    }
}
