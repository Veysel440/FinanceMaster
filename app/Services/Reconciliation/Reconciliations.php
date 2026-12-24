<?php

namespace App\Services\Reconciliation;

use App\Actions\Transactions\CreateTransaction;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Reconciliation;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Services\AccountService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Banka hesap mutabakatı (ADR 0037). Hareketler işaretlenmez ve kilitlenmez:
 * tamamlanan mutabakatın kapsamı, gün ve en büyük kayıt numaralarıyla her an
 * yeniden hesaplanır. Kapsanan bir kayıt sonradan değişirse toplam artık
 * bankanın bakiyesini vermez ve sapma görünür.
 */
final class Reconciliations
{
    /** Ekranda listelenen ve açıklama aranan hareket sayısı. */
    public const MAX_MOVEMENTS = 300;

    /** Beklemede bırakılabilen hareket: listedekiler ve öncekinden kalanlar. */
    public const MAX_PENDING = 2 * self::MAX_MOVEMENTS;

    /** Elle girilebilen en büyük tutar (MoneyRules::MAX_AMOUNT), kuruş. */
    private const MAX_MINOR = 99_999_999_999;

    private const SIGNED = "CASE WHEN type = 'income' THEN amount_minor ELSE -amount_minor END";

    public function __construct(
        private CreateTransaction $createTransaction,
        private AccountService $accounts,
    ) {}

    public function open(Account $account): ?Reconciliation
    {
        return Reconciliation::where('account_id', $account->id)->whereNull('completed_at')->first();
    }

    public function last(Account $account): ?Reconciliation
    {
        return Reconciliation::where('account_id', $account->id)->whereNotNull('completed_at')
            ->orderByDesc('statement_on')->orderByDesc('id')->first();
    }

    /**
     * Hesabın mutabakat durumu: süren ve son mutabakat, onaylı kayıtlardaki
     * sapma, listelenecek hareketler ve farkın olası nedenleri.
     *
     * @return array{open: Reconciliation|null, last: Reconciliation|null, drift: int, changed: list<array{action: string, type: string, id: int, name: string|null, at: string}>, waiting: list<Movement>, book: int, movements: list<Movement>, suggestions: list<Suggestion>}
     */
    public function state(Account $account): array
    {
        $last = $this->last($account);
        $drift = $last === null ? 0 : $this->drift($account, $last);
        $open = $this->open($account);

        $movements = $suggestions = [];
        $book = 0;
        if ($open !== null) {
            $day = $open->statement_on->toDateString();
            $book = $this->bookBalance($account, $day);
            // Onaylı kayıtlar değişmişse şüpheli onlardır: bütün son hareketler listelenir.
            $movements = $this->movements($account, $day, $last, all: $drift !== 0);
            $suggestions = DiscrepancyFinder::find($book - $open->bank_balance_minor, $movements, $last === null ? [] : $this->pendingKeys($last));
            if ($account->type === 'cash') {
                // Cüzdanda "henüz yansımamış" hareket olmaz.
                $suggestions = array_values(array_filter($suggestions, fn (Suggestion $s) => ! $s->isPending()));
            }
        }

        return [
            'open' => $open,
            'last' => $last,
            'drift' => $drift,
            'changed' => $drift === 0 ? [] : $this->changedSince($account, $last),
            'waiting' => $last === null ? [] : $this->pendingOf($account, $last),
            'book' => $book,
            'movements' => $movements,
            'suggestions' => $suggestions,
        ];
    }

    /**
     * Bankanın bakiyesini kaydeder. Kayıtlarla aynıysa mutabakat hemen tamamlanır,
     * değilse sürer. Süren mutabakat varsa bakiyesi ve günü değişir.
     */
    public function start(Account $account, string $day, int $bankMinor): Reconciliation
    {
        return DB::transaction(function () use ($account, $day, $bankMinor) {
            $locked = $this->lock($account);
            $last = $this->last($locked);
            if ($last !== null && $day < $last->statement_on->toDateString()) {
                throw ValidationException::withMessages(['statement_on' => __('reconcile.error.beforeLast')]);
            }

            $open = $this->open($locked) ?? new Reconciliation(['user_id' => $locked->user_id, 'account_id' => $locked->id]);
            $open->fill(['statement_on' => $day, 'bank_balance_minor' => $bankMinor])->save();
            if ($this->bookBalance($locked, $day) === $bankMinor) {
                $this->finish($locked, $open, []);
            }

            return $open;
        });
    }

