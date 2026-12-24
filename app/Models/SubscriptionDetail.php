<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kullanıcının bir düzenli gidere verdiği işaretler (ADR 0063).
 *
 * @property string|null $usage
 * @property string|null $importance
 * @property CarbonImmutable|null $trial_ends_on Ücretsiz denemenin son günü.
 * @property int|null $alternative_minor Elle yazılan başka fiyat, kuralın biriminde.
 * @property string|null $alternative_period
 * @property CarbonImmutable|null $cancelled_on Kullanıcının "iptal ettim" dediği gün.
 * @property CarbonImmutable|null $restarted_on
 */
class SubscriptionDetail extends Model
{
    public const USAGES = ['often', 'sometimes', 'unused', 'unsure'];

    public const IMPORTANCES = ['high', 'medium', 'low'];

    public const PERIODS = ['monthly', 'yearly'];

    protected $fillable = ['user_id', 'recurring_rule_id', 'usage', 'importance', 'trial_ends_on', 'alternative_minor', 'alternative_period', 'cancelled_on', 'restarted_on'];

    protected $casts = [
        'trial_ends_on' => 'immutable_date:Y-m-d',
        'alternative_minor' => 'integer',
        'cancelled_on' => 'immutable_date:Y-m-d',
        'restarted_on' => 'immutable_date:Y-m-d',
    ];

    /** @return BelongsTo<RecurringRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(RecurringRule::class, 'recurring_rule_id');
    }

    /** Yazılan başka fiyatın yıllık karşılığı. */
    public function alternativeYearly(): ?int
    {
        return $this->alternative_minor === null ? null : $this->alternative_minor * ($this->alternative_period === 'yearly' ? 1 : 12);
    }
}
