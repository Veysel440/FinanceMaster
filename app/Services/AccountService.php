<?php

namespace App\Services;

use App\Domain\Card\DueShift;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\InstallmentPlan;
use App\Models\Loan;
use App\Models\Transaction;
use App\Models\TransactionRule;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Goals\GoalAutosavePlans;
use App\Support\BusinessDate;
use App\Support\SharedReads;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountService
{
    public function __construct(
        protected AuditLogger $audit,
        private GoalAutosavePlans $autosaves,
    ) {}

    /**
     * Hesap belirtilmeden eklenen işlemin gideceği hesap: en eski aktif hesap.
     * Kullanıcının hiç hesabı yoksa kendi para biriminde "Ana hesap" açılır.
     */
    public function defaultFor(int $userId): Account
    {
        $account = Account::where('user_id', $userId)->active()->orderBy('id')->first();

        if ($account) {
            return $account;
        }

        // Arşivlenmiş "Ana hesap" yeniden kullanılmaz: kullanıcı onu bilerek
        // kapattı. Ad tekil olduğu için yeni hesap boş bir sıra numarası alır.
        return DB::transaction(function () use ($userId) {
            User::whereKey($userId)->lockForUpdate()->first();
            $active = Account::where('user_id', $userId)->active()->orderBy('id')->first();
            if ($active) {
                return $active; // Eşzamanlı istek az önce açtı.
            }

            $taken = Account::where('user_id', $userId)->where('name', 'like', Account::DEFAULT_NAME.'%')->pluck('name')->all();
            $name = Account::DEFAULT_NAME;
            for ($n = 2; in_array($name, $taken, true); $n++) {
                $name = Account::DEFAULT_NAME.' '.$n;
            }

            $currency = User::whereKey($userId)->value('currency') ?: Currency::TRY->value;
            $account = Account::create(['user_id' => $userId, 'name' => $name, 'type' => 'bank', 'currency' => $currency]);
            $this->audit->created('account', $account);

            return $account;
        });
    }

    /** @return Collection<int, Account> Bakiyeleri hesaplanmış olarak. */
    public function listFor(int $userId, bool $includeArchived = false): Collection
    {
        $accounts = Account::where('user_id', $userId)
            ->when(! $includeArchived, fn ($q) => $q->active())
            ->orderByRaw('archived_at IS NOT NULL')
            ->orderBy('id')
            ->get();

        $this->attachBalances($accounts);

        return $accounts;
    }

    public function findFor(int $userId, int $id): ?Account
    {
        $account = Account::where('user_id', $userId)->find($id);

        if ($account) {
            $this->attachBalances(new Collection([$account]));
        }

        return $account;
    }

    /**
     * Tek hesabın bugüne kadarki bakiyesi, tek sorguda (otomatik birikimin
     * kilit altındaki bakiye denetimi). attachBalances'ın `balance` alanıyla aynı.
     */
    public function balanceOf(Account $account): Money
    {
        $today = BusinessDate::todayString();
        $row = DB::selectOne(
            "SELECT
                (SELECT COALESCE(SUM(CASE WHEN type = 'income' THEN amount_minor ELSE -amount_minor END), 0) FROM transactions WHERE account_id = ? AND date <= ?) AS flows,
                (SELECT COALESCE(SUM(to_amount_minor), 0) FROM transfers WHERE to_account_id = ? AND date <= ?) AS incoming,
                (SELECT COALESCE(SUM(amount_minor), 0) FROM transfers WHERE from_account_id = ? AND date <= ?) AS outgoing",
            [$account->id, $today, $account->id, $today, $account->id, $today],
        );

        return Money::ofMinor(
            $account->opening_balance->minor + (int) $row->flows + (int) $row->incoming - (int) $row->outgoing,
            $account->opening_balance->currency,
        );
    }

    /**
     * Bakiye = açılış + gelirler − giderler + gelen transferler − giden transferler,
     * yalnızca bugüne (iş günü, ADR 0022) kadarki hareketlerle. İleri tarihli
     * hareketler `upcoming` alanında ayrı toplanır: banka da vadesi gelmemiş
     * talimatı bakiyeden düşmez. Saklanmaz; her sorguda hareketlerden hesaplanır.
     *
     * İşlemler ve transferler için birer sorgu: bugüne kadarki ve ileri tarihli toplam
     * aynı taramada koşullu SUM ile çıkar; transferin iki ucu kendi hesap dizinini kullanır.
     *
     * @param  Collection<int, Account>  $accounts
     */
    public function attachBalances(Collection $accounts): void
    {
        if ($accounts->isEmpty()) {
            return;
        }

        $ids = $accounts->modelKeys();
        $userId = (int) $accounts->first()->user_id;
        $shared = SharedReads::active() ? SharedReads::get('balances:'.$userId, fn () => $this->sums(Account::activeOf($userId)->modelKeys())) : [];
        // Arşivli hesap ortak okumada yoktur; sıfır sayılmaz, ayrıca hesaplanır.
        $sums = array_diff($ids, array_keys($shared)) === [] ? $shared : $this->sums($ids);
        foreach ($accounts as $account) {
            $currency = $account->opening_balance->currency;
            $sum = $sums[$account->id] ?? ['net' => 0, 'upcoming' => 0];
            $account->balance = Money::ofMinor($account->opening_balance->minor + $sum['net'], $currency);
            $account->upcoming = Money::ofMinor($sum['upcoming'], $currency);
        }
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{net: int, upcoming: int}> Açılış bakiyesi hariç.
     */
    private function sums(array $ids): array
    {
        $today = BusinessDate::todayString();
        $signed = "CASE WHEN type = 'income' THEN amount_minor ELSE -amount_minor END";

        $flows = Transaction::whereIn('account_id', $ids)
            ->groupBy('account_id')
            ->selectRaw("account_id, SUM(CASE WHEN date <= ? THEN {$signed} ELSE 0 END) as net, SUM(CASE WHEN date > ? THEN {$signed} ELSE 0 END) as upcoming", [$today, $today])
            ->toBase()->get()->keyBy('account_id');
        $leg = fn (string $column, string $amount) => Transfer::whereIn($column, $ids)->groupBy($column)
            ->selectRaw("'{$column}' as leg, {$column} as account_id, SUM(CASE WHEN date <= ? THEN {$amount} ELSE 0 END) as net, SUM(CASE WHEN date > ? THEN {$amount} ELSE 0 END) as upcoming", [$today, $today])
            ->toBase();
        $transfers = $leg('from_account_id', 'amount_minor')->unionAll($leg('to_account_id', 'to_amount_minor'))->get()->groupBy('leg');
        $out = $transfers->get('from_account_id', collect())->keyBy('account_id');
        $in = $transfers->get('to_account_id', collect())->keyBy('account_id');

        $part = fn ($rows, int $id, string $key): int => $rows->has($id) ? (int) $rows->get($id)->{$key} : 0;
        $sums = [];
        foreach ($ids as $id) {
            $sum = fn (string $key): int => $part($flows, $id, $key) + $part($in, $id, $key) - $part($out, $id, $key);
            $sums[$id] = ['net' => $sum('net'), 'upcoming' => $sum('upcoming')];
        }

        return $sums;
    }

    /** @param  array{name: string, type: string, currency?: string, opening_balance?: string|int|float, statement_day?: int|null, payment_due_days?: int|null, due_shift?: string|null, credit_limit?: string|int|float|null, card_last_four?: string|null}  $data */
    public function create(int $userId, array $data): Account
    {
        return DB::transaction(function () use ($userId, $data) {
            $currency = Currency::from($data['currency'] ?? User::whereKey($userId)->value('currency'));

            $account = Account::create([
                'user_id' => $userId,
                'name' => $data['name'],
                'type' => $data['type'],
                'opening_balance' => Money::of($data['opening_balance'] ?? 0, $currency),
                'card_last_four' => $data['card_last_four'] ?? null,
                ...$this->cardFields($data['type'], $data, $currency),
            ]);

            $this->audit->created('account', $account);

            return $account;
        });
    }

    /**
     * Para birimi değiştirilemez: geçmiş hareketler o birimde kayıtlı.
     *
     * @param  array{name?: string, type?: string, opening_balance?: string|int|float, statement_day?: int|null, payment_due_days?: int|null, due_shift?: string|null, credit_limit?: string|int|float|null, card_last_four?: string|null}  $data
     */
    public function update(Account $account, array $data): Account
    {
        return DB::transaction(function () use ($account, $data) {
            // Tür denetimi kilit altında: aynı anda açılan kredi ya da taksit gözden kaçmaz.
            $account = Account::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $before = $this->audit->snapshot($account);

            $currency = $account->opening_balance->currency;
            if (array_key_exists('opening_balance', $data)) {
                $data['opening_balance'] = Money::of($data['opening_balance'], $currency);
            }
            $type = $data['type'] ?? $account->type;
            $this->ensureTypeChange($account, $type);
            if ($type !== Account::CREDIT_CARD) {
                // Kart olmaktan çıkan hesapta kart ayarları kalmaz.
                $data = [...$data, 'statement_day' => null, 'payment_due_days' => null, 'due_shift' => DueShift::None, 'credit_limit' => null];
            } else {
                $data = [...$data, ...$this->cardFields($type, $data, $currency, onlyGiven: true)];
            }
            $account->update($data);

            $this->audit->updated('account', $account, $before);

            return $account;
        }, 3);
    }

    /** Etkin taksit yalnız kartta, süren kredi yalnız kart olmayan hesapta yürür. */
    private function ensureTypeChange(Account $account, string $type): void
    {
        $error = match (true) {
            $account->isCreditCard() === ($type === Account::CREDIT_CARD) => null,
            $account->isCreditCard() => InstallmentPlan::where('account_id', $account->id)->where('status', InstallmentPlan::ACTIVE)->exists()
                ? 'typeInstallments' : null,
            default => Loan::where('account_id', $account->id)->whereNull('closed_on')->exists() ? 'typeLoan' : null,
        };
        if ($error !== null) {
            throw ValidationException::withMessages(['type' => __('accounts.error.'.$error)]);
        }
    }

    /**
     * Kredi kartı ayarları; başka hesap türünde hepsi null.
     *
     * @param  array<string, mixed>  $data
     * @return array{statement_day?: int|null, payment_due_days?: int|null, due_shift?: DueShift, credit_limit?: Money|null}
     */
    private function cardFields(string $type, array $data, Currency $currency, bool $onlyGiven = false): array
    {
        if ($type !== Account::CREDIT_CARD) {
            return ['statement_day' => null, 'payment_due_days' => null, 'due_shift' => DueShift::None, 'credit_limit' => null];
        }

        $fields = [];
        foreach (['statement_day', 'payment_due_days'] as $key) {
            if (! $onlyGiven || array_key_exists($key, $data)) {
                $fields[$key] = isset($data[$key]) ? (int) $data[$key] : null;
            }
        }
        if (! $onlyGiven || array_key_exists('due_shift', $data)) {
            $fields['due_shift'] = DueShift::from($data['due_shift'] ?? DueShift::None->value);
        }
        if (! $onlyGiven || array_key_exists('credit_limit', $data)) {
            $fields['credit_limit'] = isset($data['credit_limit']) ? Money::of($data['credit_limit'], $currency) : null;
        }

        return $fields;
    }

    /**
     * Geçmişi ya da süren yükümlülüğü olan hesap silinmez, arşivlenir. Boş hesap
     * gerçekten silinir: onu kullanan birikim planı durur, yalnız o hesaba bakan
     * kategori kuralı da silinir.
     *
     * @return 'archived'|'deleted'
     */
    public function remove(Account $account): string
    {
        return DB::transaction(function () use ($account) {
            // Kilit sırası birikim çalıştırıcısıyla aynı: plan → hesap. Hesabın kilidi,
            // süren kayıt eklemelerini (yabancı anahtar kilidi) de bekler.
            $this->autosaves->lockUsing($account);
            $account = Account::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $before = $this->audit->snapshot($account);

            if ($account->isInUse()) {
                if ($account->isArchived()) {
                    return 'archived'; // Yinelenen istek arşiv gününü değiştirmez.
                }
                $account->update(['archived_at' => now()]);
                $this->audit->updated('account', $account, $before, 'account.archived');

                return 'archived';
            }

            $this->autosaves->accountRemoved($account);
            foreach (TransactionRule::where('account_id', $account->id)->get() as $rule) {
                $ruleBefore = $this->audit->snapshot($rule);
                $rule->delete();
                $this->audit->deleted('transaction_rule', $rule, $ruleBefore);
            }
            $account->delete();
            $this->audit->deleted('account', $account, $before);

            return 'deleted';
        }, 3);
    }

    /**
     * Arşivlenen hesabı geri açar. Hesaba bağlı tekrar kuralları ve taksit
     * planları arşivdeyken bekletilir; geri açılınca kaldıkları yerden sürer.
     */
    public function restore(Account $account): Account
    {
        return DB::transaction(function () use ($account) {
            $locked = Account::whereKey($account->id)->lockForUpdate()->firstOrFail();
            if ($locked->archived_at === null) {
                return $locked; // Zaten açık: tekrar istek güvenli.
            }

            $before = $this->audit->snapshot($locked);
            $locked->update(['archived_at' => null]);
            $this->audit->updated('account', $locked, $before, 'account.restored');

            return $locked;
        });
    }
}
