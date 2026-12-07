<?php

namespace App\Services\Categorization;

use App\Models\Transaction;

/**
 * Açıklamadan kategori önerisi: kullanıcının geçmiş kayıtlarından öğrenir.
 * Elle kayıtta (yazarken) ve ekstre içe aktarmada aynı kurallar kullanılır.
 */
class CategorySuggester
{
    /** Taranan en yeni işlem sayısı. */
    public const HISTORY = 1000;

    /** Büyük/küçük ve Türkçe harf farkları tek biçime indirilir. */
    private const FOLD = [
        'İ' => 'i', 'I' => 'i', 'ı' => 'i',
        'Ç' => 'c', 'ç' => 'c', 'Ğ' => 'g', 'ğ' => 'g', 'Ö' => 'o', 'ö' => 'o',
        'Ş' => 's', 'ş' => 's', 'Ü' => 'u', 'ü' => 'u',
    ];

    public function history(int $userId): CategoryHistory
    {
        $entries = [];
        $seen = [];

        // En yeniden eskiye: aynı açıklamada en son kullanılan kategori kazanır.
        Transaction::where('user_id', $userId)
            ->whereNotNull('description')
            ->latest('date')->latest('id')
            ->limit(self::HISTORY)
            ->get(['description', 'type', 'category_id'])
            ->each(function (Transaction $t) use (&$entries, &$seen) {
                $text = self::normalize($t->description);
                $key = $t->type.'|'.$text;
                if ($text === '' || isset($seen[$key])) {
                    return;
                }
                $seen[$key] = true;
                $entries[] = ['text' => $text, 'type' => (string) $t->type, 'category_id' => (int) $t->category_id];
            });

        return new CategoryHistory($entries);
    }

    /** "MİGROS ŞUBE 1234 *4567" → "migros sube". Rakamlar ve noktalama atılır. */
    public static function normalize(?string $description): string
    {
        if ($description === null) {
            return '';
        }
        // Bankalar Türkçe harfleri tutarsız yazar (MİGROS ŞUBE / MIGROS SUBE / Migros Şube):
        // i/ı birleştirilir, ç ğ ö ş ü sade karşılığına indirilir.
        $text = mb_strtolower(strtr($description, self::FOLD));
        $text = (string) preg_replace('/[^\p{L}\s]+/u', ' ', $text);

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
