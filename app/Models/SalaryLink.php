<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hesaplanan maaşın bağlı olduğu düzenli gelir (ADR 0101). Kişi başına bir tane.
 *
 * @property int $user_id
 * @property int $recurring_rule_id
 * @property bool $previous_month Ödeme önceki ayın maaşıysa.
 */
class SalaryLink extends Model
{
    protected $fillable = ['user_id', 'recurring_rule_id', 'previous_month'];

    protected $casts = ['previous_month' => 'boolean'];

    /** @return BelongsTo<RecurringRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(RecurringRule::class, 'recurring_rule_id');
    }
}
