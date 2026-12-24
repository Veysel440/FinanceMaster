<?php

namespace App\Actions\Import;

use App\Actions\Recurring\SettleOccurrence;
use App\Actions\Transactions\RecordsTransactionEffects;
use App\Actions\Transactions\UpdateTransaction;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Exceptions\DomainConflict;
use App\Models\Account;
use App\Models\Category;
use App\Models\Project;
use App\Models\Transaction;
use App\Services\AuditLogger;
use App\Services\BudgetService;
use App\Services\FinancialLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Onaylanan ekstre satırlarını işlem olarak yazar. Hepsi tek veritabanı
 * işlemindedir: bir satır hata verirse hiçbiri yazılmaz, yarım içe aktarma
 * kalmaz. Kullanılan sütun eşlemesi verilirse aynı işlemde şablon olarak
 * öğrenilir (ADR 0020); içe aktarma geri alınırsa şablon da yazılmaz.
 *
 * Toplu yol (2.000 satıra kadar): satır başına model olayı, denetim
 * sorgusu ve bütçe kilidi yerine
 * - hesap bir kez (kilitle) ve kategoriler tek sorguyla
 *   doğrulanır; istek doğrulamasından bağımsız olarak Action da sahipliği
 *   denetler,
 * - satırlar toplu eklenir, kimlikleri denetim kaydı için geri okunur,
 * - denetim kayıtları toplu eklenir,
 * - etkilenen her bütçe bir kez, kimlik sırasıyla kilitlenerek eşik
 *   kararından geçer: tek içe aktarma bütçe başına tek bildirim üretir ve
 *   eşzamanlı iki içe aktarma kilitleri aynı sırada aldığı için kilitlenmez.
 *
 * Düzenli kuralın yazdığı kayıt bankada farklı tutarla geldiyse (ADR 0053) ve
 * kullanıcı onayladıysa yeni işlem yazılmaz, o kaydın tutarı aynı işlemde düzeltilir.
 * Satır beklenen bir ödemeyi karşılıyorsa o tekrar aynı işlemde kapanır (ADR 0054).
 */
class ImportTransactions
{
    use RecordsTransactionEffects;

    public function __construct(
        private RememberImportTemplate $templates,
        private AuditLogger $audit,
        private BudgetService $budgets,
        private FinancialLogger $log,
        private UpdateTransaction $update,
        private SettleOccurrence $settle,
    ) {}

    /**
     * @param  list<array{date: string, type: string, amount: string, description?: string|null, category_id: int, recurring_rule_id?: int|null, recurring_occurrence_on?: string|null, project_id?: int|null}>  $rows
     * @param  array{headers: list<string|null>, mapping: array<string, mixed>, name?: string|null}|null  $template
     * @param  string|null  $asOf  Önizlemedeki son işlem ve transfer (ImportPreview::asOf). Verilirse sonradan eklenmiş aynı kayıt aranır.
     * @param  list<array{transaction_id: int, amount: string}>  $recurringUpdates  Düzenli kuralın yazdığı kayıtların bankadaki tutarı.
     * @return int Yazılan yeni işlem sayısı.
     *
     * @throws ValidationException Hesap ya da kategori kullanıcıya ait değilse.
     * @throws DomainConflict Önizlemeden sonra aynı satırlardan biri hesaba eklenmişse (`import_stale`) ya da bağlanan tekrar kapanmışsa (`occurrence_settled`).
     */
    public function handle(int $userId, int $accountId, array $rows, ?array $template = null, ?string $asOf = null, array $recurringUpdates = []): int
    {
        [$count, $currency, $alertIds] = DB::transaction(function () use ($userId, $accountId, $rows, $template, $asOf, $recurringUpdates) {
            // Hesap kilitliyken ona başka işlem eklenemez (yabancı anahtar kilidi bekler):
            // aynı dosyanın iki kopyası sıraya girer, ikincisi ilkinin yazdıklarını görür.
            $account = Account::whereKey($accountId)->where('user_id', $userId)->whereNull('archived_at')
                ->lockForUpdate()->first(['id', 'user_id', 'currency', 'type']);
            if ($account === null) {
                throw ValidationException::withMessages(['account_id' => __('validation.exists', ['attribute' => 'account_id'])]);
            }
            $currency = Currency::from($account->currency);
            $this->assertOwnCategories($userId, $rows);

            $values = array_map(fn (array $row) => $this->values($userId, $account->id, $currency, $row), $rows);
            // Önizlemeden sonra silinmiş (ya da başkasının) projesi olan satır projesiz yazılır.
            $projects = Project::where('user_id', $userId)->whereIn('id', array_filter(array_column($values, 'project_id')))->sharedLock()->pluck('id')->flip();
            $values = array_map(fn (array $v) => [...$v, 'project_id' => $projects->has($v['project_id'] ?? 0) ? $v['project_id'] : null], $values);
            if ($asOf !== null && $this->addedSince($account->id, $asOf, $values)) {
                throw new DomainConflict('import_stale', __('import.stale'));
            }
            $this->correctRecurring($userId, $account->id, $recurringUpdates);
            [$settled, $inherited] = $this->settle($userId, $account->id, $values);
            // Projesi yazılmamış satıra karşıladığı düzenli ödemenin projesi geçer (ADR 0067).
            foreach ($inherited as $i => $projectId) {
                if (! array_key_exists('project_id', $rows[$i])) {
                    $values[$i]['project_id'] = $projectId;
                }
            }
            $now = now(); // Kapanan tekrardan sonra: zam uyarısı ödemenin kuraldan yeni olmasına bakar.
            $snapshots = [];
            $spending = [];
            foreach (array_chunk($values, 500) as $chunk) {
                DB::table('transactions')->insert(array_map(fn (array $v) => [...$v, 'created_at' => $now, 'updated_at' => $now], $chunk));
                // Hesap kilitli olduğundan bu aralıkta yalnızca az önce eklenenler vardır; kimlik sırası ekleme sırasıdır.
                $ids = DB::table('transactions')->where('account_id', $account->id)->where('id', '>=', (int) DB::getPdo()->lastInsertId())
                    ->orderBy('id')->pluck('id');
                if ($ids->count() !== count($chunk)) {
                    throw new LogicException('Eklenen satırların kimlikleri okunamadı.');
                }
                foreach ($chunk as $i => $v) {
                    $snapshots[] = [...$v, 'id' => (int) $ids[$i]];
                    if ($v['type'] === 'expense') {
                        $spending[$v['category_id'].'|'.$v['date']] = [$v['category_id'], $v['date']];
                    }
                }
            }

            $this->settle->learn($settled);
            $this->audit->createdMany('transaction', $snapshots);
            $alertIds = $this->budgets->recordCrossedThresholdsFor($userId, $currency, array_values($spending));
            $this->deliverAlertsAfterCommit($alertIds);

            if ($template !== null) {
                $this->remember($userId, $account, $template);
            }

            return [count($rows), $currency, $alertIds];
        }, attempts: 3); // Kullanıcı satırını önce kilitleyen işlemlerle (SMS, düzenli kural) kilitlenme yeniden denenir.

        $this->log->transactionsImported($userId, $accountId, $count, $currency->value);

        return $count;
    }

