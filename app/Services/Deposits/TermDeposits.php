<?php

namespace App\Services\Deposits;

use App\Actions\Transactions\CreateTransaction;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\DeletionReason;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\TermDeposit;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\Debts\DebtCash;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vadeli hesabın açılması, düzeltilmesi, kapanması ve yenilenmesi (ADR 0095).
 * Hesap seçildiyse anapara tek uçlu transferle çıkar ve döner; yalnızca getirisi gelirdir (ADR 0096).
 *
 * @phpstan-type Deposit array{bank: string, currency: string, principal_minor: int, rate: int, tax_rate: int|null, opened_on: string, matures_on: string}
 */
final class TermDeposits
{
    private const ATTEMPTS = 3;

    public function __construct(
        private DebtCash $cash,
        private CreateTransaction $create,
        private DeleteTransaction $deleteTransaction,
        private CategoryService $categories,
    ) {}

    /** @param  Deposit  $data */
    public function open(int $userId, array $data, ?int $accountId): TermDeposit
    {
        return $this->locked($userId, null, $accountId, fn (array $accounts) => $this->place(new TermDeposit(['user_id' => $userId]), $data, $accounts, $accountId));
    }

    /** @param  Deposit  $data */
    public function update(TermDeposit $deposit, array $data, ?int $accountId): TermDeposit
    {
        return $this->locked($deposit->user_id, $deposit, $accountId, function (array $accounts, TermDeposit $locked) use ($data, $accountId) {
            $this->assertOpen($locked);
            $locked->fill($data);
            // Karşılığı değişmediyse transfere dokunulmaz: hesabı sonradan arşivlenen kayıt da düzeltilebilir.
            if ($locked->openTransfer?->from_account_id === $accountId && ! $locked->isDirty(['bank', 'currency', 'principal_minor', 'opened_on'])) {
                $locked->save();

                return $locked;
            }
            $old = $locked->open_transfer_id;
            $locked->open_transfer_id = null;
            $locked->save();
            $this->cash->close([$old], $accounts);

            return $this->place($locked, $data, $accounts, $accountId);
        });
    }

    public function close(TermDeposit $deposit, string $day, int $received, ?int $accountId): void
    {
        $this->locked($deposit->user_id, $deposit, $accountId, fn (array $accounts, TermDeposit $locked) => $this->settle($locked, $day, $received, $accounts, $accountId));
    }

    /**
     * Eskisi yenisinin açıldığı gün kapanır; ikisi tek DB işleminde yazılır. Para aynı hesaptan geçer.
     *
     * @param  Deposit  $next
     */
    public function renew(TermDeposit $deposit, int $received, array $next, ?int $accountId): TermDeposit
    {
        return $this->locked($deposit->user_id, $deposit, $accountId, function (array $accounts, TermDeposit $locked) use ($received, $next, $accountId) {
            $this->settle($locked, $next['opened_on'], $received, $accounts, $accountId);

            return $this->place(new TermDeposit(['user_id' => $locked->user_id]), $next, $accounts, $accountId);
        });
    }

    /** Kapanışı ve onunla yazılan kayıtları geri alır. */
    public function reopen(TermDeposit $deposit): void
    {
        $this->locked($deposit->user_id, $deposit, null, fn (array $accounts, TermDeposit $locked) => $this->cash->close([$this->unsettle($locked)], $accounts));
    }

    /** Hesabı ve onunla yazılan bütün kayıtları siler. */
    public function delete(TermDeposit $deposit): void
    {
        $this->locked($deposit->user_id, $deposit, null, function (array $accounts, TermDeposit $locked) {
            $transfers = [$this->unsettle($locked), $locked->open_transfer_id];
            $locked->delete();
            $this->cash->close($transfers, $accounts);
        });
    }

    /**
     * @param  Deposit  $data
     * @param  array<int, Account>  $accounts
     */
    private function place(TermDeposit $deposit, array $data, array $accounts, ?int $accountId): TermDeposit
    {
        $deposit->fill($data);
        if ($accountId !== null) {
            $account = $this->cash->account($accounts, $accountId, $data['currency']);
            $deposit->open_transfer_id = $this->cash->open($account, -$data['principal_minor'], $data['opened_on'], __('deposit.entry.open', ['bank' => $data['bank']]));
        }
        $deposit->save();

        return $deposit;
    }

    /** @param  array<int, Account>  $accounts */
    private function settle(TermDeposit $deposit, string $day, int $received, array $accounts, ?int $accountId): void
    {
        $this->assertOpen($deposit);
        $deposit->fill(['closed_on' => $day, 'received_minor' => $received]);
        if ($accountId !== null) {
            $account = $this->cash->account($accounts, $accountId, $deposit->currency);
            // Erken bozmada anaparadan azı dönebilir; o zaman gelir yoktur.
            $deposit->close_transfer_id = $this->cash->open($account, min($received, $deposit->principal_minor), $day, __('deposit.entry.close', ['bank' => $deposit->bank]));
            if ($received > $deposit->principal_minor) {
                $this->create->handle($deposit->user_id, [
                    'account_id' => $account->id, 'category_id' => $this->categories->depositInterest($deposit->user_id)->id, 'type' => 'income',
                    'amount' => Money::ofMinor($received - $deposit->principal_minor, Currency::from($deposit->currency))->toDecimal(), 'date' => $day,
                    'description' => __('deposit.entry.interest', ['bank' => $deposit->bank]), 'term_deposit_id' => $deposit->id,
                ]);
            }
        }
        $deposit->save();
    }

    /** Dönen anaparanın transferi, silinmesi için geri verilir; getirinin işlemi burada silinir. */
    private function unsettle(TermDeposit $deposit): ?int
    {
        $transfer = $deposit->close_transfer_id;
        foreach (Transaction::where('term_deposit_id', $deposit->id)->get() as $interest) {
            $this->deleteTransaction->handle($interest, DeletionReason::Deposit);
        }
        $deposit->forceFill(['closed_on' => null, 'received_minor' => null, 'close_transfer_id' => null])->save();

        return $transfer;
    }

    /**
     * Kilit sırası: hesaplar, kullanıcı, vadeli hesap. Araya giren değişikliğin hesabı kilitsiz kalırsa DebtCash::close() reddeder.
     *
     * @template T
     *
     * @param  Closure(array<int, Account>, TermDeposit): T  $work
     * @return T
     */
    private function locked(int $userId, ?TermDeposit $deposit, ?int $accountId, Closure $work): mixed
    {
        return DB::transaction(function () use ($userId, $deposit, $accountId, $work) {
            $accounts = $this->cash->lock($userId, [$accountId], [$deposit?->open_transfer_id, $deposit?->close_transfer_id]);
            User::whereKey($userId)->lockForUpdate()->firstOrFail();

            return $work($accounts, $deposit === null ? new TermDeposit : TermDeposit::whereKey($deposit->id)->lockForUpdate()->firstOrFail());
        }, self::ATTEMPTS);
    }

    private function assertOpen(TermDeposit $deposit): void
    {
        if ($deposit->closed_on !== null) {
            throw ValidationException::withMessages(['form' => __('deposit.error.closed')]);
        }
    }
}
