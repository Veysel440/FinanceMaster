<?php

namespace App\Services\Import;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\InstallmentPlan;
use App\Models\LoanPayment;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Services\Categorization\CategorySuggester;
use App\Services\Rules\TransactionRules;

/**
 * Ayrıştırılmış ekstre satırlarını hesaptaki kayıtlarla karşılaştırır:
 *
 * - Tekrar: aynı hesapta aynı gün, aynı tür ve tutarda kayıt zaten varsa
 *   satır `duplicate` işaretlenir (önizlemede varsayılan olarak atlanır).
 *   Sayarak eşleşir: hesapta bir, dosyada iki aynı kahve varsa yalnızca
 *   biri tekrar sayılır.
 * - Transfer: hesaplar arası aktarım bankada bir satırdır ama uygulamada
 *   işlem değil, transferdir. Aynı gün, aynı tutarda giden transfer gider,
 *   gelen transfer gelir satırıyla eşleşir (`duplicate_reason: transfer`);
 *   yoksa içe aktarma aktarımı ikinci kez gider yazardı.
 * - SMS'ten gelen kayıt (ADR 0021): banka harcamayı ekstreye bir gün sonra
 *   yazabilir; SMS ile girilmiş aynı tür ve tutardaki kayıt ±1 gün farkla da
 *   tekrar sayılır (`duplicate_reason: sms`).
 * - İki geçiş: önce bütün satırlar aynı gün eşleşmelerini alır, ±1 gün ve
 *   taksit eşleşmesi sonra. Yoksa önceki günün satırı, ertesi günün kendi
 *   kaydını ±1 günle kapar ve asıl satır yeni sanılırdı.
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
     * @return list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null, duplicate: bool, duplicate_reason: 'same_day'|'transfer'|'installment'|'sms'|null, installment: array{number: int, count: int}|null, category_id: int|null, rule_id: int|null, original_description: string|null}>
     */
    public function annotate(Account $account, array $rows): array
    {
        $rows = array_map(fn (array $row) => [...$row, 'installment' => $this->installmentOf($row)], $rows);

        [$existing, $fromSms, $transfers] = $this->existingCounts($account, $rows);
        $planned = $this->plannedInstallments($account, $rows);
        $history = $this->suggester->history($account->user_id);
        $rules = $this->rules->forUser($account->user_id);
        $currency = Currency::from($account->currency);

        // 1. geçiş: aynı gün (diğer kayıtlar, transferler, aynı günlü SMS kaydı).
        $reasons = [];
        foreach ($rows as $i => $row) {
            if ($row['error'] !== null) {
                continue;
            }
            $key = $this->key($row['date'], $row['type'], $row['amount']);
            if (($existing[$key] ?? 0) > 0) {
                $existing[$key]--;
                $reasons[$i] = 'same_day';
            } elseif (($transfers[$key] ?? 0) > 0) {
                $transfers[$key]--;
                $reasons[$i] = 'transfer';
            } elseif ($this->takeSms($fromSms, $row, 0)) {
                $reasons[$i] = 'same_day';
            }
            // Aynı kayıt taksit yolundan da sayılmasın.
            $installmentKey = $this->installmentKey($row);
            if (isset($reasons[$i]) && $installmentKey !== null && ($planned[$installmentKey] ?? 0) > 0) {
                $planned[$installmentKey]--;
            }
        }

        // 2. geçiş: kalanlar için taksit planı, sonra ±1 günlük SMS kaydı.
        foreach ($rows as $i => $row) {
            if ($row['error'] !== null || isset($reasons[$i])) {
                continue;
            }
            $installmentKey = $this->installmentKey($row);
            if ($installmentKey !== null && $row['type'] === 'expense' && ($planned[$installmentKey] ?? 0) > 0) {
                $planned[$installmentKey]--;
                $reasons[$i] = 'installment';
            } elseif ($this->takeSms($fromSms, $row, 1)) {
                $reasons[$i] = 'sms';
            }
        }

        return array_map(function (array $row, int $i) use ($reasons, $history, $rules, $account, $currency) {
            $reason = $reasons[$i] ?? null;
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
        }, $rows, array_keys($rows));
    }

    /** @param  array{installment: array{number: int, count: int}|null, amount: string|null}  $row */
    private function installmentKey(array $row): ?string
    {
        return $row['installment'] === null ? null
            : $row['installment']['number'].'/'.$row['installment']['count'].'|'.$row['amount'];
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
     * Hesaptaki kayıtlar: diğer kayıtlar için aynı gün sayaçları, SMS'ten
     * gelen kayıtlar için ayrı bir havuz ("tür|tutar" → tarihler) ve hesabın
     * transferleri (giden gider, gelen gelir sayılır). Ayrı tutulur ki bir
     * SMS kaydı hem aynı gün hem ±1 gün yolundan iki kez kullanılmasın.
     *
     * @param  list<array{date: string|null, error: string|null}>  $rows
     * @return array{0: array<string, int>, 1: array<string, array<int, string>>, 2: array<string, int>}
     */
    private function existingCounts(Account $account, array $rows): array
    {
        $dates = array_filter(array_column(array_filter($rows, fn ($r) => $r['error'] === null), 'date'));
        if ($dates === []) {
            return [[], [], []];
        }

        $range = [
            date('Y-m-d', (int) strtotime(min($dates).' -1 day')),
            date('Y-m-d', (int) strtotime(max($dates).' +1 day')),
        ];
        $counts = [];
        $fromSms = [];
        Transaction::where('account_id', $account->id)
            ->whereBetween('date', $range)
            ->get(['date', 'type', 'amount_minor', 'currency', 'source'])
            ->each(function (Transaction $t) use (&$counts, &$fromSms) {
                $date = $t->date->format('Y-m-d');
                if ($t->source === Transaction::SOURCE_SMS) {
                    $fromSms[$t->type.'|'.$t->amount->toDecimal()][] = $date;
                } else {
                    $key = $this->key($date, $t->type, $t->amount->toDecimal());
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
            });

        $transfers = [];
        Transfer::where(fn ($q) => $q->where('from_account_id', $account->id)->orWhere('to_account_id', $account->id))
            ->whereBetween('date', $range)
            ->get(['date', 'from_account_id', 'amount_minor', 'currency'])
            ->each(function (Transfer $t) use (&$transfers, $account) {
                $type = $t->from_account_id === $account->id ? 'expense' : 'income';
                $key = $this->key($t->date->format('Y-m-d'), $type, $t->amount->toDecimal());
                $transfers[$key] = ($transfers[$key] ?? 0) + 1;
            });

        // Banka, kredi taksitini tek satır yazar; uygulamada anapara ve faiz ayrı kayıttır (ADR 0043).
        LoanPayment::query()->join('transfers', 'transfers.id', '=', 'loan_payments.transfer_id')
            ->where('transfers.from_account_id', $account->id)
            ->where('loan_payments.interest_minor', '>', 0)
            ->whereBetween('loan_payments.paid_on', $range)
            ->toBase()->get(['loan_payments.paid_on', 'loan_payments.principal_minor', 'loan_payments.interest_minor'])
            ->each(function ($p) use (&$transfers, $account) {
                $total = Money::ofMinor((int) $p->principal_minor + (int) $p->interest_minor, Currency::from($account->currency));
                $key = $this->key(substr((string) $p->paid_on, 0, 10), 'expense', $total->toDecimal());
                $transfers[$key] = ($transfers[$key] ?? 0) + 1;
            });

        return [$counts, $fromSms, $transfers];
    }

    /**
     * Satır için en çok $days gün uzaktaki, henüz eşleşmemiş SMS kaydı; bulunan
     * havuzdan düşer (iki satır aynı kaydı tüketmesin).
     *
     * @param  array<string, array<int, string>>  $fromSms
     * @param  array{date: string|null, type: string|null, amount: string|null}  $row
     */
    private function takeSms(array &$fromSms, array $row, int $days): bool
    {
        $pool = $row['type'].'|'.$row['amount'];
        if ($row['date'] === null || ! isset($fromSms[$pool])) {
            return false;
        }
        $day = (int) strtotime($row['date']);
        foreach ($fromSms[$pool] as $i => $date) {
            if (abs((int) strtotime($date) - $day) <= $days * 86400) {
                unset($fromSms[$pool][$i]);

                return true;
            }
        }

        return false;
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
