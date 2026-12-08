<?php

namespace App\Services\Import;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\InstallmentPlan;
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
 * - Taksit: açıklamada "3/12" gibi bir taksit varsa ve kartta aynı taksit
 *   sayılı, o taksidin tutarı aynı olan bir plan varsa satır tekrar sayılır
 *   (ADR 0018, 0020): taksit plandan yazılır ya da yazılacaktır, ekstreden
 *   ikinci kez girmemeli. Tarih bakılmaz; banka taksidi kesim gününde,
 *   uygulama vadesinde yazabilir.
 * - Kategori: önce kullanıcının kuralları (ADR 0019; uyan kural açıklamayı
 *   da temizleyebilir), kural yoksa CategorySuggester (aynı açıklama, yoksa
 *   ilk kelime).
 */
class ImportPreview
{
    /** "3/12", "(3/12)", "3 / 12": taksit no / taksit sayısı. */
    private const INSTALLMENT = '/(?<![\d\/.])(\d{1,2})\s*\/\s*(\d{1,2})(?![\d\/.])/';

    public function __construct(
        private CategorySuggester $suggester,
        private TransactionRules $rules,
    ) {}

    /**
     * @param  list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null}>  $rows
     * @return list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null, duplicate: bool, duplicate_reason: 'same_day'|'installment'|null, installment: array{number: int, count: int}|null, category_id: int|null, rule_id: int|null, original_description: string|null}>
     */
    public function annotate(Account $account, array $rows): array
    {
        $rows = array_map(fn (array $row) => [...$row, 'installment' => $this->installmentOf($row)], $rows);

        $existing = $this->existingCounts($account, $rows);
        $planned = $this->plannedInstallments($account, $rows);
        $history = $this->suggester->history($account->user_id);
        $rules = $this->rules->forUser($account->user_id);
        $currency = Currency::from($account->currency);

        return array_map(function (array $row) use (&$existing, &$planned, $history, $rules, $account, $currency) {
            $reason = null;
            if ($row['error'] === null) {
                $key = $this->key($row['date'], $row['type'], $row['amount']);
                $installmentKey = $row['installment'] === null ? null
                    : $row['installment']['number'].'/'.$row['installment']['count'].'|'.$row['amount'];
                if (($existing[$key] ?? 0) > 0) {
                    $existing[$key]--;
                    $reason = 'same_day';
                    // Aynı kayıt iki yoldan sayılmasın.
                    if ($installmentKey !== null && ($planned[$installmentKey] ?? 0) > 0) {
                        $planned[$installmentKey]--;
                    }
                } elseif ($installmentKey !== null && $row['type'] === 'expense' && ($planned[$installmentKey] ?? 0) > 0) {
                    $planned[$installmentKey]--;
                    $reason = 'installment';
                }
            }

            $base = [...$row, 'duplicate' => $reason !== null, 'duplicate_reason' => $reason];

            $amount = $row['amount'] === null ? null : Money::of($row['amount'], $currency);
            $rule = $row['error'] === null ? $rules->match($row['description'], $row['type'], $account->id, $amount) : null;
            if ($rule !== null) {
                return [
                    ...$base,
                    'description' => $rule->rename_to ?? $row['description'],
                    'category_id' => $rule->category_id,
                    'rule_id' => (int) $rule->id,
                    'original_description' => $rule->rename_to !== null ? $row['description'] : null,
                ];
            }

            // Ekstre satırı tam metindir: önek eşleşmesi (yazarken öneri) burada anlamsız.
            $match = $history->match($row['description'], $row['type']);
            $category = $match !== null && $match['match'] !== 'prefix' ? $match['category_id'] : null;

            return [...$base, 'category_id' => $category, 'rule_id' => null, 'original_description' => null];
        }, $rows);
    }

    /**
     * Açıklamadaki taksit bilgisi; yalnızca 2–36 taksit ve no ≤ sayı kabul edilir
     * ("12/03" gibi tarih parçaları elenir).
     *
     * @param  array{description: string|null}  $row
     * @return array{number: int, count: int}|null
     */
    private function installmentOf(array $row): ?array
    {
        if ($row['description'] === null || preg_match_all(self::INSTALLMENT, $row['description'], $m, PREG_SET_ORDER) === 0) {
            return null;
        }
        // Birden çok aday varsa sonuncusu: taksit bilgisi genellikle açıklamanın sonundadır.
        foreach (array_reverse($m) as [, $number, $count]) {
            [$number, $count] = [(int) $number, (int) $count];
            if ($number >= 1 && $count >= 2 && $count <= 36 && $number <= $count) {
                return ['number' => $number, 'count' => $count];
            }
        }

        return null;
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

    /**
     * Karttaki planların, dosyada geçen taksitleri: "no/sayı|tutar" → adet.
     * İptal edilmiş planın yalnızca yazılmış taksitleri sayılır (kalanları
     * uygulama artık yazmayacak). Tek sorgu; tutarlar takvimden hesaplanır.
     *
     * @param  list<array{installment: array{number: int, count: int}|null, error: string|null}>  $rows
     * @return array<string, int>
     */
    private function plannedInstallments(Account $account, array $rows): array
    {
        $wanted = [];
        foreach ($rows as $row) {
            if ($row['error'] === null && $row['installment'] !== null) {
                $wanted[$row['installment']['count']][$row['installment']['number']] = true;
            }
        }
        if ($wanted === [] || ! $account->isCreditCard()) {
            return [];
        }

        $counts = [];
        InstallmentPlan::where('account_id', $account->id)
            ->whereIn('installment_count', array_keys($wanted))
            ->get(['id', 'total_minor', 'currency', 'installment_count', 'purchase_date', 'anchor_on', 'posted_count', 'status'])
            ->each(function (InstallmentPlan $plan) use ($wanted, &$counts) {
                $schedule = $plan->schedule();
                foreach (array_keys($wanted[$plan->installment_count]) as $number) {
                    if ($plan->status === InstallmentPlan::CANCELLED && $number > $plan->posted_count) {
                        continue;
                    }
                    $key = $number.'/'.$plan->installment_count.'|'.$schedule->amount($number)->toDecimal();
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
            });

        return $counts;
    }

    private function key(?string $date, ?string $type, ?string $amount): string
    {
        return "{$date}|{$type}|{$amount}";
    }
}
