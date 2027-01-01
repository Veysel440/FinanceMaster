<?php

namespace App\Services\Deposits;

use App\Models\TermDeposit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Vadeli hesabın kapanması ve yenilenmesi (ADR 0095). */
final class TermDeposits
{
    private const ATTEMPTS = 3;

    public function close(TermDeposit $deposit, string $day, int $received): void
    {
        DB::transaction(fn () => $this->lockOpen($deposit)->update(['closed_on' => $day, 'received_minor' => $received]), self::ATTEMPTS);
    }

    /**
     * Eskisi yenisinin açıldığı gün kapanır; ikisi tek DB işleminde yazılır.
     *
     * @param  array{bank: string, currency: string, principal_minor: int, rate: int, tax_rate: int|null, opened_on: string, matures_on: string}  $next
     */
    public function renew(TermDeposit $deposit, int $received, array $next): TermDeposit
    {
        return DB::transaction(function () use ($deposit, $received, $next) {
            $this->lockOpen($deposit)->update(['closed_on' => $next['opened_on'], 'received_minor' => $received]);

            return TermDeposit::create(['user_id' => $deposit->user_id, ...$next]);
        }, self::ATTEMPTS);
    }

    private function lockOpen(TermDeposit $deposit): TermDeposit
    {
        $locked = TermDeposit::whereKey($deposit->id)->lockForUpdate()->firstOrFail();
        if ($locked->closed_on !== null) {
            throw ValidationException::withMessages(['form' => __('deposit.error.closed')]);
        }

        return $locked;
    }
}
