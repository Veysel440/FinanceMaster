<?php

namespace App\Queries;

use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;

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
     * @param  array{type?: string|null, category_id?: int|string|null, account_id?: int|string|null, q?: string|null, from?: string|null, to?: string|null}  $filters
     * @return Builder<Transaction>
     */
    public static function apply(Builder $query, array $filters): Builder
    {
        if (! empty($filters['type'])) {
            $query->where('transactions.type', $filters['type']);
        }

        if (! empty($filters['category_id'])) {
            $query->where('transactions.category_id', (int) $filters['category_id']);
        }

        if (! empty($filters['account_id'])) {
            $query->where('transactions.account_id', (int) $filters['account_id']);
        }

        if (! empty($filters['q'])) {
            // LIKE joker karakterleri aranan metnin parçası sayılır.
            $term = '%'.addcslashes(trim($filters['q']), '\%_').'%';
            $query->where(fn ($q) => $q
                ->where('transactions.description', 'like', $term)
                ->orWhereHas('category', fn ($c) => $c->where('categories.name', 'like', $term)));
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
}
