<?php

namespace App\Services\Import;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Transaction;
use App\Services\Categorization\CategorySuggester;
use App\Services\Rules\TransactionRules;

/**
 * Ayrıştırılmış ekstre satırlarını hesaptaki kayıtlarla karşılaştırır:
 *
 * - Tekrar: aynı hesapta aynı gün, aynı tür ve tutarda kayıt zaten varsa
 *   satır `duplicate` işaretlenir (önizlemede varsayılan olarak atlanır).
 *   Sayarak eşleşir: hesapta bir, dosyada iki aynı kahve varsa yalnızca
 *   biri tekrar sayılır.
 * - Kategori: önce kullanıcının kuralları (ADR 0019; uyan kural açıklamayı
 *   da temizleyebilir), kural yoksa CategorySuggester (aynı açıklama, yoksa
 *   ilk kelime).
 */
class ImportPreview
{
    public function __construct(
        private CategorySuggester $suggester,
        private TransactionRules $rules,
    ) {}

    /**
     * @param  list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null}>  $rows
     * @return list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null, duplicate: bool, category_id: int|null, rule_id: int|null, original_description: string|null}>
     */
    public function annotate(Account $account, array $rows): array
    {
        $existing = $this->existingCounts($account, $rows);
        $history = $this->suggester->history($account->user_id);
        $rules = $this->rules->forUser($account->user_id);
        $currency = Currency::from($account->currency);

        return array_map(function (array $row) use (&$existing, $history, $rules, $account, $currency) {
            $duplicate = false;
            if ($row['error'] === null) {
                $key = $this->key($row['date'], $row['type'], $row['amount']);
                if (($existing[$key] ?? 0) > 0) {
                    $existing[$key]--;
                    $duplicate = true;
                }
            }

            $amount = $row['amount'] === null ? null : Money::of($row['amount'], $currency);
            $rule = $row['error'] === null ? $rules->match($row['description'], $row['type'], $account->id, $amount) : null;
            if ($rule !== null) {
                return [
                    ...$row,
                    'description' => $rule->rename_to ?? $row['description'],
                    'duplicate' => $duplicate,
                    'category_id' => $rule->category_id,
                    'rule_id' => (int) $rule->id,
                    'original_description' => $rule->rename_to !== null ? $row['description'] : null,
                ];
            }

            // Ekstre satırı tam metindir: önek eşleşmesi (yazarken öneri) burada anlamsız.
            $match = $history->match($row['description'], $row['type']);
            $category = $match !== null && $match['match'] !== 'prefix' ? $match['category_id'] : null;

            return [...$row, 'duplicate' => $duplicate, 'category_id' => $category, 'rule_id' => null, 'original_description' => null];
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
