<?php

namespace App\Actions\Transactions;

use App\Domain\Money\Money;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\TransactionSplit;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * İşlemin bölme paylarını yazar (ADR 0038). İşlem satırı kilitliyken, aynı
 * veritabanı işlemi içinde çağrılır. Kural tek yerdedir: payların toplamı
 * tutardan küçüktür, her kategori bir kez geçer, ana kategori pay olamaz.
 */
class SyncTransactionSplits
{
    /** Ana kategori dışında en çok pay. */
    public const MAX = 10;

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<int, array{category_id: int|string, amount: string|int|float}>|null  $wanted  Null: paylar değişmez, yalnızca işlemin yeni hâliyle tutarlılığı denetlenir.
     */
    public function handle(Transaction $transaction, ?array $wanted): void
    {
        $before = $this->stored($transaction);
        if ($wanted === null && $before === []) {
            return;
        }

        $after = $wanted === null ? $before : $this->parse($wanted);
        $this->check($transaction, $after, $wanted !== null);

        $this->write($transaction, $after);
    }

    /**
     * Denetlenmiş payları yazar.
     *
     * @param  array<int, int>  $after  Kategori → kuruş.
     */
    public function write(Transaction $transaction, array $after): void
    {
        $before = $this->stored($transaction);
        ksort($after);
        if ($after === $before) {
            return;
        }

        $removed = array_keys(array_diff_key($before, $after));
        if ($removed !== []) {
            TransactionSplit::where('transaction_id', $transaction->id)->whereIn('category_id', $removed)->delete();
        }
        if ($after !== []) {
            DB::table('transaction_splits')->upsert(array_map(fn (int $categoryId) => [
                'user_id' => $transaction->user_id,
                'transaction_id' => $transaction->id,
                'category_id' => $categoryId,
                'amount_minor' => $after[$categoryId],
            ], array_keys($after)), ['transaction_id', 'category_id'], ['amount_minor']);
        }
        $transaction->unsetRelation('splits');
        $this->audit->record('transaction.split', 'transaction', $transaction, ['splits' => $before], ['splits' => $after]);
    }

    /** @return array<int, int> Kategori → kuruş, kategori sırasıyla. */
    public function stored(Transaction $transaction): array
    {
        return TransactionSplit::where('transaction_id', $transaction->id)->orderBy('category_id')
            ->pluck('amount_minor', 'category_id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * @param  array<int, array{category_id: int|string, amount: string|int|float}>  $wanted
     * @return array<int, int>
     */
    private function parse(array $wanted): array
    {
        $shares = [];
        foreach (array_values($wanted) as $i => $row) {
            $categoryId = (int) $row['category_id'];
            if (isset($shares[$categoryId])) {
                $this->fail("splits.{$i}.category_id", 'duplicate');
            }
            $shares[$categoryId] = Money::parseMinor($row['amount']);
        }

        return $shares;
    }

    /** @param  array<int, int>  $shares */
    private function check(Transaction $transaction, array $shares, bool $changed): void
    {
        if ($shares === []) {
            return;
        }
        if (count($shares) > self::MAX) {
            $this->fail('splits', 'tooMany');
        }
        if (isset($shares[(int) $transaction->category_id])) {
            $this->fail('category_id', 'mainTaken');
        }
        if (min($shares) <= 0) {
            $this->fail('splits', 'positive');
        }
        // Ana kategoriye en az bir kuruş kalır; kalmıyorsa o kategori ana kategori olmalı.
        if (array_sum($shares) >= $transaction->amount->minor) {
            $this->fail($changed ? 'splits' : 'amount', 'overflow');
        }
        if ($changed) {
            $own = Category::whereIn('id', array_keys($shares))
                ->where(fn ($q) => $q->where('user_id', $transaction->user_id)->orWhere('is_default', true))
                ->count();
            if ($own !== count($shares)) {
                $this->fail('splits', 'category');
            }
        }
    }

    private function fail(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => __('transactions.split.error.'.$key, ['max' => self::MAX])]);
    }
}
