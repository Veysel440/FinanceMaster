<?php

namespace App\Services\Splits;

use App\Support\SharedReads;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Kategori toplamlarının bölme düzeltmesi (ADR 0038).
 *
 * Kategoriye göre toplam alan sorgular işlem tablosunu eskisi gibi toplar:
 * tutarın tamamı ana kategoridedir. Buradan gelen satırlar eklenince ayrılan
 * her pay ana kategoriden eksi, kendi kategorisinde artı olur. İki satırın
 * toplamı sıfırdır; genel, günlük ve aylık toplamlar değişemez.
 *
 * Büyük tablo ikinci kez okunmaz: yalnızca bölünmüş işlemlere bakılır.
 */
final class SplitMoves
{
    /**
     * @param  int|list<int>  $userIds
     * @param  Closure(Builder): mixed  $scope  `transactions` sütunlarıyla süzgeç ve ek gruplama.
     * @return Collection<int, \stdClass> Seçilen ek sütunlarla birlikte category_id, category_name, total.
     */
    public static function rows(int|array $userIds, Closure $scope): Collection
    {
        // Ortak okumada, hiç bölünmüş işlemi olmayan kullanıcı için tek yoklama yeter.
        if (is_int($userIds) && SharedReads::active() && ! SharedReads::get('splits:'.$userIds, fn () => DB::table('transaction_splits')->where('user_id', $userIds)->exists())) {
            return new Collection;
        }
        $query = DB::table('transaction_splits')
            ->join('transactions', 'transactions.id', '=', 'transaction_splits.transaction_id')
            ->join('categories', 'categories.id', '=', 'transaction_splits.category_id')
            ->whereIn('transaction_splits.user_id', (array) $userIds)
            // Aynı koşul işlemde de yazılır: dar dönemde okuma (user_id, date) dizininden başlayabilir.
            ->whereIn('transactions.user_id', (array) $userIds)
            ->groupBy('transactions.category_id', 'transaction_splits.category_id', 'categories.name')
            ->selectRaw('transactions.category_id as from_id, transaction_splits.category_id as category_id, categories.name as category_name, SUM(transaction_splits.amount_minor) as total');
        $scope($query);

        $rows = new Collection;
        foreach ($query->get() as $row) {
            $from = clone $row;
            $from->category_id = $row->from_id;
            // Ana kategorinin adı çağıranın kendi satırından bilinir.
            $from->category_name = null;
            $from->total = -(int) $row->total;
            $rows->push($from, $row);
        }

        return $rows;
    }
}
