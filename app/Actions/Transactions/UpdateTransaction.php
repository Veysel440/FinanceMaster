<?php

namespace App\Actions\Transactions;

use App\Domain\Money\Money;
use App\Exceptions\ReversalConflict;
use App\Models\Transaction;
use App\Services\AuditLogger;
use App\Services\BudgetService;
use App\Services\FinancialLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UpdateTransaction
{
    use RecordsTransactionEffects;

    public function __construct(
        private BudgetService $budgets,
        private AuditLogger $audit,
        private FinancialLogger $log,
        private SyncTransactionSplits $splits,
        private SyncReversals $reversals,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function handle(Transaction $transaction, array $data): Transaction
    {
        DB::transaction(function () use ($transaction, $data) {
            // Eşzamanlı iki düzenleme birbirinin değişikliğini sessizce ezmesin:
            // kilitli satır yeniden okunur, denetim kaydı ve fark taze satırdan
            // çıkar (bellekteki eski kopyadan değil).
            $locked = Transaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            // sync: true kullanılmaz: Laravel önce eşitler, sonra dönüştürücü
            // önbelleğini siler; önbellekteki eski tutar yeni satırın üstüne yazılırdı.
            $transaction->setRawAttributes($locked->getAttributes());
            $transaction->syncOriginal();

            $managed = $transaction->managedBy();
            if ($managed !== null && $this->touchesManaged($transaction, $data)) {
                throw $managed;
            }
            if ($transaction->isReversal()) {
                throw ReversalConflict::managed();
            }
            $reversed = $transaction->reversals()->lockForUpdate()->exists();
            if ($reversed && $this->touchesManaged($transaction, $data)) {
                throw ReversalConflict::hasReversal();
            }

            $before = $this->audit->snapshot($transaction);
            $transaction->update(Arr::except($data, 'splits'));
            $this->audit->updated('transaction', $transaction, $before);

            // "splits" hiç gönderilmediyse paylar korunur; null ya da boş liste bölmeyi kaldırır.
            $this->splits->handle($transaction, array_key_exists('splits', $data) ? $data['splits'] ?? [] : null);
            if ($reversed) {
                $this->reversals->handle([$transaction->id]);
            }

            $this->deliverAlertsAfterCommit($this->budgets->recordCrossedThresholds($transaction, array_keys($this->splits->stored($transaction))));
        });

        $this->log->transactionUpdated($transaction->user_id, $transaction->id, $data);

        return $transaction;
    }

    /**
     * Taksit işleminin tutarı, tarihi, türü ve hesabı plandan gelir; elle
     * değişirse plan toplamı ve kart ekstresi bozulur. İptal edilen işlemde de
     * aynı alanlar kilitlidir. Kategori ve açıklama serbest.
     *
     * @param  array<string, mixed>  $data
     */
    private function touchesManaged(Transaction $transaction, array $data): bool
    {
        return (array_key_exists('amount', $data) && Money::parseMinor($data['amount']) !== $transaction->amount->minor)
            || (array_key_exists('type', $data) && $data['type'] !== $transaction->type)
            || (array_key_exists('account_id', $data) && (int) $data['account_id'] !== $transaction->account_id)
            || (array_key_exists('date', $data) && CarbonImmutable::parse((string) $data['date'])->toDateString() !== $transaction->date->toDateString());
    }
}
