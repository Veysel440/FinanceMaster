<?php

namespace App\Services;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AccountService
{
    public function __construct(
        protected AuditLogger $audit,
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
                (SELECT COALESCE(SUM(amount_minor), 0) FROM transfers WHERE to_account_id = ? AND date <= ?) AS incoming,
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
     * Her kaynak için tek sorgu: bugüne kadarki ve ileri tarihli toplam aynı
     * taramada koşullu SUM ile çıkar.
     *
     * @param  Collection<int, Account>  $accounts
     */
    public function attachBalances(Collection $accounts): void
    {
        if ($accounts->isEmpty()) {
            return;
        }

        $ids = $accounts->modelKeys();
        $today = BusinessDate::todayString();
        $signed = "CASE WHEN type = 'income' THEN amount_minor ELSE -amount_minor END";

        $flows = Transaction::whereIn('account_id', $ids)
            ->groupBy('account_id')
            ->selectRaw("account_id, SUM(CASE WHEN date <= ? THEN {$signed} ELSE 0 END) as net, SUM(CASE WHEN date > ? THEN {$signed} ELSE 0 END) as upcoming", [$today, $today])
            ->toBase()->get()->keyBy('account_id');
        $transfers = fn (string $column) => Transfer::whereIn($column, $ids)->groupBy($column)
            ->selectRaw("{$column} as account_id, SUM(CASE WHEN date <= ? THEN amount_minor ELSE 0 END) as net, SUM(CASE WHEN date > ? THEN amount_minor ELSE 0 END) as upcoming", [$today, $today])
            ->toBase()->get()->keyBy('account_id');
        $out = $transfers('from_account_id');
        $in = $transfers('to_account_id');

        $part = fn ($rows, int $id, string $key): int => $rows->has($id) ? (int) $rows->get($id)->{$key} : 0;
        foreach ($accounts as $account) {
            $id = $account->id;
            $currency = $account->opening_balance->currency;
            $minor = $account->opening_balance->minor + $part($flows, $id, 'net') + $part($in, $id, 'net') - $part($out, $id, 'net');
            $upcoming = $part($flows, $id, 'upcoming') + $part($in, $id, 'upcoming') - $part($out, $id, 'upcoming');
            $account->balance = Money::ofMinor($minor, $currency);
            $account->upcoming = Money::ofMinor($upcoming, $currency);
        }
    }

    /** @param  array{name: string, type: string, currency?: string, opening_balance?: string|int|float, statement_day?: int|null, payment_due_days?: int|null, credit_limit?: string|int|float|null, card_last_four?: string|null}  $data */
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
     * @param  array{name?: string, type?: string, opening_balance?: string|int|float, statement_day?: int|null, payment_due_days?: int|null, credit_limit?: string|int|float|null, card_last_four?: string|null}  $data
     */
    public function update(Account $account, array $data): Account
    {
        return DB::transaction(function () use ($account, $data) {
            $before = $this->audit->snapshot($account);

            $currency = $account->opening_balance->currency;
            if (array_key_exists('opening_balance', $data)) {
                $data['opening_balance'] = Money::of($data['opening_balance'], $currency);
            }
            $type = $data['type'] ?? $account->type;
            if ($type !== Account::CREDIT_CARD) {
                // Kart olmaktan çıkan hesapta kart ayarları kalmaz.
                $data = [...$data, 'statement_day' => null, 'payment_due_days' => null, 'credit_limit' => null];
            } else {
                $data = [...$data, ...$this->cardFields($type, $data, $currency, onlyGiven: true)];
            }
            $account->update($data);

            $this->audit->updated('account', $account, $before);

            return $account;
        });
    }

    /**
     * Kredi kartı ayarları; başka hesap türünde hepsi null.
     *
     * @param  array<string, mixed>  $data
     * @return array{statement_day?: int|null, payment_due_days?: int|null, credit_limit?: Money|null}
     */
    private function cardFields(string $type, array $data, Currency $currency, bool $onlyGiven = false): array
    {
        if ($type !== Account::CREDIT_CARD) {
            return ['statement_day' => null, 'payment_due_days' => null, 'credit_limit' => null];
        }

        $fields = [];
        foreach (['statement_day', 'payment_due_days'] as $key) {
            if (! $onlyGiven || array_key_exists($key, $data)) {
                $fields[$key] = isset($data[$key]) ? (int) $data[$key] : null;
            }
        }
        if (! $onlyGiven || array_key_exists('credit_limit', $data)) {
            $fields['credit_limit'] = isset($data['credit_limit']) ? Money::of($data['credit_limit'], $currency) : null;
        }

        return $fields;
    }

    /**
     * Hareketi olan hesap silinmez, arşivlenir: geçmiş işlemler ve raporlar
     * bozulmasın. Hareketsiz hesap gerçekten silinir.
     *
     * @return 'archived'|'deleted'
     */
    public function remove(Account $account): string
    {
        return DB::transaction(function () use ($account) {
            $before = $this->audit->snapshot($account);

            if ($account->hasMovements()) {
                $account->update(['archived_at' => now()]);
                $this->audit->updated('account', $account, $before, 'account.archived');

                return 'archived';
            }

            $account->delete();
            $this->audit->deleted('account', $account, $before);

            return 'deleted';
        });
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
