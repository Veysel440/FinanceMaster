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

/**
 * Hesaplar arası transfer. Gelir/gider değildir: raporlara ve bütçelere
 * girmez, yalnızca iki hesabın bakiyesini değiştirir. Kur olmadığı için
 * yalnızca aynı para birimindeki hesaplar arasında yapılır.
 */
class CreateTransfer
{
    public function __construct(
        private AuditLogger $audit,
        private FinancialLogger $log,
    ) {}

    /** @param  array{from_account_id: int, to_account_id: int, amount: string|int|float, date: string, description?: string|null}  $data */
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

            $from = $accounts->get($data['from_account_id']);
            $to = $accounts->get($data['to_account_id']);

            $this->ensureTransferable($from, $to);

            $transfer = Transfer::create([
                'user_id' => $userId,
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'amount' => Money::of($data['amount'], Currency::from($from->currency)),
                'date' => $data['date'],
                'description' => $data['description'] ?? null,
            ]);

            $this->audit->created('transfer', $transfer);

            return $transfer;
        });

        $this->log->transferCreated(
            $userId, $transfer->id, $transfer->from_account_id, $transfer->to_account_id,
            $transfer->amount->toDecimal(), $transfer->currency,
        );

        return $transfer;
    }

    private function ensureTransferable(?Account $from, ?Account $to): void
    {
        // Doğrulama katmanı sahipliği ve farklılığı zaten denetler; bu kontroller
        // kilit altında, istekten bu yana değişen durumu yakalar.
        if (! $from || ! $to || $from->isArchived() || $to->isArchived()) {
            throw ValidationException::withMessages(['from_account_id' => 'Hesaplar aktif ve senin olmalı.']);
        }

        if ($from->currency !== $to->currency) {
            throw ValidationException::withMessages([
                'to_account_id' => "Farklı para birimindeki hesaplar arasında transfer yapılamaz ({$from->currency} → {$to->currency}).",
            ]);
        }
    }
}
