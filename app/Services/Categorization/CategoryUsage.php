<?php

namespace App\Services\Categorization;

use Illuminate\Support\Facades\DB;

/**
 * Hangi kategorilerin kayıtlarca kullanıldığını tek sorguda bulur.
 *
 * Silmeyi engelleyen her tablo (veritabanında ON DELETE RESTRICT) burada
 * listelenir. Satır satır altı "exists" sorgusu yerine kategori kimlikleri
 * UNION ile tek seferde toplanır; liste sayfası kategori sayısından bağımsız
 * olarak tek sorgu yapar.
 */
final class CategoryUsage
{
    /** category_id sütunu RESTRICT ile kategoriye bağlı tablolar. */
    public const TABLES = ['transactions', 'budgets', 'recurring_rules', 'installment_plans', 'transaction_rules', 'transaction_splits', 'loans'];

    /**
     * @param  list<int>  $categoryIds
     * @return array<int, true> Kullanılan kategori kimlikleri (anahtar olarak).
     */
    public function inUse(array $categoryIds): array
    {
        if ($categoryIds === []) {
            return [];
        }

        $query = null;
        foreach (self::TABLES as $table) {
            $part = DB::table($table)->select('category_id')->whereIn('category_id', $categoryIds);
            $query = $query === null ? $part : $query->union($part);
        }

        // UNION (ALL değil) yinelenenleri zaten atar.
        return array_fill_keys(array_map('intval', $query->pluck('category_id')->all()), true);
    }
}
