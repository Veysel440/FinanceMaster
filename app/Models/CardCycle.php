<?php

namespace App\Models;

use App\Domain\Card\CycleRule;
use App\Domain\Card\DueShift;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Kartın ekstre ayarı ve geçerli olduğu ilk gün (ADR 0073). Satırları Account yazar.
 *
 * @property CarbonImmutable $effective_from
 * @property DueShift $due_shift
 */
class CardCycle extends Model
{
    protected $fillable = ['account_id', 'effective_from', 'statement_day', 'payment_due_days', 'due_shift'];

    protected $casts = [
        'effective_from' => 'immutable_date',
        'statement_day' => 'integer',
        'payment_due_days' => 'integer',
        'due_shift' => DueShift::class,
    ];

    public function toRule(): CycleRule
    {
        return new CycleRule($this->effective_from, $this->statement_day, $this->payment_due_days, $this->due_shift);
    }
}
