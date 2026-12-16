<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bir hesabın bankadaki bakiyeyle karşılaştırılması (ADR 0037).
 * `completed_at` boşsa sürüyor; hesap başına en çok bir tane sürer.
 *
 * @property CarbonImmutable $statement_on
 * @property int $bank_balance_minor
 * @property int $last_transaction_id
 * @property int $last_transfer_id
 * @property int $adjustment_minor
 * @property CarbonImmutable|null $completed_at
 */
class Reconciliation extends Model
{
    protected $fillable = [
        'user_id', 'account_id', 'statement_on', 'bank_balance_minor',
        'last_transaction_id', 'last_transfer_id', 'adjustment_minor', 'completed_at',
    ];

    protected $casts = [
        'statement_on' => 'immutable_date',
        'bank_balance_minor' => 'integer',
        'last_transaction_id' => 'integer',
        'last_transfer_id' => 'integer',
        'adjustment_minor' => 'integer',
        'completed_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return HasMany<ReconciliationPending, $this> Bankada henüz görünmeyen hareketler. */
    public function pending(): HasMany
    {
        return $this->hasMany(ReconciliationPending::class)->orderBy('id');
    }
}
