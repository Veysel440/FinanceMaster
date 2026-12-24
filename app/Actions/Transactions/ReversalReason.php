<?php

namespace App\Actions\Transactions;

use App\Models\Transaction;

/** Ters kaydın nedeni; denetim kaydına yazılır (ADR 0071). */
enum ReversalReason: string
{
    /** Banka, provizyonu ya da harcamayı iptal etti (iptal SMS'i). */
    case BankCancellation = 'bank_cancellation';

    /** Satıcı parayı tümüyle ya da kısmen iade etti; kullanıcı yazar. */
    case Refund = 'refund';

    /** Ters kaydın kaynağı (Transaction::SOURCES). */
    public function source(): string
    {
        return match ($this) {
            self::BankCancellation => Transaction::SOURCE_SMS,
            self::Refund => Transaction::SOURCE_MANUAL,
        };
    }
}
