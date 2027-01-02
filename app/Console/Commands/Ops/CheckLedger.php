<?php

namespace App\Console\Commands\Ops;

use App\Models\Account;
use App\Models\PortfolioTrade;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Muhasebe değişmezlerini bütün kayıtlarda denetler (ADR 0070): tek satır
 * kuralları ve veritabanı kısıtının göremediği satırlar arası eşitlikler.
 *
 * **Salt okunur**: salt okunur bir DB işleminde çalışır, hiçbir kaydı düzeltmez.
 * Çıktıda tutar, ad ya da açıklama yoktur; yalnızca kural, sayı ve kimlikler.
 * Kurala uymayan kayıt varsa çıkış kodu 1, yoksa 0.
 */
class CheckLedger extends Command
{
    protected $signature = 'finance:ledger:check
        {--json : Sonucu JSON olarak yaz}';

    protected $description = 'Muhasebe değişmezlerini salt okunur denetler (ADR 0070)';

    /** Kural başına gösterilen örnek kimlik. */
    private const EXAMPLES = 10;

    /** Karşı ucu boş transferin sahibi: tablo → tutarın karşılığı olan sütun. Gün takibinin ve vadeli hesabın kuralı ayrıdır (circle.links, deposit.links). */
    private const OWNERS = [
        'personal_debts' => 'amount_minor',
        'personal_debt_payments' => 'amount_minor',
        'loans' => 'principal_minor',
        'loan_payments' => 'principal_minor',
    ];

    /** Sonradan gelen tablolar ve göçleri: göçü çalışmamışsa tablonun kuralı atlanır, eski sürüm göçten önce denetlenebilir. */
    private const TABLES = [
        'transaction_splits' => '2027_01_01_090000_create_transaction_splits_table',
        'portfolio_trades' => '2027_01_03_090000_create_portfolio_trades_table',
        'personal_debts' => '2027_01_05_090000_create_debts_tables',
        'personal_debt_payments' => '2027_01_05_090000_create_debts_tables',
        'loans' => '2027_01_05_090000_create_debts_tables',
        'loan_payments' => '2027_01_05_090000_create_debts_tables',
        'savings_circle_rounds' => '2027_02_07_090000_link_savings_circle_rounds',
        'term_deposits' => '2027_02_09_090000_link_term_deposits',
    ];

    /** Bağ sütunlarından önce de var olan tablolar ve o göçün getirdiği sütun. */
    private const LINKED_LATER = ['savings_circle_rounds' => 'transfer_id', 'term_deposits' => 'open_transfer_id'];

    /** Kural → okuduğu, sonradan gelen tablolar. */
    private const NEEDS = [
        'portfolio.transfer' => ['portfolio_trades'],
        'split.amount' => ['transaction_splits'],
        'split.total' => ['transaction_splits'],
        'split.main_category' => ['transaction_splits'],
        'loan.interest' => ['loan_payments'],
        'loan.principal' => ['loans', 'loan_payments'],
        'debt.payments' => ['personal_debts', 'personal_debt_payments'],
        'circle.links' => ['savings_circle_rounds', 'portfolio_trades'],
        'deposit.links' => ['term_deposits'],
    ];

