<?php

namespace App\Services\Portfolio;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Transfer;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FinancialLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alış ve satışın hesaptaki karşılığı: karşı ucu boş transfer (ADR 0040, 0078).
 * Altın, döviz ve hisse kayıtları ortak kullanır; çağıran DB::transaction içindedir.
 */
final class TradeTransfers
{
    public function __construct(private AuditLogger $audit, private FinancialLogger $log) {}

    /** Altın, döviz ve hisse TL ile alınır; karta yazılan alış ekstre hesabını bozardı. */
    public static function accepts(Account $account): bool
    {
        return $account->currency === Currency::TRY->value && $account->type !== Account::CREDIT_CARD;
    }

    /**
     * Formda seçilebilecek hesaplar. Kayda bağlı hesap arşivdeyse de listede kalır.
     *
     * @return Collection<int, Account>
     */
    public static function choices(int $userId, ?int $linked = null): Collection
    {
        return Account::where('user_id', $userId)->orderBy('id')->get()->toBase()
            ->filter(fn (Account $a) => self::accepts($a) && (! $a->isArchived() || $a->id === $linked))->values();
    }

    /**
     * Hesaplar kimlik sırasıyla (CreateTransfer ile aynı sıra), sonra kullanıcı.
     *
     * @param  list<int|null>  $accountIds
     * @return array<int, Account>
     */
    public function lock(int $userId, array $accountIds): array
    {
        $ids = array_values(array_unique(array_filter($accountIds)));
        $accounts = [];
        if ($ids !== []) {
            foreach (Account::where('user_id', $userId)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get() as $account) {
                $accounts[$account->id] = $account;
            }
        }
        User::whereKey($userId)->lockForUpdate()->firstOrFail();

        return $accounts;
    }

    /**
     * @param  int  $cash  Kuruş: eksi ise hesaptan çıkar, artı ise hesaba girer.
     * @param  array<int, Account>  $accounts  Kilitli hesaplar.
     */
    public function open(int $userId, int $cash, string $day, string $description, ?int $accountId, array $accounts): ?int
    {
        if ($accountId === null) {
            return null;
        }
        $account = $accounts[$accountId] ?? null;
        if ($account === null || ! self::accepts($account) || $account->isArchived()) {
            throw ValidationException::withMessages(['account_id' => __('portfolio.error.account')]);
        }

        $transfer = Transfer::create([
            'user_id' => $userId,
            'from_account_id' => $cash < 0 ? $account->id : null,
            'to_account_id' => $cash < 0 ? null : $account->id,
            'amount' => Money::ofMinor(abs($cash), Currency::TRY),
            'date' => $day,
            'description' => $description,
        ]);
        $this->audit->created('transfer', $transfer);
        DB::afterCommit(fn () => $this->log->transferCreated(
            (int) $transfer->user_id, $transfer->id, $transfer->from_account_id, $transfer->to_account_id, Currency::TRY->value,
        ));

        return $transfer->id;
    }

    /**
     * Arşivdeki hesabın bakiyesi sessizce değişmesin: önce arşivden çıkarılır.
     *
     * @param  array<int, Account>  $accounts
     */
    public function close(?Transfer $transfer, array $accounts): void
    {
        if ($transfer === null) {
            return;
        }
        $account = $accounts[$transfer->from_account_id ?? $transfer->to_account_id] ?? null;
        if ($account === null || $account->isArchived()) {
            throw ValidationException::withMessages(['form' => __('portfolio.error.archived')]);
        }
        $before = $this->audit->snapshot($transfer);
        $transfer->delete();
        $this->audit->deleted('transfer', $transfer, $before);
        DB::afterCommit(fn () => $this->log->transferDeleted((int) $transfer->user_id, $transfer->id));
    }
}