    /**
     * Süren mutabakatı tamamlar. $pending bankada henüz görünmeyen hareketlerdir.
     * Fark kalmışsa reddedilir; $fix verilirse kalan fark için düzeltme yazılır:
     * "record" mutabakat gününe gelir/gider, "opening" açılış bakiyesi. $seenGap
     * kullanıcının gördüğü farktır; kayıtlar o sırada değiştiyse düzeltme yazılmaz.
     *
     * @param  list<string>  $pending  Hareket anahtarları.
     */
    public function complete(Account $account, array $pending, ?string $fix = null, ?int $seenGap = null): Reconciliation
    {
        return DB::transaction(function () use ($account, $pending, $fix, $seenGap) {
            $locked = $this->lock($account);
            $open = $this->open($locked) ?? throw ValidationException::withMessages(['form' => __('reconcile.error.notOpen')]);
            $day = $open->statement_on->toDateString();

            $waiting = $this->movementsByKey($locked, $day, $pending);
            $total = $this->bookBalance($locked, $day) - $open->bank_balance_minor;
            if ($fix !== null && $total !== $seenGap) {
                throw ValidationException::withMessages(['form' => __('reconcile.error.changed')]);
            }
            $gap = $total - array_sum(array_column($waiting, 'minor'));
            if ($gap !== 0) {
                if ($fix !== null && abs($gap) > self::MAX_MINOR) {
                    throw ValidationException::withMessages(['form' => __('reconcile.error.tooBig')]);
                }
                match ($fix) {
                    'record' => $this->writeAdjustment($locked, $day, -$gap),
                    'opening' => $this->fixOpening($locked, -$gap),
                    default => throw ValidationException::withMessages(['form' => __('reconcile.error.gap')]),
                };
                $open->adjustment_minor = -$gap;
            }
            $this->finish($locked, $open, $waiting);

            return $open;
        });
    }

    /** Yalnızca süren ya da hesabın son mutabakatı geri alınır; hareketlere dokunulmaz. */
    public function remove(Account $account, int $id): bool
    {
        return DB::transaction(function () use ($account, $id) {
            $locked = $this->lock($account);
            foreach ([$this->open($locked), $this->last($locked)] as $candidate) {
                if ($candidate !== null && $candidate->id === $id) {
                    return (bool) $candidate->delete();
                }
            }

            return false;
        });
    }

    /** Günün sonundaki bakiye (gün dâhil). */
    public function bookBalance(Account $account, string $day): int
    {
        return $account->opening_balance->minor + $this->sum($account, $day);
    }

    /**
     * Mutabakattan sonra kapsanan kayıtlar değişti mi: bugünkü toplam − onaylanan
     * bakiye. Sıfır, her şey yerinde demektir. Sonradan eklenen kayıtlar kapsam dışıdır.
     */
    public function drift(Account $account, Reconciliation $done): int
    {
        $day = $done->statement_on->toDateString();
        $covered = $this->sum($account, $day, $done->last_transaction_id, $done->last_transfer_id);

        return $account->opening_balance->minor + $covered
            - array_sum(array_column($this->pendingOf($account, $done), 'minor')) - $done->bank_balance_minor;
    }

    /**
     * Henüz onaylanmamış hareketler, yeniden eskiye. $all ile onaylılar da gelir.
     * Son mutabakatta beklemede bırakılanlar en eski kayıtlar olsa da sınıra takılmaz.
     *
     * @return list<Movement>
     */
    public function movements(Account $account, string $day, ?Reconciliation $last = null, bool $all = false): array
    {
        $fresh = fn (Builder $q, string $table, int $lastId) => $last === null || $all ? $q : $q->where(fn (Builder $w) => $w
            ->where("{$table}.date", '>', $last->statement_on->toDateString())->orWhere("{$table}.id", '>', $lastId));
        $rows = $this->read(
            $account, $day,
            fn (Builder $q) => $fresh($q, 'transactions', $last->last_transaction_id ?? 0),
            fn (Builder $q) => $fresh($q, 'transfers', $last->last_transfer_id ?? 0),
            self::MAX_MOVEMENTS,
        );
        if ($last === null) {
            return $rows;
        }

        $listed = array_flip(array_column($rows, 'key'));

        return $this->sorted([...$rows, ...array_filter($this->pendingOf($account, $last), fn (Movement $m) => ! isset($listed[$m->key]))]);
    }

