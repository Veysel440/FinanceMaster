<?php

namespace App\Services;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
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

        $currency = User::whereKey($userId)->value('currency') ?: Currency::TRY->value;

        return Account::firstOrCreate(
            ['user_id' => $userId, 'name' => Account::DEFAULT_NAME],
            ['type' => 'bank', 'currency' => $currency],
        );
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
     * Bakiye = açılış + gelirler − giderler + gelen transferler − giden transferler.
     * Saklanmaz; her sorguda hareketlerden hesaplanır (tek doğruluk kaynağı).
     *
     * @param  Collection<int, Account>  $accounts
     */
    public function attachBalances(Collection $accounts): void
    {
        if ($accounts->isEmpty()) {
            return;
        }

        $ids = $accounts->modelKeys();

        $flows = Transaction::whereIn('account_id', $ids)
            ->groupBy('account_id')
            ->selectRaw("account_id, SUM(CASE WHEN type = 'income' THEN amount_minor ELSE -amount_minor END) as net")
            ->pluck('net', 'account_id');
        $out = Transfer::whereIn('from_account_id', $ids)->groupBy('from_account_id')
            ->selectRaw('from_account_id, SUM(amount_minor) as total')->pluck('total', 'from_account_id');
        $in = Transfer::whereIn('to_account_id', $ids)->groupBy('to_account_id')
            ->selectRaw('to_account_id, SUM(amount_minor) as total')->pluck('total', 'to_account_id');

        foreach ($accounts as $account) {
            $minor = $account->opening_balance->minor
                + (int) ($flows[$account->id] ?? 0)
                + (int) ($in[$account->id] ?? 0)
                - (int) ($out[$account->id] ?? 0);
            $account->balance = Money::ofMinor($minor, $account->opening_balance->currency);
        }
    }

    /** @param  array{name: string, type: string, currency?: string, opening_balance?: string|int|float}  $data */
    public function create(int $userId, array $data): Account
    {
        return DB::transaction(function () use ($userId, $data) {
            $currency = Currency::from($data['currency'] ?? User::whereKey($userId)->value('currency'));

            $account = Account::create([
                'user_id' => $userId,
                'name' => $data['name'],
                'type' => $data['type'],
                'opening_balance' => Money::of($data['opening_balance'] ?? 0, $currency),
            ]);

            $this->audit->created('account', $account);

            return $account;
        });
    }

    /**
     * Para birimi değiştirilemez: geçmiş hareketler o birimde kayıtlı.
     *
     * @param  array{name?: string, type?: string, opening_balance?: string|int|float}  $data
     */
    public function update(Account $account, array $data): Account
    {
        return DB::transaction(function () use ($account, $data) {
            $before = $this->audit->snapshot($account);

            if (array_key_exists('opening_balance', $data)) {
                $data['opening_balance'] = Money::of($data['opening_balance'], $account->opening_balance->currency);
            }
            $account->update($data);

            $this->audit->updated('account', $account, $before);

            return $account;
        });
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
}