    /**
     * Satırların karşıladığı tekrarları kapatır; kurallar kimlik sırasıyla kilitlenir.
     *
     * @param  list<array{type: string, date: string, recurring_rule_id: int|null, recurring_occurrence_on: string|null}>  $values
     * @return array{0: list<int>, 1: array<int, int|null>} Kapanan tekrarların kuralları ve satır => kuralın projesi.
     */
    private function settle(int $userId, int $accountId, array $values): array
    {
        $links = array_filter($values, fn (array $v) => $v['recurring_rule_id'] !== null);
        uasort($links, fn (array $a, array $b) => [$a['recurring_rule_id'], $a['recurring_occurrence_on']] <=> [$b['recurring_rule_id'], $b['recurring_occurrence_on']]);
        $projects = [];
        foreach ($links as $i => $link) {
            $rule = $this->settle->claim($userId, (int) $link['recurring_rule_id'], (string) $link['recurring_occurrence_on']);
            if ($rule->account_id !== $accountId || $rule->type !== $link['type']) {
                throw ValidationException::withMessages(['rows' => __('validation.exists', ['attribute' => 'recurring_rule_id'])]);
            }
            $projects[$i] = Project::idFor($rule->project, $link['date']);
        }

        return [array_values(array_unique(array_map(fn (array $l) => (int) $l['recurring_rule_id'], $links))), $projects];
    }

    /** @param  list<array{transaction_id: int, amount: string}>  $updates */
    private function correctRecurring(int $userId, int $accountId, array $updates): void
    {
        $amounts = array_column($updates, 'amount', 'transaction_id');
        $transactions = Transaction::whereIn('id', array_keys($amounts))->where('user_id', $userId)->where('account_id', $accountId)
            ->where('source', Transaction::SOURCE_RECURRING)->orderBy('id')->get();
        if ($transactions->count() !== count($updates)) {
            throw ValidationException::withMessages(['recurring_updates' => __('validation.exists', ['attribute' => 'transaction_id'])]);
        }
        foreach ($transactions as $transaction) {
            $this->update->handle($transaction, ['amount' => (string) $amounts[$transaction->id]]);
        }
    }

