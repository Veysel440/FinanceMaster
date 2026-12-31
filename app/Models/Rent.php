<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kira sözleşmesi (ADR 0085). Gider kuralıysa kullanıcı kiracıdır, gelirse ev sahibi.
 *
 * @property int $user_id
 * @property int $recurring_rule_id
 * @property CarbonImmutable $started_on Aynı kiracıyla ilk sözleşmenin başladığı gün.
 */
class Rent extends Model
{
    /** Kullanıcı başına en fazla kira. */
    public const MAX_PER_USER = 20;

    protected $fillable = ['user_id', 'recurring_rule_id', 'started_on'];

    protected $casts = ['started_on' => 'immutable_date:Y-m-d'];

    /** @return BelongsTo<RecurringRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(RecurringRule::class, 'recurring_rule_id');
    }
}
