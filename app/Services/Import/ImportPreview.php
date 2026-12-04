<?php

namespace App\Services\Import;

use App\Models\Account;
use App\Models\Transaction;
use App\Services\Categorization\CategorySuggester;

/**
 * Ayrıştırılmış ekstre satırlarını hesaptaki kayıtlarla karşılaştırır:
 *
 * - Tekrar: aynı hesapta aynı gün, aynı tür ve tutarda kayıt zaten varsa
 *   satır `duplicate` işaretlenir (önizlemede varsayılan olarak atlanır).
 *   Sayarak eşleşir: hesapta bir, dosyada iki aynı kahve varsa yalnızca
 *   biri tekrar sayılır.
 * - Kategori önerisi: CategorySuggester (aynı açıklama, yoksa ilk kelime).
 */
class ImportPreview
{
    public function __construct(private CategorySuggester $suggester) {}

    /**
     * @param  list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null}>  $rows
     * @return list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null, duplicate: bool, category_id: int|null}>
     */
    public function annotate(Account $account, array $rows): array
    {
        $existing = $this->existingCounts($account, $rows);
        $history = $this->suggester->history($account->user_id);

        return array_map(function (array $row) use (&$existing, $history) {
            $duplicate = false;
            if ($row['error'] === null) {
                $key = $this->key($row['date'], $row['type'], $row['amount']);
                if (($existing[$key] ?? 0) > 0) {
                    $existing[$key]--;
                    $duplicate = true;
                }
            }

            // Ekstre satırı tam metindir: önek eşleşmesi (yazarken öneri) burada anlamsız.
            $match = $history->match($row['description'], $row['type']);
            $category = $match !== null && $match['match'] !== 'prefix' ? $match['category_id'] : null;

            return [...$row, 'duplicate' => $duplicate, 'category_id' => $category];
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
}