    /**
     * Önizlemeden sonra hesaba, yazılacak satırlardan biriyle aynı gün, tür ve
     * tutarda işlem, transfer ya da kredi taksiti eklenmiş mi (ikinci sekme, API, SMS, zamanlayıcı)?
     *
     * @param  list<array{type: string, amount_minor: int, date: string}>  $values
     */
    private function addedSince(int $accountId, string $asOf, array $values): bool
    {
        [$lastTransaction, $lastTransfer] = array_map('intval', explode('-', $asOf.'-0'));
        $wanted = [];
        foreach ($values as $v) {
            $wanted[$v['date'].'|'.$v['type'].'|'.$v['amount_minor']] = true;
        }

        $isWanted = fn (string $date, string $type, int $minor): bool => isset($wanted[substr($date, 0, 10).'|'.$type.'|'.$minor]);

        return DB::table('transactions')->where('account_id', $accountId)->where('id', '>', $lastTransaction)
            ->get(['date', 'type', 'amount_minor'])
            ->contains(fn ($t) => $isWanted((string) $t->date, $t->amount_minor < 0 ? 'income' : $t->type, abs((int) $t->amount_minor))) // Ters kayıt ekstrede para girişidir.
            // Banka kredi taksitini tek satır yazabilir: anapara transferi faiziyle birlikte de aranır.
            || DB::table('transfers')->leftJoin('loan_payments', 'loan_payments.transfer_id', '=', 'transfers.id')
                ->where('transfers.id', '>', $lastTransfer)
                ->where(fn ($q) => $q->where('from_account_id', $accountId)->orWhere('to_account_id', $accountId))
                ->get(['transfers.date', 'from_account_id', 'transfers.amount_minor', 'transfers.to_amount_minor', 'loan_payments.interest_minor'])
                ->contains(function ($t) use ($isWanted, $accountId) {
                    [$type, $minor] = (int) $t->from_account_id === $accountId ? ['expense', (int) $t->amount_minor] : ['income', (int) $t->to_amount_minor];

                    return $isWanted((string) $t->date, $type, $minor)
                        || $isWanted((string) $t->date, $type, $minor + (int) $t->interest_minor);
                });
    }

    /**
     * Kullanıcının kendi ya da varsayılan kategorileri; tek sorgu.
     *
     * @param  list<array{category_id: int}>  $rows
     */
    private function assertOwnCategories(int $userId, array $rows): void
    {
        $ids = array_values(array_unique(array_map(fn (array $r) => (int) $r['category_id'], $rows)));
        $allowed = Category::whereIn('id', $ids)
            ->where(fn ($q) => $q->where('user_id', $userId)->orWhere('is_default', true))
            ->count();
        if ($allowed !== count($ids)) {
            throw ValidationException::withMessages(['rows' => __('validation.exists', ['attribute' => 'category_id'])]);
        }
    }

    /**
     * Satırın veritabanı değerleri. Model olayı çalışmadığı için para birimi
     * ve kaynak burada, hesaptan ve sabitten yazılır.
     *
     * @param  array{date: string, type: string, amount: string, description?: string|null, category_id: int, recurring_rule_id?: int|null, recurring_occurrence_on?: string|null, project_id?: int|null}  $row
     * @return array{user_id: int, account_id: int, category_id: int, type: string, amount_minor: int, currency: string, date: string, description: string|null, source: string, recurring_rule_id: int|null, recurring_occurrence_on: string|null, project_id: int|null}
     */
    private function values(int $userId, int $accountId, Currency $currency, array $row): array
    {
        $amount = Money::of((string) $row['amount'], $currency);
        if (! in_array($row['type'], ['income', 'expense'], true) || ! $amount->isPositive()
            || preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $row['date']) !== 1) {
            throw ValidationException::withMessages(['rows' => __('validation.in', ['attribute' => 'rows'])]);
        }

        return [
            'user_id' => $userId,
            'account_id' => $accountId,
            'category_id' => (int) $row['category_id'],
            'type' => $row['type'],
            'amount_minor' => $amount->minor,
            'currency' => $currency->value,
            'date' => (string) $row['date'],
            'description' => $row['description'] ?? null,
            'source' => Transaction::SOURCE_IMPORT,
            'recurring_rule_id' => isset($row['recurring_rule_id']) ? (int) $row['recurring_rule_id'] : null,
            'recurring_occurrence_on' => isset($row['recurring_rule_id']) ? $row['recurring_occurrence_on'] ?? null : null,
            'project_id' => isset($row['project_id']) ? (int) $row['project_id'] : null,
        ];
    }

    /** @param  array{headers: list<string|null>, mapping: array<string, mixed>, name?: string|null}  $template */
    private function remember(int $userId, Account $account, array $template): void
    {
        $mapping = $template['mapping'];
        $column = fn (string $key) => isset($mapping[$key]) ? (int) $mapping[$key] : null;

        $this->templates->handle(
            $userId,
            array_map(fn ($h) => (string) $h, $template['headers']),
            [
                'date_column' => $column('date_column'),
                'description_column' => $column('description_column'),
                'amount_column' => $column('amount_column'),
                'debit_column' => $column('debit_column'),
                'credit_column' => $column('credit_column'),
            ],
            (bool) ($mapping['invert'] ?? false),
            $template['name'] ?? null,
            $account->isCreditCard(),
        );
    }
}
