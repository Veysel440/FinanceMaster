<?php

namespace App\Services\Import;

use App\Models\Account;
use App\Models\Transaction;

/**
 * Ayrıştırılmış ekstre satırlarını hesaptaki kayıtlarla karşılaştırır:
 *
 * - Tekrar: aynı hesapta aynı gün, aynı tür ve tutarda kayıt zaten varsa
 *   satır `duplicate` işaretlenir (önizlemede varsayılan olarak atlanır).
 *   Sayarak eşleşir: hesapta bir, dosyada iki aynı kahve varsa yalnızca
 *   biri tekrar sayılır.
 * - Kategori önerisi: kullanıcı aynı açıklamaya daha önce hangi kategoriyi
 *   verdiyse o; tam eşleşme yoksa açıklamanın ilk kelimesi (ör. "MİGROS").
 */
class ImportPreview
{
    /** Öneri için taranan en yeni işlem sayısı. */
    private const HISTORY = 1000;

    /**
     * @param  list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null}>  $rows
     * @return list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null, duplicate: bool, category_id: int|null}>
     */
    public function annotate(Account $account, array $rows): array
    {
        $existing = $this->existingCounts($account, $rows);
        [$exact, $firstWord] = $this->categoryHistory($account->user_id);

        return array_map(function (array $row) use (&$existing, $exact, $firstWord) {
            $duplicate = false;
            if ($row['error'] === null) {
                $key = $this->key($row['date'], $row['type'], $row['amount']);
                if (($existing[$key] ?? 0) > 0) {
                    $existing[$key]--;
                    $duplicate = true;
                }
            }

            $normalized = self::normalizeDescription($row['description']);
            $category = $exact[$normalized] ?? $firstWord[self::firstWord($normalized)] ?? null;

            return [...$row, 'duplicate' => $duplicate, 'category_id' => $normalized === '' ? null : $category];
        }, $rows);
    }

    /**
     * @param  list<array{date: string|null, error: string|null}>  $rows
     * @return array<string, int>
     */
    private function existingCounts(Account $account, array $rows): array
    {
        $dates = array_filter(array_column(array_filter($rows, fn ($r) => $r['error'] === null), 'date'));
        if ($dates === []) {
            return [];
        }

        $counts = [];
        Transaction::where('account_id', $account->id)
            ->whereBetween('date', [min($dates), max($dates)])
            ->get(['date', 'type', 'amount_minor', 'currency'])
            ->each(function (Transaction $t) use (&$counts) {
                $key = $this->key($t->date->format('Y-m-d'), $t->type, $t->amount->toDecimal());
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            });

        return $counts;
    }

    private function key(?string $date, ?string $type, ?string $amount): string
    {
        return "{$date}|{$type}|{$amount}";
    }

    /** @return array{0: array<string, int>, 1: array<string, int>} */
    private function categoryHistory(int $userId): array
    {
        $exact = [];
        $firstWord = [];

        // En yeniden eskiye: ilk görülen (en son kullanılan) kategori kazanır.
        Transaction::where('user_id', $userId)
            ->whereNotNull('description')
            ->latest('date')->latest('id')
            ->limit(self::HISTORY)
            ->get(['description', 'category_id'])
            ->each(function (Transaction $t) use (&$exact, &$firstWord) {
                $normalized = self::normalizeDescription($t->description);
                if ($normalized === '') {
                    return;
                }
                $exact[$normalized] ??= $t->category_id;
                $word = self::firstWord($normalized);
                if (mb_strlen($word) >= 4) {
                    $firstWord[$word] ??= $t->category_id;
                }
            });

        return [$exact, $firstWord];
    }

    /** "MİGROS ŞUBE 1234 *4567" → "migros sube". Rakamlar ve noktalama atılır. */
    public static function normalizeDescription(?string $description): string
    {
        if ($description === null) {
            return '';
        }
        // Bankalar Türkçe harfleri tutarsız yazar (MIGROS / MİGROS / Migros): i ve ı birleştirilir.
        $text = mb_strtolower(strtr($description, ['İ' => 'i', 'I' => 'i', 'ı' => 'i']));
        $text = (string) preg_replace('/[^\p{L}\s]+/u', ' ', $text);

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }

    private static function firstWord(string $normalized): string
    {
        return explode(' ', $normalized)[0];
    }
}