    public function handle(): int
    {
        $pending = $this->pendingTables();
        $rules = $this->rules($pending);
        $skipped = array_keys(array_filter(self::NEEDS, fn (array $tables) => array_intersect($tables, $pending) !== []));
        $rules = array_diff_key($rules, array_flip($skipped));

        // Bütün kurallar aynı görüntüye bakar. Açık bir işlemin içinde (testler) özellik değiştirilemez.
        if (DB::transactionLevel() === 0) {
            DB::statement('SET TRANSACTION READ ONLY');
        }
        DB::beginTransaction();
        try {
            $findings = [];
            foreach ($rules as $name => [$title, $rule]) {
                $found = $rule();
                if ($found['count'] > 0) {
                    $findings[] = ['rule' => $name, 'title' => $title, ...$found];
                }
            }
        } finally {
            DB::rollBack();
        }

        if ($this->option('json')) {
            $this->line((string) json_encode(['findings' => $findings], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } elseif ($findings === []) {
            $this->info('Bütün kurallar sağlanıyor: '.count($rules).' kural denetlendi.');
        } else {
            $this->table(['Kural', 'Açıklama', 'Kayıt', 'Örnek kimlikler'], array_map(
                fn (array $f) => [$f['rule'], $f['title'], $f['count'], implode(', ', $f['ids'])], $findings,
            ));
            $this->warn(count($findings).' kural sağlanmıyor. Hiçbir kayıt değiştirilmedi.');
        }
        if ($skipped !== [] && ! $this->option('json')) {
            $this->warn('Tablosu henüz olmayan '.count($skipped).' kural atlandı: '.implode(', ', $skipped).'. Göçlerden sonra yeniden çalıştırın.');
        }

        return $findings === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Göçü çalışmış ama kendisi olmayan tablo burada sayılmaz: sorgu hata verir, kayıp gizlenmez.
     *
     * @return list<string>
     */
    private function pendingTables(): array
    {
        $ran = DB::table('migrations')->whereIn('migration', self::TABLES)->pluck('migration')->all();

        return array_keys(array_filter(self::TABLES, fn (string $migration, string $table) => ! in_array($migration, $ran, true)
            && ! (isset(self::LINKED_LATER[$table]) ? Schema::hasColumn($table, self::LINKED_LATER[$table]) : Schema::hasTable($table)), ARRAY_FILTER_USE_BOTH));
    }

    /**
     * @param  list<string>  $pending
     * @return array<string, array{string, Closure(): array{count: int, ids: list<int>}}>
     */
    private function rules(array $pending): array
    {
        $owners = array_diff_key(self::OWNERS, array_flip($pending));
        $owning = array_map(fn (string $table) => $table.'.transfer_id', array_diff([...array_keys(self::OWNERS), 'portfolio_trades', 'savings_circle_rounds'], $pending));
        if (! in_array('term_deposits', $pending, true)) {
            $owning = [...$owning, 'term_deposits.open_transfer_id', 'term_deposits.close_transfer_id'];
        }
        // Kirli veri ters kayıt göçünü durdurduysa komut sütun eklenmeden önce de çalışmalı.
        $reversible = Schema::hasColumn('transactions', 'reverses_transaction_id');
        // Döviz bozdurma göçünden önce giren birim çıkanınkidir.
        $exchangeable = Schema::hasColumn('transfers', 'to_currency');
        $received = $exchangeable ? 'to_currency' : 'currency';
        $rules = [
            'transfer.amount' => ['Transfer tutarı artı olmalı', $this->rows('transfers', fn (Builder $q) => $q->where('transfers.amount_minor', '<=', 0))],
            'transfer.accounts' => ['Transferin en az bir ucu dolu ve uçları farklı olmalı', $this->rows('transfers', fn (Builder $q) => $q
                ->where(fn (Builder $w) => $w->whereNull('from_account_id')->whereNull('to_account_id'))->orWhereColumn('from_account_id', 'to_account_id'))],
            'transfer.account_match' => ['Transferin para birimi ve kullanıcısı hesabınki olmalı', $this->rows('transfers', fn (Builder $q) => $q
                ->join('accounts as a', fn ($j) => $j->on('a.id', '=', 'transfers.from_account_id')->orOn('a.id', '=', 'transfers.to_account_id'))
                ->whereRaw("a.user_id <> transfers.user_id OR a.currency <> CASE WHEN a.id = transfers.from_account_id THEN transfers.currency ELSE transfers.{$received} END"))],
            'transfer.owner' => ['Karşı ucu boş transfer tek bir borç, kredi, portföy, gün ya da vadeli hesap kaydına bağlı olmalı', $this->rows('transfers', fn (Builder $q) => $q
                ->where(fn (Builder $w) => $w->whereNull('from_account_id')->orWhereNull('to_account_id'))
                ->whereRaw('('.implode(' + ', array_map(
                    fn (string $link) => '(SELECT COUNT(*) FROM '.Str::before($link, '.')." WHERE {$link} = transfers.id)", $owning,
                ) ?: ['0']).') <> 1'))],
            'transfer.owner_amount' => ['Bağlı transferin tutarı kaydınkiyle aynı olmalı', $this->ownerAmounts($owners)],
            'portfolio.transfer' => ['Portföy transferinin tutarı ve yönü alış ya da satışınki olmalı', $this->portfolioTransfers()],
            'transaction.amount' => ['İşlem tutarı artı, ters kayıtta eksi olmalı', $this->rows('transactions', fn (Builder $q) => $q
                ->whereRaw($reversible ? '(amount_minor > 0) <> (reverses_transaction_id IS NULL) OR amount_minor = 0' : 'amount_minor <= 0'))],
            'transaction.account_match' => ['İşlemin para birimi ve kullanıcısı hesabınki olmalı', $this->rows('transactions', fn (Builder $q) => $q
                ->join('accounts as a', 'a.id', '=', 'transactions.account_id')->where(fn (Builder $w) => $this->mismatch($w, 'transactions')))],
            'reversal.match' => ['Ters kayıt, aynı hesaptaki daha eski bir giderin olmalı; kategorisi ve projesi onunki', $this->rows('transactions', fn (Builder $q) => $q
                ->join('transactions as o', 'o.id', '=', 'transactions.reverses_transaction_id')
                ->whereRaw("o.reverses_transaction_id IS NOT NULL OR o.type <> 'expense' OR transactions.type <> 'expense' OR o.user_id <> transactions.user_id OR o.account_id <> transactions.account_id"
                    .' OR o.date > transactions.date OR o.category_id <> transactions.category_id OR NOT (o.project_id <=> transactions.project_id)'))],
            'reversal.total' => ['Ters kayıtların toplamı asıl tutarı aşmamalı', fn (): array => $this->result(DB::table('transactions')
                ->joinSub($this->total('transactions', 'reverses_transaction_id', 'amount_minor')->whereNotNull('reverses_transaction_id'), 's', 's.owner_id', '=', 'transactions.id')
                ->whereRaw('transactions.amount_minor + s.total < 0')->select('transactions.id as found'))],
            'split.amount' => ['Bölme payı sıfır olamaz, işareti işleminki olmalı', $this->rows('transaction_splits', fn (Builder $q) => $q
                ->join('transactions as t', 't.id', '=', 'transaction_splits.transaction_id')
                ->whereRaw('SIGN(transaction_splits.amount_minor) <> SIGN(t.amount_minor)'), 'transaction_id')],
            // Geri alınan son pay ana kategorinin olmayabilir: ters kayıtta toplam tutara eşit olabilir.
            'split.total' => ['Payların toplamı işlem tutarından az olmalı', fn (): array => $this->result(DB::table('transactions')
                ->joinSub($this->total('transaction_splits', 'transaction_id', 'amount_minor'), 's', 's.owner_id', '=', 'transactions.id')
                ->whereRaw('(transactions.amount_minor > 0 AND s.total >= transactions.amount_minor) OR (transactions.amount_minor < 0 AND s.total < transactions.amount_minor)')
                ->select('transactions.id as found'))],
            'split.main_category' => ['Ana kategori ayrıca pay olamaz', $this->rows('transaction_splits', fn (Builder $q) => $q
                ->join('transactions as t', 't.id', '=', 'transaction_splits.transaction_id')->whereColumn('t.category_id', 'transaction_splits.category_id'), 'transaction_id')],
            'loan.interest' => ['Kredi ödemesinin faizi bağlı gider işlemiyle aynı olmalı', $this->rows('loan_payments', fn (Builder $q) => $q
                ->join('transactions as t', 't.id', '=', 'loan_payments.transaction_id')->whereColumn('t.amount_minor', '<>', 'loan_payments.interest_minor'))],
            'loan.principal' => ['Ödenen anapara kredi tutarını aşmamalı, kapanan kredide ona eşit olmalı', $this->loanPrincipal()],
            'debt.payments' => ['Kişi borcunun ödemeleri borcu aşmamalı', $this->sums(
                'personal_debts', 'id', 'amount_minor', fn () => $this->total('personal_debt_payments', 'personal_debt_id', 'amount_minor'), '>',
            )],
            // Altın gününde ödenen TL'nin karşılığı miktardan çıkmaz; yalnızca yönüne bakılır.
            'circle.links' => ['İşaretli dönemin transferi ya da portföy kaydı aynı yönde ve miktarda olmalı', $this->rows('savings_circle_rounds', fn (Builder $q) => $q
                ->join('savings_circles as c', 'c.id', '=', 'savings_circle_rounds.savings_circle_id')
                ->leftJoin('transfers as t', 't.id', '=', 'savings_circle_rounds.transfer_id')
                ->leftJoin('portfolio_trades as p', 'p.id', '=', 'savings_circle_rounds.portfolio_trade_id')
                ->where(fn (Builder $w) => $w->whereNotNull('t.id')->orWhereNotNull('p.id'))
                ->whereRaw('((t.id IS NOT NULL AND p.id IS NOT NULL) OR savings_circle_rounds.done_on IS NULL OR savings_circle_rounds.quantity IS NULL'
                    .' OR t.user_id <> c.user_id OR p.user_id <> c.user_id OR (t.id IS NOT NULL AND (t.to_account_id IS NOT NULL) <> savings_circle_rounds.mine)'
                    ." OR (c.asset IN ('try', 'usd', 'eur') AND t.amount_minor * 100 <> savings_circle_rounds.quantity)"
                    ." OR p.symbol <> c.asset OR (p.side = 'buy') <> savings_circle_rounds.mine OR p.quantity <> savings_circle_rounds.quantity)"))],
            // Dönen paranın anaparası transfer, üstü gelir işlemidir; anaparadan azı döndüyse işlem yoktur.
            'deposit.links' => ['Vadeli hesabın transferleri ve getiri işlemi kayıttaki tutarla aynı olmalı', $this->rows('term_deposits', fn (Builder $q) => $q
                ->leftJoin('transfers as o', 'o.id', '=', 'term_deposits.open_transfer_id')
                ->leftJoin('transfers as c', 'c.id', '=', 'term_deposits.close_transfer_id')
                ->leftJoin('transactions as i', 'i.term_deposit_id', '=', 'term_deposits.id')
                ->whereRaw('(o.from_account_id IS NULL AND o.id IS NOT NULL OR o.user_id <> term_deposits.user_id OR o.currency <> term_deposits.currency OR o.amount_minor <> term_deposits.principal_minor'
                    .' OR c.id IS NOT NULL AND (c.to_account_id IS NULL OR term_deposits.closed_on IS NULL OR c.user_id <> term_deposits.user_id OR c.currency <> term_deposits.currency'
                    .' OR c.amount_minor <> LEAST(term_deposits.principal_minor, term_deposits.received_minor)'
                    .' OR term_deposits.principal_minor + COALESCE(i.amount_minor, 0) <> GREATEST(term_deposits.principal_minor, term_deposits.received_minor))'
                    ." OR i.id IS NOT NULL AND (c.id IS NULL OR i.type <> 'income' OR i.account_id <> c.to_account_id))"))],
            'goal.total' => ['Hedefte biriken, katkıların toplamı olmalı', $this->rows('goals', fn (Builder $q) => $q
                ->leftJoinSub($this->total('goal_contributions', 'goal_id', 'amount_minor'), 's', 's.owner_id', '=', 'goals.id')
                ->whereRaw('goals.current_amount_minor <> COALESCE(s.total, 0)'))],
        ];

        if ($exchangeable) {
            $rules['transfer.exchange'] = ['Giren tutar aynı birimde çıkanla aynı, döviz bozdurmada artı olmalı ve iki uç da dolu olmalı', $this->rows('transfers', fn (Builder $q) => $q
                ->whereRaw('(to_currency = currency AND to_amount_minor <> amount_minor)'
                    .' OR (to_currency <> currency AND (to_amount_minor <= 0 OR from_account_id IS NULL OR to_account_id IS NULL))'))];
        }
        if (Schema::hasColumn('transactions', 'zakat_payment_id')) {
            $rules['zakat.links'] = ['Zekât sayfasından yazılan gider, oradaki kayıtla aynı olmalı', $this->rows('transactions', fn (Builder $q) => $q
                ->join('zakat_payments as z', 'z.id', '=', 'transactions.zakat_payment_id')
                ->whereRaw("(transactions.type <> 'expense' OR transactions.currency <> 'TRY' OR transactions.user_id <> z.user_id OR transactions.amount_minor <> z.amount_minor OR DATE(transactions.date) <> z.paid_on)"))];
        }
        if (Schema::hasTable('card_cycles')) {
            $rules['card.cycle'] = ['Kartın bugünkü ekstre ayarı, geçmişindeki son ayar olmalı', $this->rows('accounts', fn (Builder $q) => $q
                ->leftJoin('card_cycles as c', fn ($j) => $j->on('c.account_id', '=', 'accounts.id')
                    ->whereRaw('c.effective_from = (SELECT MAX(m.effective_from) FROM card_cycles m WHERE m.account_id = accounts.id)'))
                ->whereRaw("(accounts.type <> 'credit_card' AND c.id IS NOT NULL) OR (accounts.type = 'credit_card' AND accounts.statement_day IS NOT NULL AND (c.id IS NULL"
                    .' OR c.statement_day <> accounts.statement_day OR c.payment_due_days <> COALESCE(accounts.payment_due_days, '.Account::DEFAULT_PAYMENT_DUE_DAYS.') OR c.due_shift <> accounts.due_shift))'))];
        } else {
            // Kart göçü bu kayıtta durur; göçten sonra aynı koşulu veritabanı kısıtı korur.
            $rules['card.settings'] = ['Kesim günü 1–28, son ödeme süresi 1–31 olmalı', $this->rows('accounts', fn (Builder $q) => $q
                ->whereRaw('NOT (COALESCE(statement_day, 1) BETWEEN 1 AND 28 AND COALESCE(payment_due_days, 1) BETWEEN 1 AND 31)'))];
        }

        return $reversible ? $rules : array_diff_key($rules, ['reversal.match' => 1, 'reversal.total' => 1]);
    }

    /** @param  Closure(Builder): Builder  $broken */
    private function rows(string $table, Closure $broken, string $id = 'id'): Closure
    {
        // Birleştirme aynı kaydı iki kez verebilir (iki ucu da yanlış transfer).
        return fn (): array => $this->result($broken(DB::table($table))->select("{$table}.{$id} as found")->distinct());
    }

    /** @param  Closure(): Builder  $total */
    private function sums(string $table, string $id, string $column, Closure $total, string $operator): Closure
    {
        return fn (): array => $this->result(DB::table($table)->joinSub($total(), 's', 's.owner_id', '=', "{$table}.{$id}")
            ->whereRaw("s.total {$operator} {$table}.{$column}")->select("{$table}.{$id} as found"));
    }

    private function total(string $table, string $owner, string $column): Builder
    {
        return DB::table($table)->groupBy($owner)->selectRaw("{$owner} as owner_id, SUM({$column}) as total");
    }

    /** @return array{count: int, ids: list<int>} */
    private function result(Builder $found): array
    {
        $count = DB::query()->fromSub($found, 'f')->count();
        $ids = $count === 0 ? [] : DB::query()->fromSub($found, 'f')->orderBy('found')->limit(self::EXAMPLES)->pluck('found')->map(fn ($id) => (int) $id)->all();

        return ['count' => $count, 'ids' => array_values($ids)];
    }

    private function mismatch(Builder $query, string $table): Builder
    {
        return $query->whereColumn('a.currency', '<>', "{$table}.currency")->orWhereColumn('a.user_id', '<>', "{$table}.user_id");
    }

    /** @param  array<string, string>  $owners */
    private function ownerAmounts(array $owners): Closure
    {
        return function () use ($owners): array {
            $found = null;
            foreach ($owners as $table => $column) {
                $part = DB::table($table)->join('transfers', 'transfers.id', '=', "{$table}.transfer_id")
                    ->whereColumn('transfers.amount_minor', '<>', "{$table}.{$column}")->select('transfers.id as found');
                $found = $found === null ? $part : $found->union($part);
            }

            return $found === null ? ['count' => 0, 'ids' => []] : $this->result($found);
        };
    }

    /** Miktar × fiyat yuvarlaması SQL'de yinelenmez; uygulamanın kendi hesabı kullanılır. */
    private function portfolioTransfers(): Closure
    {
        return function (): array {
            $ids = [];
            $count = 0;
            foreach (PortfolioTrade::with('transfer')->whereNotNull('transfer_id')->lazyById(500) as $trade) {
                $transfer = $trade->transfer;
                $signed = $transfer === null ? 0 : ($transfer->from_account_id === null ? $transfer->amount->minor : -$transfer->amount->minor);
                if ($signed !== $trade->toTrade()->cash()) {
                    $count++;
                    if (count($ids) < self::EXAMPLES) {
                        $ids[] = $trade->id;
                    }
                }
            }

            return ['count' => $count, 'ids' => $ids];
        };
    }

    private function loanPrincipal(): Closure
    {
        return fn (): array => $this->result(DB::table('loans')
            ->leftJoinSub($this->total('loan_payments', 'loan_id', 'principal_minor'), 's', 's.owner_id', '=', 'loans.id')
            ->whereRaw('COALESCE(s.total, 0) > loans.principal_minor OR (loans.closed_on IS NOT NULL AND COALESCE(s.total, 0) <> loans.principal_minor)')
            ->select('loans.id as found'));
    }
}