    /** @return list<string> Mutabakatta beklemede bırakılan hareketlerin anahtarları. */
    public function pendingKeys(Reconciliation $done): array
    {
        return array_values(DB::table('reconciliation_pending')->where('reconciliation_id', $done->id)->orderBy('id')->get()
            ->map(fn (object $p) => $p->transaction_id !== null ? 't'.$p->transaction_id : 'r'.$p->transfer_id)->all());
    }

    /** @return list<Movement> Beklemede bırakılanların bugün de bu hesapta ve o günden önce olanları. */
    public function pendingOf(Account $account, Reconciliation $done): array
    {
        return $this->movementsByKey($account, $done->statement_on->toDateString(), $this->pendingKeys($done));
    }

    /**
     * Mutabakattan sonra değişen ya da silinen, kapsamdaki kayıtlar; denetim
     * kaydından. En çok beş tanesi, en yenisi önce.
     *
     * @return list<array{action: string, type: string, id: int, name: string|null, at: string}>
     */
    public function changedSince(Account $account, Reconciliation $done): array
    {
        $logs = AuditLog::where('user_id', $account->user_id)->where('created_at', '>', $done->completed_at)
            ->whereIn('action', ['transaction.updated', 'transaction.deleted', 'transfer.deleted', 'account.updated'])
            ->orderByDesc('id')->limit(200)->get();
        $own = Transaction::where('account_id', $account->id)
            ->whereIn('id', $logs->where('action', 'transaction.updated')->pluck('subject_id'))->pluck('description', 'id');

        $changed = [];
        foreach ($logs as $log) {
            $before = (array) $log->before;
            $relevant = match ($log->action) {
                'account.updated' => $log->subject_id === $account->id && array_key_exists('opening_balance_minor', $before),
                'transfer.deleted' => $log->subject_id <= $done->last_transfer_id && in_array($account->id, [(int) ($before['from_account_id'] ?? 0), (int) ($before['to_account_id'] ?? 0)], true),
                'transaction.deleted' => $log->subject_id <= $done->last_transaction_id && (int) ($before['account_id'] ?? 0) === $account->id,
                default => $log->subject_id <= $done->last_transaction_id
                    && array_intersect_key($before, array_flip(['amount_minor', 'type', 'date', 'account_id'])) !== []
                    && ($own->has($log->subject_id) || (int) ($before['account_id'] ?? 0) === $account->id),
            };
            if ($relevant) {
                $changed[] = [
                    'action' => str_replace('.', '_', $log->action), 'type' => $log->subject_type, 'id' => (int) $log->subject_id,
                    'name' => $before['description'] ?? $own[$log->subject_id] ?? null, 'at' => $log->created_at->toIso8601String(),
                ];
            }
        }

        return array_slice($changed, 0, 5);
    }

    private function lock(Account $account): Account
    {
        return Account::whereKey($account->id)->whereNull('archived_at')->lockForUpdate()->firstOrFail();
    }

    /** @param  list<Movement>  $waiting */
    private function finish(Account $account, Reconciliation $open, array $waiting): void
    {
        // Aynı günün önceki mutabakatının yerine geçer.
        Reconciliation::where('account_id', $account->id)->whereNotNull('completed_at')
            ->where('statement_on', $open->statement_on->toDateString())->delete();
        $open->fill([
            'last_transaction_id' => (int) Transaction::where('account_id', $account->id)->max('id'),
            'last_transfer_id' => (int) Transfer::where(fn ($q) => $q->where('from_account_id', $account->id)->orWhere('to_account_id', $account->id))->max('id'),
            'completed_at' => now(),
        ])->save();
        DB::table('reconciliation_pending')->insert(array_map(fn (Movement $m) => [
            'reconciliation_id' => $open->id,
            'transaction_id' => $m->isTransfer() ? null : $m->id(),
            'transfer_id' => $m->isTransfer() ? $m->id() : null,
        ], $waiting));
    }

    private function writeAdjustment(Account $account, string $day, int $minor): void
    {
        $category = Category::firstOrCreate(['user_id' => $account->user_id, 'name' => __('reconcile.adjust.category')], ['is_default' => false]);
        $this->createTransaction->handle($account->user_id, [
            'account_id' => $account->id, 'category_id' => $category->id, 'type' => $minor > 0 ? 'income' : 'expense',
            'amount' => Money::ofMinor(abs($minor), Currency::from($account->currency))->toDecimal(),
            'date' => $day, 'description' => __('reconcile.adjust.description'),
        ]);
    }

