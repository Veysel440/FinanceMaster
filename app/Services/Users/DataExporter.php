<?php

namespace App\Services\Users;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\BudgetPeriodStart;
use App\Models\BudgetRollover;
use App\Models\Category;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\ImportTemplate;
use App\Models\InstallmentPlan;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\NetWorthItem;
use App\Models\NetWorthValue;
use App\Models\PersonalDebt;
use App\Models\PersonalDebtPayment;
use App\Models\PortfolioTrade;
use App\Models\Reconciliation;
use App\Models\RecurringRule;
use App\Models\Scenario;
use App\Models\ScenarioChange;
use App\Models\SmsPattern;
use App\Models\SmsReceipt;
use App\Models\Transaction;
use App\Models\TransactionRule;
use App\Models\TransactionSplit;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AccountService;
use App\View\AssetText;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Kullanıcının bütün verisini tek bir JSON belgesi olarak yazar (KVKK md. 11,
 * GDPR md. 15 ve 20: erişim ve taşınabilirlik).
 *
 * - Veri belleğe toplanmaz: her bölüm 500'lük parçalar hâlinde okunup akışa
 *   yazılır. Bellek kullanımı kayıt sayısından bağımsızdır.
 * - Bütün okumalar tek veritabanı işleminde yapılır. MySQL'in varsayılan
 *   REPEATABLE READ yalıtımı sayesinde dosya tutarlı bir anlık görüntüdür:
 *   dışa aktarma sürerken eklenen bir işlem yarım görünmez.
 * - Tutarlar ondalık metin, para birimi her satırda ayrıdır. Kimlikler dosya
 *   içinde birbirine bağlantıdır; okunabilirlik için ad da yazılır.
 * - Gizli alanlar (parola özeti, oturum içeriği, API belirtecinin kendisi,
 *   iki adımlı doğrulama anahtarı ve kurtarma kodları, e-posta onay
 *   belirteci) ve iç teknik tablolar (tekrar anahtarları, uyarı kuyruğu)
 *   dışarıda kalır. Oturumların ve belirteçlerin yalnızca bilgisi (cihaz,
 *   IP, son kullanım) yazılır; profil fotoğrafı dosyanın içinde data URI
 *   olarak gelir.
 */
class DataExporter
{
    public const FORMAT = 'financemaster-export';

    public const VERSION = 1;

    private const CHUNK = 500;

    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    /** @var array<int, string> */
    private array $accountNames = [];

    /** @var array<int, string> */
    private array $categoryNames = [];

    public function __construct(private AccountService $accounts) {}

    /**
     * @param  resource  $out  Yazılabilir akış (php://output, dosya, bellek).
     * @return array<string, int> Bölüm başına kayıt sayısı.
     */
    public function write(User $user, $out): array
    {
        return DB::transaction(function () use ($user, $out) {
            $this->accountNames = Account::where('user_id', $user->id)->pluck('name', 'id')->all();
            // Ortak (varsayılan) kategoriler de işlemlerde kullanılır; adları için yüklenir.
            $this->categoryNames = Category::where('user_id', $user->id)->orWhereNull('user_id')->pluck('name', 'id')->all();

            fwrite($out, "{\n");
            fwrite($out, '  "format": '.$this->json(self::FORMAT).",\n");
            fwrite($out, '  "version": '.self::VERSION.",\n");
            fwrite($out, '  "exported_at": '.$this->json(now()->toIso8601String()).",\n");
            fwrite($out, '  "notes": '.$this->json([
                'amounts' => 'Tutarlar ondalık metindir (ör. "1250.50"); para birimi her kayıtta ayrıdır.',
                'ids' => 'Kimlikler bu dosya içindeki kayıtları birbirine bağlar.',
                'balances' => 'Hesap bakiyesi saklanmaz; açılış bakiyesi ve hareketlerden hesaplanmıştır.',
            ]).",\n");
            fwrite($out, '  "profile": '.$this->json($this->profile($user)));

            $counts = [];
            foreach ($this->sections($user) as $key => $rows) {
                $counts[$key] = $this->section($out, $key, $rows);
            }

            fwrite($out, "\n}\n");

            return $counts;
        });
    }

    private function decimal(int $minor, string $currency): string
    {
        return Money::ofMinor($minor, Currency::from($currency))->toDecimal();
    }

