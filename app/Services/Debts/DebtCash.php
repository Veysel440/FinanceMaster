<?php

namespace App\Services\Debts;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Transfer;
use App\Services\AuditLogger;
use App\Services\FinancialLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Borcun hesaptaki ayağı (ADR 0043): karşı ucu boş transfer. Para hesaptan
 * çıkar ya da hesaba girer, gelir ve gider sayılmaz. Hepsi açık bir DB
 * işleminde ve kilitli hesaplarla çalışır.
 */
final class DebtCash
{
    public function __construct(private AuditLogger $audit, private FinancialLogger $log) {}

    /** Kart borcu ekstreyle izlenir; kredi ve kişi borcu karttan yazılmaz. */
    public static function accepts(Account $account, string $currency): bool
    {
        return $account->currency === $currency && ! $account->isCreditCard() && ! $account->isArchived();
    }

    /**
     * Kullanıcının hesapları, kimlik sırasıyla (CreateTransfer ile aynı sıra) kilitlenir.
     *
     * @param  list<int|null>  $accountIds
     * @param  list<int|null>  $transferIds  Silinecek transferler; hesapları da kilitlenir.
     * @return array<int, Account>
     */
    public function lock(int $userId, array $accountIds, array $transferIds = []): array
    {
        $transferIds = array_values(array_filter($transferIds));
        if ($transferIds !== []) {
            foreach (Transfer::where('user_id', $userId)->whereIn('id', $transferIds)->toBase()->get(['from_account_id', 'to_account_id']) as $t) {
                $accountIds[] = (int) ($t->from_account_id ?? $t->to_account_id);
            }
        }
        $ids = array_values(array_unique(array_filter($accountIds)));
        $accounts = [];
        if ($ids !== []) {
            foreach (Account::where('user_id', $userId)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get() as $account) {
                $accounts[$account->id] = $account;
            }
        }

        return $accounts;
    }

    /** @param  array<int, Account>  $accounts */
    public function account(array $accounts, ?int $id, string $currency, string $field = 'account_id'): Account
    {
        $account = $accounts[$id ?? 0] ?? null;
        if ($account === null || ! self::accepts($account, $currency)) {
            throw ValidationException::withMessages([$field => __('debts.error.account', ['currency' => $currency])]);
        }

        return $account;
    }

    /** @param  int  $signed  Artı: hesaba girer, eksi: hesaptan çıkar. Sıfırsa kayıt yoktur. */
    public function open(Account $account, int $signed, string $day, string $description): ?int
    {
        if ($signed === 0) {
            return null;
        }
        $transfer = Transfer::create([
            'user_id' => $account->user_id,
            'from_account_id' => $signed < 0 ? $account->id : null,
            'to_account_id' => $signed < 0 ? null : $account->id,
            'amount' => Money::ofMinor(abs($signed), Currency::from($account->currency)),
            'date' => $day,
            'description' => $description,
        ]);
        $this->audit->created('transfer', $transfer);
        DB::afterCommit(fn () => $this->log->transferCreated(
            (int) $transfer->user_id, $transfer->id, $transfer->from_account_id, $transfer->to_account_id, $transfer->amount->toDecimal(), $transfer->currency,
        ));

        return $transfer->id;
    }

    /**
     * Borç kaydı silindikten sonra çağrılır. Arşivdeki hesabın bakiyesi sessizce değişmez.
     *
     * @param  array<int, int|null>  $transferIds
     * @param  array<int, Account>  $accounts
     */
    public function close(array $transferIds, array $accounts): void
    {
        $ids = array_values(array_filter($transferIds));
        if ($ids === []) {
            return;
        }
        foreach (Transfer::whereIn('id', $ids)->get() as $transfer) {
            $account = $accounts[$transfer->from_account_id ?? $transfer->to_account_id] ?? null;
            if ($account === null || $account->isArchived()) {
                throw ValidationException::withMessages(['form' => __('debts.error.archived')]);
            }
            $before = $this->audit->snapshot($transfer);
            $transfer->delete();
            $this->audit->deleted('transfer', $transfer, $before);
            DB::afterCommit(fn () => $this->log->transferDeleted((int) $transfer->user_id, $transfer->id));
        }
    }
}