    /** Yalnızca ilk mutabakatta: sonrakilerde geçmişteki onaylı bakiyeyi bozardı. */
    private function fixOpening(Account $account, int $minor): void
    {
        if ($this->last($account) !== null) {
            throw ValidationException::withMessages(['form' => __('reconcile.error.openingLocked')]);
        }
        $opening = $account->opening_balance->minor + $minor;
        if (abs($opening) > self::MAX_MINOR) {
            throw ValidationException::withMessages(['form' => __('reconcile.error.tooBig')]);
        }
        $this->accounts->update($account, [
            'opening_balance' => Money::ofMinor($opening, $account->opening_balance->currency)->toDecimal(),
        ]);
    }

    private function sum(Account $account, string $day, ?int $lastTransaction = null, ?int $lastTransfer = null): int
    {
        $upTo = fn (string $table, string $column, ?int $last) => DB::table($table)->where($column, $account->id)->where('date', '<=', $day)
            ->when($last !== null, fn ($q) => $q->where('id', '<=', $last));

        return (int) $upTo('transactions', 'account_id', $lastTransaction)->sum(DB::raw(self::SIGNED))
            + (int) $upTo('transfers', 'to_account_id', $lastTransfer)->sum('amount_minor')
            - (int) $upTo('transfers', 'from_account_id', $lastTransfer)->sum('amount_minor');
    }

    /**
     * @param  list<string>  $keys
     * @return list<Movement>
     */
    private function movementsByKey(Account $account, string $day, array $keys): array
    {
        $ids = ['t' => [], 'r' => []];
        foreach ($keys as $key) {
            $ids[$key[0]][] = (int) substr($key, 1);
        }

        return $keys === [] ? [] : $this->read(
            $account, $day,
            fn (Builder $q) => $q->whereIn('transactions.id', $ids['t']),
            fn (Builder $q) => $q->whereIn('transfers.id', $ids['r']),
            count($keys),
        );
    }

    /**
     * @param  callable(Builder): Builder  $transactions
     * @param  callable(Builder): Builder  $transfers
     * @return list<Movement>
     */
    private function read(Account $account, string $day, callable $transactions, callable $transfers, int $limit): array
    {
        $rows = [];
        // Önce kimlikler: (account_id, date, …) indeksi yeter, satırlar yalnızca listelenecekler için okunur.
        $ids = $transactions(DB::table('transactions')->where('transactions.account_id', $account->id)->where('transactions.date', '<=', $day))
            ->orderByDesc('transactions.date')->orderByDesc('transactions.id')->limit($limit)->pluck('transactions.id');
        $tx = DB::table('transactions')->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')->whereIn('transactions.id', $ids)
            ->get(['transactions.id', 'transactions.date', 'transactions.type', 'transactions.amount_minor', 'transactions.description', 'categories.name']);
        foreach ($tx as $t) {
            $rows[] = new Movement('t'.$t->id, $t->type === 'income' ? (int) $t->amount_minor : -(int) $t->amount_minor, substr((string) $t->date, 0, 10), (string) ($t->description ?: $t->name));
        }
        foreach (['to_account_id' => ['from_account_id', 1, '← ', 'to_amount_minor'], 'from_account_id' => ['to_account_id', -1, '→ ', 'amount_minor']] as $mine => [$other, $sign, $arrow, $amount]) {
            $moves = $transfers(DB::table('transfers')->leftJoin('accounts', 'accounts.id', '=', "transfers.{$other}")
                ->where("transfers.{$mine}", $account->id)->where('transfers.date', '<=', $day))
                ->orderByDesc('transfers.date')->orderByDesc('transfers.id')->limit($limit)
                ->get(['transfers.id', 'transfers.date', "transfers.{$amount} as amount_minor", 'transfers.description', 'accounts.name']);
            foreach ($moves as $r) {
                $rows[] = new Movement('r'.$r->id, $sign * (int) $r->amount_minor, substr((string) $r->date, 0, 10), $arrow.($r->name ?? $r->description));
            }
        }

        return array_slice($this->sorted($rows), 0, $limit);
    }

    /**
     * @param  array<Movement>  $rows
     * @return list<Movement> Yeniden eskiye.
     */
    private function sorted(array $rows): array
    {
        usort($rows, fn (Movement $a, Movement $b) => [$b->date, $b->id()] <=> [$a->date, $a->id()]);

        return $rows;
    }
}
