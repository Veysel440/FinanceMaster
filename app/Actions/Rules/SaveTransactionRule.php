<?php

namespace App\Actions\Rules;

use App\Actions\Transactions\RecordsTransactionEffects;
use App\Actions\Transactions\SyncReversals;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Project;
use App\Models\Transaction;
use App\Models\TransactionRule;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BudgetService;
use App\Services\Categorization\CategorySuggester;
use App\Services\FinancialLogger;
use App\Services\Rules\RuleSet;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kural oluşturur, günceller, siler ve var olan kayıtlara uygular.
 * Her değişiklik denetim kaydına yazılır; uygulamada her işlem için ayrı
 * denetim satırı oluşur ve bütçe uyarıları normal kayıttaki gibi gönderilir.
 */
class SaveTransactionRule
{
    /** Bir uygulamada değiştirilen en fazla işlem; fazlası için yeniden çalıştırılır. */
    public const APPLY_LIMIT = 500;

    /** Önizlemede gösterilen örnek işlem sayısı. */
    public const SAMPLE_SIZE = 20;

    use RecordsTransactionEffects;

    public function __construct(
        private AuditLogger $audit,
        private BudgetService $budgets,
        private FinancialLogger $log,
        private SyncReversals $reversals,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(int $userId, array $data): TransactionRule
    {
        return DB::transaction(function () use ($userId, $data) {
            // Sınır yarışla aşılmasın: kullanıcı satırı kilitlenir.
            User::whereKey($userId)->lockForUpdate()->first();
            if (TransactionRule::where('user_id', $userId)->count() >= TransactionRule::MAX_PER_USER) {
                throw ValidationException::withMessages(['name' => __('errors.rule.limit', ['max' => TransactionRule::MAX_PER_USER])]);
            }

            $rule = (new TransactionRule(['priority' => 100, 'is_active' => true]))->forceFill(['user_id' => $userId]);
            $this->fill($rule, $data);
            $rule->save();
            $this->audit->created('transaction_rule', $rule);

            return $rule;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(TransactionRule $rule, array $data): TransactionRule
    {
        return DB::transaction(function () use ($rule, $data) {
            $rule = TransactionRule::whereKey($rule->id)->lockForUpdate()->firstOrFail();
            $before = $this->audit->snapshot($rule);
            $this->fill($rule, $data);
            $rule->save();
            $this->audit->updated('transaction_rule', $rule, $before);

            return $rule;
        });
    }

    public function delete(TransactionRule $rule): void
    {
        DB::transaction(function () use ($rule) {
            $before = $this->audit->snapshot($rule);
            $rule->delete();
            $this->audit->deleted('transaction_rule', $rule, $before);
        });
    }

    /**
     * Kuralı var olan kayıtlara uygular. `dryRun` hiçbir şey yazmaz, yalnızca
     * kaç kaydın uyduğunu ve değişeceğini söyler. Taksit ve düzenli işlemden
     * gelen kayıtlar atlanır: onların kategorisi planlarından gelir.
     *
     * Toplu yol (ADR 0019): kayıtlar yalnızca gereken sütunlarla taranır,
     * değişecekler kilitlenip kilit altında yeniden denetlenir, tek sorguyla
     * güncellenir; denetim kaydı her işlem için ayrı satır olarak tek sorguda
     * yazılır, bütçe eşikleri her ay için bir kez hesaplanır. Hepsi tek veritabanı
     * işlemidir: yarıda hata olursa hiçbir kayıt değişmez.
     *
     * @return array{matched: int, changed: int, applied: int, truncated: bool, sample: list<Transaction>}
     */
    public function apply(TransactionRule $rule, bool $dryRun): array
    {
        if ($dryRun) {
            [$matched, $ids] = $this->scan($rule);

            return $this->result($matched, $ids, 0);
        }

        [$result, $alerts] = DB::transaction(function () use ($rule) {
            // Eşzamanlı düzenleme ya da ikinci uygulama: kuralın en güncel hâli kilit altında okunur.
            $rule = TransactionRule::whereKey($rule->id)->lockForUpdate()->firstOrFail();
            [$matched, $ids] = $this->scan($rule);
            [$applied, $alerts] = $this->write($rule, array_slice($ids, 0, self::APPLY_LIMIT));

            $before = $this->audit->snapshot($rule);
            $rule->forceFill(['last_applied_at' => now()])->save();
            $this->audit->updated('transaction_rule', $rule, $before, 'transaction_rule.applied');

            return [$this->result($matched, $ids, $applied), $alerts];
        });

        $this->deliverAlertsAfterCommit($alerts);
        $this->log->transactionRuleApplied($rule->user_id, $rule->id, $result['applied']);

        return $result;
    }

    /**
     * Kurala uyan kayıtları en yeniden eskiye tarar; model kurmadan, yalnızca
     * gereken sütunlarla.
     *
     * @return array{0: int, 1: list<int>} [uyan sayısı, değişecek işlem kimlikleri]
     */
    private function scan(TransactionRule $rule): array
    {
        $set = new RuleSet([$rule]);
        // Model alanı okumak satır sorgusundan pahalıdır; on binlerce satırda yinelenmez.
        $byAmount = $rule->hasAmountCondition();
        $matched = 0;
        $ids = [];
        // Elle bölünmüş işlemin kategorisine kural dokunmaz (ADR 0038); adı değişebilir.
        $split = DB::table('transaction_splits')->where('user_id', $rule->user_id)->distinct()->pluck('transaction_id')->flip();

        $rows = Transaction::where('user_id', $rule->user_id)
            ->whereNotNull('description')
            ->when($rule->type !== null, fn ($q) => $q->where('type', $rule->type))
            ->when($rule->account_id !== null, fn ($q) => $q->where('account_id', $rule->account_id))
            ->when($rule->hasAmountCondition(), fn ($q) => $q->where('currency', $rule->currency))
            ->orderByDesc('date')->orderByDesc('id')
            ->select(['id', 'description', 'type', 'account_id', 'amount_minor', 'currency', 'category_id', 'project_id', 'date', 'installment_plan_id', 'recurring_rule_id', 'loan_id', 'term_deposit_id', 'zakat_payment_id', 'reverses_transaction_id'])
            ->toBase()
            ->cursor();

        foreach ($rows as $row) {
            // Planlı kayda dokunulmaz; ters kayıt asıl işlemi izler. SQL'de "IS NULL" koşulu MySQL'e yanlış dizin seçtiriyor (bkz. RecurringDetector).
            if ($row->installment_plan_id !== null || $row->recurring_rule_id !== null || $row->loan_id !== null || $row->term_deposit_id !== null || $row->zakat_payment_id !== null || $row->reverses_transaction_id !== null) {
                continue;
            }
            $amount = $byAmount ? Money::ofMinor((int) $row->amount_minor, Currency::from($row->currency)) : null;
            if ($set->match($row->description, $row->type, (int) $row->account_id, $amount) === null) {
                continue;
            }
            $matched++;
            if ($this->changes($rule, (int) $row->category_id, $row->description, $split->has($row->id), $row->project_id !== null, substr($row->date, 0, 10)) !== []) {
                $ids[] = (int) $row->id;
            }
        }

        return [$matched, $ids];
    }

    /**
     * @param  list<int>  $ids
     * @return array{0: int, 1: list<int>} [değiştirilen sayı, gönderilecek bütçe uyarıları]
     */
    private function write(TransactionRule $rule, array $ids): array
    {
        if ($ids === []) {
            return [0, []];
        }

        $set = new RuleSet([$rule]);
        $changes = [];
        $recategorized = [];
        $renamed = [];
        $linked = [];
        // Kilit altında yeniden denetlenir: tarama ile kilit arasında değişen kayıt atlanır.
        foreach (Transaction::whereIn('id', $ids)->where('user_id', $rule->user_id)->orderBy('id')->lockForUpdate()->withExists('splits')->get() as $t) {
            if ($set->match($t->description, $t->type, $t->account_id, $t->amount) === null) {
                continue;
            }
            $diff = $this->changes($rule, (int) $t->category_id, $t->description, (bool) $t->getAttribute('splits_exists'), $t->project_id !== null, $t->date->toDateString());
            if ($diff === []) {
                continue;
            }
            $t->offsetUnset('splits_exists');
            $before = $this->audit->snapshot($t);
            $t->forceFill($diff);
            $changes[] = [$t, $before];
            if (isset($diff['category_id'])) {
                $recategorized[] = $t->id;
            }
            if (isset($diff['description'])) {
                $renamed[] = $t->id;
            }
            if (isset($diff['project_id'])) {
                $linked[] = $t->id;
            }
        }

        $now = now();
        foreach (array_chunk($recategorized, 500) as $chunk) {
            Transaction::whereIn('id', $chunk)->update(['category_id' => $rule->category_id, 'updated_at' => $now]);
        }
        foreach (array_chunk($renamed, 500) as $chunk) {
            Transaction::whereIn('id', $chunk)->update(['description' => $rule->rename_to, 'updated_at' => $now]);
        }
        foreach (array_chunk($linked, 500) as $chunk) {
            Transaction::whereIn('id', $chunk)->update(['project_id' => $rule->project_id, 'updated_at' => $now]);
        }
        $this->audit->updatedMany('transaction', $changes);
        $this->reversals->handle(array_map(fn (array $c) => (int) $c[0]->id, $changes));

        // Bütçe eşiği (kategori, dönem, birim) başına bir kez denetlenir.
        // Eski kategorinin harcaması yalnızca azalır; uyarı gerekmez.
        $spending = [];
        $moved = array_flip($recategorized);
        foreach ($changes as [$t]) {
            if ($t->type === 'expense' && isset($moved[$t->id])) {
                $date = $t->date->toDateString();
                $spending[$t->currency][$date] = [$rule->category_id, $date];
            }
        }
        // Bütçe kilitleri her istekte aynı para birimi sırasıyla alınır (kilitlenme olmaz).
        ksort($spending);
        $alerts = [];
        foreach ($spending as $currency => $rows) {
            array_push($alerts, ...$this->budgets->recordCrossedThresholdsFor($rule->user_id, Currency::from($currency), array_values($rows)));
        }

        return [count($changes), $alerts];
    }

    /**
     * @param  list<int>  $ids
     * @return array{matched: int, changed: int, applied: int, truncated: bool, sample: list<Transaction>}
     */
    private function result(int $matched, array $ids, int $applied): array
    {
        $sampleIds = array_slice($ids, 0, self::SAMPLE_SIZE);

        return [
            'matched' => $matched,
            'changed' => count($ids),
            'applied' => $applied,
            'truncated' => count($ids) > self::APPLY_LIMIT,
            'sample' => $sampleIds === [] ? [] : Transaction::with('category', 'account', 'splits.category', 'fuel')->withReversed()->whereIn('id', $sampleIds)
                ->orderByDesc('date')->orderByDesc('id')->get()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function changes(TransactionRule $rule, int $categoryId, ?string $description, bool $split, bool $hasProject, string $date): array
    {
        $changes = [];
        if (! $split && $categoryId !== $rule->category_id) {
            $changes['category_id'] = $rule->category_id;
        }
        if ($rule->rename_to !== null && $description !== $rule->rename_to) {
            $changes['description'] = $rule->rename_to;
        }
        // Kullanıcının seçtiği proje ezilmez (ADR 0067).
        if (! $hasProject && ($project = Project::idFor($rule->project, $date)) !== null) {
            $changes['project_id'] = $project;
        }

        return $changes;
    }

    /** @param  array<string, mixed>  $data */
    private function fill(TransactionRule $rule, array $data): void
    {
        $rule->fill(array_intersect_key($data, array_flip([
            'name', 'priority', 'is_active', 'match_type', 'pattern', 'type', 'account_id', 'category_id', 'project_id', 'rename_to',
        ])));
        foreach (['amount_min', 'amount_max'] as $field) {
            if (array_key_exists($field, $data)) {
                $rule->setAttribute($field.'_minor', $data[$field] === null ? null : Money::parseMinor($data[$field]));
            }
        }

        if (mb_strlen(CategorySuggester::normalize($rule->pattern)) < 2) {
            throw ValidationException::withMessages(['pattern' => __('errors.rule.pattern')]);
        }
        if ($rule->amount_min_minor !== null && $rule->amount_max_minor !== null && $rule->amount_max_minor < $rule->amount_min_minor) {
            throw ValidationException::withMessages(['amount_max' => __('errors.rule.range')]);
        }

        // Tutar koşulu bir para biriminde anlamlıdır: hesap seçiliyse onunki,
        // değilse verilen ya da kullanıcının varsayılan birimi.
        if (! $rule->hasAmountCondition()) {
            $rule->currency = null;
        } elseif ($rule->account_id !== null) {
            $rule->currency = (string) Account::whereKey($rule->account_id)->value('currency');
        } else {
            $rule->currency = $data['currency'] ?? $rule->currency ?? (string) User::whereKey($rule->user_id)->value('currency');
        }
    }
}
