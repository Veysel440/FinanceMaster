<?php

namespace App\Services\Import;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\InstallmentPlan;
use App\Models\LoanPayment;
use App\Models\Project;
use App\Models\Transaction;
use App\Models\TransactionRule;
use App\Models\Transfer;
use App\Services\Categorization\CategorySuggester;
use App\Services\Planning\ExpectedPayments;
use App\Services\Planning\RecurringMatcher;
use App\Services\Rules\TransactionRules;

/**
 * Ayrıştırılmış ekstre satırlarını hesaptaki kayıtlarla karşılaştırır:
 *
 * Hesaptaki her kayıt en çok bir satırı karşılar; hesapta bir, dosyada iki
 * aynı kahve varsa yalnızca biri tekrar sayılır (ADR 0046).
 *
 * - Tekrar: aynı gün, aynı tür ve tutarda kayıt varsa satır `duplicate`
 *   işaretlenir (önizlemede varsayılan olarak atlanır). Aynı anahtarda birden
 *   çok satır ya da kayıt varsa önce açıklaması aynı olanlar eşleşir.
 * - Transfer: hesaplar arası aktarım bankada bir satırdır ama uygulamada
 *   işlem değil, transferdir. Giden transfer gider, gelen transfer gelir
 *   satırıyla eşleşir (`duplicate_reason: transfer`).
 * - Kredi ödemesi (ADR 0043): uygulamada anapara transferi ile faiz gideri tek
 *   ödemedir. Banka ya toplamı tek satır ya da ikisini ayrı satır yazar; ödeme
 *   bunlardan yalnız birini karşılar.
 * - Belirsiz (`uncertain`): hangi satırın karşılandığı veriden anlaşılmıyorsa
 *   (aynı gün ve tutarda farklı açıklamalı fazla satır, ödemenin yalnız bir
 *   parçasına uyan satır) kullanıcıdan ayrıca bakması istenir.
 * - SMS'ten gelen kayıt (ADR 0021): banka harcamayı ekstreye bir gün sonra
 *   yazabilir; SMS ile girilmiş aynı tür ve tutardaki kayıt ±1 gün farkla da
 *   tekrar sayılır (`duplicate_reason: sms`).
 * - Ters kayıt (ADR 0071): iptal, ekstrede para girişi satırıdır; uygulamadaki
 *   eksi gider bu satırı karşılar.
 * - Sıra: kredi ödemeleri, aynı gün eşleşmeleri, sonra taksit ve ±1 gün. Yoksa
 *   önceki günün satırı, ertesi günün kendi kaydını ±1 günle kapardı.
 * - Taksit: açıklamada "3/12" gibi bir taksit varsa ve kartta aynı taksit
 *   sayılı, o taksidin tutarı aynı olan bir plan varsa satır tekrar sayılır
 *   (ADR 0018, 0020): taksit plandan yazılır ya da yazılacaktır, ekstreden
 *   ikinci kez girmemeli. Tarih bakılmaz; banka taksidi kesim gününde,
 *   uygulama vadesinde yazabilir.
 * - Düzenli kural (ADR 0053): kuralın yazdığı kayıt bankada başka gün ya da
 *   zamlı tutarla görünebilir. Başka yolla eşleşmeyen satır en son bu kayıtlarla
 *   karşılaştırılır; tutar farklıysa kayıt `recurring` ile döner, kullanıcıya sorulur.
 * - Beklenen ödeme (ADR 0054): hiçbir kayıtla eşleşmeyen satır, bekleyen faturayı ya da
 *   kuralın henüz yazmadığı sıradaki tekrarı karşılıyorsa `expected` ile döner; satır
 *   yazılır ve o tekrar kapanır.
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
     * Hesabın son işlem ve transfer kimliği ("işlem-transfer"). Önizlemeden önce okunur;
     * kaydederken bunlardan sonra eklenen aynı kayıtlar aranır (ImportTransactions).
     * shortcut: tam o anda commit edilmemiş bir ekleme görülmez, sıra numarası gerekirse değişir.
     */
    public function asOf(Account $account): string
    {
        return (int) Transaction::where('account_id', $account->id)->max('id').'-'
            .(int) Transfer::where(fn ($q) => $q->where('from_account_id', $account->id)->orWhere('to_account_id', $account->id))->max('id');
    }

    /**
     * @param  list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null}>  $rows
     * @return list<array{line: int, date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null, duplicate: bool, duplicate_reason: 'same_day'|'transfer'|'installment'|'sms'|'recurring'|null, uncertain: bool, recurring: array{transaction_id: int, date: string, description: string|null, amount: string}|null, expected: array{rule_id: int, date: string, description: string|null, amount: string, amount_varies: bool}|null, installment: array{number: int, count: int}|null, category_id: int|null, project_id: int|null, rule_id: int|null, original_description: string|null}>
     */
    public function annotate(Account $account, array $rows): array
    {
        $rows = array_map(fn (array $row) => [...$row, 'installment' => $this->installmentOf($row)], $rows);

        [$records, $payments] = $this->existing($account, $rows);
        $planned = $this->plannedInstallments($account, $rows);
        $history = $this->suggester->history($account->user_id);
        $rules = $this->rules->forUser($account->user_id);
        $currency = Currency::from($account->currency);

        $lines = [];
        foreach ($rows as $i => $row) {
            if ($row['error'] === null) {
                $lines[$this->key($row['date'], $row['type'], $row['amount'])][] = $i;
            }
        }
        $reasons = $uncertain = [];
        $this->matchPayments($payments, $records, $lines, $reasons, $uncertain);
        $this->matchSameDay($records, $rows, $lines, $reasons, $uncertain);
        $this->matchPaymentParts($payments, $lines, $reasons, $uncertain);
        // Aynı kayıt taksit yolundan da sayılmasın.
        foreach (array_keys($reasons) as $i) {
            $installmentKey = $this->installmentKey($rows[$i]);
            if ($installmentKey !== null && ($planned[$installmentKey] ?? 0) > 0) {
                $planned[$installmentKey]--;
            }
        }

        $sms = [];
        foreach ($records as $record) {
            if ($record['sms']) {
                $sms[$record['pool']][] = $record['date'];
            }
        }
        // Kalanlar için taksit planı, sonra ±1 günlük SMS kaydı.
        foreach ($rows as $i => $row) {
            if ($row['error'] !== null || isset($reasons[$i])) {
                continue;
            }
            $installmentKey = $this->installmentKey($row);
            if ($installmentKey !== null && $row['type'] === 'expense' && ($planned[$installmentKey] ?? 0) > 0) {
                $planned[$installmentKey]--;
                $reasons[$i] = 'installment';
            } elseif ($this->takeSms($sms, $row)) {
                $reasons[$i] = 'sms';
            }
        }

        $matchedRules = array_map(fn (array $row) => $row['error'] !== null ? null
            : $rules->match($row['description'], $row['type'], $account->id, $row['amount'] === null ? null : Money::of($row['amount'], $currency)), $rows);
        $recurring = [];
        foreach (RecurringMatcher::match($this->openLines($account->id, $rows, $reasons, $matchedRules), $this->written($account->id, $records)) as $i => $match) {
            $record = $records[$match['record']];
            $reasons[$i] = 'recurring';
            if ($match['uncertain']) {
                $uncertain[$i] = true;
            }
            if (! $match['same_amount'] && $record['recurring'] !== null) {
                $recurring[$i] = [
                    'transaction_id' => $record['recurring']['id'], 'date' => $record['date'], 'description' => $record['recurring']['description'],
                    'amount' => Money::ofMinor($record['recurring']['minor'], $currency)->toDecimal(),
                ];
            }
        }

        $expected = ExpectedPayments::match($account->user_id, $this->openLines($account->id, $rows, $reasons, $matchedRules));
        foreach ($expected as $i => $match) {
            if ($match['uncertain']) {
                $uncertain[$i] = true;
            }
        }

        return array_map(function (array $row, int $i) use ($reasons, $uncertain, $recurring, $expected, $matchedRules, $history) {
            $reason = $reasons[$i] ?? null;
            $base = [...$row, 'duplicate' => $reason !== null, 'duplicate_reason' => $reason, 'uncertain' => isset($uncertain[$i]), 'recurring' => $recurring[$i] ?? null, 'expected' => $expected[$i]['payment'] ?? null];

            $rule = $matchedRules[$i];
            if ($rule !== null) {
                return [
                    ...$base,
                    'description' => $rule->rename_to ?? $row['description'],
                    'category_id' => $rule->category_id,
                    'project_id' => Project::idFor($rule->project, (string) $row['date']),
                    'rule_id' => (int) $rule->id,
                    'original_description' => $rule->rename_to !== null ? $row['description'] : null,
                ];
            }

            // Ekstre satırı tam metindir: önek eşleşmesi (yazarken öneri) burada anlamsız.
            $match = $history->match($row['description'], $row['type']);
            $category = $match !== null && $match['match'] !== 'prefix' ? $match['category_id'] : ($expected[$i]['category_id'] ?? null);

            return [...$base, 'category_id' => $category, 'project_id' => null, 'rule_id' => null, 'original_description' => null];
        }, $rows, array_keys($rows));
    }

    /**
     * Düzenli kuralın yazdığı, henüz bir satırla eşleşmemiş kayıtlar.
     *
     * @param  array<int, array{key: string, pool: string, date: string, text: string, reason: 'same_day'|'transfer', sms: bool, recurring: array{id: int, minor: int, description: string|null}|null}>  $records
     * @return array<int, array{account_id: int, type: string, date: string, minor: int, text: string|null}>
     */
    private function written(int $accountId, array $records): array
    {
        $written = [];
        foreach ($records as $r => $record) {
            if ($record['recurring'] !== null) {
                $written[$r] = [
                    'account_id' => $accountId, 'type' => explode('|', $record['pool'])[0], 'date' => $record['date'],
                    'minor' => $record['recurring']['minor'], 'text' => $record['recurring']['description'],
                ];
            }
        }

        return $written;
    }

    /**
     * Hiçbir kayıtla eşleşmemiş satırlar.
     *
     * @param  array<int, array{date: string|null, description: string|null, type: 'income'|'expense'|null, amount: string|null, error: string|null}>  $rows
     * @param  array<int, string>  $reasons
     * @param  array<int, TransactionRule|null>  $rules
     * @return array<int, array{account_id: int, type: string, date: string, minor: int, texts: list<string|null>}>
     */
    private function openLines(int $accountId, array $rows, array $reasons, array $rules): array
    {
        $lines = [];
        foreach ($rows as $i => $row) {
            if ($row['error'] === null && ! isset($reasons[$i])) {
                $lines[$i] = [
                    'account_id' => $accountId, 'type' => (string) $row['type'], 'date' => (string) $row['date'], 'minor' => Money::parseMinor((string) $row['amount']),
                    // Bankanın kısaltması ("NFLX 123") kullanıcının kuralıyla adlandırılmış olabilir.
                    'texts' => [$row['description'], ($rules[$i] ?? null)?->rename_to],
                ];
            }
        }

        return $lines;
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
     * Toplamı dosyada tek satır olan ödeme aynı gün eşleşmesine tek kayıt olarak
     * katılır (o satır başka bir kayda aitse ve parçaları da dosyadaysa katılmaz); anaparası ve faizi ayrı satır yazılmış ödeme burada eşleşir.
     * İkisi de ödemeyi listeden düşürür.
     *
     * @param  array<int, array{total: string, principal: string, interest: string, text: string}>  $payments
     * @param  list<array{key: string, pool: string, date: string, text: string, reason: 'same_day'|'transfer', sms: bool, recurring: array{id: int, minor: int, description: string|null}|null}>  $records
     * @param  array<string, list<int>>  $lines
     * @param  array<int, string>  $reasons
     * @param  array<int, true>  $uncertain
     */
    private function matchPayments(array &$payments, array &$records, array &$lines, array &$reasons, array &$uncertain): void
    {
        $whole = [];
        $recorded = array_count_values(array_column($records, 'key'));
        foreach ($payments as $p => $payment) {
            $key = $payment['total'];
            $inParts = isset($lines[$payment['principal']], $lines[$payment['interest']]);
            if (count($lines[$key] ?? []) > ($whole[$key] ?? 0) + ($inParts ? $recorded[$key] ?? 0 : 0)) {
                $whole[$key] = ($whole[$key] ?? 0) + 1;
                $records[] = ['key' => $key, 'pool' => '', 'date' => '', 'text' => $payment['text'], 'reason' => 'transfer', 'sms' => false, 'recurring' => null];
                unset($payments[$p]);
            }
        }
        foreach ($payments as $p => $payment) {
            $same = $payment['principal'] === $payment['interest'];
            if (count($lines[$payment['principal']] ?? []) <= (int) $same || ($lines[$payment['interest']] ?? []) === []) {
                continue;
            }
            $principal = array_shift($lines[$payment['principal']]);
            // Faize eşit başka bir harcama olabilir: banka iki parçayı art arda yazar, en yakını seçilir.
            $candidates = $lines[$payment['interest']];
            usort($candidates, fn (int $a, int $b) => abs($a - $principal) <=> abs($b - $principal));
            $interest = $candidates[0];
            $lines[$payment['interest']] = array_values(array_diff($lines[$payment['interest']], [$interest]));
            $reasons[$principal] = $reasons[$interest] = 'transfer';
            if (count($candidates) > 1) {
                $uncertain[$interest] = true;
            }
            unset($payments[$p]);
        }
    }

    /**
     * Ödemenin yalnız anaparasına ya da yalnız faizine uyan satır: başka bir
     * harcama da olabilir, bu yüzden belirsizdir. Ödeme en çok bir satır karşılar.
     *
     * @param  array<int, array{principal: string, interest: string}>  $payments
     * @param  array<string, list<int>>  $lines
     * @param  array<int, string>  $reasons
     * @param  array<int, true>  $uncertain
     */
    private function matchPaymentParts(array $payments, array &$lines, array &$reasons, array &$uncertain): void
    {
        foreach ($payments as $payment) {
            foreach ([$payment['principal'], $payment['interest']] as $key) {
                if (($lines[$key] ?? []) !== []) {
                    $i = array_shift($lines[$key]);
                    $reasons[$i] = 'transfer';
                    $uncertain[$i] = true;
                    break;
                }
            }
        }
    }

    /**
     * Aynı gün, tür ve tutardaki kayıtlar. Önce açıklaması aynı olanlar, kalanlar
     * sırayla eşleşir; kayıt yetmeyip farklı açıklamalı satır kalırsa hangisinin
     * eski olduğu bilinmez, hepsi belirsizdir.
     *
     * @param  array<int, array{key: string, pool: string, date: string, text: string, reason: 'same_day'|'transfer', sms: bool, recurring: array{id: int, minor: int, description: string|null}|null}>  $records
     * @param  list<array{description: string|null}>  $rows
     * @param  array<string, list<int>>  $lines
     * @param  array<int, string>  $reasons
     * @param  array<int, true>  $uncertain
     */
    private function matchSameDay(array &$records, array $rows, array &$lines, array &$reasons, array &$uncertain): void
    {
        $byKey = [];
        foreach ($records as $r => $record) {
            if (($lines[$record['key']] ?? []) !== []) {
                $byKey[$record['key']][] = $r;
            }
        }
        foreach ($byKey as $key => $candidates) {
            $take = function (int $i, int $r) use (&$records, &$lines, &$reasons, $key) {
                $reasons[$i] = $records[$r]['reason'];
                unset($records[$r]);
                $lines[$key] = array_values(array_diff($lines[$key], [$i]));
            };
            $texts = [];
            foreach ($lines[$key] as $i) {
                $texts[$i] = CategorySuggester::normalize($rows[$i]['description']);
                foreach ($candidates as $c => $r) {
                    if ($texts[$i] !== '' && $texts[$i] === $records[$r]['text']) {
                        $take($i, $r);
                        unset($candidates[$c]);
                        break;
                    }
                }
            }
            $left = $lines[$key];
            if ($candidates !== [] && count($left) > count($candidates) && count(array_unique(array_intersect_key($texts, array_flip($left)))) > 1) {
                $uncertain += array_fill_keys($left, true);
            }
            foreach (array_values($candidates) as $n => $r) {
                if (! isset($left[$n])) {
                    break;
                }
                $take($left[$n], $r);
            }
        }
    }

    /**
     * Hesaptaki işlemler ve transferler (giden gider, gelen gelir sayılır); kredi
     * ödemeleri ayrı döner, çünkü iki kaydı birlikte tek ödemedir.
     *
     * @param  list<array{date: string|null, error: string|null}>  $rows
     * @return array{0: list<array{key: string, pool: string, date: string, text: string, reason: 'same_day'|'transfer', sms: bool, recurring: array{id: int, minor: int, description: string|null}|null}>, 1: list<array{total: string, principal: string, interest: string, text: string}>}
     */
    private function existing(Account $account, array $rows): array
    {
        $dates = array_filter(array_column(array_filter($rows, fn ($r) => $r['error'] === null), 'date'));
        if ($dates === []) {
            return [[], []];
        }
        $range = [
            date('Y-m-d', (int) strtotime(min($dates).' -'.RecurringMatcher::DAYS.' days')),
            date('Y-m-d', (int) strtotime(max($dates).' +'.RecurringMatcher::DAYS.' days')),
        ];
        $currency = Currency::from($account->currency);
        $decimal = fn (int $minor): string => Money::ofMinor($minor, $currency)->toDecimal();

        $payments = $paidTransfers = $paidInterest = [];
        LoanPayment::query()->join('transfers', 'transfers.id', '=', 'loan_payments.transfer_id')
            ->where('transfers.from_account_id', $account->id)
            ->whereNotNull('loan_payments.transaction_id')
            ->whereBetween('loan_payments.paid_on', $range)
            ->toBase()->get(['loan_payments.paid_on', 'principal_minor', 'interest_minor', 'transfer_id', 'transaction_id', 'transfers.description'])
            ->each(function ($p) use (&$payments, &$paidTransfers, &$paidInterest, $decimal) {
                $key = fn (int $minor): string => $this->key(substr((string) $p->paid_on, 0, 10), 'expense', $decimal($minor));
                $payments[] = [
                    'total' => $key((int) $p->principal_minor + (int) $p->interest_minor),
                    'principal' => $key((int) $p->principal_minor),
                    'interest' => $key((int) $p->interest_minor),
                    'text' => CategorySuggester::normalize($p->description),
                ];
                $paidTransfers[$p->transfer_id] = $paidInterest[$p->transaction_id] = true;
            });

        $records = [];
        $sms = [];
        $add = function (array &$list, $row, string $type, string $reason, bool $isSms) use ($decimal) {
            [$date, $amount] = [substr((string) $row->date, 0, 10), $decimal(abs((int) $row->amount_minor))];
            $list[] = [
                'key' => $this->key($date, $type, $amount), 'pool' => $type.'|'.$amount, 'date' => $date,
                'text' => CategorySuggester::normalize($row->description), 'reason' => $reason, 'sms' => $isSms,
                'recurring' => ($row->source ?? null) === Transaction::SOURCE_RECURRING
                    ? ['id' => (int) $row->id, 'minor' => (int) $row->amount_minor, 'description' => $row->description] : null,
            ];
        };
        foreach (Transaction::where('account_id', $account->id)->whereBetween('date', $range)->orderBy('id')
            ->toBase()->get(['id', 'date', 'type', 'amount_minor', 'description', 'source']) as $t) {
            if (isset($paidInterest[$t->id])) {
                continue;
            }
            $isSms = $t->source === Transaction::SOURCE_SMS;
            $type = $t->amount_minor < 0 ? 'income' : $t->type;
            $isSms ? $add($sms, $t, $type, 'same_day', true) : $add($records, $t, $type, 'same_day', false);
        }
        foreach (Transfer::where(fn ($q) => $q->where('from_account_id', $account->id)->orWhere('to_account_id', $account->id))
            ->whereBetween('date', $range)->orderBy('id')
            ->toBase()->selectRaw('id, date, from_account_id, CASE WHEN from_account_id = ? THEN amount_minor ELSE to_amount_minor END as amount_minor, description', [$account->id])->get() as $t) {
            if (! isset($paidTransfers[$t->id])) {
                $add($records, $t, (int) $t->from_account_id === $account->id ? 'expense' : 'income', 'transfer', false);
            }
        }

        // SMS kayıtları sonda: aynı gün başka kayıt varsa ±1 gün için boşta kalsınlar.
        return [[...$records, ...$sms], $payments];
    }

    /**
     * Satıra en çok bir gün uzaktaki, henüz eşleşmemiş SMS kaydı; bulunan düşer
     * (iki satır aynı kaydı tüketmesin).
     *
     * @param  array<string, array<int, string>>  $sms  "tür|tutar" → günler
     * @param  array{date: string|null, type: string|null, amount: string|null}  $row
     */
    private function takeSms(array &$sms, array $row): bool
    {
        $pool = $row['type'].'|'.$row['amount'];
        $day = (int) strtotime((string) $row['date']);
        foreach ($sms[$pool] ?? [] as $r => $date) {
            if (abs((int) strtotime($date) - $day) <= 86400) {
                unset($sms[$pool][$r]);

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
