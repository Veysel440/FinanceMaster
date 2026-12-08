<?php

namespace App\Actions\Import;

use App\Actions\Transactions\RecordsTransactionEffects;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Services\AuditLogger;
use App\Services\BudgetService;
use App\Services\FinancialLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Onaylanan ekstre satırlarını işlem olarak yazar. Hepsi tek veritabanı
 * işlemindedir: bir satır hata verirse hiçbiri yazılmaz, yarım içe aktarma
 * kalmaz. Kullanılan sütun eşlemesi verilirse aynı işlemde şablon olarak
 * öğrenilir (ADR 0020); içe aktarma geri alınırsa şablon da yazılmaz.
 *
 * Toplu yol (2.000 satıra kadar): satır başına model olayı, denetim
 * sorgusu ve bütçe kilidi yerine
 * - hesap bir kez (paylaşımlı kilitle) ve kategoriler tek sorguyla
 *   doğrulanır; istek doğrulamasından bağımsız olarak Action da sahipliği
 *   denetler,
 * - satırlar sırayla eklenir (her birinin kimliği denetim kaydına girer),
 * - denetim kayıtları toplu eklenir,
 * - etkilenen her bütçe bir kez, kimlik sırasıyla kilitlenerek eşik
 *   kararından geçer: tek içe aktarma bütçe başına tek bildirim üretir ve
 *   eşzamanlı iki içe aktarma kilitleri aynı sırada aldığı için kilitlenmez.
 */
class ImportTransactions
{
    use RecordsTransactionEffects;

    public function __construct(
        private RememberImportTemplate $templates,
        private AuditLogger $audit,
        private BudgetService $budgets,
        private FinancialLogger $log,
    ) {}

    /**
     * @param  list<array{date: string, type: string, amount: string, description?: string|null, category_id: int}>  $rows
     * @param  array{headers: list<string|null>, mapping: array<string, mixed>, name?: string|null}|null  $template
     * @return int Yazılan işlem sayısı.
     *
     * @throws ValidationException Hesap ya da kategori kullanıcıya ait değilse.
     */
    public function handle(int $userId, int $accountId, array $rows, ?array $template = null): int
    {
        [$count, $currency, $alertIds] = DB::transaction(function () use ($userId, $accountId, $rows, $template) {
            // Paylaşımlı kilit: içe aktarma sürerken hesap arşivlenemez, ama
            // aynı hesaba eşzamanlı iki içe aktarma birbirini beklemez.
            $account = Account::whereKey($accountId)->where('user_id', $userId)->whereNull('archived_at')
                ->sharedLock()->first(['id', 'user_id', 'currency', 'type']);
            if ($account === null) {
                throw ValidationException::withMessages(['account_id' => __('validation.exists', ['attribute' => 'account_id'])]);
            }
            $currency = Currency::from($account->currency);
            $this->assertOwnCategories($userId, $rows);

            $now = now();
            $snapshots = [];
            $months = [];
            foreach ($rows as $row) {
                $values = $this->values($userId, $account->id, $currency, $row);
                $id = (int) DB::table('transactions')->insertGetId([...$values, 'created_at' => $now, 'updated_at' => $now]);
                $snapshots[] = [...$values, 'id' => $id];
                if ($values['type'] === 'expense') {
                    $months[$values['category_id'].'|'.substr($values['date'], 0, 7)] = [$values['category_id'], substr($values['date'], 0, 7).'-01'];
                }
            }

            $this->audit->createdMany('transaction', $snapshots);
            $alertIds = $this->budgets->recordCrossedThresholdsFor($userId, $currency, array_values($months));
            $this->deliverAlertsAfterCommit($alertIds);

            if ($template !== null) {
                $this->remember($userId, $account, $template);
            }

            return [count($rows), $currency, $alertIds];
        });

        $this->log->transactionsImported($userId, $accountId, $count, $currency->value);

        return $count;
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
     * @param  array{date: string, type: string, amount: string, description?: string|null, category_id: int}  $row
     * @return array{user_id: int, account_id: int, category_id: int, type: string, amount_minor: int, currency: string, date: string, description: string|null, source: string}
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
