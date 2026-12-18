<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kişiyle olan borcun geri ödemesi (ADR 0043).
 *
 * @property int $amount_minor
 * @property CarbonImmutable $paid_on
 * @property int|null $transfer_id
 */
class PersonalDebtPayment extends Model
{
    protected $fillable = ['personal_debt_id', 'amount_minor', 'paid_on', 'transfer_id'];

    protected $casts = ['amount_minor' => 'integer', 'paid_on' => 'immutable_date', 'transfer_id' => 'integer'];

    /** @return BelongsTo<PersonalDebt, $this> */
    public function debt(): BelongsTo
    {
        return $this->belongsTo(PersonalDebt::class, 'personal_debt_id');
    }

    /** @return BelongsTo<Transfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }
}
