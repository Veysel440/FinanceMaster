<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kredi ödemesi (ADR 0043): anapara payı transferdir, faiz payı giderdir.
 * Kredi eklenmeden önce ödenmiş taksitlerin ikisi de boştur.
 *
 * @property int|null $number Ara ödeme ve erken kapamada boş.
 * @property CarbonImmutable $paid_on
 * @property int $principal_minor
 * @property int $interest_minor
 * @property int|null $transfer_id
 * @property int|null $transaction_id
 * @property array<string, int|string|null>|null $plan_before
 */
class LoanPayment extends Model
{
    protected $fillable = ['loan_id', 'number', 'paid_on', 'principal_minor', 'interest_minor', 'transfer_id', 'transaction_id', 'plan_before'];

    protected $casts = [
        'number' => 'integer', 'paid_on' => 'immutable_date', 'principal_minor' => 'integer', 'interest_minor' => 'integer',
        'transfer_id' => 'integer', 'transaction_id' => 'integer', 'plan_before' => 'array',
    ];

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