    /** @return array<string, iterable<array<string, mixed>>> */
    private function sections(User $user): array
    {
        $id = $user->id;

        return [
            'accounts' => $this->accountRows($id),
            'categories' => $this->map(
                Category::where('user_id', $id),
                fn (Category $c) => ['id' => $c->id, 'name' => $c->name, 'created_at' => $this->time($c->created_at)],
            ),
            'transactions' => $this->map(Transaction::with('splits')->where('user_id', $id), fn (Transaction $t) => [
                'id' => $t->id,
                'date' => $this->date($t->date),
                'type' => $t->type,
                ...$this->money('amount', $t->amount),
                'account_id' => $t->account_id,
                'account' => $this->accountNames[$t->account_id] ?? null,
                'category_id' => $t->category_id,
                'category' => $this->categoryNames[$t->category_id] ?? null,
                'splits' => $t->splits->map(fn (TransactionSplit $s) => [
                    'category_id' => $s->category_id,
                    'category' => $this->categoryNames[$s->category_id] ?? null,
                    ...$this->money('amount', Money::ofMinor($s->amount_minor, $t->amount->currency)),
                ])->all(),
                'description' => $t->description,
                'source' => $t->source,
                'recurring_rule_id' => $t->recurring_rule_id,
                'installment_plan_id' => $t->installment_plan_id,
                'installment_number' => $t->installment_number,
                'loan_id' => $t->loan_id,
                'created_at' => $this->time($t->created_at),
            ]),
            'transfers' => $this->map(Transfer::where('user_id', $id), fn (Transfer $t) => [
                'id' => $t->id,
                'date' => $this->date($t->date),
                ...$this->money('amount', $t->amount),
                'from_account_id' => $t->from_account_id,
                'from_account' => $this->accountNames[$t->from_account_id] ?? null,
                'to_account_id' => $t->to_account_id,
                'to_account' => $this->accountNames[$t->to_account_id] ?? null,
                'description' => $t->description,
                'created_at' => $this->time($t->created_at),
            ]),
            'recurring_rules' => $this->map(RecurringRule::where('user_id', $id), fn (RecurringRule $r) => [
                'id' => $r->id,
                'type' => $r->type,
                ...$this->money('amount', $r->amount),
                'description' => $r->description,
                'frequency' => $r->frequency,
                'interval' => $r->interval,
                'start_date' => $this->date($r->start_date),
                'end_date' => $this->date($r->end_date),
                'next_run_on' => $this->date($r->next_run_on),
                'paused_at' => $this->time($r->paused_at),
                'occurrence_count' => $r->occurrence_count,
                'account_id' => $r->account_id,
                'account' => $this->accountNames[$r->account_id] ?? null,
                'category_id' => $r->category_id,
                'category' => $this->categoryNames[$r->category_id] ?? null,
            ]),
            'installment_plans' => $this->map(InstallmentPlan::where('user_id', $id), fn (InstallmentPlan $p) => [
                'id' => $p->id,
                'description' => $p->description,
                ...$this->money('total', $p->total),
                'installment_count' => $p->installment_count,
                'purchase_date' => $this->date($p->purchase_date),
                'posted_count' => $p->posted_count,
                'next_charge_on' => $this->date($p->next_charge_on),
                'status' => $p->status,
                'account_id' => $p->account_id,
                'account' => $this->accountNames[$p->account_id] ?? null,
                'category_id' => $p->category_id,
                'category' => $this->categoryNames[$p->category_id] ?? null,
                'created_at' => $this->time($p->created_at),
            ]),
            'loans' => $this->map(Loan::with('payments')->where('user_id', $id), fn (Loan $l) => [
                'id' => $l->id,
                'name' => $l->name,
                'currency' => $l->currency,
                'amount' => $this->decimal($l->principal_minor, $l->currency),
                'installment' => $this->decimal($l->installment_minor, $l->currency),
                'installment_count' => $l->totalCount(),
                'opened_on' => $this->date($l->opened_on),
                'first_due_on' => $this->date($l->first_due_on),
                'next_due_on' => $this->date($l->next_due_on),
                'closed_on' => $this->date($l->closed_on),
                'remaining' => $this->decimal($l->remaining(), $l->currency),
                'account_id' => $l->account_id,
                'account' => $this->accountNames[$l->account_id] ?? null,
                'category_id' => $l->category_id,
                'category' => $this->categoryNames[$l->category_id] ?? null,
                'transfer_id' => $l->transfer_id,
                'payments' => $l->payments->map(fn (LoanPayment $p) => [
                    'number' => $p->number,
                    'date' => $this->date($p->paid_on),
                    'principal' => $this->decimal($p->principal_minor, $l->currency),
                    'interest' => $this->decimal($p->interest_minor, $l->currency),
                    'transfer_id' => $p->transfer_id,
                    'transaction_id' => $p->transaction_id,
                ])->all(),
                'created_at' => $this->time($l->created_at),
            ]),
            'personal_debts' => $this->map(PersonalDebt::with('payments')->where('user_id', $id), fn (PersonalDebt $d) => [
                'id' => $d->id,
                'person' => $d->person,
                'direction' => $d->direction,
                'currency' => $d->currency,
                'amount' => $this->decimal($d->amount_minor, $d->currency),
                'remaining' => $this->decimal($d->remaining(), $d->currency),
                'date' => $this->date($d->opened_on),
                'due_on' => $this->date($d->due_on),
                'note' => $d->note,
                'transfer_id' => $d->transfer_id,
                'payments' => $d->payments->map(fn (PersonalDebtPayment $p) => [
                    'date' => $this->date($p->paid_on),
                    'amount' => $this->decimal($p->amount_minor, $d->currency),
                    'transfer_id' => $p->transfer_id,
                ])->all(),
                'created_at' => $this->time($d->created_at),
            ]),
            'transaction_rules' => $this->map(TransactionRule::where('user_id', $id), fn (TransactionRule $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'priority' => $r->priority,
                'is_active' => $r->is_active,
                'match_type' => $r->match_type,
                'pattern' => $r->pattern,
                'type' => $r->type,
                'account_id' => $r->account_id,
                'account' => $r->account_id === null ? null : ($this->accountNames[$r->account_id] ?? null),
                'amount_min_minor' => $r->amount_min_minor,
                'amount_max_minor' => $r->amount_max_minor,
                'currency' => $r->currency,
                'category_id' => $r->category_id,
                'category' => $this->categoryNames[$r->category_id] ?? null,
                'rename_to' => $r->rename_to,
                'last_applied_at' => $this->time($r->last_applied_at),
                'created_at' => $this->time($r->created_at),
            ]),
            'import_templates' => $this->map(ImportTemplate::where('user_id', $id), fn (ImportTemplate $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'headers' => $t->headers,
                'mapping' => $t->mapping,
                'invert' => $t->invert,
                'uses' => $t->uses,
                'last_used_at' => $this->time($t->last_used_at),
                'created_at' => $this->time($t->created_at),
            ]),
            // SMS kalıpları ve izleri (ADR 0021): SMS metni saklanmadığı için burada da yoktur.
            'sms_patterns' => $this->map(SmsPattern::where('user_id', $id), fn (SmsPattern $p) => [
                'id' => $p->id,
                'class' => $p->class,
                'uses' => $p->uses,
                'last_used_at' => $this->time($p->last_used_at),
                'created_at' => $this->time($p->created_at),
            ]),
            'sms_receipts' => $this->map(SmsReceipt::where('user_id', $id), fn (SmsReceipt $r) => [
                'id' => $r->id,
                'transaction_id' => $r->transaction_id,
                'installment_plan_id' => $r->installment_plan_id,
                'created_at' => $this->time($r->created_at),
            ]),
            'budgets' => $this->map(Budget::where('user_id', $id), fn (Budget $b) => [
                'id' => $b->id,
                'month' => $b->month->format('Y-m'),
                ...$this->money('amount', $b->amount),
                'category_id' => $b->category_id,
                'category' => $this->categoryNames[$b->category_id] ?? null,
            ]),
            'budget_rollovers' => $this->map(BudgetRollover::where('user_id', $id), fn (BudgetRollover $r) => [
                'category_id' => $r->category_id,
                'category' => $this->categoryNames[$r->category_id] ?? null,
                'mode' => $r->mode->value,
                'cap' => $r->cap_minor === null ? null : Money::ofMinor($r->cap_minor, Currency::from($r->currency))->toDecimal(),
                'currency' => $r->currency,
                'starts' => $r->starts_month->format('Y-m'),
            ]),
            'budget_period_starts' => $this->map(BudgetPeriodStart::where('user_id', $id), fn (BudgetPeriodStart $s) => [
                'month' => $s->month->format('Y-m'),
                'starts_on' => $this->date($s->starts_on),
            ]),
            'goals' => $this->map(Goal::where('user_id', $id), fn (Goal $g) => [
                'id' => $g->id,
                'title' => $g->title,
                ...$this->money('target_amount', $g->target_amount),
                'current_amount' => $g->current_amount->toDecimal(),
                'end_date' => $this->date($g->end_date),
                'created_at' => $this->time($g->created_at),
            ]),
            'goal_contributions' => $this->map(GoalContribution::where('user_id', $id), fn (GoalContribution $c) => [
                'id' => $c->id,
                'goal_id' => $c->goal_id,
                'date' => $this->date($c->date),
                ...$this->money('amount', $c->amount),
                'note' => $c->note,
                'is_opening' => $c->is_opening,
            ]),
            'scenarios' => $this->map(Scenario::with('adjustments')->where('user_id', $id), fn (Scenario $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'currency' => $s->currency,
                'changes' => $s->adjustments->map(fn (ScenarioChange $c) => [
                    'kind' => $c->kind->value,
                    'label' => $c->label,
                    'amount' => $c->amount_minor === null ? null : Money::ofMinor($c->amount_minor, Currency::from($s->currency))->toDecimal(),
                    'percent' => $c->percent,
                    'recurring_rule_id' => $c->recurring_rule_id,
                    'starts_on' => $this->date($c->starts_on),
                    'months' => $c->months,
                ])->all(),
                'created_at' => $this->time($s->created_at),
            ]),
            'net_worth_items' => $this->map(NetWorthItem::with('values')->where('user_id', $id), fn (NetWorthItem $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'kind' => $i->kind->value,
                'currency' => $i->currency,
                'closed_on' => $this->date($i->closed_on),
                'values' => $i->values->map(fn (NetWorthValue $v) => [
                    'date' => $this->date($v->valued_on),
                    'amount' => Money::ofMinor($v->amount_minor, Currency::from($i->currency))->toDecimal(),
                ])->all(),
                'created_at' => $this->time($i->created_at),
            ]),
            'portfolio_trades' => $this->map(PortfolioTrade::where('user_id', $id), fn (PortfolioTrade $t) => [
                'id' => $t->id,
                'date' => $this->date($t->traded_on),
                'asset' => $t->symbol->value,
                'side' => $t->side,
                'quantity' => AssetText::decimal($t->quantity, 'en', grouped: false),
                'unit_price' => AssetText::decimal($t->price, 'en', grouped: false),
                'fee' => Money::ofMinor($t->fee_minor, Currency::TRY)->toDecimal(),
                'currency' => Currency::TRY->value,
                'note' => $t->note,
                'transfer_id' => $t->transfer_id,
                'created_at' => $this->time($t->created_at),
            ]),
            'reconciliations' => $this->map(Reconciliation::with('account:id,currency', 'pending')->where('user_id', $id), fn (Reconciliation $r) => [
                'id' => $r->id,
                'account_id' => $r->account_id,
                'account' => $this->accountNames[$r->account_id] ?? null,
                'date' => $this->date($r->statement_on),
                'bank_balance' => Money::ofMinor($r->bank_balance_minor, Currency::from($r->account->currency))->toDecimal(),
                'adjustment' => Money::ofMinor($r->adjustment_minor, Currency::from($r->account->currency))->toDecimal(),
                'currency' => $r->account->currency,
                'pending' => $r->pending->map(fn ($p) => ['transaction_id' => $p->transaction_id, 'transfer_id' => $p->transfer_id])->all(),
                'completed_at' => $this->time($r->completed_at),
            ]),
            // Kategori → TÜFE grubu seçimleri (ADR 0028).
            'category_cpi_groups' => $this->rows(
                DB::table('category_cpi_groups')->where('user_id', $id)->orderBy('id')->select(['category_id', 'cpi_group', 'updated_at']),
                fn (object $c) => [
                    'category_id' => (int) $c->category_id,
                    'category' => $this->categoryNames[$c->category_id] ?? null,
                    'cpi_group' => $c->cpi_group,
                ],
            ),
            'notifications' => $this->map(
                DatabaseNotification::query()->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $id),
                fn (DatabaseNotification $n) => [
                    'id' => $n->id,
                    'type' => class_basename($n->type),
                    'data' => $n->data,
                    'read_at' => $this->time($n->read_at),
                    'created_at' => $this->time($n->created_at),
                ],
            ),
            // Açık oturumlar: cihaz ve IP kişisel veridir. Oturum içeriği (payload) yazılmaz.
            'sessions' => $this->rows(
                DB::table((string) config('session.table', 'sessions'))
                    ->where('user_id', $id)->orderBy('id')->select(['ip_address', 'user_agent', 'last_activity']),
                fn (object $s) => [
                    'ip_address' => $s->ip_address,
                    'user_agent' => $s->user_agent,
                    'last_activity' => $this->time(now()->setTimestamp((int) $s->last_activity)),
                ],
            ),
            // API belirteçleri: belirtecin özeti ve yetkileri yazılmaz.
            'api_tokens' => $this->map($user->tokens()->getQuery(), fn ($t) => [
                'name' => $t->name,
                'created_at' => $this->time($t->created_at),
                'last_used_at' => $this->time($t->last_used_at),
                'expires_at' => $this->time($t->expires_at),
            ]),
            'audit_log' => $this->map(AuditLog::where('user_id', $id), fn (AuditLog $a) => [
                'id' => $a->id,
                'action' => $a->action,
                'subject_type' => $a->subject_type,
                'subject_id' => $a->subject_id,
                'before' => $a->before,
                'after' => $a->after,
                'ip' => $a->ip,
                'request_id' => $a->request_id,
                'created_at' => $this->time($a->created_at),
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private function profile(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'pending_email' => $user->pending_email,
            'email_verified_at' => $this->time($user->email_verified_at),
            'currency' => $user->currency,
            'locale' => $user->locale,
            'budget_start_day' => (int) $user->budget_start_day,
            'budget_start_shift' => $user->budget_start_shift,
            'has_profile_photo' => $user->profile_photo !== null,
            'profile_photo' => $this->photo($user->profile_photo),
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'deletion_scheduled_at' => $this->time($user->deletion_scheduled_at),
            'created_at' => $this->time($user->created_at),
        ];
    }

    /** Fotoğraf dosyası data URI olarak (en çok 2 MB, yükleme sınırı); dosya yoksa null. */
    private function photo(?string $path): ?string
    {
        $disk = Storage::disk('public');
        if ($path === null || ! $disk->exists($path)) {
            return null;
        }

        $bytes = (string) $disk->get($path);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    /**
     * Sorgu oluşturucu satırlarını imleçle okur (modeli olmayan tablolar).
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     * @param  callable(object): array<string, mixed>  $row
     * @return iterable<array<string, mixed>>
     */
    private function rows($query, callable $row): iterable
    {
        foreach ($query->cursor() as $record) {
            yield $row($record);
        }
    }

    /** @return iterable<array<string, mixed>> */
    private function accountRows(int $userId): iterable
    {
        // Bakiye hesabı hesap başına değil, bütün hesaplar için üç toplu sorguyla yapılır.
        foreach ($this->accounts->listFor($userId, includeArchived: true) as $a) {
            yield [
                'id' => $a->id,
                'name' => $a->name,
                'type' => $a->type,
                ...$this->money('opening_balance', $a->opening_balance),
                'balance' => $a->balance?->toDecimal(),
                'statement_day' => $a->statement_day,
                'payment_due_days' => $a->payment_due_days,
                'credit_limit' => $a->credit_limit?->toDecimal(),
                'card_last_four' => $a->card_last_four,
                'archived_at' => $this->time($a->archived_at),
                'created_at' => $this->time($a->created_at),
            ];
        }
    }

    /**
     * Sorguyu kimlik sırasıyla parça parça okur ve her satırı dönüştürür.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  callable(TModel): array<string, mixed>  $row
     * @return iterable<array<string, mixed>>
     */
    private function map($query, callable $row): iterable
    {
        foreach ($query->lazyById(self::CHUNK) as $model) {
            yield $row($model);
        }
    }

    /**
     * @param  resource  $out
     * @param  iterable<array<string, mixed>>  $rows
     */
    private function section($out, string $key, iterable $rows): int
    {
        fwrite($out, ",\n  ".$this->json($key).': [');
        $count = 0;
        foreach ($rows as $row) {
            fwrite($out, ($count > 0 ? ',' : '')."\n    ".$this->json($row));
            $count++;
        }
        fwrite($out, $count > 0 ? "\n  ]" : ']');

        return $count;
    }

    /** @return array<string, string|null> */
    private function money(string $key, ?Money $money): array
    {
        return [$key => $money?->toDecimal(), 'currency' => $money?->currency->value];
    }

    private function date(?DateTimeInterface $value): ?string
    {
        return $value?->format('Y-m-d');
    }

    private function time(?DateTimeInterface $value): ?string
    {
        return $value?->format(DATE_ATOM);
    }

    private function json(mixed $value): string
    {
        return json_encode($value, self::JSON_FLAGS);
    }
}
