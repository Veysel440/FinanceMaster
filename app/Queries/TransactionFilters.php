<?php

namespace App\Queries;

use App\Models\Category;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * İşlem listesi ve dışa aktarma için ortak filtreler. Liste ile indirilen dosya
 * aynı kuralla süzülür: ekranda görünenle dosyadaki satırlar ayrışmaz.
 *
 * Sütunlar tablo adıyla yazılır: dışa aktarma kategori ve hesap tablolarını
 * birleştirir, `accounts.type` ile `transactions.type` karışmamalı.
 * Sorgu çağıranın kullanıcı koşuluyla başlar; buradaki hiçbir filtre başka
 * kullanıcının satırını getiremez (kategori ve hesap kimliği yalnızca daraltır).
 */
final class TransactionFilters
{
    /**
     * @param  Builder<Transaction>  $query
     * @param  array{type?: string|null, category_id?: int|string|null, account_id?: int|string|null, project_id?: int|string|null, without_project?: bool|int|string|null, q?: string|null, from?: string|null, to?: string|null}  $filters
     * @return Builder<Transaction>
     */
    public static function apply(Builder $query, int $userId, array $filters): Builder
    {
        if (! empty($filters['type'])) {
            $query->where('transactions.type', $filters['type']);
        }

        if (! empty($filters['category_id'])) {
            self::inCategories($query, $userId, [(int) $filters['category_id']]);
        }

        if (! empty($filters['account_id'])) {
            $query->where('transactions.account_id', (int) $filters['account_id']);
        }

        if (! empty($filters['project_id'])) {
            $query->where('transactions.project_id', (int) $filters['project_id']);
        }

        if (! empty($filters['without_project'])) {
            // Ters kayıt tek başına projeye bağlanmaz; asıl işlemi izler.
            $query->whereNull('transactions.project_id')->where('transactions.amount_minor', '>', 0);
        }

        if (! empty($filters['q'])) {
            // LIKE joker karakterleri aranan metnin parçası sayılır.
            $term = '%'.addcslashes(trim($filters['q']), '\%_').'%';
            // Kategori adı işlem satırı başına değil, bir kez aranır.
            $categoryIds = Category::where(fn ($q) => $q->where('user_id', $userId)->orWhere('is_default', true))
                ->where('name', 'like', $term)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $query->where(function ($q) use ($term, $userId, $categoryIds) {
                $q->where('transactions.description', 'like', $term);
                if ($categoryIds !== []) {
                    $q->orWhere(fn ($c) => self::inCategories($c, $userId, $categoryIds));
                }
            });
        }

        // `date` sütunu DATE türünde: düz karşılaştırma whereDate ile aynı
        // sonucu verir ve dizini kullanabilir (whereDate işlev sarar).
        if (! empty($filters['from'])) {
            $query->where('transactions.date', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->where('transactions.date', '<=', $filters['to']);
        }

        return $query;
    }

    /**
     * Ana kategorisi ya da paylarından biri verilen kategorilerde olan işlemler
     * (ADR 0038). Payı olmayan kullanıcıda sorgu eskisi gibi tek koşuldur.
     *
     * @param  Builder<Transaction>  $query
     * @param  list<int>  $categoryIds
     */
    private static function inCategories(Builder $query, int $userId, array $categoryIds): void
    {
        $shares = DB::table('transaction_splits')->where('user_id', $userId)->whereIn('category_id', $categoryIds);
        if (! (clone $shares)->exists()) {
            $query->whereIn('transactions.category_id', $categoryIds);

            return;
        }
        $query->where(fn ($q) => $q
            ->whereIn('transactions.category_id', $categoryIds)
            ->orWhereIn('transactions.id', $shares->select('transaction_id')));
    }
}
