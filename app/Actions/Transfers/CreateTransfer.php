<?php

namespace App\Actions\Transfers;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Transfer;
use App\Services\AuditLogger;
use App\Services\FinancialLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Hesaplar arası transfer. Gelir/gider değildir: raporlara ve bütçelere
 * girmez, yalnızca iki hesabın bakiyesini değiştirir. Hesapların para birimi
 * farklıysa hesaba giren tutar da yazılır; kur ikisinin oranıdır (ADR 0076).
 */
class CreateTransfer
{
    public function __construct(
        private AuditLogger $audit,
        private FinancialLogger $log,
    ) {}

    /** @param  array{from_account_id: int, to_account_id: int, amount: string|int|float, to_amount?: string|int|float|null, date: string, description?: string|null}  $data */
    public function handle(int $userId, array $data): Transfer
    {
        $transfer = DB::transaction(function () use ($userId, $data) {
            // İki hesap kimlik sırasıyla kilitlenir: A→B ve B→A aynı anda
            // gelse de kilit sırası aynı olur, kilitlenme (deadlock) oluşmaz.
            $accounts = Account::where('user_id', $userId)
                ->whereIn('id', [$data['from_account_id'], $data['to_account_id']])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            return $this->createLocked($userId, $accounts->get($data['from_account_id']), $accounts->get($data['to_account_id']), $data);
        });

        $this->logCreated($transfer);

        return $transfer;
    }

    /**
     * Çağıranın açık DB işleminde kimlik sırasıyla `lockForUpdate` ile okuduğu
     * iki hesap arasında transfer (otomatik birikim hesapları zaten kilitler).
     * Finansal günlük, işlem kalıcı olunca yazılır.
     *
     * @param  array{amount: string|int|float, date: string, description?: string|null}  $data
     */
    public function createLockedInTransaction(int $userId, ?Account $from, ?Account $to, array $data): Transfer
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Transfer, hesapları kilitleyen bir DB işlemi içinde yazılır.');
        }

        $transfer = $this->createLocked($userId, $from, $to, $data);
        DB::afterCommit(fn () => $this->logCreated($transfer));

        return $transfer;
    }

    /** @param  array{amount: string|int|float, to_amount?: string|int|float|null, date: string, description?: string|null}  $data */
    private function createLocked(int $userId, ?Account $from, ?Account $to, array $data): Transfer
    {
        $this->ensureTransferable($from, $to, $userId);
        $amount = Money::of($data['amount'], Currency::from($from->currency));

        $transfer = Transfer::create([
            'user_id' => $userId,
            'from_account_id' => $from->id,
            'to_account_id' => $to->id,
            'amount' => $amount,
            'to_amount' => $this->toAmount($amount, $to, $data['to_amount'] ?? null),
            'date' => $data['date'],
            'description' => $data['description'] ?? null,
        ]);

        $this->audit->created('transfer', $transfer);

        return $transfer;
    }

    private function logCreated(Transfer $transfer): void
    {
        $this->log->transferCreated(
            $transfer->user_id, $transfer->id, $transfer->from_account_id, $transfer->to_account_id,
            $transfer->currency,
        );
    }

    /** @phpstan-assert Account $from @phpstan-assert Account $to */
    private function ensureTransferable(?Account $from, ?Account $to, int $userId): void
    {
        // Doğrulama katmanı sahipliği ve farklılığı zaten denetler; bu kontroller
        // kilit altında, istekten bu yana değişen durumu yakalar.
        if (! $from || ! $to || $from->is($to) || $from->user_id !== $userId || $to->user_id !== $userId
            || $from->isArchived() || $to->isArchived()) {
            throw ValidationException::withMessages(['from_account_id' => __('errors.transfer.accounts')]);
        }
    }

    /** Farklı birimdeki hesaba giren tutar; aynı birimde çıkanla aynıdır ve saklanmaz. */
    private function toAmount(Money $amount, Account $to, string|int|float|null $received): ?Money
    {
        $currency = Currency::from($to->currency);
        if ($currency !== $amount->currency) {
            return $received === null
                ? throw ValidationException::withMessages(['to_account_id' => __('errors.transfer.toAmount', ['from' => $amount->currency->value, 'to' => $to->currency])])
                : Money::of($received, $currency);
        }
        if ($received !== null && Money::of($received, $currency)->minor !== $amount->minor) {
            throw ValidationException::withMessages(['to_amount' => __('errors.transfer.sameCurrency')]);
        }

        return null;
    }
}
